<?php
/**
 * Plugin settings.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Settings;

use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Domain\TimeWindow;

/**
 * Every setting with its default, in one autoloaded option (`lwbakery_settings`, a few hundred bytes). The field
 * list is a schema: the settings screen renders every field and the REST settings route validates against it, so
 * every option has a screen. Other plugins add fields with the `lwbakery_settings_schema` filter and tabs with
 * `lwbakery_settings_tabs`.
 *
 * A product's own notice period, daily limit and option groups are product meta (Domain\ProductMeta); the values
 * here apply to the whole bakery or to products that set none.
 */
final class Settings {

	public const OPTION = 'lwbakery_settings';

	// General.
	public const ALL_MADE_TO_ORDER        = 'all_made_to_order';
	public const PUBLIC_RATE_LIMIT        = 'public_rate_limit';
	public const DELETE_DATA_ON_UNINSTALL = 'delete_data_on_uninstall';
	// Dates and limits.
	public const DEFAULT_NOTICE_MINUTES = 'default_notice_minutes';
	public const DAY_STARTS_AT          = 'day_starts_at';
	public const DAYS_AHEAD             = 'days_ahead';
	public const OPEN_WEEKDAYS          = 'open_weekdays';
	public const DAILY_LIMIT            = 'daily_limit';
	public const HOLD_MINUTES           = 'hold_minutes';
	public const BOOKED_STATUSES        = 'booked_statuses';
	// Time windows.
	public const PICKUP_WINDOWS   = 'pickup_windows';
	public const DELIVERY_WINDOWS = 'delivery_windows';
	// Operator App.
	public const APP_SLUG             = 'app_slug';
	public const NEW_ORDER_SOUND      = 'new_order_sound';
	public const COMPLETE_ON_HANDOVER = 'complete_on_handover';

	/**
	 * WooCommerce order statuses (without "wc-") in which an order keeps its places on its date.
	 */
	public const BOOKABLE_STATUSES = array( 'processing', 'completed', 'on-hold' );

	/**
	 * Weekdays as PHP's `w`: 0 = Sunday … 6 = Saturday.
	 */
	public const WEEKDAYS = array( 0, 1, 2, 3, 4, 5, 6 );

	/**
	 * Most time windows per method.
	 */
	public const MAX_WINDOWS = 24;

