<?php
/**
 * `GET ops/calendar`, `POST ops/closures` and `DELETE ops/closures/{id}`.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Bakelist\Board;
use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Bakelist\Services;
use LogicWeft\Bakery\Domain\Closure;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The calendar screen (docs/rest.md `Calendar`): units and orders per day against the limits, closed days, and for
 * managers adding or removing a closed period through the registered Domain\ClosureWriter. The one validation is
 * Domain\Closure::validate(), shared with the admin screen.
 */
final class OpsCalendarController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/calendar',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => Permissions::capability( Roles::CAP_VIEW_ORDERS ),
				'args'                => Input::rest_args(
					array(
						'from' => array(
							'type' => 'text',
							'max'  => 10,
						),
						'days' => array(
							'type' => 'int',
							'min'  => 1,
							'max'  => 62,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/closures',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'add' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MANAGE_CALENDAR ),
				'args'                => Input::rest_args(
					array(
						'starts_on' => array(
							'type' => 'text',
							'max'  => 20,
						),
						'ends_on'   => array(
							'type' => 'text',
							'max'  => 20,
						),
						'reason'    => array(
							'type' => 'text',
							'max'  => 500,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/closures/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'remove' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MANAGE_CALENDAR ),
				'args'                => Input::rest_args(
					array(
						'id'      => array(
							'type' => 'int',
							'min'  => 1,
						),
						'version' => array(
							'type' => 'int',
							'min'  => 1,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET ops/calendar?from&days`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$from = OpsErrors::date( $request->get_param( 'from' ) );
		if ( $from instanceof WP_Error ) {
			return $from;
		}
		$days = $request->get_param( 'days' );
		return new WP_REST_Response( Board::calendar( $from, null === $days ? 28 : (int) $days ) );
	}

	/**
	 * `POST ops/closures { starts_on, ends_on?, reason? }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function add( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$writer = Services::closure_writer();
		if ( null === $writer ) {
			return OpsErrors::unavailable();
		}
		list( $closure, $errors ) = Closure::validate(
			array(
				'starts_on' => $request->get_param( 'starts_on' ),
				'ends_on'   => $request->get_param( 'ends_on' ),
				'reason'    => $request->get_param( 'reason' ) ?? '',
			),
			0,
			1,
			get_current_user_id()
		);
		if ( null !== $closure && $closure->ends_on < Dates::today() ) {
			$errors['ends_on'] = 'past';
		}
		if ( null === $closure || array() !== $errors ) {
			return new WP_Error(
				'lwbakery_invalid',
				__( 'Check the dates of the closed period.', 'logicweft-bakery' ),
				array(
					'status' => 400,
					'errors' => $errors,
				)
			);
		}
		$saved = $writer->add( $closure );
		return $saved instanceof WP_Error ? $saved : new WP_REST_Response( $saved->to_array(), 201 );
	}

	/**
	 * `DELETE ops/closures/{id} { version? }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function remove( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$writer = Services::closure_writer();
		if ( null === $writer ) {
			return OpsErrors::unavailable();
		}
		$id      = (int) $request->get_param( 'id' );
		$version = $request->get_param( 'version' );
		$removed = $writer->remove( $id, null === $version ? null : (int) $version );
		if ( $removed instanceof WP_Error ) {
			return $removed;
		}
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}
}
