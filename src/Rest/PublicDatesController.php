<?php
/**
 * Public date routes.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Calendar\Availability;
use LogicWeft\Bakery\Capacity\Clock;
use LogicWeft\Bakery\Checkout\CartDemand;
use LogicWeft\Bakery\Checkout\Selection;
use LogicWeft\Bakery\Domain\DatePolicy;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\DueDate;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Woo\Methods;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `GET public/dates` (the dates the picker shows for the visitor's cart, read only) and `POST public/hold` (the
 * date choice; public nonce, rate limited). Both work on the visitor's WooCommerce cart session and run the same
 * Selection service as the Store API extension (docs/rest.md "Public"). Responses are not cached.
 */
final class PublicDatesController {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/dates',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'dates' ),
				'permission_callback' => '__return_true', // Public, read only: the dates the visitor's own cart can have.
				'args'                => Input::rest_args(
					array(
						'from' => array(
							'type' => 'text',
							'max'  => 10,
						),
						'days' => array(
							'type' => 'int',
							'min'  => 1,
							'max'  => DatePolicy::MAX_DAYS_AHEAD + 1,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/hold',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'hold' ),
				'permission_callback' => Permissions::public_nonce(),
				'args'                => Input::rest_args(
					array(
						'date'   => array(
							'type' => 'text',
							'max'  => 10,
						),
						'window' => array(
							'type' => 'text',
							'max'  => 11,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET public/dates?from&days`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function dates( WP_REST_Request $request ): WP_REST_Response {
		self::load_cart();
		$cart      = WC()->cart;
		$selection = new Selection();
		$selection->refresh( $cart );
		$need   = CartDemand::of( $cart );
		$method = Methods::of_cart( $cart );
		$today  = Day::of( Clock::now(), wp_timezone() );
		$from   = (string) ( $request->get_param( 'from' ) ?? '' );
		$from   = Day::valid( $from ) && $from > $today ? $from : $today;
		$days   = (int) ( $request->get_param( 'days' ) ?? max( 1, (int) Settings::get( Settings::DAYS_AHEAD ) + 1 ) );
		$body   = array(
			'timezone'       => wp_timezone_string(),
			'today'          => $today,
			'needs_date'     => $need->needs_date,
			'method'         => $method,
			'notice'         => null,
			'earliest'       => null,
			'from'           => $from,
			'days'           => $days,
			'dates'          => array(),
			'windows'        => array(),
			'require_window' => false,
			'selected'       => null,
		);
		if ( $need->needs_date ) {
			$hold  = $selection->hold();
			$dates = ( new Availability() )->dates( $need->demand, $need->notice->minutes, $method, $cart, $hold );
			$last  = Day::add( $from, $days - 1 );
			$body  = array_merge(
				$body,
				array(
					'notice'         => array(
						'minutes'      => $need->notice->minutes,
						'product_id'   => $need->notice->product_id,
						'product_name' => $need->notice_product_name(),
					),
					'earliest'       => Availability::earliest( $dates ),
					'dates'          => array_values( array_map( static fn( DueDate $date ): array => $date->to_array(), array_filter( $dates, static fn( DueDate $date ): bool => $date->day >= $from && $date->day <= $last ) ) ),
					'windows'        => Methods::window_shapes( $method ),
					'require_window' => array() !== Methods::windows( $method ),
					'selected'       => Selection::selected( $hold ),
				)
			);
		}
		return self::no_cache( new WP_REST_Response( $body ) );
	}

	/**
	 * `POST public/hold` with `{ date, window? }`; an empty date clears the choice.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function hold( WP_REST_Request $request ) {
		$allowed = PublicRateLimit::hit( 'hold', PublicRateLimit::remote_address() );
		if ( $allowed instanceof WP_Error ) {
			return $allowed;
		}
		self::load_cart();
		$selection = new Selection();
		$date      = (string) ( $request->get_param( 'date' ) ?? '' );
		if ( '' === $date ) {
			$selection->clear();
			return self::no_cache( new WP_REST_Response( array( 'selected' => null ) ) );
		}
		$hold = $selection->select( $date, (string) ( $request->get_param( 'window' ) ?? '' ), WC()->cart );
		if ( $hold instanceof WP_Error ) {
			return $hold;
		}
		return self::no_cache( new WP_REST_Response( array( 'selected' => Selection::selected( $hold ) ) ) );
	}

	/**
	 * Loads WooCommerce's session and cart for a REST request.
	 */
	private static function load_cart(): void {
		if ( function_exists( 'wc_load_cart' ) && ( null === WC()->session || null === WC()->cart ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Adds no-cache headers.
	 *
	 * @param WP_REST_Response $response Response.
	 */
	private static function no_cache( WP_REST_Response $response ): WP_REST_Response {
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			$response->header( $name, (string) $value );
		}
		return $response;
	}
}
