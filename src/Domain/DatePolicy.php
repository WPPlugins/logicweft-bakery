<?php
/**
 * Which dates a cart may be due on.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Generates the dates the picker shows, from today to `days_ahead` days later, in the store's time zone
 * (docs/spec.md "Notice"). A date D is:
 *
 * - `closed` when its weekday is not an open weekday or a closure covers it;
 * - else `too_soon` when D at `day_starts_at` comes before now plus the notice. Notice is elapsed minutes, so with
 *   48 hours' notice and a 09:00 start, Friday can be ordered up to and including Wednesday 09:00:00;
 * - else `open`.
 *
 * Whether an open date still has room is not decided here: the availability service marks such dates `full`.
 * A `day_starts_at` that does not exist on a day (clocks going forward) is that day's first valid minute after the
 * gap; one that happens twice (clocks going back) is the first of the two. Pure: no WordPress, no clock.
 */
final class DatePolicy {

	/**
	 * The furthest date the picker may show, in days from today.
	 */
	public const MAX_DAYS_AHEAD = 365;

	/**
	 * Open weekdays as a set: weekday (0 = Sunday … 6 = Saturday) => true.
	 *
	 * @var array<int, bool>
	 */
	private readonly array $open;

	/**
	 * Hour and minute the bakery's day starts.
	 *
	 * @var string
	 */
	private readonly string $day_starts_at;

	/**
	 * Days from today to the last date shown.
	 *
	 * @var int
	 */
	private readonly int $days_ahead;

	/**
	 * Closed periods.
	 *
	 * @var Closure[]
	 */
	private readonly array $closures;

