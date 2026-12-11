<?php
/**
 * Reads the orders the bakery has to make.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use Automattic\WooCommerce\Utilities\OrderUtil;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\OptionSelection;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Woo\OrderDemand;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

/**
 * Orders with a due date, found only through `wc_get_orders()` meta queries on the OrderMeta keys, so HPOS and the
 * older order storage both work (CLAUDE.md), and their lines as the bake list, the order screen and the print
 * views need them. The checkout writes the due date, method and booking; this class only reads them.
 */
final class Orders {

	/**
	 * Most orders one due date returns: a day of 200 orders comes in one request, with room.
	 */
	public const DAY_LIMIT = 500;

	/**
	 * Orders per page when a range of days is read, and the most pages read.
	 */
	public const RANGE_PAGE  = 500;
	public const RANGE_PAGES = 20;

	/**
	 * The query var that carries the meta query to the older order storage.
	 */
	public const QUERY_VAR = 'lwbakery_bakelist_meta';

	/**
	 * Hooks the older storage's query: its data store reports `meta_query` in wc_get_orders() arguments as
	 * unsupported, so the same clauses travel in QUERY_VAR and are added back here. HPOS reads `meta_query` itself.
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
		$wp_query_args['meta_query'] = array_merge( array( 'relation' => 'AND' ), array_filter( $existing, 'is_array' ), array( $query_vars[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders are found by their due date meta (docs/spec.md "Rules").
		return $wp_query_args;
	}

	/**
	 * One order, read afresh, or null when it is not an order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function get( int $order_id ): ?WC_Order {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		return $order instanceof WC_Order && 'shop_order' === $order->get_type() ? $order : null;
	}

	/**
	 * Whether the order is one the bakery makes for a date: it has a due date and a method.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function dated( WC_Order $order ): bool {
		return null !== Lookup::due_date( $order ) && null !== Lookup::method( $order );
	}

	/**
	 * The order's bake status ("new" until the first change).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function status( WC_Order $order ): string {
		return Lookup::status( $order ) ?? BakeStatus::NEW;
	}

	/**
	 * The order's version (0 before the first change).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function version( WC_Order $order ): int {
		return max( 0, (int) $order->get_meta( OrderMeta::VERSION, true ) );
	}

	/**
	 * Whether the order was paid after its hold ran out and found its date full.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function conflict( WC_Order $order ): bool {
		return ! in_array( (string) $order->get_meta( OrderMeta::DATE_CONFLICT, true ), array( '', '0', 'no' ), true );
	}

	/**
	 * Whether the order waits for staff: it was paid after its hold ran out, its date was full, and it holds no
	 * units there. It shows on the bake list with an alert, but nothing of it is baked or counted until a manager
	 * moves it to another date or adds it to the day anyway.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function waiting( WC_Order $order ): bool {
		return self::conflict( $order ) && Lookup::demand( $order )->is_empty();
	}

	/**
	 * Whether the order belongs on its date's bake list: it holds a booking there, has a bake status or waits for
	 * staff because its date was full, and it is not cancelled. An order still waiting for payment has none of them.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function listed( WC_Order $order ): bool {
		if ( ! self::dated( $order ) || BakeStatus::CANCELLED === Lookup::status( $order ) ) {
			return false;
		}
		return null !== Lookup::status( $order ) || ! Lookup::demand( $order )->is_empty() || self::conflict( $order );
	}

	/**
	 * Every order due on a store-local date, in one query.
	 *
	 * @param string $day_local `Y-m-d`.
	 * @return WC_Order[]
	 */
	public static function for_date( string $day_local ): array {
		return self::query(
			array(
				'key'   => OrderMeta::DUE_DATE,
				'value' => $day_local,
			),
			self::DAY_LIMIT,
			1
		);
	}

	/**
	 * Every order due from one store-local date to another, both included, read a page at a time.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 * @return WC_Order[]
	 */
	public static function between( string $from, string $to ): array {
		$orders = array();
		for ( $page = 1; $page <= self::RANGE_PAGES; $page++ ) {
			$found  = self::query(
				array(
					'key'     => OrderMeta::DUE_DATE,
					'value'   => array( $from, $to ),
					'compare' => 'BETWEEN',
				),
				self::RANGE_PAGE,
				$page
			);
			$orders = array_merge( $orders, $found );
			if ( count( $found ) < self::RANGE_PAGE ) {
				break;
			}
		}
		return $orders;
	}

