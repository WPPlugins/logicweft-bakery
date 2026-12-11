<?php
/**
 * Counter reconcile.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Woo\OrderQuery;

/**
 * Recomputes `booked` and `held` of the day-load rows from what stands behind them, and repairs drift:
 * booked = the stored demand (`_lwbakery_demand`) of the orders due that day, held = the demand of the hold rows on
 * it (expired ones too, until the release job deletes them). Orders are found with wc_get_orders() meta queries
 * (HPOS and the posts storage alike).
 *
 * A row that changed in the last few minutes, or while it was being counted, is left for the next run: an order
 * is saved just outside the guard's transaction, so a fresh row may count units its order does not show yet.
 * Repairs are logged to the WooCommerce log and the audit log (`load.repaired`).
 */
final class Reconcile {

	/**
	 * Rows untouched for this long are reconciled.
	 */
	public const QUIET_SECONDS = 300;

	/**
	 * Reconciles the rows of store-local dates [$from, $to]. Returns the repairs, keyed by row id.
	 *
	 * @param string $from First local date, `Y-m-d`.
	 * @param string $to   Last local date, `Y-m-d`.
	 * @return array<int, array{date: string, product_id: int, booked: array{0: int, 1: int}, held: array{0: int, 1: int}}>
	 */
	public static function dates( string $from, string $to ): array {
		$guard  = new DayLoad();
		$stored = $guard->stored( $from, $to );
		$real   = array();
		foreach ( OrderQuery::holding( $from, $to ) as $order ) {
			$day = Lookup::due_date( $order );
			if ( null !== $day ) {
				self::add( $real, $day, Lookup::demand( $order ), 'booked' );
			}
		}
		foreach ( ( new Holds() )->between( $from, $to ) as $hold ) {
			self::add( $real, $hold->day_local, $hold->demand, 'held' );
		}
		$quiet = Clock::sql( Clock::now()->modify( '-' . self::QUIET_SECONDS . ' seconds' ) );
		$drift = array();
		foreach ( array_unique( array_merge( array_keys( $stored ), array_keys( $real ) ) ) as $day ) {
			$day      = (string) $day;
			$products = array_unique( array_merge( array_keys( $stored[ $day ] ?? array() ), array_keys( $real[ $day ] ?? array() ) ) );
			sort( $products, SORT_NUMERIC );
			foreach ( $products as $product_id ) {
				$want = $real[ $day ][ $product_id ] ?? array(
					'booked' => 0,
					'held'   => 0,
				);
				$row  = $stored[ $day ][ $product_id ] ?? null;
				if ( null === $row ) {
					// Units stand behind a row that does not exist: make it, then set it.
					$guard->ensure( $day, Demand::from_array( array( $product_id => 1 ) ) );
					$row = $guard->stored( $day, $day )[ $day ][ $product_id ] ?? null;
					if ( null === $row ) {
						continue;
					}
				} elseif ( $row['updated_at'] > $quiet ) {
					continue;
				}
				if ( $row['booked'] === $want['booked'] && $row['held'] === $want['held'] ) {
					continue;
				}
				if ( self::repair( $day, (int) $product_id, $row, $want ) ) {
					$drift[ $row['id'] ] = array(
						'date'       => $day,
						'product_id' => (int) $product_id,
						'booked'     => array( $row['booked'], $want['booked'] ),
						'held'       => array( $row['held'], $want['held'] ),
					);
				}
			}
		}
		if ( array() !== $drift && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'LogicWeft Bakery repaired day-load counters (row id: date, product, stored and real): ' . (string) wp_json_encode( $drift ), array( 'source' => 'logicweft-bakery' ) );
		}
		return $drift;
	}

	/**
	 * Sets one row to its real counters unless it changed since it was read. Audited.
	 *
	 * @param string                                                                   $day        Date.
	 * @param int                                                                      $product_id Product (0 = the whole bakery).
	 * @param array{id: int, booked: int, held: int, version: int, updated_at: string} $row Row as read.
	 * @param array{booked: int, held: int}                                            $want       Real counters.
	 */
	private static function repair( string $day, int $product_id, array $row, array $want ): bool {
		global $wpdb;
		return Transaction::run(
			static function () use ( $wpdb, $day, $product_id, $row, $want ): bool {
				$rows = Transaction::rows( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET booked = %d, held = %d, version = version + 1, updated_at = %s WHERE id = %d AND version = %d', Tables::name( 'day_load' ), $want['booked'], $want['held'], Clock::sql( Clock::now() ), $row['id'], $row['version'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; repair.
				if ( 1 !== $rows ) {
					return false; // Changed while counting: next run.
				}
				Audit::record(
					'load.repaired',
					'day_load',
					$row['id'],
					array(
						'date'       => $day,
						'product_id' => $product_id,
						'booked'     => $row['booked'],
						'held'       => $row['held'],
					),
					array(
						'date'       => $day,
						'product_id' => $product_id,
						'booked'     => $want['booked'],
						'held'       => $want['held'],
					),
					'drift'
				);
				EventLog::record( 'date.load', 'day_load', $row['id'], array( 'date' => $day ) );
				return true;
			}
		);
	}

	/**
	 * Adds a demand to the real counters of a date.
	 *
	 * @param array<string, array<int, array{booked: int, held: int}>> $real   Counters so far.
	 * @param string                                                   $day    Date.
	 * @param Demand                                                   $demand Units.
	 * @param string                                                   $column `booked` or `held`.
	 */
	private static function add( array &$real, string $day, Demand $demand, string $column ): void {
		foreach ( $demand->to_array() as $product_id => $units ) {
			$real[ $day ][ $product_id ]           ??= array(
				'booked' => 0,
				'held'   => 0,
			);
			$real[ $day ][ $product_id ][ $column ] += $units;
		}
	}
}
