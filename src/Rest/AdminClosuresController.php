<?php
/**
 * Admin closed-day routes.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use DateTimeImmutable;
use LogicWeft\Bakery\Calendar\ClosureInput;
use LogicWeft\Bakery\Calendar\ClosureRepository;
use LogicWeft\Bakery\Domain\Closure;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/POST admin/closures` and `PUT/DELETE admin/closures/{id}` (capability `lwbakery_manage_calendar`): the days
 * the bakery takes no orders for, as whole store-local days (docs/rest.md `Closure`). Field rules are
 * Domain\Closure::validate() through Calendar\ClosureInput, which also refuses a closure that is already over.
 * Orders already due on a day that becomes closed keep their date.
 */
final class AdminClosuresController {

	/**
	 * Hooks the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$perm = Permissions::capability( Roles::CAP_MANAGE_CALENDAR );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/closures',
			array(
				AdminResponses::route( 'GET', array( self::class, 'index' ), $perm, Input::rest_args( array( 'past' => array( 'type' => 'bool' ) ) ) ),
				AdminResponses::route( 'POST', array( self::class, 'create' ), $perm, Input::rest_args( self::schema( false ) ) ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/closures/(?P<id>\d+)',
			array(
				AdminResponses::route( 'PUT', array( self::class, 'update' ), $perm, AdminResponses::id_arg() + Input::rest_args( self::schema( true ) ) ),
				AdminResponses::route(
					'DELETE',
					array( self::class, 'delete' ),
					$perm,
					AdminResponses::id_arg() + Input::rest_args(
						array(
							'version' => array(
								'type'     => 'int',
								'min'      => 1,
								'required' => true,
							),
						)
					)
				),
			)
		);
	}

	/**
	 * The fields of a closure. Sizes are loose here; Domain\Closure sets the real limits and answers with codes.
	 *
	 * @param bool $versioned Whether `version` is required (a change to an existing closure).
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema( bool $versioned ): array {
		return array(
			'starts_on' => array(
				'type' => 'text',
				'max'  => 40,
			),
			'ends_on'   => array(
				'type' => 'text',
				'max'  => 40,
			),
			'reason'    => array(
				'type' => 'text',
				'max'  => 1000,
			),
			'version'   => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => $versioned,
			),
		);
	}

	/**
	 * GET admin/closures: closures that have not ended, by first day; `?past=1` adds those of the last 90 days.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function index( WP_REST_Request $request ): WP_REST_Response {
		$today = self::today();
		return AdminResponses::ok(
			array(
				'closures' => array_map( static fn( Closure $closure ): array => $closure->to_array(), ( new ClosureRepository() )->upcoming( $today, true === $request->get_param( 'past' ) ) ),
				'timezone' => wp_timezone_string(),
				'today'    => $today,
			)
		);
	}

	/**
	 * POST admin/closures.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		[ $closure, $errors ] = ClosureInput::validate( self::data( $request ), self::today(), null, get_current_user_id() > 0 ? get_current_user_id() : null );
		if ( null === $closure ) {
			return AdminResponses::invalid( $errors );
		}
		$saved = ( new ClosureRepository() )->add( $closure );
		return $saved instanceof WP_Error ? $saved : AdminResponses::ok( $saved->to_array(), 201 );
	}

	/**
	 * PUT admin/closures/{id}: any closure field, with `version`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$repo    = new ClosureRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		$version = (int) $request->get_param( 'version' );
		if ( $version !== $current->version ) {
			return AdminResponses::conflict( $current->to_array() );
		}
		[ $closure, $errors ] = ClosureInput::validate( self::data( $request ), self::today(), $current );
		if ( null === $closure ) {
			return AdminResponses::invalid( $errors );
		}
		$saved = $repo->update( $closure, $version );
		return $saved instanceof WP_Error ? $saved : AdminResponses::ok( $saved->to_array() );
	}

	/**
	 * DELETE admin/closures/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$id      = (int) $request['id'];
		$removed = ( new ClosureRepository() )->remove( $id, (int) $request->get_param( 'version' ) );
		if ( $removed instanceof WP_Error ) {
			return $removed;
		}
		return AdminResponses::ok(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * The closure fields the request sent.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function data( WP_REST_Request $request ): array {
		$data = array();
		foreach ( array( 'starts_on', 'ends_on', 'reason' ) as $key ) {
			$value = $request->get_param( $key );
			if ( null !== $value ) {
				$data[ $key ] = $value;
			}
		}
		return $data;
	}

	/**
	 * Today in the store's time zone.
	 */
	private static function today(): string {
		return ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
	}
}
