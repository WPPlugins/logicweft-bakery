<?php
/**
 * Store-local calendar days.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Helpers for a due date: a store-local calendar day written `Y-m-d`. Days are compared as strings and counted on
 * the calendar, never through a time of day, so a daylight-saving change cannot move one. Pure.
 */
final class Day {

	/**
	 * Whether a string is a real calendar day written `Y-m-d`.
	 *
	 * @param string $day Value.
	 */
	public static function valid( string $day ): bool {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * The day an instant falls on in a time zone.
	 *
	 * @param DateTimeImmutable $at       Instant.
	 * @param DateTimeZone      $timezone The store's time zone.
	 */
	public static function of( DateTimeImmutable $at, DateTimeZone $timezone ): string {
		return $at->setTimezone( $timezone )->format( 'Y-m-d' );
	}

	/**
	 * A day some days later (or earlier, for a negative number).
	 *
	 * @param string $day  Valid day.
	 * @param int    $days Days to add.
	 */
	public static function add( string $day, int $days ): string {
		return self::utc( $day )->modify( ( $days >= 0 ? '+' : '-' ) . abs( $days ) . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Days from one day to another (negative when $to is earlier).
	 *
	 * @param string $from Valid day.
	 * @param string $to   Valid day.
	 */
	public static function diff( string $from, string $to ): int {
		return intdiv( self::utc( $to )->getTimestamp() - self::utc( $from )->getTimestamp(), 86400 );
	}

	/**
	 * The weekday of a day: 0 = Sunday … 6 = Saturday.
	 *
	 * @param string $day Valid day.
	 */
	public static function weekday( string $day ): int {
		return (int) self::utc( $day )->format( 'w' );
	}

	/**
	 * Midnight UTC of a day: a calendar position only, not a moment in the store's time zone.
	 *
	 * @param string $day Valid day.
	 */
	private static function utc( string $day ): DateTimeImmutable {
		return new DateTimeImmutable( $day . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	}
}
