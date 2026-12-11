<?php
/**
 * The due date in the admin orders list.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Extend\Lookup;
use WC_Order;
use WP_Query;

/**
 * A "Due date" column and a "Due date" filter on WooCommerce → Orders, for HPOS and the posts storage. The filter
 * is a meta query on `_lwbakery_due_date` given to the list's own query, never a direct postmeta query.
 */
final class OrdersList {

	public const COLUMN = 'lwbakery_due_date';
	public const FILTER = 'lwbakery_due_date';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		// HPOS.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'cell' ), 10, 2 );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( self::class, 'filter' ) );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( self::class, 'query_args' ) );
		// Posts storage.
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'cell' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'posts_filter' ) );
		add_action( 'pre_get_posts', array( self::class, 'posts_query' ) );
	}

	/**
	 * Adds the column after the status.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( $columns ): array {
		$out = array();
		foreach ( (array) $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out[ self::COLUMN ] = __( 'Due date', 'logicweft-bakery' );
			}
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Due date', 'logicweft-bakery' );
		}
		return $out;
	}

	/**
	 * Prints a cell.
	 *
	 * @param string             $column Column.
	 * @param WC_Order|int|mixed $order  Order (HPOS) or post id.
	 */
	public static function cell( $column, $order ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order );
		$line  = $order instanceof WC_Order ? OrderDisplay::line( $order ) : null;
		if ( null === $line || ! $order instanceof WC_Order ) {
			echo '&ndash;';
			return;
		}
		echo esc_html( $line['value'] ) . '<br />' . esc_html( Labels::method( $line['method'] ) );
		$status = Lookup::status( $order );
		if ( null !== $status ) {
			echo ' · ' . esc_html( Labels::status( $status ) );
		}
		if ( OrderDates::has_conflict( $order ) ) {
			echo '<br /><strong>' . esc_html__( 'Date conflict', 'logicweft-bakery' ) . '</strong>';
		}
	}

	/**
	 * Prints the date filter (HPOS).
	 *
	 * @param string $type Order type.
	 */
	public static function filter( $type = 'shop_order' ): void {
		if ( 'shop_order' === $type ) {
			self::date_input();
		}
	}

	/**
	 * Prints the date filter (posts storage).
	 *
	 * @param string $post_type Post type.
	 */
	public static function posts_filter( $post_type ): void {
		if ( 'shop_order' === $post_type ) {
			self::date_input();
		}
	}

	/**
	 * Adds the meta query (HPOS).
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return array<string, mixed>
	 */
	public static function query_args( $args ): array {
		$args = (array) $args;
		$date = self::requested_date();
		if ( null !== $date ) {
			$args['meta_query']   = (array) ( $args['meta_query'] ?? array() ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders by due date.
			$args['meta_query'][] = array(
				'key'   => OrderMeta::DUE_DATE,
				'value' => $date,
			);
		}
		return $args;
	}

	/**
	 * Adds the meta query (posts storage).
	 *
	 * @param WP_Query $query Query.
	 */
	public static function posts_query( $query ): void {
		if ( ! $query instanceof WP_Query || ! is_admin() || ! $query->is_main_query() || 'shop_order' !== $query->get( 'post_type' ) ) {
			return;
		}
		$date = self::requested_date();
		if ( null === $date ) {
			return;
		}
		$meta   = (array) $query->get( 'meta_query' );
		$meta[] = array(
			'key'   => OrderMeta::DUE_DATE,
			'value' => $date,
		);
		$query->set( 'meta_query', $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders by due date.
	}

	/**
	 * The date input.
	 */
	private static function date_input(): void {
		$date = self::requested_date();
		echo '<label class="screen-reader-text" for="lwbakery-due-date-filter">' . esc_html__( 'Due date', 'logicweft-bakery' ) . '</label>';
		echo '<input type="date" id="lwbakery-due-date-filter" name="' . esc_attr( self::FILTER ) . '" value="' . esc_attr( (string) $date ) . '" title="' . esc_attr__( 'Due date', 'logicweft-bakery' ) . '" />';
		wp_nonce_field( self::FILTER, self::FILTER . '_nonce', false );
	}

	/**
	 * The requested due date (a list filter in the URL, read only), or null.
	 */
	private static function requested_date(): ?string {
		$nonce = isset( $_GET[ self::FILTER . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::FILTER . '_nonce' ] ) ) : '';
		if ( '' === $nonce || false === wp_verify_nonce( $nonce, self::FILTER ) ) {
			return null;
		}
		$date = isset( $_GET[ self::FILTER ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		return Day::valid( $date ) ? $date : null;
	}
}
