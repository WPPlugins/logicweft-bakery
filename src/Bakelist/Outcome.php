<?php
/**
 * The result of a bake status change.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use WC_Order;

/**
 * The order after the change, where it came from and whether anything changed: a replayed offline change the
 * server already has is answered with `changed` false and no second audit row, event or action.
 */
final class Outcome {

	/**
	 * Creates the outcome.
	 *
	 * @param WC_Order $order   The order as it is now.
	 * @param string   $from    Status before.
	 * @param string   $to      Status now.
	 * @param bool     $changed Whether this call changed it.
	 */
	public function __construct(
		public readonly WC_Order $order,
		public readonly string $from,
		public readonly string $to,
		public readonly bool $changed,
	) {
	}
}
