<?php
/**
 * Order lines → units on the due date.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Domain\Demand;
use WC_Order;

/**
 * Listens to the ways WooCommerce changes a placed order's lines and lets OrderDates::resize() bring the order's
 * units in line (D-409): the order screen's "Save" of its items (`woocommerce_before_save_order_items` and
 * `woocommerce_saved_order_items` in wc_save_order_items()), products added to or removed from an order there
 * (`woocommerce_ajax_order_items_added`, `woocommerce_ajax_order_items_removed` in WC_AJAX), a refund of some
 * units (`woocommerce_order_refunded` in wc_create_refund()) and a deleted refund (`woocommerce_refund_deleted`).
 * A full refund changes the order's status, and the status sync gives every unit back.
 *
 * A save of the items that changes no made-to-order quantity leaves the order as it is, so an order whose booking
 * came from a cart with `lwbakery_cart_demand` keeps it until its lines really change.
 */
final class OrderItemsSync {

	/**
	 * What the lines of the orders being saved needed before the save: order id => demand.
	 *
	 * @var array<int, Demand>
	 */
	private static array $before = array();

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_before_save_order_items', array( self::class, 'before_save' ), 10, 1 );
		add_action( 'woocommerce_saved_order_items', array( self::class, 'saved' ), 20, 1 );
		add_action( 'woocommerce_ajax_order_items_added', array( self::class, 'added' ), 20, 2 );
		add_action( 'woocommerce_ajax_order_items_removed', array( self::class, 'removed' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( self::class, 'changed' ), 20, 1 );
		add_action( 'woocommerce_refund_deleted', array( self::class, 'refund_deleted' ), 20, 2 );
	}

	/**
	 * The order screen is about to save the order's items: remember what its lines need now.
	 *
	 * @param int|mixed $order_id Order id.
	 */
	public static function before_save( $order_id ): void {
		$order = self::order( $order_id );
		if ( null !== $order && OrderDates::is_booked( $order ) ) {
			self::$before[ (int) $order->get_id() ] = OrderDemand::of( $order );
		}
	}

	/**
	 * The order screen saved the order's items: resize when its made-to-order quantities changed.
	 *
	 * @param int|mixed $order_id Order id.
	 */
	public static function saved( $order_id ): void {
		$order = self::order( $order_id );
		if ( null === $order ) {
			return;
		}
		$before = self::$before[ (int) $order->get_id() ] ?? null;
		unset( self::$before[ (int) $order->get_id() ] );
		if ( null !== $before && $before->equals( OrderDemand::of( $order ) ) ) {
			return;
		}
		Module::dates()->resize( $order );
	}

	/**
	 * Products were added to an order on the order screen.
	 *
	 * @param mixed          $added_items Added items.
	 * @param WC_Order|mixed $order       Order.
	 */
	public static function added( $added_items, $order = null ): void {
		unset( $added_items );
		self::changed( $order instanceof WC_Order ? $order->get_id() : 0 );
	}

	/**
	 * A line was removed from an order on the order screen.
	 *
	 * @param mixed          $item_id       Item id.
	 * @param mixed          $item          Item.
	 * @param mixed          $changed_stock Stock changes.
	 * @param WC_Order|mixed $order         Order.
	 */
	public static function removed( $item_id, $item = null, $changed_stock = null, $order = null ): void {
		unset( $item_id, $item, $changed_stock );
		self::changed( $order instanceof WC_Order ? $order->get_id() : 0 );
	}

	/**
	 * A refund was deleted: its units count again.
	 *
	 * @param int|mixed $refund_id Refund id.
	 * @param int|mixed $order_id  Order id.
	 */
	public static function refund_deleted( $refund_id, $order_id = 0 ): void {
		unset( $refund_id );
		self::changed( $order_id );
	}

	/**
	 * The order's lines or refunds changed: resize it.
	 *
	 * @param int|mixed $order_id Order id.
	 */
	public static function changed( $order_id ): void {
		$order = self::order( $order_id );
		if ( null !== $order ) {
			Module::dates()->resize( $order );
		}
	}

	/**
	 * The order, read afresh, when it is a shop order.
	 *
	 * @param int|mixed $order_id Order id.
	 */
	private static function order( $order_id ): ?WC_Order {
		$order = is_numeric( $order_id ) && (int) $order_id > 0 ? wc_get_order( (int) $order_id ) : false;
		return $order instanceof WC_Order && 'shop_order' === $order->get_type() ? $order : null;
	}
}
