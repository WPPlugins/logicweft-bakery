<?php
/**
 * Words for the admin app.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options\Admin;

/**
 * Every word apps/admin shows, translated here and passed in its config. Placeholders (%s, %d) are filled in by the
 * app. apps/admin/src/strings.test.ts keeps these keys equal to the ones the app uses.
 */
final class AdminStrings {

	/**
	 * Key => translated text.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			// Shared.
			'actions'              => __( 'Actions', 'logicweft-bakery' ),
			'cancel'               => __( 'Cancel', 'logicweft-bakery' ),
			'close'                => __( 'Close', 'logicweft-bakery' ),
			'conflict'             => __( 'Someone else changed this. Reload to see the latest version, then make your change again.', 'logicweft-bakery' ),
			'conflictTitle'        => __( 'Someone else changed this', 'logicweft-bakery' ),
			'delete'               => __( 'Delete', 'logicweft-bakery' ),
			'edit'                 => __( 'Edit', 'logicweft-bakery' ),
			'error'                => __( 'Something went wrong. Try again.', 'logicweft-bakery' ),
			'error_conflict'       => __( 'This does not fit the other values.', 'logicweft-bakery' ),
			'error_invalid'        => __( 'Check this value.', 'logicweft-bakery' ),
			'error_order'          => __( 'The last day cannot be before the first day.', 'logicweft-bakery' ),
			'error_past'           => __( 'These days are already over. Choose a day from today on.', 'logicweft-bakery' ),
			'error_range'          => __( 'This is out of range.', 'logicweft-bakery' ),
			'error_required'       => __( 'This is required.', 'logicweft-bakery' ),
			'error_too_long'       => __( 'This is too long.', 'logicweft-bakery' ),
			'loadFailed'           => __( 'This screen could not load', 'logicweft-bakery' ),
			'loading'              => __( 'Loading…', 'logicweft-bakery' ),
			'reloadLatest'         => __( 'Reload the latest version', 'logicweft-bakery' ),
			'retry'                => __( 'Try again', 'logicweft-bakery' ),
			'saveFailed'           => __( 'Not saved', 'logicweft-bakery' ),
			// Option groups.
			'activate'             => __( 'Activate', 'logicweft-bakery' ),
			'active'               => __( 'Active', 'logicweft-bakery' ),
			'addGroup'             => __( 'Add option group', 'logicweft-bakery' ),
			'addOption'            => __( 'Add option', 'logicweft-bakery' ),
			/* translators: %s: a price, e.g. £2.00. */
			'adds'                 => __( 'adds %s', 'logicweft-bakery' ),
			/* translators: 1: a list of option names, 2: how many more options there are. */
			'andMore'              => __( '%1$s and %2$d more', 'logicweft-bakery' ),
			'asks'                 => __( 'Asks for', 'logicweft-bakery' ),
			'chosenAtFirst'        => __( 'Chosen when the page opens', 'logicweft-bakery' ),
			/* translators: %s: option group name. */
			'confirmDeleteGroup'   => __( 'Delete “%s”? Products that use it stop asking for it. Orders already placed keep what was chosen.', 'logicweft-bakery' ),
			'deactivate'           => __( 'Deactivate', 'logicweft-bakery' ),
			/* translators: %s: option group name. */
			'deleteNamed'          => __( 'Delete %s', 'logicweft-bakery' ),
			'editGroup'            => __( 'Edit option group', 'logicweft-bakery' ),
			/* translators: %s: option group name. */
			'editNamed'            => __( 'Edit %s', 'logicweft-bakery' ),
			'groupActivated'       => __( 'Option group activated.', 'logicweft-bakery' ),
			'groupDeactivated'     => __( 'Option group deactivated. Product pages no longer ask for it.', 'logicweft-bakery' ),
			'groupDeleted'         => __( 'Option group deleted.', 'logicweft-bakery' ),
			'groupOn'              => __( 'Ask for this on product pages', 'logicweft-bakery' ),
			'groupOnHint'          => __( 'Turn off to stop asking without removing the group from its products.', 'logicweft-bakery' ),
			'groupSaved'           => __( 'Option group saved.', 'logicweft-bakery' ),
			'groupsIntro'          => __( 'An option group is something a product page asks the customer: one choice, several choices or a typed message. Make a group once and attach it to products in the Bakery tab of the product editor.', 'logicweft-bakery' ),
			'inactive'             => __( 'Inactive', 'logicweft-bakery' ),
			'kind'                 => __( 'Kind', 'logicweft-bakery' ),
			'kindMultiple'         => __( 'Several choices', 'logicweft-bakery' ),
			'kindSingle'           => __( 'One choice', 'logicweft-bakery' ),
			'kindText'             => __( 'Typed text', 'logicweft-bakery' ),
			'label'                => __( 'Label for customers', 'logicweft-bakery' ),
			'labelHint'            => __( 'Shown on the product page, for example “Flavour”. Leave empty to use the name.', 'logicweft-bakery' ),
			'maxBelowMin'          => __( 'The most cannot be lower than the fewest.', 'logicweft-bakery' ),
			'maxLength'            => __( 'Most characters', 'logicweft-bakery' ),
			'maxLengthHint'        => __( 'From 1 to 500.', 'logicweft-bakery' ),
			'maxSelect'            => __( 'Most choices', 'logicweft-bakery' ),
			'maxSelectHint'        => __( '0 means any number.', 'logicweft-bakery' ),
			'minSelect'            => __( 'Fewest choices', 'logicweft-bakery' ),
			'minSelectHint'        => __( '0 means the customer can leave it empty.', 'logicweft-bakery' ),
			'moveDown'             => __( 'Move down', 'logicweft-bakery' ),
			/* translators: %s: option group name. */
			'moveDownNamed'        => __( 'Move %s down', 'logicweft-bakery' ),
			'moveUp'               => __( 'Move up', 'logicweft-bakery' ),
			/* translators: %s: option group name. */
			'moveUpNamed'          => __( 'Move %s up', 'logicweft-bakery' ),
			'name'                 => __( 'Name', 'logicweft-bakery' ),
			'nameHint'             => __( 'For staff, for example “Sponge flavours”.', 'logicweft-bakery' ),
			'noGroups'             => __( 'No option groups yet. Add one for flavours, sizes or a message on the cake.', 'logicweft-bakery' ),
			'noOptionsOnOffer'     => __( 'No options on offer', 'logicweft-bakery' ),
			'onOffer'              => __( 'On offer', 'logicweft-bakery' ),
			'optionName'           => __( 'Option', 'logicweft-bakery' ),
			/* translators: %d: position of the option in the list, starting at 1. */
			'optionNumber'         => __( 'Option %d', 'logicweft-bakery' ),
			'options'              => __( 'Options', 'logicweft-bakery' ),
			'optionsConflict'      => __( 'More options are chosen when the page opens than a customer may choose.', 'logicweft-bakery' ),
			'optionsRequired'      => __( 'Add at least one option.', 'logicweft-bakery' ),
			'orderSaved'           => __( 'Order saved.', 'logicweft-bakery' ),
			/* translators: %s: currency symbol, e.g. £. */
			'priceIn'              => __( 'Adds to the price (%s)', 'logicweft-bakery' ),
			'removeOption'         => __( 'Remove option', 'logicweft-bakery' ),
			'required'             => __( 'Required', 'logicweft-bakery' ),
			'requiredAnswer'       => __( 'Customers must answer', 'logicweft-bakery' ),
			'saveGroup'            => __( 'Save option group', 'logicweft-bakery' ),
			/* translators: %s: the label customers see. */
			'shownAs'              => __( 'Customers see “%s”', 'logicweft-bakery' ),
			'status'               => __( 'Status', 'logicweft-bakery' ),
			'textPriceHint'        => __( 'Added when the customer types anything. Leave empty for no charge.', 'logicweft-bakery' ),
			/* translators: %d: number of characters. */
			'upToCharacters'       => __( 'Up to %d characters', 'logicweft-bakery' ),
			// Closed days.
			'addClosure'           => __( 'Add closed days', 'logicweft-bakery' ),
			'closureRemoved'       => __( 'Closed days removed. Customers can choose these dates again.', 'logicweft-bakery' ),
			'closureSaved'         => __( 'Closed days saved.', 'logicweft-bakery' ),
			/* translators: %s: time zone name, e.g. Europe/London. */
			'closuresIntro'        => __( 'Holidays and other days you take no orders for. Customers cannot choose these dates; orders already due on them keep their date. Days are in the store’s time zone (%s).', 'logicweft-bakery' ),
			'confirmRemoveClosure' => __( 'Remove these closed days? Customers can choose these dates again.', 'logicweft-bakery' ),
			'editClosure'          => __( 'Edit closed days', 'logicweft-bakery' ),
			'firstDay'             => __( 'First day', 'logicweft-bakery' ),
			'lastDay'              => __( 'Last day', 'logicweft-bakery' ),
			'lastDayHint'          => __( 'The same as the first day for a single day.', 'logicweft-bakery' ),
			'length'               => __( 'Length', 'logicweft-bakery' ),
			/* translators: %d: number of days. */
			'manyDays'             => __( '%d days', 'logicweft-bakery' ),
			'noClosures'           => __( 'No closed days coming up.', 'logicweft-bakery' ),
			'oneDay'               => __( '1 day', 'logicweft-bakery' ),
			'reason'               => __( 'Reason', 'logicweft-bakery' ),
			'reasonHint'           => __( 'For staff only, for example “Bank holiday”.', 'logicweft-bakery' ),
			'remove'               => __( 'Remove', 'logicweft-bakery' ),
			'saveClosure'          => __( 'Save closed days', 'logicweft-bakery' ),
			'showPast'             => __( 'Show the last 90 days too', 'logicweft-bakery' ),
			// Settings.
			/* translators: %s: the lines that are not valid, comma separated. */
			'badWindows'           => __( 'These are not times: %s. Write each as 10:00-12:00.', 'logicweft-bakery' ),
			'days'                 => __( 'days', 'logicweft-bakery' ),
			'dispatchActive'       => __( 'LogicWeft Dispatch is active on this site too. Both plugins ask for a date at checkout, so customers are asked twice. Use one of them for the checkout date.', 'logicweft-bakery' ),
			'dispatchActiveTitle'  => __( 'Two plugins ask for a date at checkout', 'logicweft-bakery' ),
			'hours'                => __( 'hours', 'logicweft-bakery' ),
			'noSettings'           => __( 'Nothing to set on this tab.', 'logicweft-bakery' ),
			'noticeAmount'         => __( 'Notice', 'logicweft-bakery' ),
			'noticeUnit'           => __( 'Hours or days', 'logicweft-bakery' ),
			'noWeekdays'           => __( 'With no day ticked, every day is saved as open.', 'logicweft-bakery' ),
			'saveSettings'         => __( 'Save settings', 'logicweft-bakery' ),
			'settingsSaved'        => __( 'Settings saved.', 'logicweft-bakery' ),
			'settingsTabs'         => __( 'Settings sections', 'logicweft-bakery' ),
			/* translators: %d: number of changed settings. */
			'unsaved'              => __( '%d unsaved changes', 'logicweft-bakery' ),
		);
	}
}
