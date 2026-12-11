<?php
/**
 * Orders as the Operator App shows them.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator;

use LogicWeft\Bakery\Bakelist\Audit;
use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Bakelist\Orders;
use LogicWeft\Bakery\Bakelist\Services;
use LogicWeft\Bakery\Bakelist\Transitions;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Install\Roles;
use WC_Order;
use LogicWeft\Bakery\Vendor\WcOpsCore\Money\Money;

/**
 * The `OrderCard`, `OrderDetail`, `Window` and `LineOption` shapes of docs/rest.md. Built only from `WC_Order`
 * getters, the OrderMeta keys and the order lines' option snapshots. Customer phone, email and address go only to
 * staff routes (capability checked). Everything a customer typed is plain text; the app prints it as text.
 */
final class OrderCards {

	/**
	 * WooCommerce's capability to edit orders in wp-admin; shop managers and the bakery's owner and manager hold it.
	 */
	public const CAP_EDIT_ORDERS = 'edit_shop_orders';

	/**
	 * A time window as a `Window`, or null for none.
	 *
	 * @param string $window Stored window, or "".
	 * @return array{value: string, label: string}|null
	 */
	public static function window( string $window ): ?array {
		return '' === $window ? null : array(
			'value' => $window,
			'label' => TimeWindow::label( $window ),
		);
	}

	/**
	 * Money for REST: `{ amount, formatted, currency }` (docs/rest.md conventions).
	 *
	 * @param string      $amount   A WooCommerce amount.
	 * @param string|null $currency Currency; the store's by default.
	 * @return array{amount: string, formatted: string, currency: string}
	 */
	public static function money( string $amount, ?string $currency = null ): array {
		$currency = null === $currency || '' === $currency ? get_woocommerce_currency() : $currency;
		$decimal  = wc_format_decimal( $amount, Money::SCALE );
		$decimal  = Money::of( '' === $decimal ? '0' : $decimal )->to_decimal( wc_get_price_decimals() );
		return array(
			'amount'    => $decimal,
			'formatted' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $decimal, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' ),
			'currency'  => $currency,
		);
	}

	/**
	 * An order as an `OrderCard`.
	 *
	 * @param WC_Order                              $order Order.
	 * @param array<int, array<string, mixed>>|null $lines Its lines from Bakelist\Orders::lines(), when already read.
	 * @return array<string, mixed>
	 */
	public static function card( WC_Order $order, ?array $lines = null ): array {
		$lines ??= Orders::lines( $order );
		$method = Lookup::method( $order ) ?? Method::PICKUP;
		$status = Orders::status( $order );
		$items  = array();
		foreach ( $lines as $line ) {
			$items[] = array(
				'name'          => (string) $line['name'],
				'qty'           => (int) $line['qty'],
				'made_to_order' => (bool) $line['made_to_order'],
			);
		}
		return array(
			'id'         => $order->get_id(),
			'number'     => (string) $order->get_order_number(),
			'status'     => $status,
			'next'       => Orders::waiting( $order ) ? null : BakeStatus::next( $status, $method ),
			'method'     => $method,
			'due_date'   => (string) Lookup::due_date( $order ),
			'window'     => self::window( Lookup::time_window( $order ) ),
			'customer'   => array(
				'name'  => trim( $order->get_formatted_billing_full_name() ),
				'phone' => (string) $order->get_billing_phone(),
			),
			'units'      => Orders::units( $lines ),
			'items'      => $items,
			'total'      => self::money( (string) $order->get_total(), $order->get_currency() ),
			'paid'       => null !== $order->get_date_paid(), // Not is_paid(): a cash-on-delivery order is `processing` before any money changed hands.
			'wc_status'  => $order->get_status(),
			'note'       => '' !== Orders::customer_note( $order ),
			'printed_at' => Dates::moment( (string) $order->get_meta( OrderMeta::PRINTED_AT, true ) ),
			'conflict'   => Orders::conflict( $order ),
			'version'    => Orders::version( $order ),
		);
	}

