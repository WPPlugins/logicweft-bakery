<?php
/**
 * Hold rows.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

use DateTimeImmutable;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\Hold;

/**
 * Reads and writes `wp_lwbakery_holds`. Only DayLoad changes hold rows, inside its transaction, so the `held`
 * counters always move with them. A hold belongs to a cart (`cart_key`, a keyed hash of the WooCommerce session id)
 * until checkout creates the order; then it is re-keyed to the order, so the cart is free to hold again.
 */
final class Holds {

	/**
	 * The hold of a cart. A plain read: a command that changes the hold locks its date first, then the row by id
	 * (find()), so no command ever waits on a gap of the `cart_key` index.
	 *
	 * @param string $cart_key Cart key.
	 */
	public function for_cart( string $cart_key ): ?Hold {
		global $wpdb;
		return self::hold( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_key = %s', Tables::name( 'holds' ), $cart_key ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
	}

	/**
	 * The hold of an order (the newest, should an older one linger). A plain read, as for_cart().
	 *
	 * @param int $order_id Order.
	 */
	public function for_order( int $order_id ): ?Hold {
		global $wpdb;
		return self::hold( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1', Tables::name( 'holds' ), $order_id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
	}

	/**
	 * A hold by id.
	 *
	 * @param int  $id   Id.
	 * @param bool $lock Lock the row (inside a transaction, after its date was locked).
	 */
	public function find( int $id, bool $lock = false ): ?Hold {
		global $wpdb;
		$table = Tables::name( 'holds' );
		$row   = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
		return self::hold( $row );
	}

	/**
	 * Expired holds on one date. Call it inside a transaction after the date was locked: every command that changes
	 * a hold of a date holds that lock, so a plain read is exact here, and it leaves no range lock on the `day_local`
	 * index for another date's insert to wait on.
	 *
	 * @param string            $day_local Store-local `Y-m-d`.
	 * @param DateTimeImmutable $now       Now.
	 * @return Hold[]
	 */
	public function expired_on( string $day_local, DateTimeImmutable $now ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE day_local = %s AND expires_at <= %s ORDER BY id', Tables::name( 'holds' ), $day_local, Clock::sql( $now ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return array_values( array_filter( array_map( array( self::class, 'hold' ), is_array( $rows ) ? $rows : array() ) ) );
	}

	/**
	 * Dates that have expired holds, the longest expired first.
	 *
	 * @param DateTimeImmutable $now   Now.
	 * @param int               $limit Most dates.
	 * @return string[] Store-local `Y-m-d`.
	 */
	public function days_with_expired( DateTimeImmutable $now, int $limit ): array {
		global $wpdb;
		$days = $wpdb->get_col( $wpdb->prepare( 'SELECT day_local FROM %i WHERE expires_at <= %s GROUP BY day_local ORDER BY MIN(expires_at) LIMIT %d', Tables::name( 'holds' ), Clock::sql( $now ), $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return array_map( 'strval', is_array( $days ) ? $days : array() );
	}

	/**
	 * Every hold on the dates from $from to $to, expired ones included (the reconcile job).
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 * @return Hold[]
	 */
	public function between( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE day_local >= %s AND day_local <= %s ORDER BY id', Tables::name( 'holds' ), $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return array_values( array_filter( array_map( array( self::class, 'hold' ), is_array( $rows ) ? $rows : array() ) ) );
	}

	/**
	 * Inserts a hold and returns its id.
	 *
	 * @param string            $cart_key    Cart key.
	 * @param string            $day_local   Date held.
	 * @param string            $time_window Time window, or "".
	 * @param Demand            $demand      Units held.
	 * @param int|null          $order_id    Order.
	 * @param DateTimeImmutable $expires     Expiry.
	 * @throws DatabaseError On a failed insert.
	 */
	public function insert( string $cart_key, string $day_local, string $time_window, Demand $demand, ?int $order_id, DateTimeImmutable $expires ): int {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table, inside the capacity transaction.
			Tables::name( 'holds' ),
			array(
				'cart_key'    => $cart_key,
				'day_local'   => $day_local,
				'time_window' => $time_window,
				'demand'      => $demand->to_json(),
				'order_id'    => $order_id,
				'expires_at'  => Clock::sql( $expires ),
				'created_at'  => Clock::sql( Clock::now() ),
			)
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Rewrites a hold: its key, date, window, demand, order and expiry.
	 *
	 * @param int               $id          Hold.
	 * @param string            $cart_key    Cart key.
	 * @param string            $day_local   Date held.
	 * @param string            $time_window Time window, or "".
	 * @param Demand            $demand      Units held.
	 * @param int|null          $order_id    Order.
	 * @param DateTimeImmutable $expires     Expiry.
	 * @throws DatabaseError On a failed update.
	 */
	public function update( int $id, string $cart_key, string $day_local, string $time_window, Demand $demand, ?int $order_id, DateTimeImmutable $expires ): void {
		global $wpdb;
		$ok = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table, inside the capacity transaction.
			Tables::name( 'holds' ),
			array(
				'cart_key'    => $cart_key,
				'day_local'   => $day_local,
				'time_window' => $time_window,
				'demand'      => $demand->to_json(),
				'order_id'    => $order_id,
				'expires_at'  => Clock::sql( $expires ),
			),
			array( 'id' => $id )
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
	}

	/**
	 * Deletes a hold; returns the rows deleted.
	 *
	 * @param int $id Hold.
	 * @throws DatabaseError On a failed delete.
	 */
	public function delete( int $id ): int {
		global $wpdb;
		$rows = $wpdb->delete( Tables::name( 'holds' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table, inside the capacity transaction.
		if ( false === $rows ) {
			throw DatabaseError::last();
		}
		return (int) $rows;
	}

	/**
	 * A row as a Hold; null for no row or one that cannot be read.
	 *
	 * @param mixed $row Row.
	 */
	public static function hold( $row ): ?Hold {
		if ( ! is_array( $row ) ) {
			return null;
		}
		try {
			return Hold::from_row( $row );
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
	}
}
