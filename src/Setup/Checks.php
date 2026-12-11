<?php
/**
 * The bakery's own readiness checks.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup;

use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\ProductMeta;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Woo\Methods;
use WC_Shipping_Zone;
use WC_Shipping_Zones;

/**
 * After the shared library's site checks (versions, order storage, checkout type, permalinks): whether customers
 * can order for a date yet. A published checkout page and at least one made-to-order product are needed; the
 * shipping methods are information only, because a shop without any needs no shipping and every order there is a
 * pickup (D-211). The Operator App's address needs pretty permalinks, which the shared library's check covers.
 */
final class Checks {

	/**
	 * The checks, in the shared library's Readiness shape.
	 *
	 * @return array<int, array{id: string, ok: bool|null, data: array<string, mixed>}>
	 */
	public static function bakery(): array {
		$products = self::made_to_order_count();
		$all      = (bool) Settings::get( Settings::ALL_MADE_TO_ORDER );
		$shipping = self::shipping();
		return array(
			array(
				'id'   => 'checkout_page',
				'ok'   => self::has_checkout_page(),
				'data' => array(),
			),
			array(
				'id'   => 'products',
				'ok'   => $all || $products > 0,
				'data' => array(
					'count' => $products,
					'all'   => $all,
				),
			),
			array(
				'id'   => 'shipping',
				'ok'   => null,
				'data' => array( 'state' => self::shipping_state( $shipping ) ),
			),
		);
	}

	/**
	 * Whether WooCommerce's checkout page exists and is published.
	 */
	public static function has_checkout_page(): bool {
		$page = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;
		return $page > 0 && 'publish' === get_post_status( $page );
	}

	/**
	 * How many published products are marked made to order (counted up to 100).
	 */
	public static function made_to_order_count(): int {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}
		$ids = wc_get_products(
			array(
				'status'     => 'publish',
				'limit'      => 100,
				'return'     => 'ids',
				'meta_key'   => ProductMeta::MADE_TO_ORDER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin screens only; the flag is product meta (D-007).
				'meta_value' => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	/**
	 * The enabled shipping methods of every WooCommerce shipping zone, by what the bakery calls them: names of the
	 * pickup methods and of the delivery methods, each with its zone.
	 *
	 * @return array{pickup: string[], delivery: string[]}
	 */
	public static function shipping(): array {
		$out = array(
			Method::PICKUP   => array(),
			Method::DELIVERY => array(),
		);
		if ( ! class_exists( WC_Shipping_Zones::class ) || ! class_exists( WC_Shipping_Zone::class ) ) {
			return $out;
		}
		$zones = array();
		foreach ( WC_Shipping_Zones::get_zones( 'admin' ) as $zone ) {
			$zones[ (int) $zone['id'] ] = (string) $zone['zone_name'];
		}
		$zones[0] = __( 'Locations not covered by your other zones', 'logicweft-bakery' );
		foreach ( $zones as $id => $name ) {
			foreach ( ( new WC_Shipping_Zone( $id ) )->get_shipping_methods( true ) as $instance ) {
				/* translators: 1: shipping method name, 2: shipping zone name. */
				$out[ Methods::of_rate( (string) $instance->id ) ][] = sprintf( __( '%1$s (%2$s)', 'logicweft-bakery' ), wp_strip_all_tags( (string) $instance->get_title() ), $name );
			}
		}
		if ( self::block_pickup_on() ) {
			$out[ Method::PICKUP ][] = __( 'Local pickup (WooCommerce checkout block)', 'logicweft-bakery' );
		}
		return $out;
	}

	/**
	 * Whether the Checkout block's own Local Pickup is on with at least one place enabled (read from WooCommerce
	 * 11.3's Blocks\Shipping\ShippingController: options `woocommerce_pickup_location_settings` and
	 * `pickup_location_pickup_locations`).
	 */
	public static function block_pickup_on(): bool {
		$settings = get_option( 'woocommerce_pickup_location_settings', array() );
		if ( ! is_array( $settings ) || 'yes' !== ( $settings['enabled'] ?? 'no' ) ) {
			return false;
		}
		foreach ( (array) get_option( 'pickup_location_pickup_locations', array() ) as $location ) {
			if ( is_array( $location ) && function_exists( 'wc_string_to_bool' ) && wc_string_to_bool( $location['enabled'] ?? false ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The shipping methods in one word: `both`, `pickup`, `delivery` or `none`.
	 *
	 * @param array{pickup: string[], delivery: string[]} $shipping Methods from shipping().
	 */
	public static function shipping_state( array $shipping ): string {
		$pickup   = array() !== $shipping[ Method::PICKUP ];
		$delivery = array() !== $shipping[ Method::DELIVERY ];
		if ( $pickup && $delivery ) {
			return 'both';
		}
		return $pickup ? 'pickup' : ( $delivery ? 'delivery' : 'none' );
	}
}
