<?php
/**
 * Shared pieces of the admin routes.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use WP_Error;
use WP_REST_Response;

/**
 * Errors, the id argument and no-cache responses for `admin/*` (docs/rest.md conventions): a stale `version` is
 * `409 lwbakery_conflict` with `data.current`; invalid fields are `400 lwbakery_invalid` with `data.errors`
 * (field => code); a missing row is `404 lwbakery_not_found`. The repositories behind the routes answer with the same
 * errors, so a controller passes them on as they are.
 */
final class AdminResponses {

	/**
	 * A response with no-cache headers.
	 *
	 * @param mixed $data   Body.
	 * @param int   $status Status.
	 */
	public static function ok( mixed $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			$response->header( $name, (string) $value );
		}
		return $response;
	}

	/**
	 * Someone else changed this.
	 *
	 * @param mixed $current The current object's REST shape, or null when it was deleted.
	 */
	public static function conflict( mixed $current ): WP_Error {
		return new WP_Error(
			'lwbakery_conflict',
			__( 'Someone else changed this. The latest version is shown.', 'logicweft-bakery' ),
			array(
				'status'  => 409,
				'current' => $current,
			)
		);
	}

	/**
	 * Invalid fields.
	 *
	 * @param array<string, string> $errors Field => code.
	 */
	public static function invalid( array $errors ): WP_Error {
		return new WP_Error(
			'lwbakery_invalid',
			__( 'Check the highlighted fields.', 'logicweft-bakery' ),
			array(
				'status' => 400,
				'errors' => $errors,
			)
		);
	}

	/**
	 * No such row.
	 */
	public static function not_found(): WP_Error {
		return new WP_Error( 'lwbakery_not_found', __( 'That item no longer exists.', 'logicweft-bakery' ), array( 'status' => 404 ) );
	}

	/**
	 * The database refused a write.
	 */
	public static function not_saved(): WP_Error {
		return new WP_Error( 'lwbakery_not_saved', __( 'That could not be saved. Try again.', 'logicweft-bakery' ), array( 'status' => 500 ) );
	}

	/**
	 * The `{id}` path argument.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function id_arg(): array {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => static fn( $value ): bool => is_numeric( $value ) && (int) $value > 0,
			),
		);
	}

	/**
	 * A route definition.
	 *
	 * @param string                              $method   HTTP method.
	 * @param callable                            $callback Callback.
	 * @param callable                            $perm     Permission callback.
	 * @param array<string, array<string, mixed>> $args     Args.
	 * @return array<string, mixed>
	 */
	public static function route( string $method, callable $callback, callable $perm, array $args = array() ): array {
		return array(
			'methods'             => $method,
			'callback'            => $callback,
			'permission_callback' => $perm,
			'args'                => $args,
		);
	}
}
