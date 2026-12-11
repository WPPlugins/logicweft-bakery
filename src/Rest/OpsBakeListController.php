<?php
/**
 * `GET lwbakery/v1/ops/bake-list`.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Bakelist\Board;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The bake list of one due date (docs/rest.md `BakeList`): totals by product with the option breakdown, the day's
 * load, the orders with their status, alerts and when the list was last marked printed.
 */
final class OpsBakeListController {

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/bake-list',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => Permissions::capability( Roles::CAP_VIEW_ORDERS ),
				'args'                => Input::rest_args(
					array(
						'date' => array(
							'type' => 'text',
							'max'  => 10,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET ops/bake-list?date`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		return $date instanceof WP_Error ? $date : new WP_REST_Response( Board::bake_list( $date ) );
	}
}
