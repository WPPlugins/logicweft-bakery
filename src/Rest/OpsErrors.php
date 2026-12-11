<?php
/**
 * Staff route errors.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Bakelist\ChangeError;
use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Operator\OrderCards;
use WP_Error;

/**
 * Turns a refused change into the `WP_Error` docs/rest.md names: 409 `lwbakery_conflict` with the order as it is
 * now in `data.current` ("Someone else changed this"), 422 `lwbakery_transition`, 403, 404.
 */
final class OpsErrors {

	/**
	 * The error for a refusal.
	 *
	 * @param ChangeError $e Refusal.
	 */
	public static function from( ChangeError $e ): WP_Error {
		$current = null === $e->current ? null : OrderCards::card( $e->current );
		$data    = static fn( int $status ): array => array( 'status' => $status ) + ( null === $current ? array() : array( 'current' => $current ) );
		return match ( $e->reason ) {
			ChangeError::NOT_FOUND   => self::not_found(),
			ChangeError::CONFLICT    => new WP_Error( 'lwbakery_conflict', __( 'Someone else changed this order. Check it and try again.', 'logicweft-bakery' ), $data( 409 ) ),
			ChangeError::TRANSITION  => new WP_Error( 'lwbakery_transition', __( 'The order cannot move to that status from where it is now.', 'logicweft-bakery' ), $data( 422 ) ),
			ChangeError::FORBIDDEN   => new WP_Error( 'lwbakery_forbidden', __( 'Your role cannot make that change.', 'logicweft-bakery' ), $data( 403 ) ),
			ChangeError::FINISHED    => new WP_Error( 'lwbakery_order_finished', __( 'This order is finished and cannot be moved.', 'logicweft-bakery' ), $data( 422 ) ),
			ChangeError::WAITING     => new WP_Error( 'lwbakery_date_conflict', __( 'This order was paid after its date filled up. Move it to another date or add it to the day first.', 'logicweft-bakery' ), $data( 422 ) ),
			ChangeError::BUSY        => new WP_Error( 'lwbakery_busy', __( 'Someone is changing this order right now. Try again.', 'logicweft-bakery' ), array( 'status' => 503 ) ),
			ChangeError::UNAVAILABLE => self::unavailable(),
			default                  => new WP_Error( 'lwbakery_error', __( 'That change was not saved.', 'logicweft-bakery' ), array( 'status' => 500 ) ),
		};
	}

	/**
	 * 404 for an order that does not exist or has no due date.
	 */
	public static function not_found(): WP_Error {
		return new WP_Error( 'lwbakery_not_found', __( 'That order was not found.', 'logicweft-bakery' ), array( 'status' => 404 ) );
	}

	/**
	 * 501 while the service a route works through is not loaded.
	 */
	public static function unavailable(): WP_Error {
		return new WP_Error( 'lwbakery_unavailable', __( 'This is not available on this site yet.', 'logicweft-bakery' ), array( 'status' => 501 ) );
	}

	/**
	 * A date request value: a real `Y-m-d`, or today when empty.
	 *
	 * @param mixed $value Value.
	 * @return string|WP_Error
	 */
	public static function date( mixed $value ): string|WP_Error {
		$date = is_string( $value ) ? $value : '';
		if ( '' === $date ) {
			return Dates::today();
		}
		return Day::valid( $date ) ? $date : new WP_Error( 'lwbakery_bad_date', __( 'Pick a valid date.', 'logicweft-bakery' ), array( 'status' => 400 ) );
	}
}
