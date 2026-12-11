<?php
/**
 * A product's rule as the product editor posts it.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Catalog;

use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Domain\Values;

/**
 * Turns the fields of the Bakery tab into a Domain\ProductRule, and a rule back into what the tab shows. The notice
 * is typed as a number and a unit (hours or days) and stored as minutes, at most 60 days. Numbers outside their
 * bounds are brought inside them, as a form field with a minimum and a maximum would. Pure.
 */
final class ProductRuleInput {

	public const HOURS = 'hours';
	public const DAYS  = 'days';

	/**
	 * Minutes in one unit.
	 */
	private const MINUTES = array(
		self::HOURS => 60,
		self::DAYS  => 1440,
	);

	/**
	 * The rule in the posted fields.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $fields     `made_to_order`, `notice_value`, `notice_unit`, `daily_limit` and
	 *                                         `option_groups` (ids in the order chosen), each already sanitized.
	 */
	public static function rule( int $product_id, array $fields ): ProductRule {
		$unit  = self::DAYS === ( $fields['notice_unit'] ?? self::HOURS ) ? self::DAYS : self::HOURS;
		$value = self::whole( $fields['notice_value'] ?? 0 );
		$limit = self::whole( $fields['daily_limit'] ?? 0 );
		return new ProductRule(
			$product_id,
			Values::bool( $fields['made_to_order'] ?? false ),
			(int) min( ProductRule::MAX_NOTICE_MINUTES, $value * self::MINUTES[ $unit ] ),
			min( ProductRule::MAX_DAILY_LIMIT, $limit ),
			ProductRule::ids( $fields['option_groups'] ?? array() ),
		);
	}

	/**
	 * Minutes as the number and unit the tab shows: whole days when they are, else hours (rounded up).
	 *
	 * @param int $minutes Notice in minutes.
	 * @return array{0: int, 1: string} The number and `hours` or `days`.
	 */
	public static function notice( int $minutes ): array {
		$minutes = max( 0, min( ProductRule::MAX_NOTICE_MINUTES, $minutes ) );
		if ( $minutes > 0 && 0 === $minutes % self::MINUTES[ self::DAYS ] ) {
			return array( intdiv( $minutes, self::MINUTES[ self::DAYS ] ), self::DAYS );
		}
		return array( (int) ceil( $minutes / self::MINUTES[ self::HOURS ] ), self::HOURS );
	}

	/**
	 * A whole number of zero or more from a posted value; anything else is 0. Very large numbers stop at a bound
	 * far above every limit, so multiplying them cannot overflow.
	 *
	 * @param mixed $value Posted value.
	 */
	private static function whole( mixed $value ): int {
		if ( is_string( $value ) ) {
			$value = trim( $value );
			$value = 1 === preg_match( '/^\d{1,9}$/', $value ) ? (int) $value : ( 1 === preg_match( '/^\d+$/', $value ) ? 999999999 : 0 );
		}
		return is_int( $value ) ? max( 0, min( 999999999, $value ) ) : 0;
	}
}