	/**
	 * The customer's note as plain text. WooCommerce stores it filtered for display as HTML (an ampersand comes
	 * back as an entity), so it is brought back to the text the customer typed; whoever prints it escapes it.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function customer_note( WC_Order $order ): string {
		return self::plain( (string) $order->get_customer_note() );
	}

	/**
	 * The product lines of an order, for the bake list totals, the order screen and the order sheets.
	 *
	 * A line is made to order when the order holds units of its product, when its product is marked made to order,
	 * or when the setting `all_made_to_order` is on. `product_id` is the parent's id for a variation.
	 *
	 * @param WC_Order $order     Order.
	 * @param bool     $with_meta Also read each line's visible meta (variation attributes and the like).
	 * @return array<int, array{id: int, order_id: int, status: string, product_id: int, variation_id: int, name: string, product_name: string, variation_name: string, sku: string, qty: int, made_to_order: bool, options: array<int, array{group_id: int, label: string, kind: string, values: string[], option_ids: int[], price: string}>, meta: array<int, array{key: string, value: string}>}>
	 */
	public static function lines( WC_Order $order, bool $with_meta = false ): array {
		$all    = (bool) Settings::get( Settings::ALL_MADE_TO_ORDER );
		$demand = Lookup::demand( $order );
		$status = self::status( $order );
		$lines  = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product      = $item->get_product();
			$product      = $product instanceof WC_Product ? $product : null;
			$product_id   = (int) $item->get_product_id();
			$variation_id = (int) $item->get_variation_id();
			$options      = OptionSelection::from_item( $item );
			$made         = $all || ( $product_id > 0 && $demand->quantity( $product_id ) > 0 ) || ( null !== $product && ProductRule::of( $product )->made_to_order );
			$lines[]      = array(
				'id'             => (int) $item->get_id(),
				'order_id'       => (int) $order->get_id(),
				'status'         => $status,
				'product_id'     => $product_id,
				'variation_id'   => $variation_id,
				'name'           => self::decoded( (string) $item->get_name() ),
				'product_name'   => self::product_name( $item, $product ),
				'variation_name' => $variation_id > 0 ? self::variation_name( $item, $product ) : '',
				'sku'            => null === $product ? '' : (string) $product->get_sku(),
				'qty'            => OrderDemand::quantity( $order, $item ), // Without refunded units, as the capacity guard counts them.
				'made_to_order'  => $made,
				'options'        => $options->rows(),
				'meta'           => $with_meta ? self::visible_meta( $item, $options ) : array(),
			);
		}
		return $lines;
	}

	/**
	 * The made-to-order units in a set of lines.
	 *
	 * @param array<int, array<string, mixed>> $lines Lines from lines().
	 */
	public static function units( array $lines ): int {
		$units = 0;
		foreach ( $lines as $line ) {
			$units += true === ( $line['made_to_order'] ?? false ) ? (int) ( $line['qty'] ?? 0 ) : 0;
		}
		return $units;
	}

	/**
	 * The name the bake list totals a line under: the parent product's name for a variation.
	 *
	 * @param WC_Order_Item_Product $item    Order line.
	 * @param WC_Product|null       $product Its product, when it still exists.
	 */
	private static function product_name( WC_Order_Item_Product $item, ?WC_Product $product ): string {
		$name = null === $product ? '' : ( $product->is_type( 'variation' ) ? (string) $product->get_title() : (string) $product->get_name() );
		return self::decoded( '' === $name ? (string) $item->get_name() : $name );
	}

	/**
	 * What tells a variation from its siblings ("8 inch"), or the line's name when the variation is gone.
	 *
	 * @param WC_Order_Item_Product $item    Order line.
	 * @param WC_Product|null       $product Its variation, when it still exists.
	 */
	private static function variation_name( WC_Order_Item_Product $item, ?WC_Product $product ): string {
		$name = $product instanceof \WC_Product_Variation ? self::plain( (string) wc_get_formatted_variation( $product, true, false, false ) ) : '';
		return '' === $name ? self::decoded( (string) $item->get_name() ) : $name;
	}

	/**
	 * A stored name as plain text: WordPress may store "&" in a title as an entity.
	 *
	 * @param string $name Name.
	 */
	private static function decoded( string $name ): string {
		return html_entity_decode( $name, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * A line's visible meta as plain text (variation attributes and what other plugins add), without the rows the
	 * options wrote: one visible row per answered group, whose key and value are a pair of
	 * OptionSelection::display_rows(). Those are already in `options`, so the message on a cake shows once.
	 *
	 * @param WC_Order_Item_Product $item    Order line.
	 * @param OptionSelection       $options Its options.
	 * @return array<int, array{key: string, value: string}>
	 */
	private static function visible_meta( WC_Order_Item_Product $item, OptionSelection $options ): array {
		$rows = array();
		foreach ( $options->display_rows() as $row ) {
			// WooCommerce URL-decodes a row's key and value before it formats them; compare like with like.
			$rows[] = array( rawurldecode( $row[0] ), rawurldecode( $row[1] ) );
		}
		$meta = array();
		foreach ( $item->get_all_formatted_meta_data() as $entry ) {
			if ( in_array( array( (string) $entry->key, is_scalar( $entry->value ) ? (string) $entry->value : '' ), $rows, true ) ) {
				continue;
			}
			$meta[] = array(
				'key'   => self::plain( (string) $entry->display_key ),
				'value' => self::plain( (string) $entry->display_value ),
			);
		}
		return $meta;
	}

	/**
	 * Text WooCommerce prepared for display, as plain text: no tags, no entities.
	 *
	 * @param string $html Display text.
	 */
	private static function plain( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Runs an order query for one meta clause.
	 *
	 * @param array<string, mixed> $clause Meta query clause.
	 * @param int                  $limit  Orders per page.
	 * @param int                  $page   Page, from 1.
	 * @return WC_Order[]
	 */
	private static function query( array $clause, int $limit, int $page ): array {
		$found = wc_get_orders(
			array(
				'type'    => 'shop_order',
				'limit'   => $limit,
				'paged'   => $page,
				'orderby' => 'ID',
				'order'   => 'ASC',
			) + self::meta_args( array( $clause ) )
		);
		return array_values( array_filter( is_array( $found ) ? $found : array(), static fn( $o ): bool => $o instanceof WC_Order ) );
	}

	/**
	 * Arguments for wc_get_orders() with meta clauses, on either order storage: HPOS reads `meta_query`; the older
	 * storage reports it as unsupported, so there the clauses travel only in QUERY_VAR and legacy_query() adds them
	 * back. register() must have run.
	 *
	 * @param array<int|string, mixed> $clauses Meta query clauses.
	 * @return array<string, mixed>
	 */
	public static function meta_args( array $clauses ): array {
		$args = array( self::QUERY_VAR => $clauses );
		if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$args['meta_query'] = $clauses; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders are found by their due date meta (docs/spec.md "Rules"), through wc_get_orders() so HPOS works.
		}
		return $args;
	}
}
