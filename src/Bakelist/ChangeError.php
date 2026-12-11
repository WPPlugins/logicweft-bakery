<?php
/**
 * A refused change to an order.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use RuntimeException;
use WC_Order;

/**
 * Why a bake status change or a move was refused; the REST layer turns the reason into a `WP_Error`
 * (Rest\OpsErrors). `$current` is the order as it is now, for a 409 "Someone else changed this". The message is a
 * fixed literal and never printed.
 */
final class ChangeError extends RuntimeException {

	public const NOT_FOUND   = 'not_found';
	public const TRANSITION  = 'transition';
	public const CONFLICT    = 'conflict';
	public const FORBIDDEN   = 'forbidden';
	public const BUSY        = 'busy';
	public const UNAVAILABLE = 'unavailable';
	public const FINISHED    = 'finished';
	public const WAITING     = 'waiting';

	/**
	 * Creates the error.
	 *
	 * @param string        $reason  One of the constants.
	 * @param WC_Order|null $current The order as it is now.
	 */
	public function __construct( public readonly string $reason, public readonly ?WC_Order $current = null ) {
		parent::__construct( 'The change was refused.' );
	}
}
