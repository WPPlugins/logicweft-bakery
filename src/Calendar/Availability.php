<?php
/**
 * Which dates a cart can be due on.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Calendar;

use LogicWeft\Bakery\Capacity\Clock;
use LogicWeft\Bakery\Capacity\DayLoad;
use LogicWeft\Bakery\Domain\ClosureReader;
use LogicWeft\Bakery\Domain\DatePolicy;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\DueDate;
use LogicWeft\Bakery\Domain\Hold;
use LogicWeft\Bakery\Settings\Settings;
use WC_Cart;

/**
 * The dates the picker shows, each `open`, `too_soon`, `closed` or `full` (docs/rest.md `DateCard`):
 *
 * - Domain\DatePolicy, built from the settings and the closures of the range (one query through the
 *   Domain\ClosureReader), says `open`, `too_soon` or `closed`;
 * - an open date becomes `full` when the demand does not fit under a limit that day, counting booked units and
 *   live holds (one query, Capacity\DayLoad::loads()) but not the cart's own hold;
 * - `lwbakery_available_dates` may then change states.
 *
 * Both checkouts and the hold take a date only when it is `open` in this list.
 */
final class Availability {

	/**
	 * Where closures are read from.
	 *
	 * @var ClosureReader|null
	 */
	private static ?ClosureReader $reader = null;

	/**
	 * Constructor.
	 *
	 * @param DayLoad $guard Capacity guard, for the load of the range.
	 */
	public function __construct( private readonly DayLoad $guard = new DayLoad() ) {
	}

	/**
	 * Sets where closures are read from (the closures repository, when the plugin boots).
	 *
	 * @param ClosureReader $reader Reader.
	 */
	public static function use_closures( ClosureReader $reader ): void {
		self::$reader = $reader;
	}

	/**
	 * Where closures are read from: what use_closures() set, else a reader with no closures.
	 */
	public static function closures(): ClosureReader {
		return self::$reader ?? new NoClosures();
	}

	/**
	 * The date policy for the dates from $from to $to: the settings and the closures that touch the range.
	 *
	 * @param string   $from       First day, `Y-m-d`.
	 * @param string   $to         Last day, `Y-m-d`.
	 * @param int|null $days_ahead Days after today the policy reaches; the `days_ahead` setting when null.
	 */
	public static function policy( string $from, string $to, ?int $days_ahead = null ): DatePolicy {
		return new DatePolicy(
			wp_timezone(),
			(string) Settings::get( Settings::DAY_STARTS_AT ),
			array_map( 'intval', (array) Settings::get( Settings::OPEN_WEEKDAYS ) ),
			$days_ahead ?? (int) Settings::get( Settings::DAYS_AHEAD ),
			self::closures()->between( $from, $to )
		);
	}

	/**
	 * Every date from today to `days_ahead` days later with its state for a demand.
	 *
	 * @param Demand       $demand         What the cart needs on its date (empty: nothing is ever full).
	 * @param int          $notice_minutes The cart's notice.
	 * @param string       $method         `pickup` or `delivery`.
	 * @param WC_Cart|null $cart           The customer's cart; null on staff screens.
	 * @param Hold|null    $own            The cart's own hold, whose units do not count against it.
	 * @return DueDate[]
	 */
	public function dates( Demand $demand, int $notice_minutes, string $method, ?WC_Cart $cart = null, ?Hold $own = null ): array {
		$now    = Clock::now();
		$today  = Day::of( $now, wp_timezone() );
		$last   = Day::add( $today, max( 0, min( DatePolicy::MAX_DAYS_AHEAD, (int) Settings::get( Settings::DAYS_AHEAD ) ) ) );
		$dates  = self::policy( $today, $last )->dates( $now, $notice_minutes );
		$needs  = $demand->to_array();
		$loads  = array() === $needs ? array() : $this->guard->loads( $today, $last );
		$stored = array();
		foreach ( array_keys( $needs ) as $product_id ) {
			$stored[ $product_id ] = DayLoad::stored_limit( $product_id );
		}
		$mine = null !== $own && ! $own->expired( $now ) ? $own : null;
		foreach ( $dates as $i => $date ) {
			if ( ! $date->is_open() ) {
				continue;
			}
			$load = $loads[ $date->day ] ?? array();
			foreach ( $needs as $product_id => $units ) {
				$limit = DayLoad::filtered_limit( $stored[ $product_id ], $product_id, $date->day );
				if ( 0 === $limit ) {
					continue;
				}
				$taken = ( $load[ $product_id ]['booked'] ?? 0 ) + ( $load[ $product_id ]['held'] ?? 0 );
				if ( null !== $mine && $mine->day_local === $date->day ) {
					$taken = max( 0, $taken - $mine->demand->quantity( $product_id ) );
				}
				if ( $taken + $units > $limit ) {
					$dates[ $i ] = $date->with_state( DueDate::FULL );
					break;
				}
			}
		}
		/**
		 * The dates a cart can be due on. Return the same days and change only their states, with
		 * `$date->with_state()`: `open`, `too_soon`, `closed` or `full`. The hold and both checkouts use this list,
		 * so a date closed here cannot be chosen.
		 *
		 * @since 0.1.0
		 * @param DueDate[]    $dates  Every date from today to `days_ahead` days later.
		 * @param WC_Cart|null $cart   The customer's cart; null on staff screens.
		 * @param string       $method `pickup` or `delivery`.
		 */
		$filtered = apply_filters( 'lwbakery_available_dates', $dates, $cart, $method ); // Hooks::AVAILABLE_DATES.
		return self::same_days( $dates, $filtered );
	}