	/**
	 * Creates the policy from the store's settings and closures.
	 *
	 * @param DateTimeZone $timezone      The store's time zone (`wp_timezone()`).
	 * @param string       $day_starts_at Store-local `HH:MM` (setting `day_starts_at`).
	 * @param int[]        $open_weekdays Open weekdays, 0 = Sunday … 6 = Saturday (setting `open_weekdays`).
	 * @param int          $days_ahead    How many days after today the last date is (setting `days_ahead`); kept
	 *                                    between 0 and MAX_DAYS_AHEAD.
	 * @param Closure[]    $closures      Closures that may cover the dates.
	 * @throws InvalidArgumentException When $day_starts_at is not a time of day.
	 */
	public function __construct(
		private readonly DateTimeZone $timezone,
		string $day_starts_at = '09:00',
		array $open_weekdays = array( 0, 1, 2, 3, 4, 5, 6 ),
		int $days_ahead = 90,
		array $closures = array(),
	) {
		if ( 1 !== preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $day_starts_at ) ) {
			throw new InvalidArgumentException( 'The day starts at a time written HH:MM.' );
		}
		$open = array();
		foreach ( $open_weekdays as $weekday ) {
			if ( is_int( $weekday ) && $weekday >= 0 && $weekday <= 6 ) {
				$open[ $weekday ] = true;
			}
		}
		$this->open          = $open;
		$this->day_starts_at = $day_starts_at;
		$this->days_ahead    = max( 0, min( self::MAX_DAYS_AHEAD, $days_ahead ) );
		$this->closures      = array_values( array_filter( $closures, static fn( $closure ): bool => $closure instanceof Closure ) );
	}

	/**
	 * Today in the store's time zone.
	 *
	 * @param DateTimeImmutable $now Now.
	 */
	public function today( DateTimeImmutable $now ): string {
		return Day::of( $now, $this->timezone );
	}

	/**
	 * The last date the picker shows.
	 *
	 * @param DateTimeImmutable $now Now.
	 */
	public function last_day( DateTimeImmutable $now ): string {
		return Day::add( $this->today( $now ), $this->days_ahead );
	}

	/**
	 * The moment a day starts for the bakery: `day_starts_at` on that day in the store's time zone.
	 *
	 * @param string $day Store-local `Y-m-d`.
	 * @throws InvalidArgumentException When $day is not a calendar day.
	 */
	public function day_start( string $day ): DateTimeImmutable {
		if ( ! Day::valid( $day ) ) {
			throw new InvalidArgumentException( 'A due date is a calendar day written Y-m-d.' );
		}
		// The wall-clock time as if it were UTC; the moment is that minus the zone's offset on the day.
		$wall = ( new DateTimeImmutable( $day . ' ' . $this->day_starts_at . ':00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		/**
		 * A zone that is a fixed offset ("+05:30") has no transitions and gives false.
		 *
		 * @var array<int, array<string, mixed>>|false $transitions
		 */
		$transitions = $this->timezone->getTransitions( $wall - 2 * 86400, $wall + 2 * 86400 );
		$transitions = is_array( $transitions ) ? $transitions : array();
		$offsets     = array() === $transitions ? array( $this->offset_at( $wall ) ) : array_unique( array_map( 'intval', array_column( $transitions, 'offset' ) ) );

		// The time exists once (a normal day) or twice (clocks going back): take the first moment that shows it.
		$moment = null;
		foreach ( $offsets as $offset ) {
			$candidate = $wall - $offset;
			if ( $this->offset_at( $candidate ) === $offset && ( null === $moment || $candidate < $moment ) ) {
				$moment = $candidate;
			}
		}

		// The time does not exist (clocks going forward): take the moment the clocks changed.
		if ( null === $moment ) {
			$count = count( $transitions );
			for ( $i = 1; $i < $count; $i++ ) {
				$change = (int) $transitions[ $i ]['ts'];
				if ( $change + (int) $transitions[ $i - 1 ]['offset'] <= $wall && $wall < $change + (int) $transitions[ $i ]['offset'] ) {
					$moment = $change;
					break;
				}
			}
		}
		if ( null === $moment ) {
			return new DateTimeImmutable( $day . ' ' . $this->day_starts_at . ':00', $this->timezone );
		}
		return ( new DateTimeImmutable( '@' . $moment ) )->setTimezone( $this->timezone );
	}

	/**
	 * The zone's offset from UTC, in seconds, at a moment.
	 *
	 * @param int $timestamp Unix time.
	 */
	private function offset_at( int $timestamp ): int {
		return $this->timezone->getOffset( new DateTimeImmutable( '@' . $timestamp ) );
	}

	/**
	 * Whether the bakery is closed on a day: not an open weekday, or inside a closure.
	 *
	 * @param string $day Store-local `Y-m-d`.
	 */
	public function is_closed( string $day ): bool {
		if ( ! isset( $this->open[ Day::weekday( $day ) ] ) ) {
			return true;
		}
		foreach ( $this->closures as $closure ) {
			if ( $closure->covers( $day ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a day is far enough away for a notice: the day starts at or after now plus the notice.
	 *
	 * @param string            $day            Store-local `Y-m-d`.
	 * @param DateTimeImmutable $now            Now.
	 * @param int               $notice_minutes The cart's notice, in minutes.
	 */
	public function has_notice( string $day, DateTimeImmutable $now, int $notice_minutes ): bool {
		return $this->day_start( $day )->getTimestamp() >= $now->getTimestamp() + self::notice( $notice_minutes ) * 60;
	}

	/**
	 * What the picker says about one day: `open`, `too_soon` or `closed`. A day before today or after the last date
	 * shown is `closed`.
	 *
	 * @param string            $day            Store-local `Y-m-d`.
	 * @param DateTimeImmutable $now            Now.
	 * @param int               $notice_minutes The cart's notice, in minutes.
	 */
	public function state( string $day, DateTimeImmutable $now, int $notice_minutes ): string {
		if ( ! Day::valid( $day ) || $day < $this->today( $now ) || $day > $this->last_day( $now ) || $this->is_closed( $day ) ) {
			return DueDate::CLOSED;
		}
		return $this->has_notice( $day, $now, $notice_minutes ) ? DueDate::OPEN : DueDate::TOO_SOON;
	}

	/**
	 * Every date from today to the last date shown, in order, each `open`, `too_soon` or `closed`.
	 *
	 * @param DateTimeImmutable $now            Now.
	 * @param int               $notice_minutes The cart's notice, in minutes.
	 * @return DueDate[]
	 */
	public function dates( DateTimeImmutable $now, int $notice_minutes ): array {
		$today = $this->today( $now );
		$dates = array();
		for ( $i = 0; $i <= $this->days_ahead; $i++ ) {
			$day     = Day::add( $today, $i );
			$dates[] = new DueDate( $day, $this->state( $day, $now, $notice_minutes ) );
		}
		return $dates;
	}

	/**
	 * The earliest date that can be chosen, or null when no date shown is open.
	 *
	 * @param DateTimeImmutable $now            Now.
	 * @param int               $notice_minutes The cart's notice, in minutes.
	 */
	public function earliest( DateTimeImmutable $now, int $notice_minutes ): ?string {
		foreach ( $this->dates( $now, $notice_minutes ) as $date ) {
			if ( $date->is_open() ) {
				return $date->day;
			}
		}
		return null;
	}

	/**
	 * A notice inside its bounds.
	 *
	 * @param int $minutes Minutes.
	 */
	private static function notice( int $minutes ): int {
		return max( 0, min( ProductRule::MAX_NOTICE_MINUTES, $minutes ) );
	}
}
