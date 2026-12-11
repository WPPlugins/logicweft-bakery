<?php
/**
 * What a cart asks of the bakery.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

use LogicWeft\Bakery\Domain\CartNotice;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Settings\Settings;
use WC_Cart;
use WC_Product;

/**
 * Worked out from the WooCommerce cart:
 *
 * - whether it needs a due date: it holds at least one made-to-order product (`_lwbakery_made_to_order`, or every
 *   product when the `all_made_to_order` setting is on; D-008). A cart that needs none gets no picker, no hold
 *   and no Bakery data on its order;
 * - its demand: for each made-to-order parent product the sum of its lines' quantities, a variation counting
 *   toward its parent (D-009), after `lwbakery_cart_demand`;
 * - its notice: the longest notice of its made-to-order products (D-010), each after `lwbakery_notice_minutes`,
 *   and the product that sets it.
 *
 * Immutable; build it with of() whenever the cart may have changed.
 */
final class CartDemand {

	/**
	 * Creates the result; use of().
	 *
	 * @param bool       $needs_date Whether the cart needs a due date.
	 * @param Demand     $demand     The units it needs on that date.
	 * @param CartNotice $notice     Its notice and the product that sets it.
	 */
	private function __construct(
		public readonly bool $needs_date,
		public readonly Demand $demand,
		public readonly CartNotice $notice,
	) {
	}

	/**
	 * What a cart asks for.
	 *
	 * @param WC_Cart|null $cart Cart.
	 */
	public static function of( ?WC_Cart $cart ): self {
		if ( null === $cart ) {
			return new self( false, Demand::none(), new CartNotice( 0, 0 ) );
		}
		$all     = (bool) Settings::get( Settings::ALL_MADE_TO_ORDER );
		$default = (int) Settings::get( Settings::DEFAULT_NOTICE_MINUTES );
		$lines   = array();
		$minutes = array();
		foreach ( $cart->get_cart() as $item ) {
			$product  = is_array( $item ) ? ( $item['data'] ?? null ) : null;
			$quantity = is_array( $item ) ? (int) ( $item['quantity'] ?? 0 ) : 0;
			if ( ! $product instanceof WC_Product || $quantity <= 0 ) {
				continue;
			}
			$rule = ProductRule::of( $product );
			if ( ! $rule->needs_date( $all ) ) {
				continue;
			}
			$lines[] = array(
				'product_id' => $rule->product_id,
				'quantity'   => $quantity,
			);
			if ( ! isset( $minutes[ $rule->product_id ] ) ) {
				$minutes[ $rule->product_id ] = self::notice( $rule, $default, $product, $cart );
			}
		}
		if ( array() === $lines ) {
			return new self( false, Demand::none(), new CartNotice( 0, 0 ) );
		}
		$demand = Demand::from_lines( $lines );
		/**
		 * What the cart needs on its due date: units per made-to-order parent product. Return a Demand, for example
		 * `Demand::from_array()` of other numbers, to count a gift box as the six cupcakes inside it.
		 *
		 * @since 0.1.0
		 * @param Demand  $demand Units per parent product, from the cart's made-to-order lines.
		 * @param WC_Cart $cart   Cart.
		 */
		$filtered = apply_filters( 'lwbakery_cart_demand', $demand, $cart ); // Hooks::CART_DEMAND.
		/**
		 * Whatever a listener returned.
		 *
		 * @var mixed $filtered
		 */
		return new self( true, $filtered instanceof Demand ? $filtered : $demand, CartNotice::of( $minutes ) );
	}

	/**
	 * The name of the product that sets the notice, or "" when there is none.
	 */
	public function notice_product_name(): string {
		$product = $this->notice->product_id > 0 ? wc_get_product( $this->notice->product_id ) : null;
		return $product instanceof WC_Product ? $product->get_name() : '';
	}

	/**
	 * The notice one product needs: its own or the store default, then `lwbakery_notice_minutes`.
	 *
	 * @param ProductRule $rule    The product's rule (its parent's for a variation).
	 * @param int         $fallback The setting `default_notice_minutes`.
	 * @param WC_Product  $product The product or variation in the cart.
	 * @param WC_Cart     $cart    Cart.
	 */
	private static function notice( ProductRule $rule, int $fallback, WC_Product $product, WC_Cart $cart ): int {
		$parent = $product;
		if ( $product->is_type( 'variation' ) ) {
			$found  = wc_get_product( $rule->product_id );
			$parent = $found instanceof WC_Product ? $found : $product;
		}
		/**
		 * The notice one product needs, in minutes, after its own value and the store default.
		 *
		 * @since 0.1.0
		 * @param int          $minutes Minutes of notice, 0 to 86400.
		 * @param WC_Product   $product The product (the parent for a variation).
		 * @param WC_Cart|null $cart    The cart it is in.
		 */
		$minutes = apply_filters( 'lwbakery_notice_minutes', $rule->notice( $fallback ), $parent, $cart ); // Hooks::NOTICE_MINUTES.
		/**
		 * Whatever a listener returned.
		 *
		 * @var mixed $minutes
		 */
		return is_numeric( $minutes ) ? max( 0, min( ProductRule::MAX_NOTICE_MINUTES, (int) $minutes ) ) : $rule->notice( $fallback );
	}
}
