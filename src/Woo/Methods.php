<?php
/**
 * Pickup or delivery.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Settings\Settings;
use WC_Cart;
use WC_Order;

/**
 * The plugin registers no shipping methods (D-005): the method of a cart or an order is read from the WooCommerce
 * shipping rate the customer chose. A local pickup rate is `pickup`: WooCommerce's own `local_pickup`
 * (WC_Shipping_Local_Pickup), the block checkout's `pickup_location` (Blocks\Shipping\PickupLocation), or any
 * method id `lwbakery_pickup_method_ids` adds. Every other rate is `delivery`. A cart or an order that needs no
 * shipping is `pickup`.
 */
final class Methods {

	/**
	 * WooCommerce's own pickup method ids.
	 */
	public const PICKUP_IDS = array( 'local_pickup', 'pickup_location' );

	/**
	 * Shipping method ids that count as pickup.
	 *
	 * @return string[]
	 */
	public static function pickup_ids(): array {
		/**
		 * Shipping method ids that count as pickup; every other rate is delivery.
		 *
		 * @since 0.1.0
		 * @param string[] $method_ids Method ids, without the instance (`local_pickup`, not `local_pickup:3`).
		 */
		$filtered = apply_filters( 'lwbakery_pickup_method_ids', self::PICKUP_IDS ); // Hooks::PICKUP_METHOD_IDS.
		/**
		 * Whatever a listener returned.
		 *
		 * @var mixed $filtered
		 */
		$ids = is_array( $filtered ) ? $filtered : self::PICKUP_IDS;
		return array_values( array_unique( array_filter( array_map( static fn( $id ): string => is_scalar( $id ) ? (string) $id : '', $ids ), static fn( string $id ): bool => '' !== $id ) ) );
	}

	/**
	 * The method of a shipping rate or method id (`local_pickup:3`, `flat_rate`).
	 *
	 * @param string $rate_id Rate id or method id.
	 */
	public static function of_rate( string $rate_id ): string {
		$base = (string) strtok( $rate_id, ':' );
		return in_array( $base, self::pickup_ids(), true ) ? Method::PICKUP : Method::DELIVERY;
	}

	/**
	 * The method of some chosen rates: the first one decides; none is delivery.
	 *
	 * @param array<int|string, mixed> $rate_ids Chosen rate ids, one per package.
	 */
	public static function of_rates( array $rate_ids ): string {
		foreach ( $rate_ids as $rate_id ) {
			if ( is_string( $rate_id ) && '' !== $rate_id ) {
				return self::of_rate( $rate_id );
			}
		}
		return Method::DELIVERY;
	}

	/**
	 * The method of the customer's cart: pickup when it needs no shipping, else the chosen rate's.
	 *
	 * @param WC_Cart|null $cart Cart.
	 */
	public static function of_cart( ?WC_Cart $cart ): string {
		if ( null === $cart || ! $cart->needs_shipping() ) {
			return Method::PICKUP;
		}
		$chosen = function_exists( 'WC' ) && null !== WC()->session ? WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		return self::of_rates( is_array( $chosen ) ? $chosen : array() );
	}

	/**
	 * The method of an order: pickup when it has no shipping line, else its first shipping line's.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function of_order( WC_Order $order ): string {
		foreach ( $order->get_shipping_methods() as $line ) {
			return self::of_rate( (string) $line->get_method_id() );
		}
		return Method::PICKUP;
	}

	/**
	 * The time windows a method offers (settings `pickup_windows` and `delivery_windows`), as `HH:MM-HH:MM`.
	 *
	 * @param string $method `pickup` or `delivery`.
	 * @return string[]
	 */
	public static function windows( string $method ): array {
		$windows = Settings::get( Method::DELIVERY === $method ? Settings::DELIVERY_WINDOWS : Settings::PICKUP_WINDOWS );
		return TimeWindow::from_lines( is_array( $windows ) ? $windows : array() );
	}

	/**
	 * The windows of a method as docs/rest.md `Window` shapes.
	 *
	 * @param string $method `pickup` or `delivery`.
	 * @return array<int, array{value: string, label: string}>
	 */
	public static function window_shapes( string $method ): array {
		return array_map(
			static fn( string $window ): array => array(
				'value' => $window,
				'label' => TimeWindow::label( $window ),
			),
			self::windows( $method )
		);
	}
}
