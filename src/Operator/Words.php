<?php
/**
 * The Operator App's words, translated.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator;

/**
 * Same keys and English text as apps/operator/src/words.ts (written by `pnpm words`; a Vitest test keeps them in
 * step). Built in the user's locale and sent in the config, so the app needs no JavaScript translation files.
 */
final class Words {

	/**
	 * Every word, by key.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'screens'            => __( 'Screens', 'logicweft-bakery' ),
			'noPermission'       => __( 'You cannot open this screen', 'logicweft-bakery' ),
			'noPermissionText'   => __( 'Your role does not include it. Pick a screen below or ask the bakery owner.', 'logicweft-bakery' ),
			'loading'            => __( 'Loading…', 'logicweft-bakery' ),
			'loadError'          => __( 'This could not be loaded', 'logicweft-bakery' ),
			'retry'              => __( 'Try again', 'logicweft-bakery' ),
			'offline'            => __( 'Offline', 'logicweft-bakery' ),
			'offlineBanner'      => __( 'You are offline. Status changes are saved on this device and sent when the connection returns. Moving an order to another date and changing closed days need a connection.', 'logicweft-bakery' ),
			/* translators: %d: number of changes. */
			'pendingSync'        => __( 'Pending sync: %d', 'logicweft-bakery' ),
			'pendingRow'         => __( 'Pending sync', 'logicweft-bakery' ),
			/* translators: %d: number of changes. */
			'synced'             => __( 'Changes synced: %d', 'logicweft-bakery' ),
			/* translators: %d: number of changes. */
			'syncDropped'        => __( 'Changes not synced because someone else changed the order: %d. Check the bake list.', 'logicweft-bakery' ),
			'conflict'           => __( 'Someone else changed this', 'logicweft-bakery' ),
			'conflictText'       => __( 'The latest state is shown. Check it and try again.', 'logicweft-bakery' ),
			'actionFailed'       => __( 'That change was not saved', 'logicweft-bakery' ),
			'needsConnection'    => __( 'This needs a connection. Try again when you are back online.', 'logicweft-bakery' ),
			'savedOffline'       => __( 'Saved on this device. It will sync when the connection returns.', 'logicweft-bakery' ),
			'back'               => __( 'Back', 'logicweft-bakery' ),
			'close'              => __( 'Close', 'logicweft-bakery' ),
			'cancel'             => __( 'Cancel', 'logicweft-bakery' ),
			'printAgain'         => __( 'Print again', 'logicweft-bakery' ),
			'printed'            => __( 'Printed', 'logicweft-bakery' ),
			/* translators: %s: time. */
			'printedAt'          => __( 'Printed %s', 'logicweft-bakery' ),
			'notPrinted'         => __( 'Not printed', 'logicweft-bakery' ),
			'didItPrint'         => __( 'Did it print?', 'logicweft-bakery' ),
			'didItPrintText'     => __( 'A browser cannot tell whether the printer printed. Mark it printed once you have the paper.', 'logicweft-bakery' ),
			'markPrinted'        => __( 'Yes, mark printed', 'logicweft-bakery' ),
			'printBakeList'      => __( 'Print bake list', 'logicweft-bakery' ),
			'printOrderSheet'    => __( 'Print order sheet', 'logicweft-bakery' ),
			'printOrderSheets'   => __( 'Print order sheets', 'logicweft-bakery' ),
			/* translators: %d: number of orders. */
			'sheetsToPrint'      => __( 'Order sheets to print: %d', 'logicweft-bakery' ),
			'bakeListTitle'      => __( 'Bake list', 'logicweft-bakery' ),
			'today'              => __( 'Today', 'logicweft-bakery' ),
			'dateLabel'          => __( 'Due date', 'logicweft-bakery' ),
			'previousDay'        => __( 'Previous day', 'logicweft-bakery' ),
			'nextDay'            => __( 'Next day', 'logicweft-bakery' ),
			'dayClosed'          => __( 'Closed day', 'logicweft-bakery' ),
			/* translators: %d: number of units. */
			'loadUnits'          => __( 'Units to make: %d', 'logicweft-bakery' ),
			/* translators: 1: units to make, 2: the bakery's daily limit. */
			'loadOfLimit'        => __( 'Units to make: %1$d of %2$d', 'logicweft-bakery' ),
			/* translators: %d: number of orders. */
			'orderCount'         => __( 'Orders: %d', 'logicweft-bakery' ),
			'emptyDay'           => __( 'Nothing to bake for this day', 'logicweft-bakery' ),
			'emptyDayText'       => __( 'Orders show here once customers choose this date and pay.', 'logicweft-bakery' ),
			'totals'             => __( 'Totals', 'logicweft-bakery' ),
			/* translators: 1: units to make, 2: daily limit. */
			'unitsOfLimit'       => __( '%1$d of %2$d', 'logicweft-bakery' ),
			/* translators: 1: option name, 2: number of units. */
			'valueUnits'         => __( '%1$s × %2$d', 'logicweft-bakery' ),
			/* translators: %d: number of order lines. */
			'withMessage'        => __( 'With a message: %d', 'logicweft-bakery' ),
			'noWindow'           => __( 'Any time', 'logicweft-bakery' ),
			'alerts'             => __( 'Alerts', 'logicweft-bakery' ),
			/* translators: %d: number of orders. */
			'alertDateConflict'  => __( 'Orders their date had no room for: %d', 'logicweft-bakery' ),
			/* translators: %d: number of limits. */
			'alertOverLimit'     => __( 'Over a daily limit on this day: %d', 'logicweft-bakery' ),
			'conflictBadge'      => __( 'Date was full', 'logicweft-bakery' ),
			/* translators: %s: order total with currency. */
			'dueOnCollection'    => __( '%s due on collection', 'logicweft-bakery' ),
			/* translators: %s: order total with currency. */
			'dueOnDelivery'      => __( '%s due on delivery', 'logicweft-bakery' ),
			'paid'               => __( 'Paid', 'logicweft-bakery' ),
			'hasNote'            => __( 'Note', 'logicweft-bakery' ),
			/* translators: %s: status name. */
			'nextStatus'         => __( 'Mark %s', 'logicweft-bakery' ),
			/* translators: %s: status name. */
			'stepBack'           => __( 'Back to %s', 'logicweft-bakery' ),
			'delivery'           => __( 'Delivery', 'logicweft-bakery' ),
			'pickup'             => __( 'Pickup', 'logicweft-bakery' ),
			'stNew'              => __( 'New', 'logicweft-bakery' ),
			'stInProgress'       => __( 'In progress', 'logicweft-bakery' ),
			'stReady'            => __( 'Ready', 'logicweft-bakery' ),
			'stCollected'        => __( 'Collected', 'logicweft-bakery' ),
			'stDelivered'        => __( 'Delivered', 'logicweft-bakery' ),
			'stCancelled'        => __( 'Cancelled', 'logicweft-bakery' ),
			/* translators: %s: status name. */
			'statusSaved'        => __( 'Marked %s', 'logicweft-bakery' ),
			/* translators: %d: number of orders. */
			'newOrders'          => __( 'New orders: %d', 'logicweft-bakery' ),
			/* translators: %s: order number. */
			'orderTitle'         => __( 'Order #%s', 'logicweft-bakery' ),
			'moveTo'             => __( 'Change status', 'logicweft-bakery' ),
			'customer'           => __( 'Customer', 'logicweft-bakery' ),
			'call'               => __( 'Call', 'logicweft-bakery' ),
			'pickupAtBakery'     => __( 'Pickup at the bakery', 'logicweft-bakery' ),
			'customerNote'       => __( 'Customer note', 'logicweft-bakery' ),
			'total'              => __( 'Total', 'logicweft-bakery' ),
			'editInAdmin'        => __( 'Open in WooCommerce', 'logicweft-bakery' ),
			'lines'              => __( 'To make', 'logicweft-bakery' ),
			'otherLines'         => __( 'Also in this order', 'logicweft-bakery' ),
			/* translators: %d: quantity. */
			'quantity'           => __( '%d ×', 'logicweft-bakery' ),
			'messageExact'       => __( 'Exactly as typed', 'logicweft-bakery' ),
			'history'            => __( 'History', 'logicweft-bakery' ),
			'noHistory'          => __( 'No status changes yet.', 'logicweft-bakery' ),
			/* translators: 1: previous status, 2: new status. */
			'historyRow'         => __( '%1$s → %2$s', 'logicweft-bakery' ),
			'moveTitle'          => __( 'Move to another date', 'logicweft-bakery' ),
			'moveDate'           => __( 'New date', 'logicweft-bakery' ),
			'moveWindow'         => __( 'Time', 'logicweft-bakery' ),
			'moveKeepNone'       => __( 'No time', 'logicweft-bakery' ),
			'moveButton'         => __( 'Move order', 'logicweft-bakery' ),
			'moved'              => __( 'Order moved', 'logicweft-bakery' ),
			'moveSame'           => __( 'The order already has that date.', 'logicweft-bakery' ),
			'dateFull'           => __( 'That day is full', 'logicweft-bakery' ),
			'dateFullText'       => __( 'Moving this order there puts the day over its limit. The change is recorded with your name.', 'logicweft-bakery' ),
			'moveForce'          => __( 'Add even though the day is full', 'logicweft-bakery' ),
			'calendarTitle'      => __( 'Calendar', 'logicweft-bakery' ),
			'previousWeeks'      => __( 'Earlier', 'logicweft-bakery' ),
			'nextWeeks'          => __( 'Later', 'logicweft-bakery' ),
			/* translators: %d: number of units. */
			'dayUnits'           => __( 'Units: %d', 'logicweft-bakery' ),
			/* translators: 1: units booked, 2: daily limit. */
			'dayUnitsOfLimit'    => __( 'Units: %1$d of %2$d', 'logicweft-bakery' ),
			/* translators: %d: number of units. */
			'dayHeld'            => __( 'In carts: %d', 'logicweft-bakery' ),
			/* translators: %d: number of orders. */
			'dayOrders'          => __( 'Orders: %d', 'logicweft-bakery' ),
			'dayFull'            => __( 'Full', 'logicweft-bakery' ),
			'dayOver'            => __( 'Over the limit', 'logicweft-bakery' ),
			'closedWeekday'      => __( 'Closed weekday', 'logicweft-bakery' ),
			/* translators: %s: reason. */
			'closedReason'       => __( 'Closed: %s', 'logicweft-bakery' ),
			'closedNoReason'     => __( 'Closed', 'logicweft-bakery' ),
			'openBakeList'       => __( 'Open bake list', 'logicweft-bakery' ),
			'closures'           => __( 'Closed days', 'logicweft-bakery' ),
			'noClosures'         => __( 'No closed days in these weeks.', 'logicweft-bakery' ),
			/* translators: 1: first day, 2: last day. */
			'closureRange'       => __( '%1$s to %2$s', 'logicweft-bakery' ),
			'removeClosure'      => __( 'Remove', 'logicweft-bakery' ),
			'closureRemoved'     => __( 'Closed day removed', 'logicweft-bakery' ),
			'addClosure'         => __( 'Add a closed day', 'logicweft-bakery' ),
			'closureFrom'        => __( 'First day', 'logicweft-bakery' ),
			'closureTo'          => __( 'Last day', 'logicweft-bakery' ),
			'closureToHint'      => __( 'Leave empty for one day.', 'logicweft-bakery' ),
			'reason'             => __( 'Reason', 'logicweft-bakery' ),
			'closureSaved'       => __( 'Closed day added', 'logicweft-bakery' ),
			'closureKeepsOrders' => __( 'Orders already due on a closed day keep their date.', 'logicweft-bakery' ),
			'moreTitle'          => __( 'More', 'logicweft-bakery' ),
			/* translators: %s: user name and role. */
			'signedInAs'         => __( 'Signed in as %s', 'logicweft-bakery' ),
			'bakeryAdmin'        => __( 'Bakery in WordPress admin', 'logicweft-bakery' ),
			'ordersAdmin'        => __( 'Orders in WooCommerce', 'logicweft-bakery' ),
			'newOrderSound'      => __( 'Sound on new orders', 'logicweft-bakery' ),
			'soundOn'            => __( 'On', 'logicweft-bakery' ),
			'soundOff'           => __( 'Off', 'logicweft-bakery' ),
			'signOut'            => __( 'Sign out', 'logicweft-bakery' ),
			/* translators: %d: number of changes. */
			'signOutPending'     => __( 'Changes waiting to sync: %d. Signing out deletes them from this device.', 'logicweft-bakery' ),
			/* translators: %s: version number. */
			'version'            => __( 'Version %s', 'logicweft-bakery' ),
			'extras'             => __( 'Extras', 'logicweft-bakery' ),
		);
	}
}
