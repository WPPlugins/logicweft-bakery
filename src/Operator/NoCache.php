<?php
/**
 * Keeps page caches and CDNs away from the Operator App and its REST responses.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator;

use LogicWeft\Bakery\Extend\Api;
use WP_HTTP_Response;
use WP_REST_Request;

/**
 * Besides WordPress's no-cache headers, the signals the common caches read: `DONOTCACHEPAGE` (WP Rocket, W3 Total
 * Cache, WP Super Cache, LiteSpeed Cache and most host caches), `X-LiteSpeed-Cache-Control: no-cache` (LiteSpeed's
 * server cache), `CF-Edge-Cache: no-cache` (Cloudflare APO) and `Cache-Control: no-store, private`. Every REST
 * response of `lwbakery/v1` gets the same headers whoever's controller answers it (docs/rest.md conventions): the
 * bake list, the calendar and the dates a customer may choose are live data.
 */
final class NoCache {

	/**
	 * Headers every app page and REST response of the plugin carries.
	 *
	 * @var array<string, string>
	 */
	public const HEADERS = array(
		'Cache-Control'             => 'no-store, no-cache, must-revalidate, max-age=0, private',
		'X-LiteSpeed-Cache-Control' => 'no-cache',
		'CF-Edge-Cache'             => 'no-cache',
	);

	/**
	 * Hooks the REST headers.
	 */
	public static function register(): void {
		add_filter( 'rest_post_dispatch', array( self::class, 'rest_headers' ), 10, 3 );
	}

	/**
	 * Marks this page request uncacheable and sends the headers.
	 */
	public static function send(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' shared constant.
		}
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		foreach ( self::HEADERS as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}

	/**
	 * Whether a REST route belongs to the plugin's namespace.
	 *
	 * @param string $route Route, e.g. "/lwbakery/v1/ops/bake-list".
	 */
	public static function is_plugin_route( string $route ): bool {
		return str_starts_with( $route, '/' . Api::REST_NAMESPACE . '/' );
	}

	/**
	 * Adds the headers to the plugin's REST responses.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function rest_headers( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof WP_HTTP_Response && $request instanceof WP_REST_Request && self::is_plugin_route( $request->get_route() ) ) {
			foreach ( self::HEADERS as $name => $value ) {
				$response->header( $name, $value );
			}
		}
		return $response;
	}
}