	/**
	 * Cached merged values for this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Tabs: id => label.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		$tabs = array(
			'general' => __( 'General', 'logicweft-bakery' ),
			'dates'   => __( 'Dates and limits', 'logicweft-bakery' ),
			'windows' => __( 'Time windows', 'logicweft-bakery' ),
			'app'     => __( 'Operator App', 'logicweft-bakery' ),
		);
		/**
		 * Settings tabs. A plugin that adds settings fields puts them on one of these tabs or adds its own here.
		 *
		 * @since 0.1.0
		 * @param array<string, string> $tabs Tab id => label.
		 */
		return (array) apply_filters( 'lwbakery_settings_tabs', $tabs ); // Hooks::SETTINGS_TABS.
	}

	/**
	 * The field schema without labels: key => {type, default, tab, min?, max?, choices?}. Pure, so defaults and
	 * sanitizing are unit tested without translations. Times are store-local `H:i`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function core_fields(): array {
		return array(
			self::ALL_MADE_TO_ORDER        => array(
				'type'    => 'bool',
				'default' => false,
				'tab'     => 'general',
			),
			self::PUBLIC_RATE_LIMIT        => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 0,
				'max'     => 1000,
				'tab'     => 'general',
			),
			self::DELETE_DATA_ON_UNINSTALL => array(
				'type'    => 'bool',
				'default' => false,
				'tab'     => 'general',
			),
			self::DEFAULT_NOTICE_MINUTES   => array(
				'type'    => 'int',
				'default' => 2880,
				'min'     => 0,
				'max'     => ProductRule::MAX_NOTICE_MINUTES,
				'tab'     => 'dates',
			),
			self::DAY_STARTS_AT            => array(
				'type'    => 'time',
				'default' => '09:00',
				'tab'     => 'dates',
			),
			self::DAYS_AHEAD               => array(
				'type'    => 'int',
				'default' => 90,
				'min'     => 1,
				'max'     => 365,
				'tab'     => 'dates',
			),
			self::OPEN_WEEKDAYS            => array(
				'type'    => 'weekdays',
				'default' => self::WEEKDAYS,
				'tab'     => 'dates',
			),
			self::DAILY_LIMIT              => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => ProductRule::MAX_DAILY_LIMIT,
				'tab'     => 'dates',
			),
			self::HOLD_MINUTES             => array(
				'type'    => 'int',
				'default' => 15,
				'min'     => 5,
				'max'     => 60,
				'tab'     => 'dates',
			),
			self::BOOKED_STATUSES          => array(
				'type'    => 'multi',
				'default' => self::BOOKABLE_STATUSES,
				'choices' => self::BOOKABLE_STATUSES,
				'tab'     => 'dates',
			),
			self::PICKUP_WINDOWS           => array(
				'type'    => 'windows',
				'default' => array(),
				'max'     => self::MAX_WINDOWS,
				'tab'     => 'windows',
			),
			self::DELIVERY_WINDOWS         => array(
				'type'    => 'windows',
				'default' => array(),
				'max'     => self::MAX_WINDOWS,
				'tab'     => 'windows',
			),
			self::APP_SLUG                 => array(
				'type'    => 'slug',
				'default' => 'bakery-app',
				'tab'     => 'app',
			),
			self::NEW_ORDER_SOUND          => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'app',
			),
			self::COMPLETE_ON_HANDOVER     => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'app',
			),
		);
	}

	/**
	 * The full schema: core fields plus fields other plugins add.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		/**
		 * Settings fields, the same shape as Settings::core_fields(). Add fields under your own keys; changing a
		 * core field's type or default is not supported.
		 *
		 * @since 0.1.0
		 * @param array<string, array<string, mixed>> $fields Key => field.
		 */
		$fields = apply_filters( 'lwbakery_settings_schema', self::core_fields() ); // Hooks::SETTINGS_SCHEMA.
		return (array) $fields;
	}

	/**
	 * Defaults keyed by setting.
	 *
	 * @param array<string, array<string, mixed>>|null $fields Schema; the full schema when null.
	 * @return array<string, mixed>
	 */
	public static function defaults( ?array $fields = null ): array {
		$fields ??= self::fields();
		return array_map( static fn( array $f ) => $f['default'], $fields );
	}

	/**
	 * One setting's value (stored, else default); null for an unknown key.
	 *
	 * @param string $key Setting.
	 * @return mixed
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Every value, stored over defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::fields() ) : array() );
		}
		return self::$cache;
	}

	/**
	 * Saves some values after sanitizing each by its schema; unknown keys are dropped.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed> Everything as now stored.
	 */
	public static function update( array $values ): array {
		$fields = self::fields();
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $values as $key => $value ) {
			if ( isset( $fields[ $key ] ) ) {
				$stored[ $key ] = self::sanitize( $fields[ $key ], $value );
			}
		}
		update_option( self::OPTION, $stored, true );
		self::$cache = null;
		return self::all();
	}

	/**
	 * Sanitizes one value by its field. Pure apart from WordPress's sanitizers.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Raw value.
	 * @return mixed
	 */
	public static function sanitize( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'bool':
				return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
			case 'int':
				$int = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				return max( (int) ( $field['min'] ?? PHP_INT_MIN ), min( (int) ( $field['max'] ?? PHP_INT_MAX ), $int ) );
			case 'slug':
				$slug = sanitize_title( is_scalar( $value ) ? (string) $value : '' );
				return '' === $slug ? $field['default'] : substr( $slug, 0, 60 );
			case 'choice':
				return in_array( $value, (array) $field['choices'], true ) ? $value : $field['default'];
			case 'multi':
				$picked = is_array( $value ) ? $value : array();
				return array_values( array_filter( (array) $field['choices'], static fn( $choice ): bool => in_array( $choice, $picked, true ) ) );
			case 'time':
				$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' === $raw && ! empty( $field['empty'] ) ) {
					return '';
				}
				return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $raw ) ? $raw : $field['default'];
			case 'weekdays':
				return self::weekdays( $field, $value );
			case 'windows':
				$lines = is_array( $value ) ? $value : preg_split( '/\R/', is_scalar( $value ) ? (string) $value : '' );
				return array_slice( TimeWindow::from_lines( (array) $lines ), 0, (int) ( $field['max'] ?? self::MAX_WINDOWS ) );
			case 'lines':
				$lines = is_array( $value ) ? $value : preg_split( '/\R/', is_scalar( $value ) ? (string) $value : '' );
				$lines = array_values( array_filter( array_map( static fn( $l ) => substr( sanitize_text_field( is_scalar( $l ) ? (string) $l : '' ), 0, 190 ), (array) $lines ), static fn( string $l ): bool => '' !== $l ) );
				return array_slice( array_values( array_unique( $lines ) ), 0, (int) ( $field['max'] ?? 50 ) );
			case 'textarea':
				return substr( sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' ), 0, (int) ( $field['max'] ?? 1000 ) );
			default:
				return substr( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), 0, 500 );
		}
	}

	/**
	 * Drops the per-request cache (tests, and after another writer changed the option).
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Weekday numbers (0 = Sunday … 6 = Saturday), each once, in order. A bakery open on no day could take no
	 * order, so an empty or unreadable list becomes the default.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Raw value: numbers or numeric strings.
	 * @return int[]
	 */
	private static function weekdays( array $field, $value ): array {
		$days = array();
		foreach ( is_array( $value ) ? $value : array() as $day ) {
			if ( ( is_int( $day ) || ( is_string( $day ) && 1 === preg_match( '/^[0-6]$/', $day ) ) ) && in_array( (int) $day, self::WEEKDAYS, true ) ) {
				$days[ (int) $day ] = (int) $day;
			}
		}
		ksort( $days );
		return array() === $days ? (array) $field['default'] : array_values( $days );
	}
}
