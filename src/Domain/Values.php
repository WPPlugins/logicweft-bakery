<?php
/**
 * Small readers shared by the value objects.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * Strict readers for the validate() methods of the domain objects: each returns the value in its stored form, or
 * null when the value is not of that kind. Text is plain text: tags are not removed here, because nothing here is
 * output; whoever prints it escapes it. Pure.
 */
final class Values {

	/**
	 * A whole number in range, from a number or a string of digits; null otherwise.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Lowest.
	 * @param int   $max   Highest.
	 */
	public static function whole( mixed $value, int $min, int $max ): ?int {
		if ( is_int( $value ) ) {
			$number = $value;
		} elseif ( is_string( $value ) && 1 === preg_match( '/^\d{1,18}$/', trim( $value ) ) ) {
			$number = (int) trim( $value );
		} else {
			return null;
		}
		return $number >= $min && $number <= $max ? $number : null;
	}

	/**
	 * True for true, 1, "1", "true", "yes" and "on"; false for anything else.
	 *
	 * @param mixed $value Value.
	 */
	public static function bool( mixed $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * One line of plain text: valid UTF-8 with control characters removed, every run of white space (line breaks
	 * included) turned into one space, and the ends trimmed. Null when the value is not a string or not valid UTF-8.
	 *
	 * @param mixed $value Value.
	 */
	public static function text( mixed $value ): ?string {
		if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
			return null;
		}
		$text = (string) preg_replace( '/[\x00-\x08\x0E-\x1F\x7F]/u', '', $value );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Characters (not bytes) in valid UTF-8 text.
	 *
	 * @param string $text Text.
	 */
	public static function length( string $text ): int {
		return (int) preg_match_all( '/./us', $text );
	}
}
