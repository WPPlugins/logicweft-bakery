<?php
/**
 * Block checkout: Store API extension.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Woo\Methods;
use WC_Order;
use WP_Error;
use WP_REST_Request;

/**
 * The block checkout's date picker talks to WooCommerce's Store API (namespace `lwbakery`, docs/rest.md):
 *
 * - cart data: whether the cart needs a date, its method, the chosen date and its hold, and the method's time
 *   windows;
 * - `POST cart/extensions` with `{ action: select|clear, date?, window? }`: the same Selection service as the
 *   classic checkout and `POST public/hold` (a full date answers 409 `lwbakery_date_full`);
 * - checkout data `{ date, window }` (optional: the cart's hold otherwise) and, on
 *   `woocommerce_store_api_checkout_update_order_from_request`, the shared validation and the hold handed to the
 *   order. A full date stops checkout with "That day has just filled up. Please choose another date."
 */
final class StoreApi {

	public const NAMESPACE = 'lwbakery';

	/**
	 * Hooks, once the Store API has loaded.
	 */
	public static function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_data();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( self::class, 'register_data' ) );
		}
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'order' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'processed' ) );
	}

	/**
	 * Registers the endpoint data and the update callback.
	 */
	public static function register_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( self::class, 'cart_data' ),
				'schema_callback' => array( self::class, 'cart_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CheckoutSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'schema_callback' => array( self::class, 'checkout_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE,
				'callback'  => array( self::class, 'update' ),
			)
		);
	}

	/**
	 * Cart data for the picker. A cart with no made-to-order product costs no query.
	 *
	 * @return array{needs_date: bool, method: string, selected: array{date: string, window: string, expires_at: string}|null, windows: array<int, array{value: string, label: string}>, require_window: bool}
	 */
	public static function cart_data(): array {
		$cart   = WC()->cart;
		$need   = CartDemand::of( $cart );
		$method = Methods::of_cart( $cart );
		if ( ! $need->needs_date ) {
			return array(
				'needs_date'     => false,
				'method'         => $method,
				'selected'       => null,
				'windows'        => array(),
				'require_window' => false,
			);
		}
		$selection = new Selection();
		$selection->refresh( $cart );
		$windows = Methods::window_shapes( $method );
		return array(
			'needs_date'     => true,
			'method'         => $method,
			'selected'       => Selection::selected( $selection->hold() ),
			'windows'        => $windows,
			'require_window' => array() !== $windows,
		);
	}

	/**
	 * Schema of the cart data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function cart_schema(): array {
		$readonly = static fn( array $type ): array => array(
			'type'     => $type,
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		return array(
			'needs_date'     => $readonly( array( 'boolean' ) ),
			'method'         => $readonly( array( 'string' ) ),
			'selected'       => $readonly( array( 'object', 'null' ) ),
			'windows'        => $readonly( array( 'array' ) ) + array( 'items' => array( 'type' => 'object' ) ),
			'require_window' => $readonly( array( 'boolean' ) ),
		);
	}

	/**
	 * Schema of the checkout data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function checkout_schema(): array {
		return array(
			'date'   => array(
				'description' => __( 'Chosen due date in the store\'s time zone, e.g. 2026-12-18.', 'logicweft-bakery' ),
				'type'        => array( 'string', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'pattern'     => '^(\d{4}-\d{2}-\d{2})?$',
			),
			'window' => array(
				'description' => __( 'Chosen time window, e.g. 10:00-12:00, or empty for none.', 'logicweft-bakery' ),
				'type'        => array( 'string', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'pattern'     => '^(\d{2}:\d{2}-\d{2}:\d{2})?$',
			),
		);
	}

	/**
	 * `POST cart/extensions` (namespace lwbakery).
	 *
	 * @param mixed $data `{ action, date?, window? }`.
	 * @throws RouteException When the date is unavailable or full, or a value is invalid.
	 */
	public static function update( $data ): void {
		$data   = is_array( $data ) ? $data : array();
		$action = sanitize_key( is_scalar( $data['action'] ?? null ) ? (string) $data['action'] : '' );
		if ( 'clear' === $action ) {
			( new Selection() )->clear();
			return;
		}
		if ( 'select' !== $action ) {
			throw new RouteException( 'lwbakery_bad_action', esc_html__( 'Unknown action.', 'logicweft-bakery' ), 400 );
		}
		$date   = sanitize_text_field( is_scalar( $data['date'] ?? null ) ? (string) $data['date'] : '' );
		$window = sanitize_text_field( is_scalar( $data['window'] ?? null ) ? (string) $data['window'] : '' );
		$result = ( new Selection() )->select( $date, $window, WC()->cart );
		if ( $result instanceof WP_Error ) {
			self::fail( $result );
		}
	}

	/**
	 * Checkout: validates the date and hands the hold to the order.
	 *
	 * @param WC_Order|mixed        $order   Order.
	 * @param WP_REST_Request|mixed $request Request.
	 * @throws RouteException When the date is missing, unavailable or full.
	 */
	public static function order( $order, $request ): void {
		if ( ! $order instanceof WC_Order || ! $request instanceof WP_REST_Request || isset( $request->get_url_params()['id'] ) ) {
			return; // Paying again for a placed order keeps its date.
		}
		$extensions = (array) $request->get_param( 'extensions' );
		$posted     = (array) ( $extensions[ self::NAMESPACE ] ?? array() );
		$date       = isset( $posted['date'] ) && is_string( $posted['date'] ) ? sanitize_text_field( $posted['date'] ) : null;
		$window     = isset( $posted['window'] ) && is_string( $posted['window'] ) ? sanitize_text_field( $posted['window'] ) : null;
		$selection  = new Selection();
		$validated  = $selection->validate( WC()->cart, $date, $window, Methods::of_order( $order ) );
		if ( $validated instanceof WP_Error ) {
			self::fail( $validated );
		}
		if ( ! is_array( $validated ) ) {
			return;
		}
		if ( 0 === (int) $order->get_id() ) {
			$order->save();
		}
		$placed = $selection->place( $order, $validated );
		if ( $placed instanceof WP_Error ) {
			self::fail( $placed );
		}
		CartSession::set_choice( $validated['date'], $validated['window'] );
	}

	/**
	 * The order is placed: forget the cart's choice.
	 *
	 * @param WC_Order|mixed $order Order.
	 */
	public static function processed( $order ): void {
		if ( $order instanceof WC_Order && null !== Lookup::due_date( $order ) ) {
			CartSession::set_choice( null );
		}
	}

	/**
	 * Throws a WP_Error as a Store API error.
	 *
	 * @param WP_Error $error Error.
	 * @throws RouteException Always.
	 */
	private static function fail( WP_Error $error ): void {
		$data = (array) $error->get_error_data();
		throw new RouteException( esc_html( (string) $error->get_error_code() ), esc_html( $error->get_error_message() ), (int) ( $data['status'] ?? 400 ), array_map( 'esc_html', array_filter( array( 'state' => is_string( $data['state'] ?? null ) ? $data['state'] : '' ) ) ) );
	}
}
