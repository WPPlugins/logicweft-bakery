<?php
/**
 * Moves an order to another date for staff.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Extend\Lookup;
use WC_Order;
use WP_Error;

/**
 * `POST ops/orders/{id}/move` behind the controller (docs/rest.md "Moving an order"): under the order's lock it
 * checks the version the screen saw, then hands the move to the Domain\DateMover the plugin registered
 * (Services::use_mover()), which takes the units on the new date before it gives back the old ones and answers a
 * full date with `lwbakery_date_full` unless staff chose to add the order anyway. Never queued offline: room is
 * checked live. Afterwards the order's version has gone up; the mover clears the date-conflict flag.
 */
final class Move {

	/**
	 * Moves the order.
	 *
	 * @param int         $order_id  Order id.
	 * @param string      $day_local The new date, store-local `Y-m-d`.
	 * @param string|null $window    The new time window (`HH:MM-HH:MM`, "" for none), or null to keep the order's
	 *                               window when its method still offers it.
	 * @param bool        $force     Add the order even though the date is full.
	 * @param int|null    $version   The version the screen saw; null skips the check.
	 * @return array{order: WC_Order, changed: bool}|WP_Error The order as it is now and whether anything changed,
	 *                                                        or the mover's error.
	 * @throws ChangeError When the order is not found, is finished, was changed by someone else or no mover is set.
	 */
	public static function apply( int $order_id, string $day_local, ?string $window, bool $force, ?int $version ) {
		return OrderLock::with(
			$order_id,
			static function () use ( $order_id, $day_local, $window, $force, $version ) {
				$order  = Orders::get( $order_id );
				$method = null === $order ? null : Lookup::method( $order );
				if ( null === $order || null === $method || ! Orders::dated( $order ) ) {
					$error = new ChangeError( ChangeError::NOT_FOUND ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				if ( null !== $version && Orders::version( $order ) !== $version ) {
					$error = new ChangeError( ChangeError::CONFLICT, $order ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				if ( BakeStatus::is_final( Orders::status( $order ) ) ) {
					$error = new ChangeError( ChangeError::FINISHED, $order ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				$mover = Services::mover();
				if ( null === $mover ) {
					$error = new ChangeError( ChangeError::UNAVAILABLE ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				if ( null === $window ) {
					$kept   = Lookup::time_window( $order );
					$window = in_array( $kept, Services::windows( $method ), true ) ? $kept : '';
				}

				$before = self::state( $order );
				$moved  = $mover->move( $order, $day_local, $window, $force );
				if ( $moved instanceof WP_Error ) {
					return $moved;
				}
				$fresh   = Orders::get( $order_id ) ?? $order;
				$after   = self::state( $fresh );
				$new_day = $after['date'] !== $before['date'];
				$changed = $new_day || $after['window'] !== $before['window'] || ( $before['conflict'] && ! $after['conflict'] );
				// A move is a change to the order like any other: later writes that carry the old version are refused.
				// An order whose units are now on another date no longer waits for staff; on its own date only the
				// mover knows whether the units were taken, so the flag is left to it.
				$bump  = $changed && $after['version'] === $before['version'];
				$clear = $new_day && $after['conflict'];
				if ( $bump ) {
					$fresh->update_meta_data( OrderMeta::VERSION, (string) ( $before['version'] + 1 ) );
				}
				if ( $clear ) {
					$fresh->delete_meta_data( OrderMeta::DATE_CONFLICT );
				}
				if ( $bump || $clear ) {
					$fresh->save();
				}
				return array(
					'order'   => $fresh,
					'changed' => $changed,
				);
			}
		);
	}

	/**
	 * What a move may change on an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array{date: string, window: string, conflict: bool, version: int}
	 */
	private static function state( WC_Order $order ): array {
		return array(
			'date'     => (string) Lookup::due_date( $order ),
			'window'   => Lookup::time_window( $order ),
			'conflict' => Orders::conflict( $order ),
			'version'  => Orders::version( $order ),
		);
	}
}
