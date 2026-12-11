<?php
/**
 * `GET lwbakery/v1/ops/feed`: the change feed the Operator App polls.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Install\Schema;
use LogicWeft\Bakery\Operator\Events;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\Feed\ChangeFeed;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The core's ChangeFeed over Operator\Events (docs/rest.md, wc-ops-core ADR-001 §5): an ETag of the latest seq, a 304
 * when nothing changed, else up to 200 events. The app polls every 15 s while visible and refetches its screen when
 * an event arrives.
 */
final class OpsFeedController {

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'respond' ),
				'permission_callback' => Permissions::capability( Roles::CAP_USE_OPERATOR_APP ),
				'args'                => ChangeFeed::args(
					__( 'Sequence number the app already has.', 'logicweft-bakery' ),
					__( 'Only these event types.', 'logicweft-bakery' )
				),
			)
		);
	}

	/**
	 * The feed page.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function respond( WP_REST_Request $request ): WP_REST_Response {
		return ( new ChangeFeed( new Events() ) )->respond( $request, Schema::LIBRARY_KEY );
	}
}