	/**
	 * The order screen (`OrderDetail`): the card plus lines with their options, the customer's note, email and
	 * address, the statuses this user may set, the move dialog's windows, history and panels.
	 *
	 * @param WC_Order $order Order.
	 * @param string[] $caps  The user's capabilities.
	 * @return array<string, mixed>
	 */
	public static function detail( WC_Order $order, array $caps ): array {
		$lines    = Orders::lines( $order, true );
		$card     = self::card( $order, $lines );
		$currency = $order->get_currency();
		$out      = array();
		foreach ( $lines as $line ) {
			$options = array();
			foreach ( $line['options'] as $row ) {
				$options[] = array(
					'group_id' => $row['group_id'],
					'label'    => $row['label'],
					'kind'     => $row['kind'],
					'values'   => $row['values'],
					'price'    => self::money( $row['price'], $currency ),
				);
			}
			$out[] = array(
				'id'            => $line['id'],
				'product_id'    => $line['product_id'],
				'variation_id'  => $line['variation_id'],
				'name'          => $line['name'],
				'sku'           => $line['sku'],
				'qty'           => $line['qty'],
				'made_to_order' => $line['made_to_order'],
				'options'       => $options,
				'meta'          => $line['meta'],
			);
		}

		/**
		 * Extra panels on the Operator App's order screen: each `{ id, title, data }`; a JavaScript component
		 * registered with `LwbakeryOps.registerOrderPanel()` under the same id renders it.
		 *
		 * @since 0.1.0
		 * @param array<int, mixed> $panels Panels, each { id, title, data }.
		 * @param WC_Order          $order  Order.
		 */
		$panels = (array) apply_filters( 'lwbakery_order_panels', array(), $order ); // Hooks::ORDER_PANELS.
		$valid  = array();
		foreach ( $panels as $panel ) {
			if ( is_array( $panel ) && isset( $panel['id'], $panel['title'] ) && is_string( $panel['id'] ) && is_string( $panel['title'] ) ) {
				$valid[] = array(
					'id'    => $panel['id'],
					'title' => $panel['title'],
					'data'  => $panel['data'] ?? array(),
				);
			}
		}

		return $card + array(
			'lines'         => $out,
			'customer_note' => Orders::customer_note( $order ),
			'email'         => (string) $order->get_billing_email(),
			'address'       => Method::DELIVERY === $card['method'] ? array( 'lines' => self::address( $order ) ) : null,
			'allowed'       => Orders::waiting( $order ) ? array() : Transitions::for_user( $card['status'], $card['method'], $caps ),
			'can_move'      => in_array( Roles::CAP_MOVE_ORDERS, $caps, true ) && ! BakeStatus::is_final( $card['status'] ),
			'windows'       => array_values( array_filter( array_map( array( self::class, 'window' ), Services::windows( $card['method'] ) ) ) ),
			'history'       => Audit::history( $order->get_id() ),
			'panels'        => $valid,
			'edit_url'      => current_user_can( self::CAP_EDIT_ORDERS ) ? $order->get_edit_order_url() : null,
		);
	}

	/**
	 * Delivery address lines: the shipping address, or the billing address when the order has none.
	 *
	 * @param WC_Order $order Order.
	 * @return string[]
	 */
	public static function address( WC_Order $order ): array {
		$has   = '' !== (string) $order->get_shipping_address_1();
		$parts = array_filter(
			array(
				$has ? $order->get_shipping_address_1() : $order->get_billing_address_1(),
				$has ? $order->get_shipping_address_2() : $order->get_billing_address_2(),
				trim( ( $has ? $order->get_shipping_city() : $order->get_billing_city() ) . ' ' . ( $has ? $order->get_shipping_postcode() : $order->get_billing_postcode() ) ),
			),
			static fn( $part ): bool => '' !== trim( (string) $part )
		);
		return array_values( array_map( 'strval', $parts ) );
	}
}
