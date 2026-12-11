<?php
/**
 * `GET ops/orders/{id}`, `POST ops/orders/{id}/status` and `POST ops/orders/{id}/move`.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Bakelist\ChangeError;
use LogicWeft\Bakery\Bakelist\Move;
use LogicWeft\Bakery\Bakelist\Orders;
use LogicWeft\Bakery\Bakelist\StatusChange;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Operator\App;
use LogicWeft\Bakery\Operator\OrderCards;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The order screen and its writes (docs/rest.md). Every write carries the `version` the app saw: a stale one
 * answers 409 with the order as it is now. A status change also carries an `op_id`, and a replayed offline change
 * the server already has answers 200 with `changed` false. The capability for each status change is checked by the
 * service (Bakelist\Transitions), on top of the route's. A move goes through the registered Domain\DateMover and
 * is never queued offline.
 */
final class OpsOrdersController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$id      = array(
			'id' => array(
				'type' => 'int',
				'min'  => 1,
			),
		);
		$version = array(
			'version' => array(
				'type'     => 'int',
				'min'      => 0,
				'required' => true,
			),
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => Permissions::capability( Roles::CAP_VIEW_ORDERS ),
				'args'                => Input::rest_args( $id ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)/status',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => Permissions::any( array( Roles::CAP_BAKE, Roles::CAP_HANDOVER ) ),
				'args'                => Input::rest_args(
					$id + $version + array(
						'to'    => array(
							'type'     => 'key',
							'enum'     => BakeStatus::all(),
							'required' => true,
						),
						'op_id' => array(
							'type' => 'key',
							'max'  => 64,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)/move',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'move' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MOVE_ORDERS ),
				'args'                => Input::rest_args(
					$id + $version + array(
						'date'   => array(
							'type'     => 'text',
							'max'      => 10,
							'required' => true,
						),
						'window' => array(
							'type' => 'text',
							'max'  => TimeWindow::LENGTH,
						),
						'force'  => 'bool',
					)
				),
			)
		);
	}

	/**
	 * `GET ops/orders/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$order = Orders::get( (int) $request->get_param( 'id' ) );
		if ( null === $order || ! Orders::dated( $order ) ) {
			return OpsErrors::not_found();
		}
		return new WP_REST_Response( OrderCards::detail( $order, App::user_caps() ) );
	}

	/**
	 * `POST ops/orders/{id}/status { to, version, op_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$outcome = StatusChange::apply(
				(int) $request->get_param( 'id' ),
				(string) $request->get_param( 'to' ),
				(int) $request->get_param( 'version' ),
				array(
					'caps'  => App::user_caps(),
					'op_id' => $request->get_param( 'op_id' ),
				)
			);
		} catch ( ChangeError $e ) {
			return OpsErrors::from( $e );
		}
		$order = Orders::get( $outcome->order->get_id() ) ?? $outcome->order;
		return new WP_REST_Response(
			array(
				'order'   => OrderCards::card( $order ),
				'changed' => $outcome->changed,
			)
		);
	}

	/**
	 * `POST ops/orders/{id}/move { date, window?, force?, version }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function move( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$window = $request->get_param( 'window' );
		try {
			$moved = Move::apply(
				(int) $request->get_param( 'id' ),
				(string) $request->get_param( 'date' ),
				is_string( $window ) ? $window : null,
				(bool) $request->get_param( 'force' ),
				(int) $request->get_param( 'version' )
			);
		} catch ( ChangeError $e ) {
			return OpsErrors::from( $e );
		}
		if ( $moved instanceof WP_Error ) {
			return $moved;
		}
		return new WP_REST_Response(
			array(
				'order'   => OrderCards::card( $moved['order'] ),
				'changed' => $moved['changed'],
			)
		);
	}
}
