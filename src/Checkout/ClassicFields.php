<?php
/**
 * Classic checkout: the date picker field set.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

use Exception;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Woo\Methods;
use WC_Order;
use WP_Error;

/**
 * The classic (shortcode) checkout: the same picker mounted after the order review with its shipping methods
 * (outside the fragment that WooCommerce refreshes), posting the chosen date and time window in hidden fields with
 * their own nonce. Validation is the shared Selection service; the hold goes to the order when WooCommerce creates
 * it. Nothing is printed or loaded for a cart without a made-to-order product.
 */
final class ClassicFields {

	public const DATE         = 'lwbakery_date';
	public const WINDOW       = 'lwbakery_window';
	public const NONCE        = 'lwbakery_date_nonce';
	public const NONCE_ACTION = 'lwbakery_classic_checkout';

	/**
	 * What was validated for this request's order.
	 *
	 * @var array{date: string, window: string, method: string, demand: Demand}|null
	 */
	private static ?array $validated = null;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_order_review', array( self::class, 'render' ), 15 );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_created', array( self::class, 'created' ) );
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'processed' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Loads the picker on the classic checkout page when the cart needs a date.
	 */
	public static function enqueue(): void {
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url() && ! self::is_block_checkout() && self::needed() ) {
			PickerAssets::enqueue();
		}
	}

	/**
	 * Prints the mount point, the hidden fields and their nonce.
	 */
	public static function render(): void {
		if ( ! self::needed() ) {
			return;
		}
		$hold = ( new Selection() )->hold();
		echo '<div class="lwbakery-classic-picker" data-lwbakery-mount="classic"></div>';
		echo '<input type="hidden" name="' . esc_attr( self::DATE ) . '" value="' . esc_attr( null === $hold ? '' : $hold->day_local ) . '" />';
		echo '<input type="hidden" name="' . esc_attr( self::WINDOW ) . '" value="' . esc_attr( null === $hold ? '' : $hold->time_window ) . '" />';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE, false );
	}

	/**
	 * Validates the date and renews the cart's hold.
	 *
	 * @param array<string, mixed> $data   Posted checkout data (sanitized by WooCommerce).
	 * @param WP_Error             $errors Errors.
	 */
	public static function validate( $data, $errors ): void {
		self::$validated = null;
		if ( ! $errors instanceof WP_Error ) {
			return;
		}
		$data   = (array) $data;
		$nonce  = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		$date   = null;
		$window = null;
		if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			$date   = isset( $_POST[ self::DATE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::DATE ] ) ) : null;
			$window = isset( $_POST[ self::WINDOW ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::WINDOW ] ) ) : null;
		}
		$cart      = WC()->cart;
		$method    = null !== $cart && $cart->needs_shipping() ? Methods::of_rates( (array) ( $data['shipping_method'] ?? array() ) ) : Method::PICKUP;
		$selection = new Selection();
		$validated = $selection->validate( $cart, $date, $window, $method );
		if ( $validated instanceof WP_Error ) {
			$errors->add( (string) $validated->get_error_code(), $validated->get_error_message() );
			return;
		}
		if ( ! is_array( $validated ) ) {
			return;
		}
		$hold = $selection->select( $validated['date'], $validated['window'], $cart );
		if ( $hold instanceof WP_Error ) {
			$errors->add( (string) $hold->get_error_code(), $hold->get_error_message() );
			return;
		}
		self::$validated = $validated;
	}

	/**
	 * WooCommerce created the order: hand it the hold.
	 *
	 * @param WC_Order|mixed $order Order.
	 * @throws Exception When the date filled up meanwhile (WooCommerce shows the message).
	 */
	public static function created( $order ): void {
		if ( ! $order instanceof WC_Order || null === self::$validated ) {
			return;
		}
		$placed = ( new Selection() )->place( $order, self::$validated );
		if ( $placed instanceof WP_Error ) {
			throw new Exception( esc_html( $placed->get_error_message() ) );
		}
		$order->save();
	}

	/**
	 * The order is placed: forget the cart's choice.
	 *
	 * @param int $order_id Order.
	 */
	public static function processed( $order_id ): void {
		if ( null !== self::$validated ) {
			CartSession::set_choice( null );
			self::$validated = null;
		}
		unset( $order_id );
	}

	/**
	 * Whether the customer's cart needs a date.
	 */
	private static function needed(): bool {
		return function_exists( 'WC' ) && null !== WC()->cart && CartDemand::of( WC()->cart )->needs_date;
	}

	/**
	 * Whether the checkout page uses the Checkout block.
	 */
	private static function is_block_checkout(): bool {
		$page = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		return $page > 0 && has_block( 'woocommerce/checkout', $page );
	}
}
