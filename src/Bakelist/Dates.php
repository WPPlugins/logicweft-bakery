<?php
/**
 * Store-local days and moments for the staff screens.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Settings\Settings;

/**
 * Today on the store's calendar, stored UTC times as the moments docs/rest.md sends (ISO 8601 with the store's
 * offset), and a day in the site's date format for print views.
 */
final class Dates {

	/**
	 * Today's date in the store's time zone, `Y-m-d`.
	 */
	public static function today(): string {
		return Day::of( new DateTimeImmutable( 'now' ), wp_timezone() );
	}

	/**
	 * The current UTC time as stored in order meta and tables.
	 */
	public static function now_utc(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * A stored UTC time as an ISO 8601 moment with the store's offset, or null when it is empty or unreadable.
	 *
	 * @param string $utc `Y-m-d H:i:s` in UTC.
	 */
	public static function moment( string $utc ): ?string {
		if ( '' === $utc ) {
			return null;
		}
		$at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $utc, new DateTimeZone( 'UTC' ) );
		return false === $at ? null : $at->setTimezone( wp_timezone() )->format( DATE_ATOM );
	}

	/**
	 * A day in the site's date format with its weekday, for print views.
	 *
	 * @param string $day Store-local `Y-m-d`.
	 */
	public static function text( string $day ): string {
		$at = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, wp_timezone() );
		return false === $at ? $day : wp_date( 'l, ' . (string) get_option( 'date_format' ), $at->getTimestamp(), wp_timezone() );
	}

	/**
	 * Whether the bakery is closed on a day's weekday (setting `open_weekdays`).
	 *
	 * @param string $day Store-local `Y-m-d`.
	 */
	public static function weekday_closed( string $day ): bool {
		$open = array_map( 'intval', (array) Settings::get( Settings::OPEN_WEEKDAYS ) );
		return ! in_array( Day::weekday( $day ), $open, true );
	}
}
