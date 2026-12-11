<?php
/**
 * Words for the settings schema.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options\Admin;

use LogicWeft\Bakery\Settings\Settings;

/**
 * Labels, help text and choice labels for every core setting, so the Settings screen renders the schema with
 * translated words (docs/rest.md `SettingField`). A field another plugin adds may carry its own `label`, `help`
 * and `choice_labels`; otherwise its key is shown in sentence case.
 */
final class SettingsLabels {

	/**
	 * One field for the Settings screen.
	 *
	 * @param string               $key   Setting key.
	 * @param array<string, mixed> $field Schema field.
	 * @return array{key: string, type: string, tab: string, default: mixed, label: string, help: string, min: int|null, max: int|null, choices: array<int, array{value: string, label: string}>}
	 */
	public static function describe( string $key, array $field ): array {
		$words   = self::core()[ $key ] ?? array();
		$labels  = (array) ( $field['choice_labels'] ?? array() ) + self::choices();
		$choices = array();
		foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
			$choice    = (string) $choice;
			$choices[] = array(
				'value' => $choice,
				'label' => (string) ( $labels[ $choice ] ?? ucfirst( str_replace( array( '_', '-' ), ' ', $choice ) ) ),
			);
		}
		return array(
			'key'     => $key,
			'type'    => (string) ( $field['type'] ?? 'text' ),
			'tab'     => (string) ( $field['tab'] ?? 'general' ),
			'default' => $field['default'] ?? null,
			'label'   => (string) ( $field['label'] ?? $words[0] ?? ucfirst( str_replace( '_', ' ', $key ) ) ),
			'help'    => (string) ( $field['help'] ?? $words[1] ?? '' ),
			'min'     => isset( $field['min'] ) ? (int) $field['min'] : null,
			'max'     => isset( $field['max'] ) ? (int) $field['max'] : null,
			'choices' => $choices,
		);
	}

	/**
	 * Core fields: key => [label, help].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function core(): array {
		return array(
			Settings::ALL_MADE_TO_ORDER        => array( __( 'Every product is made to order', 'logicweft-bakery' ), __( 'Every order needs a pickup or delivery date. When this is off, only products marked “Made to order” in the product editor need one.', 'logicweft-bakery' ) ),
			Settings::PUBLIC_RATE_LIMIT        => array( __( 'Date requests per visitor (10 minutes)', 'logicweft-bakery' ), __( 'Protects the checkout from abuse. 0 turns the limit off.', 'logicweft-bakery' ) ),
			Settings::DELETE_DATA_ON_UNINSTALL => array( __( 'Delete all data on uninstall', 'logicweft-bakery' ), __( 'Removes option groups, closed days, held dates and settings when the plugin is deleted. WooCommerce orders and products stay.', 'logicweft-bakery' ) ),
			Settings::DEFAULT_NOTICE_MINUTES   => array( __( 'Usual notice', 'logicweft-bakery' ), __( 'How long before the day starts an order must be placed, for products that set no notice of their own. Up to 60 days.', 'logicweft-bakery' ) ),
			Settings::DAY_STARTS_AT            => array( __( 'The bakery’s day starts at', 'logicweft-bakery' ), __( 'Notice is counted back from this time on the chosen date. With 48 hours’ notice and 09:00, an order for Friday must arrive by Wednesday 09:00.', 'logicweft-bakery' ) ),
			Settings::DAYS_AHEAD               => array( __( 'Days ahead customers can choose', 'logicweft-bakery' ), __( 'The last date offered, counted in days after today.', 'logicweft-bakery' ) ),
			Settings::OPEN_WEEKDAYS            => array( __( 'Days of the week you take orders for', 'logicweft-bakery' ), __( 'Customers cannot choose a date on the other days. Use Closed days for holidays.', 'logicweft-bakery' ) ),
			Settings::DAILY_LIMIT              => array( __( 'Units per day for the whole bakery', 'logicweft-bakery' ), __( 'The most made-to-order units across all products for one day. 0 means no limit. A product can also have a limit of its own.', 'logicweft-bakery' ) ),
			Settings::HOLD_MINUTES             => array( __( 'Hold a date during checkout (minutes)', 'logicweft-bakery' ), __( 'How long a chosen date stays held for the customer while they pay.', 'logicweft-bakery' ) ),
			Settings::BOOKED_STATUSES          => array( __( 'Order statuses that keep their date', 'logicweft-bakery' ), __( 'An order in one of these statuses counts toward its day’s limit.', 'logicweft-bakery' ) ),
			Settings::PICKUP_WINDOWS           => array( __( 'Pickup times', 'logicweft-bakery' ), __( 'One per line, as 10:00-12:00. Customers who collect choose one. Leave empty to ask for a date only.', 'logicweft-bakery' ) ),
			Settings::DELIVERY_WINDOWS         => array( __( 'Delivery times', 'logicweft-bakery' ), __( 'One per line, as 14:00-17:00. Customers who have their order delivered choose one. Leave empty to ask for a date only.', 'logicweft-bakery' ) ),
			Settings::APP_SLUG                 => array( __( 'Operator App address', 'logicweft-bakery' ), __( 'The part after your site address, for example bakery-app.', 'logicweft-bakery' ) ),
			Settings::NEW_ORDER_SOUND          => array( __( 'Sound on new orders', 'logicweft-bakery' ), __( 'The bake list plays a sound when an order arrives.', 'logicweft-bakery' ) ),
			Settings::COMPLETE_ON_HANDOVER     => array( __( 'Complete the order on handover', 'logicweft-bakery' ), __( 'Sets the WooCommerce order to Completed when it is collected or delivered.', 'logicweft-bakery' ) ),
		);
	}

	/**
	 * Choice labels.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		$out = array();
		foreach ( Settings::BOOKABLE_STATUSES as $status ) {
			$out[ $status ] = function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status ) : ucfirst( str_replace( '-', ' ', $status ) );
		}
		return $out;
	}
}
