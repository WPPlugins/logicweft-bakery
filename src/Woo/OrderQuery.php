<?php
/**
 * Finding orders by their due date.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use Automattic\WooCommerce\Utilities\OrderUtil;
use LogicWeft\Bakery\Domain\OrderMeta;
use WC_Order;

/**
 * Orders are found only through `wc_get_orders()` meta queries on the OrderMeta keys, so HPOS and the older order
 * storage both work. HPOS reads `meta_query` itself. The older storage reports `meta_query` as unsupported
 * (WooCommerce 9.2+), so there the same clauses travel in QUERY_VAR and legacy_query() adds them to the WP_Query.
 */
final class OrderQuery {

	/**
	 * The query var that carries the meta clauses to the older order storage.
	 */
	public const QUERY_VAR = 'lwbakery_due_date_query';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( self::class, 'legacy_query' ), 10, 2 );
	}

	/**
	 * Adds QUERY_VAR's clauses to a WP_Query for orders stored as posts.
	 *
	 * @param mixed $wp_query_args WP_Query arguments.
	 * @param mixed $query_vars    wc_get_orders() arguments.
	 * @return mixed
	 */
	public static function legacy_query( $wp_query_args, $query_vars ) {
		if ( ! is_array( $wp_query_args ) || ! is_array( $query_vars ) || ! is_array( $query_vars[ self::QUERY_VAR ] ?? null ) ) {
			return $wp_query_args;
		}
		$existing                    = is_array( $wp_query_args['meta_query'] ?? null ) ? $wp_query_args['meta_query'] : array();
		$wp_query_args['meta_query'] = array_merge( array( 'relation' => 'AND' ), array_filter( $existing, 'is_array' ), array( $query_vars[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders are found by their due date (docs/spec.md "Rules").
		return $wp_query_args;
	}

	/**
	 * Arguments for wc_get_orders() with meta clauses, on either order storage. register() must have run.
	 *
	 * @param array<int|string, mixed> $clauses Meta query clauses.
	 * @return array<string, mixed>
	 */
	public static function meta_args( array $clauses ): array {
		$args = array( self::QUERY_VAR => $clauses );
		if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$args['meta_query'] = $clauses; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders are found by their due date (docs/spec.md "Rules"), through wc_get_orders() so HPOS works.
		}
		return $args;
	}

	/**
	 * The orders that hold units (OrderMeta::DEMAND is set) on the dates from $from to $to, page by page.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 * @return WC_Order[]
	 */
	public static function holding( string $from, string $to ): array {
		$out  = array();
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'type'   => 'shop_order',
					'status' => 'any',
					'limit'  => 200,
					'paged'  => $page,
					'return' => 'objects',
				) + self::meta_args(
					array(
						'relation' => 'AND',
						array(
							'key'     => OrderMeta::DUE_DATE,
							'value'   => array( $from, $to ),
							'compare' => 'BETWEEN',
							'type'    => 'DATE',
						),
						array(
							'key'     => OrderMeta::DEMAND,
							'compare' => 'EXISTS',
						),
					)
				)
			);
			$orders = is_array( $orders ) ? $orders : array();
			$found  = count( $orders );
			foreach ( $orders as $order ) {
				if ( $order instanceof WC_Order ) {
					$out[] = $order;
				}
			}
			++$page;
		} while ( 200 === $found );
		return $out;
	}
}
