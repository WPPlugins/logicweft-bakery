<?php
/**
 * The due date on the customer's side of an order.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Extend\Lookup;
use WC_Order;

/**
 * Adds "Pickup date" or "Delivery date" (with the time window) and, once the bakery has started, the bake status
 * to the order's totals, which WooCommerce shows on the order received page, in My Account → View order and in
 * customer and admin emails; and a "Due date" column to My Account → Orders. Reads order meta through WC_Order only.
 */
final class OrderDisplay {

	public const ACCOUNT_COLUMN = 'lwbakery-due-date';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_order_item_totals', array( self::class, 'totals' ), 20, 2 );
		add_filter( 'woocommerce_account_orders_columns', array( self::class, 'account_columns' ) );
		add_action( 'woocommerce_my_account_my_orders_column_' . self::ACCOUNT_COLUMN, array( self::class, 'account_cell' ) );
	}

	/**
	 * Title and value of an order's due date, or null for an order without one.
	 *
	 * @param WC_Order $order Order.
	 * @return array{title: string, value: string, method: string}|null
	 */
	public static function line( WC_Order $order ): ?array {
		$day = Lookup::due_date( $order );
		if ( null === $day ) {
			return null;
		}
		$method = Lookup::method( $order ) ?? Methods::of_order( $order );
		return array(
			'title'  => Labels::due_title( $method ),
			'value'  => Labels::due( $day, Lookup::time_window( $order ) ),
			'method' => $method,
		);
	}

	/**
	 * The bake status to show a customer, or null while there is nothing to say (no status yet, or still `new`).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function status( WC_Order $order ): ?string {
		$status = Lookup::status( $order );
		return null === $status || BakeStatus::NEW === $status ? null : Labels::status( $status );
	}

	/**
	 * Adds the due date, and the bake status once it has moved on, after the shipping line.
	 *
	 * @param array<string, array{label: string, value: string}> $totals Totals rows.
	 * @param WC_Order|mixed                                     $order  Order.
	 * @return array<string, array{label: string, value: string}>
	 */
	public static function totals( $totals, $order ): array {
		$totals = (array) $totals;
		if ( ! $order instanceof WC_Order ) {
			return $totals;
		}
		$line = self::line( $order );
		if ( null === $line ) {
			return $totals;
		}
		$rows   = array(
			'lwbakery_due_date' => array(
				/* translators: %s: "Pickup date" or "Delivery date". */
				'label' => esc_html( sprintf( __( '%s:', 'logicweft-bakery' ), $line['title'] ) ),
				'value' => esc_html( $line['value'] ),
			),
		);
		$status = self::status( $order );
		if ( null !== $status ) {
			$rows['lwbakery_status'] = array(
				'label' => esc_html__( 'Bakery status:', 'logicweft-bakery' ),
				'value' => esc_html( $status ),
			);
		}
		$at = array_search( 'shipping', array_keys( $totals ), true );
		if ( false === $at ) {
			return $rows + $totals;
		}
		return array_slice( $totals, 0, $at + 1, true ) + $rows + array_slice( $totals, $at + 1, null, true );
	}

	/**
	 * Adds the column before the order total.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function account_columns( $columns ): array {
		$columns = (array) $columns;
		$out     = array();
		foreach ( $columns as $key => $label ) {
			if ( 'order-total' === $key ) {
				$out[ self::ACCOUNT_COLUMN ] = __( 'Due date', 'logicweft-bakery' );
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out[ self::ACCOUNT_COLUMN ] ) ) {
			$out[ self::ACCOUNT_COLUMN ] = __( 'Due date', 'logicweft-bakery' );
		}
		return $out;
	}

	/**
	 * Prints the column cell.
	 *
	 * @param WC_Order|mixed $order Order.
	 */
	public static function account_cell( $order ): void {
		$line = $order instanceof WC_Order ? self::line( $order ) : null;
		if ( null === $line ) {
			echo '&ndash;';
			return;
		}
		echo esc_html( $line['value'] );
		$status = self::status( $order );
		if ( null !== $status ) {
			echo '<br />' . esc_html( $status );
		}
	}
}
