<?php
/**
 * Setup step: how the bakery sells.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup\Steps;

use LogicWeft\Bakery\Catalog\ProductRuleInput;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * The settings every date depends on: the usual notice (in hours or days, stored as minutes), when the bakery's
 * day starts, the weekdays it is open, how far ahead customers may order and the most units it makes in a day.
 * Saved through Settings, so each value passes its field's own sanitizer. Setup cannot finish without it.
 */
final class SellingStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'selling';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * Setup needs these.
	 */
	public function required(): bool {
		return true;
	}

	/**
	 * Fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array(
			'notice_value'  => array(
				'type'     => 'int',
				'min'      => 0,
				'max'      => 1440,
				'required' => true,
			),
			'notice_unit'   => array(
				'type' => 'key',
				'enum' => array( ProductRuleInput::HOURS, ProductRuleInput::DAYS ),
			),
			'day_starts_at' => array(
				'type'     => 'text',
				'max'      => 5,
				'required' => true,
			),
			'open_weekdays' => array(
				'type'  => 'list',
				'max'   => 7,
				'items' => array(
					'type' => 'int',
					'min'  => 0,
					'max'  => 6,
				),
			),
			'days_ahead'    => array(
				'type'     => 'int',
				'min'      => 1,
				'max'      => 365,
				'required' => true,
			),
			'daily_limit'   => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => ProductRule::MAX_DAILY_LIMIT,
			),
		);
	}

	/**
	 * Current values.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		[ $value, $unit ] = ProductRuleInput::notice( (int) Settings::get( Settings::DEFAULT_NOTICE_MINUTES ) );
		return array(
			'notice_value'  => $value,
			'notice_unit'   => $unit,
			'day_starts_at' => (string) Settings::get( Settings::DAY_STARTS_AT ),
			'open_weekdays' => array_map( 'intval', (array) Settings::get( Settings::OPEN_WEEKDAYS ) ),
			'days_ahead'    => (int) Settings::get( Settings::DAYS_AHEAD ),
			'daily_limit'   => (int) Settings::get( Settings::DAILY_LIMIT ),
			'timezone'      => wp_timezone_string(),
		);
	}

	/**
	 * Saves the settings.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When the day start is not a time, no weekday is open or the notice is over 60 days.
	 */
	public function save( AuditContext $context, array $data ): void {
		$rule = ProductRuleInput::rule(
			0,
			array(
				'notice_value' => (int) ( $data['notice_value'] ?? 0 ),
				'notice_unit'  => (string) ( $data['notice_unit'] ?? ProductRuleInput::HOURS ),
			)
		);
		$unit = ProductRuleInput::DAYS === ( $data['notice_unit'] ?? '' ) ? 1440 : 60;
		if ( (int) ( $data['notice_value'] ?? 0 ) * $unit > ProductRule::MAX_NOTICE_MINUTES ) {
			self::refuse( 'notice_value', 'range' );
		}
		$starts = (string) ( $data['day_starts_at'] ?? '' );
		if ( 1 !== preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $starts ) ) {
			self::refuse( 'day_starts_at', 'invalid' );
		}
		$days = array_values( array_unique( array_map( 'intval', (array) ( $data['open_weekdays'] ?? array() ) ) ) );
		if ( array() === $days ) {
			self::refuse( 'open_weekdays', 'required' );
		}
		Settings::update(
			array(
				Settings::DEFAULT_NOTICE_MINUTES => $rule->notice_minutes,
				Settings::DAY_STARTS_AT          => $starts,
				Settings::OPEN_WEEKDAYS          => $days,
				Settings::DAYS_AHEAD             => (int) $data['days_ahead'],
				Settings::DAILY_LIMIT            => (int) ( $data['daily_limit'] ?? 0 ),
			)
		);
	}

	/**
	 * Refuses the save for one field.
	 *
	 * @param string $field Field.
	 * @param string $code  Reason.
	 * @throws SetupRefusal Always.
	 */
	private static function refuse( string $field, string $code ): void {
		$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( $field => $code ) ) );
		throw $refusal;
	}
}
