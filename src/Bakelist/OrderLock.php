<?php
/**
 * A per-order lock for read-check-write changes.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

/**
 * A MySQL named lock per order, so two people changing one order at the same moment are serialised and the second
 * sees the first's version (409 "Someone else changed this"). It works the same with HPOS and the older order
 * storage, because it locks a name and not a row. The same connection may take the lock again while it holds it.
 */
final class OrderLock {

	/**
	 * Seconds to wait for the lock.
	 */
	public const WAIT = 5;

	/**
	 * Runs $work while holding the order's lock.
	 *
	 * @param int      $order_id Order id.
	 * @param callable $work     Work.
	 * @return mixed What the work returns.
	 * @throws ChangeError When the lock cannot be taken in time.
	 */
	public static function with( int $order_id, callable $work ): mixed {
		global $wpdb;
		$name = 'lwbakery_order_' . $order_id;
		$got  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::WAIT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		if ( 1 !== $got ) {
			$error = new ChangeError( ChangeError::BUSY ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		try {
			return $work();
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		}
	}
}
