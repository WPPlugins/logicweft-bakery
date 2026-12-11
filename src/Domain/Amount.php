<?php
/**
 * Prices as decimal strings.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use Throwable;
use LogicWeft\Bakery\Vendor\WcOpsCore\Money\Money;

/**
 * An option's price is a plain decimal string in the store currency, never a float: zero or more, at most four
 * decimals, written without trailing zeros ("2.5", "12", "0"). Arithmetic goes through the shared Money class.
 * Pure.
 */
final class Amount {

	/**
	 * The highest price an option may add.
	 */
	public const MAX = '999999.9999';

	/**
	 * The stored form of a price someone typed or the database returned ("2.50", "2,5", 3, "2.5000"), or null when
	 * it is not a price from 0 to MAX with at most four decimals.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function parse( mixed $value ): ?string {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$raw = str_replace( ',', '.', trim( $value ) );
		if ( 1 !== preg_match( '/^\d{1,7}(\.\d{1,4})?$/', $raw ) ) {
			return null;
		}
		try {
			$money = Money::of( $raw );
			if ( $money->compare( Money::of( self::MAX ) ) > 0 ) {
				return null;
			}
			return self::plain( $money );
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/**
	 * A stored price, or "0" when the value is not one.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function of( mixed $value ): string {
		return self::parse( $value ) ?? '0';
	}

	/**
	 * The sum of stored prices.
	 *
	 * @param string[] $amounts Stored prices.
	 */
	public static function sum( array $amounts ): string {
		$total = Money::zero();
		foreach ( $amounts as $amount ) {
			$total = $total->plus( Money::of( self::of( $amount ) ) );
		}
		return self::plain( $total );
	}

	/**
	 * Whether a stored price is zero.
	 *
	 * @param string $amount Stored price.
	 */
	public static function is_zero( string $amount ): bool {
		return '0' === self::of( $amount );
	}

	/**
	 * Money as a decimal string without trailing zeros.
	 *
	 * @param Money $money Amount.
	 */
	private static function plain( Money $money ): string {
		$decimal = $money->to_decimal( Money::SCALE );
		return str_contains( $decimal, '.' ) ? rtrim( rtrim( $decimal, '0' ), '.' ) : $decimal;
	}
}
