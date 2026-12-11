<?php
/**
 * Moves an order to another date.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use WC_Order;

/**
 * The one way staff code changes an order's due date or time window. The capacity module implements it: the units
 * are taken on the new date before they are released on the old one, in one transaction, so a move never loses
 * both; then the order meta is saved, the change is audited and `lwbakery_order_moved` fires. Tests use a fixture
 * that only rewrites the order meta.
 */
interface DateMover {

	/**
	 * Moves the order. The customer's notice does not apply to a move by staff.
	 *
	 * @param WC_Order $order       An order with a due date.
	 * @param string   $day_local   The new date, store-local `Y-m-d`, today or later.
	 * @param string   $time_window The new time window as `HH:MM-HH:MM`, or "" for none.
	 * @param bool     $force       Add the order even though the date is full (audited).
	 * @return true|\WP_Error True when the order now has that date and window (also when it already had them), or
	 *                        an error with `data.status`: `lwbakery_not_found` (404, no due date on the order),
	 *                        `lwbakery_bad_date` (422, not a date, in the past or more than 365 days ahead),
	 *                        `lwbakery_date_closed` (422, a closed weekday or inside a closure),
	 *                        `lwbakery_bad_window` (422, not one of the method's time windows),
	 *                        `lwbakery_date_full` (409, no room and $force is false).
	 */
	public function move( WC_Order $order, string $day_local, string $time_window, bool $force = false );
}
