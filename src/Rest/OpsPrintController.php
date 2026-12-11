<?php
/**
 * `POST lwbakery/v1/ops/print-marks`.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Printing\PrintMarks;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The printed marks staff confirm after printing (docs/rest.md): a browser cannot tell whether the printer
 * printed, so the app asks "Did it print?" and marks the order sheets or the day's bake list only on yes.
 */
final class OpsPrintController {

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/print-marks',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'mark' ),
				'permission_callback' => Permissions::capability( Roles::CAP_BAKE ),
				'args'                => Input::rest_args(
					array(
						'kind' => array(
							'type'     => 'key',
							'enum'     => array( PrintMarks::KIND_ORDER_SHEET, PrintMarks::KIND_BAKE_LIST ),
							'required' => true,
						),
						'ids'  => array(
							'type'  => 'list',
							'items' => array(
								'type' => 'int',
								'min'  => 1,
							),
							'max'   => 500,
						),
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
	 * `POST ops/print-marks { kind: order_sheet, ids } | { kind: bake_list, date }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function mark( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( PrintMarks::KIND_ORDER_SHEET === $request->get_param( 'kind' ) ) {
			$ids    = $request->get_param( 'ids' );
			$marked = PrintMarks::order_sheets( is_array( $ids ) ? array_map( 'intval', $ids ) : array() );
			return new WP_REST_Response(
				array(
					'kind'       => PrintMarks::KIND_ORDER_SHEET,
					'ids'        => $marked['ids'],
					'printed_at' => Dates::moment( $marked['printed_at'] ),
				)
			);
		}
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		return new WP_REST_Response(
			array(
				'kind'       => PrintMarks::KIND_BAKE_LIST,
				'date'       => $date,
				'printed_at' => Dates::moment( PrintMarks::bake_list( $date ) ),
			)
		);
	}
}