	/**
	 * The state of one date for a demand: its state in dates(), or `closed` for a date the list does not have.
	 *
	 * @param string       $day_local      Store-local `Y-m-d`.
	 * @param Demand       $demand         What the cart needs.
	 * @param int          $notice_minutes The cart's notice.
	 * @param string       $method         `pickup` or `delivery`.
	 * @param WC_Cart|null $cart           The customer's cart; null on staff screens.
	 * @param Hold|null    $own            The cart's own hold.
	 */
	public function state( string $day_local, Demand $demand, int $notice_minutes, string $method, ?WC_Cart $cart = null, ?Hold $own = null ): string {
		foreach ( $this->dates( $demand, $notice_minutes, $method, $cart, $own ) as $date ) {
			if ( $date->day === $day_local ) {
				return $date->state;
			}
		}
		return DueDate::CLOSED;
	}

	/**
	 * Whether staff may not put an order on a date: a closed weekday, inside a closure, or closed by
	 * `lwbakery_available_dates`. The customer's notice and the `days_ahead` setting do not apply to staff, and
	 * whether the date is full is the capacity guard's answer.
	 *
	 * @param string $day_local Store-local `Y-m-d`, today or later.
	 * @param string $method    `pickup` or `delivery`.
	 */
	public function closed_for_staff( string $day_local, string $method ): bool {
		if ( self::policy( $day_local, $day_local, DatePolicy::MAX_DAYS_AHEAD )->is_closed( $day_local ) ) {
			return true;
		}
		foreach ( $this->dates( Demand::none(), 0, $method ) as $date ) {
			if ( $date->day === $day_local ) {
				return DueDate::CLOSED === $date->state;
			}
		}
		return false;
	}

	/**
	 * The first open date of a list, or null.
	 *
	 * @param DueDate[] $dates Dates.
	 */
	public static function earliest( array $dates ): ?string {
		foreach ( $dates as $date ) {
			if ( $date->is_open() ) {
				return $date->day;
			}
		}
		return null;
	}

	/**
	 * The filter's answer brought back to the days it was given: a day keeps its place, and its state is the
	 * returned one when the filter returned that day as a DueDate.
	 *
	 * @param DueDate[] $dates    The dates given to the filter.
	 * @param mixed     $filtered What it returned.
	 * @return DueDate[]
	 */
	private static function same_days( array $dates, $filtered ): array {
		if ( $filtered === $dates || ! is_array( $filtered ) ) {
			return $dates;
		}
		$states = array();
		foreach ( $filtered as $date ) {
			if ( $date instanceof DueDate ) {
				$states[ $date->day ] = $date->state;
			}
		}
		foreach ( $dates as $i => $date ) {
			if ( isset( $states[ $date->day ] ) && $states[ $date->day ] !== $date->state ) {
				$dates[ $i ] = $date->with_state( $states[ $date->day ] );
			}
		}
		return $dates;
	}
}
