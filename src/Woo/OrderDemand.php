<?php
/**
 * The units an order's lines need.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Settings\Settings;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

/**
 * The demand of an order worked out from its lines: for each made-to-order product, the sum of its lines'
 * quantities without refunded units (a variation counts toward its parent). Used when an order has to take its
 * units without a hold: a payment that arrives after the hold ran out, staff putting an order on a date, or an
 * order whose lines were changed or partly refunded after it was booked (D-409). An order that holds its units
 * carries them in OrderMeta::DEMAND, and that stored demand is what a release or a move gives back.
 */
final class OrderDemand {

	/**
	 * The demand of an order's made-to-order lines.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function of( WC_Order $order ): Demand {
		$all   = (bool) Settings::get( Settings::ALL_MADE_TO_ORDER );
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$rule = ProductRule::of( $product );
			if ( $rule->needs_date( $all ) ) {
				$lines[] = array(
					'product_id' => $rule->product_id,
					'quantity'   => self::quantity( $order, $item ),
				);
			}
		}
		return Demand::from_lines( $lines );
	}

	/**
	 * A line's quantity without the units refunded from it (WooCommerce keeps the line as ordered and records a
	 * refund's quantities on the refund).
	 *
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  One of its lines.
	 */
	public static function quantity( WC_Order $order, WC_Order_Item_Product $item ): int {
		$refunded = $item->get_id() > 0 ? abs( (int) $order->get_qty_refunded_for_item( $item->get_id() ) ) : 0;
		return max( 0, (int) $item->get_quantity() - $refunded );
	}
}
