<?php
/**
 * Order status → units on the due date.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use WC_Order;

/**
 * Listens to WooCommerce's order lifecycle and lets OrderDates book or release the order's units: status changes
 * (processing, on-hold, completed, failed, cancelled, refunded), trash and restore in both order storages (HPOS
 * fires `woocommerce_trash_order`; the posts storage trashes the post and fires WordPress's own post hooks), and
 * deletion.
 */
final class OrderStatusSync {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'status_changed' ), 20, 4 );
		add_action( 'woocommerce_trash_order', array( self::class, 'by_id' ) );
		add_action( 'trashed_post', array( self::class, 'by_id' ) );
		add_action( 'untrashed_post', array( self::class, 'by_id' ) );
		add_action( 'woocommerce_before_delete_order', array( self::class, 'deleting' ), 10, 2 );
	}

	/**
	 * An order changed status.
	 *
	 * @param int           $order_id Order.
	 * @param string        $from     Old status.
	 * @param string        $to       New status.
	 * @param WC_Order|null $order    Order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ): void {
		unset( $from, $to );
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( $order instanceof WC_Order && 'shop_order' === $order->get_type() ) {
			Module::dates()->sync( $order );
		}
	}

	/**
	 * An order (or a post that may be one) was trashed or restored: sync with its status now.
	 *
	 * @param int $id Order or post id.
	 */
	public static function by_id( $id ): void {
		$order = wc_get_order( (int) $id );
		if ( $order instanceof WC_Order && 'shop_order' === $order->get_type() ) {
			Module::dates()->sync( $order );
		}
	}

	/**
	 * An order is about to be deleted for good: give its units back.
	 *
	 * @param int           $id    Order.
	 * @param WC_Order|null $order Order.
	 */
	public static function deleting( $id, $order = null ): void {
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $id );
		if ( $order instanceof WC_Order && 'shop_order' === $order->get_type() ) {
			Module::dates()->released( $order, 'cancelled' );
		}
	}
}
