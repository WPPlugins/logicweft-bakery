<?php
/**
 * Cart changes → the cart's hold.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

/**
 * Re-takes the cart's hold when the cart changes (docs/spec.md "Holds during checkout", step 2): a product added,
 * removed or restored, a quantity changed, the cart emptied, another shipping method chosen (its time windows may
 * differ). Selection::refresh() does nothing, and runs no query, for a cart that has chosen no date.
 */
final class CartHooks {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		foreach ( array( 'woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_cart_item_restored', 'woocommerce_after_cart_item_quantity_update', 'woocommerce_cart_emptied', 'woocommerce_shipping_method_chosen', 'woocommerce_store_api_cart_select_shipping_rate' ) as $hook ) {
			add_action( $hook, array( self::class, 'changed' ), 20, 0 );
		}
	}

	/**
	 * The cart changed.
	 */
	public static function changed(): void {
		if ( ! function_exists( 'WC' ) || null === WC()->cart || null === CartSession::choice() ) {
			return;
		}
		( new Selection() )->refresh( WC()->cart );
	}
}
