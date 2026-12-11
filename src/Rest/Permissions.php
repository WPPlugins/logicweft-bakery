<?php
/**
 * REST permission callbacks.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use WP_Error;
use WP_REST_Request;

/**
 * Shared permission_callback builders for `lwbakery/v1` and for routes other plugins add beside it. Every route uses one: staff
 * routes check a plugin capability (cookie auth with the wp_rest nonce, which WordPress verifies before the
 * callback runs); public write routes check the public nonce. Rate limiting lives in the public controllers.
 */
final class Permissions {

	/**
	 * Nonce action for public write requests (sent as X-Lwbakery-Nonce by the checkout date picker).
	 */
	public const PUBLIC_NONCE_ACTION = 'lwbakery_public';

	/**
	 * A callback allowing users with a capability.
	 *
	 * @param string $capability Capability, e.g. Roles::CAP_BAKE.
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function capability( string $capability ): callable {
		return static function () use ( $capability ) {
			if ( current_user_can( $capability ) ) {
				return true;
			}
			return new WP_Error( 'lwbakery_forbidden', __( 'You do not have permission to do that.', 'logicweft-bakery' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * A callback allowing users with any of the capabilities.
	 *
	 * @param string[] $capabilities Capabilities.
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function any( array $capabilities ): callable {
		return static function () use ( $capabilities ) {
			foreach ( $capabilities as $capability ) {
				if ( current_user_can( $capability ) ) {
					return true;
				}
			}
			return new WP_Error( 'lwbakery_forbidden', __( 'You do not have permission to do that.', 'logicweft-bakery' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * Public write routes (holding a date): a valid public nonce in the X-Lwbakery-Nonce header.
	 *
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function public_nonce(): callable {
		return static function ( WP_REST_Request $request ) {
			$nonce = (string) $request->get_header( 'x_lwbakery_nonce' );
			if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, self::PUBLIC_NONCE_ACTION ) ) {
				return true;
			}
			return new WP_Error( 'lwbakery_bad_nonce', __( 'Your session expired. Reload the page and try again.', 'logicweft-bakery' ), array( 'status' => 403 ) );
		};
	}
}
