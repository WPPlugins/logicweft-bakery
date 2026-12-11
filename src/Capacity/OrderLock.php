<?php
/**
 * A per-order lock for read-check-write changes.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

/**
 * A MySQL named lock per order, so two requests that book, release or move the same order at the same moment (a
 * payment webhook and the customer's return to the shop, two members of staff) run one after the other, and the
 * second sees what the first saved. It locks a name, not a row, so it works with HPOS and the older order storage
 * alike, and the same request may take it again inside itself.
 */
final class OrderLock {

	/**
	 * Seconds to wait for the lock.
	 */
	public const WAIT = 10;

	/**
	 * Runs $work while holding the order's lock. When the lock cannot be taken in time the work still runs: the
	 * capacity guard's own checks keep the counters right, and a booking must not be skipped.
	 *
	 * @template T
	 * @param int           $order_id Order id.
	 * @param callable(): T $work     Work.
	 * @return T
	 */
	public static function with( int $order_id, callable $work ) {
		global $wpdb;
		$name = 'lwbakery_order_' . $order_id;
		$got  = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::WAIT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		try {
			return $work();
		} finally {
			if ( $got ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
			}
		}
	}
}
