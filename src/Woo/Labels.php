<?php
/**
 * Words for dates, methods and bake statuses.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\TimeWindow;

/**
 * The translated words the order pages, emails and wp-admin use for a due date, a method and a bake status.
 */
final class Labels {

	/**
	 * A due date as people read it, in the site's date format with the weekday: "Friday, 18 December 2026".
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 */
	public static function day( string $day_local ): string {
		if ( ! Day::valid( $day_local ) ) {
			return $day_local;
		}
		// A calendar day has no time zone: format its noon in UTC so no offset can move it.
		$utc  = new DateTimeZone( 'UTC' );
		$noon = new DateTimeImmutable( $day_local . ' 12:00:00', $utc );
		/* translators: A PHP date format that puts the weekday (l) before the site's date format (%s). */
		$format = sprintf( _x( 'l, %s', 'due date format', 'logicweft-bakery' ), (string) get_option( 'date_format', 'j F Y' ) );
		return (string) wp_date( $format, $noon->getTimestamp(), $utc );
	}

	/**
	 * A due date with its time window: "Friday, 18 December 2026, 10:00–12:00".
	 *
	 * @param string $day_local   Store-local `Y-m-d`.
	 * @param string $time_window `HH:MM-HH:MM`, or "".
	 */
	public static function due( string $day_local, string $time_window ): string {
		$day = self::day( $day_local );
		if ( '' === $time_window ) {
			return $day;
		}
		/* translators: 1: date, e.g. Friday, 18 December 2026. 2: time window, e.g. 10:00–12:00. */
		return sprintf( __( '%1$s, %2$s', 'logicweft-bakery' ), $day, TimeWindow::label( $time_window ) );
	}

	/**
	 * "Pickup date" or "Delivery date".
	 *
	 * @param string $method `pickup` or `delivery`.
	 */
	public static function due_title( string $method ): string {
		return Method::DELIVERY === $method ? __( 'Delivery date', 'logicweft-bakery' ) : __( 'Pickup date', 'logicweft-bakery' );
	}

	/**
	 * "Pickup" or "Delivery".
	 *
	 * @param string $method `pickup` or `delivery`.
	 */
	public static function method( string $method ): string {
		return Method::DELIVERY === $method ? __( 'Delivery', 'logicweft-bakery' ) : __( 'Pickup', 'logicweft-bakery' );
	}

	/**
	 * A bake status in words.
	 *
	 * @param string $status Domain\BakeStatus value.
	 */
	public static function status( string $status ): string {
		switch ( $status ) {
			case BakeStatus::NEW:
				return __( 'New', 'logicweft-bakery' );
			case BakeStatus::IN_PROGRESS:
				return __( 'In progress', 'logicweft-bakery' );
			case BakeStatus::READY:
				return __( 'Ready', 'logicweft-bakery' );
			case BakeStatus::COLLECTED:
				return __( 'Collected', 'logicweft-bakery' );
			case BakeStatus::DELIVERED:
				return __( 'Delivered', 'logicweft-bakery' );
			case BakeStatus::CANCELLED:
				return __( 'Cancelled', 'logicweft-bakery' );
			default:
				return $status;
		}
	}
}
