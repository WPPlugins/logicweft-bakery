<?php
/**
 * Time windows for pickup and delivery.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * A time window is a store-local range written `HH:MM-HH:MM` (24-hour clock, a plain hyphen), for example
 * `10:00-12:00`. That one form is what the settings store (one window per line), what a hold and an order keep
 * (OrderMeta::TIME_WINDOW; "" for none) and what the REST API sends and takes. label() is the form people read.
 * A window says when the customer collects or receives the order; it carries no capacity. Pure.
 */
final class TimeWindow {

	/**
	 * Longest stored window (the `time_window` column is VARCHAR(32)).
	 */
	public const LENGTH = 11;

	/**
	 * The stored form of what someone typed ("9:00 - 12.30", "09:00–12:30"), or null when it is not a range that
	 * starts before it ends.
	 *
	 * @param string $raw Typed value.
	 */
	public static function normalise( string $raw ): ?string {
		if ( 1 !== preg_match( '/^\s*(\d{1,2})[:.](\d{2})\s*(?:-|\x{2013}|\x{2014})\s*(\d{1,2})[:.](\d{2})\s*$/u', $raw, $m ) ) {
			return null;
		}
		$start = (int) $m[1] * 60 + (int) $m[2];
		$end   = (int) $m[3] * 60 + (int) $m[4];
		if ( (int) $m[1] > 23 || (int) $m[3] > 23 || (int) $m[2] > 59 || (int) $m[4] > 59 || $start >= $end ) {
			return null;
		}
		return sprintf( '%02d:%02d-%02d:%02d', (int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4] );
	}

	/**
	 * Whether a value is already in the stored form.
	 *
	 * @param string $window Value.
	 */
	public static function valid( string $window ): bool {
		return self::normalise( $window ) === $window;
	}

	/**
	 * The window as people read it, with an en dash: `10:00–12:00`. Anything that is not a window comes back as it is.
	 *
	 * @param string $window Stored window.
	 */
	public static function label( string $window ): string {
		return self::valid( $window ) ? str_replace( '-', "\u{2013}", $window ) : $window;
	}

	/**
	 * The windows in a list of typed lines: valid ones only, each once, earliest first.
	 *
	 * @param array<int|string, mixed> $lines Typed lines.
	 * @return string[]
	 */
	public static function from_lines( array $lines ): array {
		$windows = array();
		foreach ( $lines as $line ) {
			$window = is_string( $line ) ? self::normalise( $line ) : null;
			if ( null !== $window ) {
				$windows[ $window ] = $window;
			}
		}
		ksort( $windows, SORT_STRING );
		return array_values( $windows );
	}
}
