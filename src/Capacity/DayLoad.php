<?php
/**
 * The capacity guard.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

use DateTimeImmutable;
use LogicException;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\Hold;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Settings\Settings;
use WC_Order;
use WC_Product;

/**
 * The only code that takes or gives back units on a date (docs/spec.md "Capacity guard"). Block and classic
 * checkout, the order sync, the admin order screen and the Operator App move all go through it.
 *
 * A date has one `wp_lwbakery_day_load` row per made-to-order product ordered for it and one for the whole bakery
 * (product 0). Every unit is counted there, whether or not its product has a limit, so a limit set or changed
 * later applies to every date at once (D-013, D-200). A take, for a date and a Demand, is one transaction:
 *
 * - the date's bakery row is locked first (`FOR UPDATE`); every command on a date starts there, so two commands on
 *   one date never interleave and never deadlock; a command on two dates locks them in date order;
 * - expired holds on the date are released, so a stale hold never refuses a customer;
 * - rows are updated in ascending product-id order, the bakery row first: `UPDATE … SET held = held + %d WHERE
 *   id = %d AND booked + held + %d <= %d` with the limit read just before (the product's daily limit, the
 *   `daily_limit` setting for the bakery, both through `lwbakery_daily_limit`); a row whose limit is 0 is counted
 *   without the condition. One update that changes no row rolls the whole take back: the date is full;
 * - the hold row is written in the same transaction. A cart that already holds something takes the new units
 *   first and gives the old ones back in the same transaction, so a change never loses both;
 * - a hold becomes a booking with `held - n, booked + n` on the same rows, for the demand the hold stored;
 * - giving units back never goes below zero;
 * - change-feed rows are written inside the transaction; `lwbakery_date_held` and `lwbakery_date_released` fire
 *   after the commit.
 *
 * Rows are created on first use with `INSERT IGNORE`, just before the transaction (D-201). Order meta is not
 * written here: Woo\OrderDates saves the order outside the transaction.
 */
final class DayLoad {

	/**
	 * The date had no room: nothing changed.
	 */
	public const REFUSED = 0;

	/**
	 * The units were taken within every limit.
	 */
	public const TAKEN = 1;

	/**
	 * The units were taken although a limit was reached (staff, on purpose; the caller audits it).
	 */
	public const OVERBOOKED = 2;

	/**
	 * Returned inside a transaction when a hold moved to a date the command has not locked: read it again.
	 */
	private const AGAIN = -1;

	/**
	 * Constructor.
	 *
	 * @param Holds $holds Hold rows.
	 */
	public function __construct( private readonly Holds $holds = new Holds() ) {
	}

	/**
	 * The limit of a product on a date, read when units are taken: the product's daily limit, or the `daily_limit`
	 * setting for the whole bakery, then `lwbakery_daily_limit`; 0 = no limit.
	 *
	 * @param int    $product_id Parent product id; 0 = the whole bakery.
	 * @param string $day_local  Store-local `Y-m-d`.
	 */
	public static function limit( int $product_id, string $day_local ): int {
		return self::filtered_limit( self::stored_limit( $product_id ), $product_id, $day_local );
	}

	/**
	 * The limit as the store set it, before `lwbakery_daily_limit`: the product's `_lwbakery_daily_limit` (the
	 * parent's for a variation), or the `daily_limit` setting for the whole bakery.
	 *
	 * @param int $product_id Parent product id; 0 = the whole bakery.
	 */
	public static function stored_limit( int $product_id ): int {
		if ( Demand::BAKERY === $product_id ) {
			return max( 0, (int) Settings::get( Settings::DAILY_LIMIT ) );
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		return $product instanceof WC_Product ? ProductRule::of( $product )->daily_limit : 0;
	}

	/**
	 * A stored limit after `lwbakery_daily_limit` for one date.
	 *
	 * @param int    $limit      Stored limit (stored_limit()).
	 * @param int    $product_id Parent product id; 0 = the whole bakery.
	 * @param string $day_local  Store-local `Y-m-d`.
	 */
	public static function filtered_limit( int $limit, int $product_id, string $day_local ): int {
		/**
		 * The most units of a product, or of the whole bakery, on one date. Read when units are taken and when the
		 * date picker works out which dates are full.
		 *
		 * @since 0.1.0
		 * @param int    $limit      Limit; 0 = no limit.
		 * @param int    $product_id Parent product id; 0 = the whole bakery.
		 * @param string $day_local  Store-local `Y-m-d`.
		 */
		$filtered = apply_filters( 'lwbakery_daily_limit', $limit, $product_id, $day_local ); // Hooks::DAILY_LIMIT.
		/**
		 * Whatever a listener returned.
		 *
		 * @var mixed $filtered
		 */
		return is_numeric( $filtered ) ? max( 0, min( ProductRule::MAX_DAILY_LIMIT, (int) $filtered ) ) : 0;
	}

	/**
	 * The limits of every row a demand takes on a date: product id => limit, the bakery's under 0.
	 *
	 * @param Demand $demand    Demand.
	 * @param string $day_local Store-local `Y-m-d`.
	 * @return array<int, int>
	 */
	public static function limits( Demand $demand, string $day_local ): array {
		$limits = array();
		foreach ( array_keys( $demand->to_array() ) as $product_id ) {
			$limits[ $product_id ] = self::limit( $product_id, $day_local );
		}
		return $limits;
	}

	/**
	 * The rows a demand needs on a date, created on first use: product id => row id, always with the bakery row.
	 * Runs before the transaction: an `INSERT IGNORE` on the unique key is safe to repeat, and inside the transaction
	 * its duplicate-key lock would deadlock two takes of the same date (D-201).
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @param Demand $demand    Demand (may be empty: only the bakery row is made).
	 * @return array<int, int>
	 * @throws DatabaseError When a row cannot be created or read.
	 */
	public function ensure( string $day_local, Demand $demand ): array {
		global $wpdb;
		$wanted = array_keys( array( Demand::BAKERY => 0 ) + $demand->to_array() );
		$ids    = $this->ids( $day_local, $wanted );
		$new    = array_values( array_diff( $wanted, array_keys( $ids ) ) );
		if ( array() === $new ) {
			return $ids;
		}
		$now = Clock::sql( Clock::now() );
		foreach ( $new as $product_id ) {
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (day_local, product_id, booked, held, version, updated_at) VALUES (%s, %d, 0, 0, 1, %s)', Tables::name( 'day_load' ), $day_local, $product_id, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
		}
		$ids = $this->ids( $day_local, $wanted );
		if ( count( $ids ) !== count( $wanted ) ) {
			throw DatabaseError::last();
		}
		return $ids;
	}

	/**
	 * Takes or keeps the units of a cart on a date and returns its hold, or null when the date is full for that
	 * demand (nothing changed then).
	 *
	 * The same date and demand again renews the hold and remembers the time window. Another date or another demand
	 * takes the new units first and gives the old ones back in the same transaction; on the same date the cart's
	 * own units do not count against it.
	 *
	 * @param string            $cart_key    Cart key (Hold::cart_key()).
	 * @param string            $day_local   Store-local `Y-m-d`.
	 * @param string            $time_window Time window as `HH:MM-HH:MM`, or "".
	 * @param Demand            $demand      The cart's demand.
	 * @param DateTimeImmutable $expires     New expiry.
	 * @throws DatabaseError On a failed query.
	 */
	public function hold( string $cart_key, string $day_local, string $time_window, Demand $demand, DateTimeImmutable $expires ): ?Hold {
		self::alone();
		$ids    = $this->ensure( $day_local, $demand );
		$limits = self::limits( $demand, $day_local );
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$seen     = $this->holds->for_cart( $cart_key );
			$released = array();
			try {
				$hold = Transaction::run(
					function () use ( $cart_key, $day_local, $time_window, $demand, $expires, $ids, $limits, $seen, &$released ) {
						$released = array();
						$locked   = $this->lock( array( $day_local, null === $seen ? '' : $seen->day_local ) );
						$current  = null === $seen ? null : $this->holds->find( $seen->id, true );
						if ( null !== $current && $current->cart_key !== $cart_key ) {
							$current = null; // Handed to an order meanwhile: the cart holds nothing now.
						}
						if ( null !== $current && ! isset( $locked[ $current->day_local ] ) ) {
							return self::AGAIN;
						}
						$released = $this->release_expired_on( $day_local, $current?->id );
						if ( null !== $current && $current->day_local === $day_local && $current->demand->equals( $demand ) ) {
							$this->holds->update( $current->id, $cart_key, $day_local, $time_window, $demand, $current->order_id, $expires );
							return $this->holds->find( $current->id );
						}
						$own = null !== $current && $current->day_local === $day_local ? $current->demand->to_array() : array();
						$this->take( $ids, $demand, 'held', $limits, $own, false );
						if ( null === $current ) {
							$id = $this->holds->insert( $cart_key, $day_local, $time_window, $demand, null, $expires );
						} else {
							$id = $current->id;
							$this->holds->update( $id, $cart_key, $day_local, $time_window, $demand, $current->order_id, $expires );
							$this->give_back( $current->day_local, $current->demand, 'held' );
							if ( $current->day_local !== $day_local ) {
								$this->changed( $current->day_local, $locked );
							}
							$released[] = array( $current, 'changed' );
						}
						$this->changed( $day_local, $locked );
						return $this->holds->find( $id );
					}
				);
			} catch ( Refused $refused ) {
				return null;
			} catch ( DatabaseError $error ) {
				if ( ! $error->duplicate() ) {
					throw $error;
				}
				continue; // The same cart took a hold in another request at this moment: read it and go on from there.
			}
			if ( self::AGAIN === $hold ) {
				continue;
			}
			$this->fire_released( $released );
			if ( $hold instanceof Hold ) {
				$this->fire_held( $hold );
				return $hold;
			}
			return null;
		}
		throw new DatabaseError( 'The hold kept moving while it was being changed.' );
	}

	/**
	 * Gives back the units a cart holds. Returns whether there were any.
	 *
	 * @param string $cart_key Cart key.
	 * @param string $reason   `changed`, `expired`, `cancelled`.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_cart( string $cart_key, string $reason = 'changed' ): bool {
		$hold = $this->holds->for_cart( $cart_key );
		return null !== $hold && $this->release_hold( $hold->id, $reason );
	}

	/**
	 * Gives back the units an order holds (not yet a booking). Returns whether there were any.
	 *
	 * @param int    $order_id Order.
	 * @param string $reason   `cancelled`, `failed`, `refunded`, `expired`, `moved`.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_order_hold( int $order_id, string $reason ): bool {
		$hold = $this->holds->for_order( $order_id );
		return null !== $hold && $this->release_hold( $hold->id, $reason );
	}

	/**
	 * Hands a cart's hold to the order checkout just created: the hold is re-keyed to the order (so the cart may
	 * hold again) and its expiry renewed. An older hold of the same order (an earlier attempt to pay) is given back.
	 * Returns the order's hold, or null when the cart holds nothing.
	 *
	 * @param string            $cart_key Cart key.
	 * @param int               $order_id Order.
	 * @param string            $salt     Key salt (wp_salt()).
	 * @param DateTimeImmutable $expires  New expiry.
	 * @throws DatabaseError On a failed query.
	 */
	public function attach( string $cart_key, int $order_id, string $salt, DateTimeImmutable $expires ): ?Hold {
		self::alone();
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$seen = $this->holds->for_cart( $cart_key );
			if ( null === $seen ) {
				return null;
			}
			$older    = $this->holds->for_order( $order_id );
			$released = array();
			$hold     = Transaction::run(
				function () use ( $seen, $older, $order_id, $salt, $expires, &$released ) {
					$released = array();
					$locked   = $this->lock( array( $seen->day_local, null === $older ? '' : $older->day_local ) );
					$current  = $this->holds->find( $seen->id, true );
					if ( null === $current ) {
						return null;
					}
					$old = null === $older || $older->id === $current->id ? null : $this->holds->find( $older->id, true );
					if ( ! isset( $locked[ $current->day_local ] ) || ( null !== $old && ! isset( $locked[ $old->day_local ] ) ) ) {
						return self::AGAIN;
					}
					if ( null !== $old ) {
						$this->holds->delete( $old->id );
						$this->give_back( $old->day_local, $old->demand, 'held' );
						$this->changed( $old->day_local, $locked );
						$released[] = array( $old, 'changed' );
					}
					$this->holds->update( $current->id, self::order_key( $order_id, $salt ), $current->day_local, $current->time_window, $current->demand, $order_id, $expires );
					return $this->holds->find( $current->id );
				}
			);
			if ( self::AGAIN === $hold ) {
				continue;
			}
			$this->fire_released( $released );
			return $hold instanceof Hold ? $hold : null;
		}
		throw new DatabaseError( 'The hold kept moving while it was being handed to the order.' );
	}

	/**
	 * Gives an unpaid order's hold back to the cart it came from, when the customer goes through checkout again
	 * for the same order: the hold is re-keyed to the cart, so the retry renews it instead of taking the same
	 * units a second time. Counters do not change. Returns the cart's hold, or null when the order holds nothing
	 * or the cart took a hold of its own meanwhile.
	 *
	 * @param int    $order_id Order.
	 * @param string $cart_key Cart key.
	 * @throws DatabaseError On a failed query.
	 */
	public function reclaim( int $order_id, string $cart_key ): ?Hold {
		self::alone();
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$seen = $this->holds->for_order( $order_id );
			if ( null === $seen ) {
				return null;
			}
			try {
				$hold = Transaction::run(
					function () use ( $seen, $cart_key ) {
						$locked  = $this->lock( array( $seen->day_local ) );
						$current = $this->holds->find( $seen->id, true );
						if ( null === $current ) {
							return null;
						}
						if ( ! isset( $locked[ $current->day_local ] ) ) {
							return self::AGAIN;
						}
						$this->holds->update( $current->id, $cart_key, $current->day_local, $current->time_window, $current->demand, null, $current->expires_at );
						return $this->holds->find( $current->id );
					}
				);
			} catch ( DatabaseError $error ) {
				if ( ! $error->duplicate() ) {
					throw $error;
				}
				return null;
			}
			if ( self::AGAIN !== $hold ) {
				return $hold instanceof Hold ? $hold : null;
			}
		}
		throw new DatabaseError( 'The hold kept moving while it was being handed back to the cart.' );
	}

	/**
	 * Turns an order's hold into a booking: for the demand the hold stored, `held - n, booked + n` on each row.
	 * Returns the hold as it was (its date, window and demand), or null when the order holds nothing (the hold ran
	 * out and was released: take the units again with book()).
	 *
	 * @param int $order_id Order.
	 * @throws DatabaseError On a failed query.
	 */
	public function convert( int $order_id ): ?Hold {
		self::alone();
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$seen = $this->holds->for_order( $order_id );
			if ( null === $seen ) {
				return null;
			}
			$this->ensure( $seen->day_local, $seen->demand );
			$hold = Transaction::run(
				function () use ( $seen ) {
					$locked  = $this->lock( array( $seen->day_local ) );
					$current = $this->holds->find( $seen->id, true );
					if ( null === $current ) {
						return null;
					}
					if ( ! isset( $locked[ $current->day_local ] ) || ! $current->demand->equals( $seen->demand ) ) {
						return self::AGAIN;
					}
					$this->holds->delete( $current->id );
					$this->to_booked( $current->day_local, $current->demand );
					$this->changed( $current->day_local, $locked );
					return $current;
				}
			);
			if ( self::AGAIN !== $hold ) {
				return $hold instanceof Hold ? $hold : null;
			}
		}
		throw new DatabaseError( 'The hold kept moving while it was being booked.' );
	}

	/**
	 * Books units directly, without a hold: a late payment, or staff putting an order on a date. Returns TAKEN,
	 * REFUSED when the date is full (nothing changed), or OVERBOOKED when `$force` booked past a limit.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @param Demand $demand    Units.
	 * @param bool   $force     Book even when the date is full (staff, on purpose; the caller audits it).
	 * @throws DatabaseError On a failed query.
	 */
	public function book( string $day_local, Demand $demand, bool $force = false ): int {
		self::alone();
		$ids      = $this->ensure( $day_local, $demand );
		$limits   = self::limits( $demand, $day_local );
		$released = array();
		try {
			$result = Transaction::run(
				function () use ( $day_local, $demand, $force, $ids, $limits, &$released ): int {
					$released = array();
					$locked   = $this->lock( array( $day_local ) );
					$released = $this->release_expired_on( $day_local, null );
					$result   = $this->take( $ids, $demand, 'booked', $limits, array(), $force );
					$this->changed( $day_local, $locked );
					return $result;
				}
			);
		} catch ( Refused $refused ) {
			return self::REFUSED;
		}
		$this->fire_released( $released );
		return $result;
	}

	/**
	 * Gives back booked units (a cancelled, failed, refunded, trashed or deleted order), never below zero, and
	 * fires `lwbakery_date_released`.
	 *
	 * @param string        $day_local Store-local `Y-m-d`.
	 * @param Demand        $demand    The units the order held (its stored demand).
	 * @param string        $reason    `cancelled`, `failed`, `refunded`.
	 * @param WC_Order|null $order     Order, for the hook.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_booking( string $day_local, Demand $demand, string $reason, ?WC_Order $order = null ): void {
		$this->ensure( $day_local, Demand::none() );
		Transaction::run(
			function () use ( $day_local, $demand ): void {
				$locked = $this->lock( array( $day_local ) );
				$this->give_back( $day_local, $demand, 'booked' );
				$this->changed( $day_local, $locked );
			}
		);
		Transaction::after_commit( fn() => $this->fire_released_now( $day_local, $demand, $order, $reason ) );
	}

	/**
	 * Moves booked units to another date: the new units are taken first, then the old ones given back, in one
	 * transaction. Returns TAKEN, REFUSED when the new date is full (nothing changed), or OVERBOOKED when `$force`
	 * booked past a limit.
	 *
	 * @param string $from_day Current date.
	 * @param string $to_day   New date.
	 * @param Demand $demand   The units the order holds (its stored demand).
	 * @param bool   $force    Book even when the new date is full (staff, on purpose; the caller audits it).
	 * @throws DatabaseError On a failed query.
	 */
	public function move_booking( string $from_day, string $to_day, Demand $demand, bool $force = false ): int {
		self::alone();
		if ( $from_day === $to_day ) {
			return self::TAKEN;
		}
		$ids = $this->ensure( $to_day, $demand );
		$this->ensure( $from_day, Demand::none() );
		$limits   = self::limits( $demand, $to_day );
		$released = array();
		try {
			$result = Transaction::run(
				function () use ( $from_day, $to_day, $demand, $force, $ids, $limits, &$released ): int {
					$released = array();
					$locked   = $this->lock( array( $from_day, $to_day ) );
					$released = $this->release_expired_on( $to_day, null );
					$result   = $this->take( $ids, $demand, 'booked', $limits, array(), $force );
					$this->give_back( $from_day, $demand, 'booked' );
					$this->changed( $to_day, $locked );
					$this->changed( $from_day, $locked );
					return $result;
				}
			);
		} catch ( Refused $refused ) {
			return self::REFUSED;
		}
		$this->fire_released( $released );
		return $result;
	}

	/**
	 * Swaps what a booking holds: the units of `$to` are taken on `$to_day` first, then those of `$from` are given
	 * back on `$from_day`, in one transaction. On the same date the booking's own units do not count against it,
	 * and a product whose units do not go up is never refused, so a smaller booking always fits, even on a day that
	 * is over a limit already. Returns TAKEN, REFUSED when the date has no room for what is added (nothing changed),
	 * or OVERBOOKED when `$force` booked past a limit.
	 *
	 * @param string $from_day The date the booking is on.
	 * @param Demand $from     The units it holds there (its stored demand).
	 * @param string $to_day   The date it should be on; may be the same.
	 * @param Demand $to       The units it should hold.
	 * @param bool   $force    Book even when the date is full (staff, on purpose; the caller audits it).
	 * @throws DatabaseError On a failed query.
	 */
	public function change_booking( string $from_day, Demand $from, string $to_day, Demand $to, bool $force = false ): int {
		self::alone();
		$ids = $this->ensure( $to_day, $to );
		$this->ensure( $from_day, Demand::none() );
		$limits = self::limits( $to, $to_day );
		$own    = array();
		if ( $from_day === $to_day ) {
			$own = $from->to_array();
			foreach ( $to->to_array() as $product_id => $units ) {
				if ( $units <= ( $own[ $product_id ] ?? 0 ) ) {
					$limits[ $product_id ] = 0; // Nothing is added to this row: counted without the condition.
				}
			}
		}
		$released = array();
		try {
			$result = Transaction::run(
				function () use ( $from_day, $from, $to_day, $to, $force, $ids, $limits, $own, &$released ): int {
					$released = array();
					$locked   = $this->lock( array( $from_day, $to_day ) );
					$released = $this->release_expired_on( $to_day, null );
					$result   = $this->take( $ids, $to, 'booked', $limits, $own, $force );
					$this->give_back( $from_day, $from, 'booked' );
					$this->changed( $to_day, $locked );
					if ( $from_day !== $to_day ) {
						$this->changed( $from_day, $locked );
					}
					return $result;
				}
			);
		} catch ( Refused $refused ) {
			return self::REFUSED;
		}
		$this->fire_released( $released );
		return $result;
	}

	/**
	 * Releases expired holds, date by date, in batches (the Action Scheduler job). Returns how many.
	 *
	 * @param int $limit Most dates per run.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_expired( int $limit = 200 ): int {
		$count = 0;
		foreach ( $this->holds->days_with_expired( Clock::now(), $limit ) as $day_local ) {
			if ( ! Day::valid( $day_local ) ) {
				continue;
			}
			$this->ensure( $day_local, Demand::none() );
			$released = Transaction::run(
				function () use ( $day_local ): array {
					$this->lock( array( $day_local ) );
					return $this->release_expired_on( $day_local, null );
				}
			);
			$count   += count( $released );
			$this->fire_released( $released );
		}
		return $count;
	}

	/**
	 * The load of the dates from $from to $to: date => product id (0 = the whole bakery) => booked and held units.
	 * `held` counts only holds that have not run out, so a stale hold never makes a date look full before the
	 * release job runs. One query: the day-load rows of the range and the live holds on it.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 * @return array<string, array<int, array{booked: int, held: int}>>
	 */
	public function loads( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our tables; live capacity state, never cached.
			$wpdb->prepare(
				"SELECT day_local, product_id, booked, '' AS demand FROM %i WHERE day_local >= %s AND day_local <= %s UNION ALL SELECT day_local, 0 AS product_id, 0 AS booked, demand FROM %i WHERE day_local >= %s AND day_local <= %s AND expires_at > %s",
				Tables::name( 'day_load' ),
				$from,
				$to,
				Tables::name( 'holds' ),
				$from,
				$to,
				Clock::sql( Clock::now() )
			),
			ARRAY_A
		);
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$day = (string) $row['day_local'];
			if ( '' === (string) $row['demand'] ) {
				$product_id                            = (int) $row['product_id'];
				$out[ $day ][ $product_id ]          ??= array(
					'booked' => 0,
					'held'   => 0,
				);
				$out[ $day ][ $product_id ]['booked'] += (int) $row['booked'];
				continue;
			}
			foreach ( Demand::from_json( (string) $row['demand'] )->to_array() as $product_id => $units ) {
				$out[ $day ][ $product_id ]        ??= array(
					'booked' => 0,
					'held'   => 0,
				);
				$out[ $day ][ $product_id ]['held'] += $units;
			}
		}
		return $out;
	}

	/**
	 * The load of one date for Extend\Lookup::day_load(): only the rows that have a limit now (a product with a
	 * daily limit, the bakery when it has one).
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @return array<int, array{booked: int, held: int}>
	 */
	public function day( string $day_local ): array {
		$out = array();
		foreach ( $this->loads( $day_local, $day_local )[ $day_local ] ?? array() as $product_id => $load ) {
			if ( self::limit( $product_id, $day_local ) > 0 ) {
				$out[ $product_id ] = $load;
			}
		}
		ksort( $out, SORT_NUMERIC );
		return $out;
	}

	/**
	 * The stored counters of a date, expired holds included: product id => row. For the reconcile job and tests.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 * @return array<string, array<int, array{id: int, booked: int, held: int, version: int, updated_at: string}>>
	 */
	public function stored( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE day_local >= %s AND day_local <= %s ORDER BY day_local, product_id', Tables::name( 'day_load' ), $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['day_local'] ][ (int) $row['product_id'] ] = array(
				'id'         => (int) $row['id'],
				'booked'     => (int) $row['booked'],
				'held'       => (int) $row['held'],
				'version'    => (int) $row['version'],
				'updated_at' => (string) $row['updated_at'],
			);
		}
		return $out;
	}

	/**
	 * The key a hold gets once an order owns it.
	 *
	 * @param int    $order_id Order.
	 * @param string $salt     Salt.
	 */
	public static function order_key( int $order_id, string $salt ): string {
		return Hold::cart_key( 'order:' . $order_id, $salt );
	}

	/**
	 * Gives back one hold.
	 *
	 * @param int    $hold_id Hold.
	 * @param string $reason  Reason.
	 * @throws DatabaseError On a failed query.
	 */
	private function release_hold( int $hold_id, string $reason ): bool {
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$seen = $this->holds->find( $hold_id );
			if ( null === $seen ) {
				return false;
			}
			$this->ensure( $seen->day_local, Demand::none() );
			$hold = Transaction::run(
				function () use ( $seen ) {
					$locked  = $this->lock( array( $seen->day_local ) );
					$current = $this->holds->find( $seen->id, true );
					if ( null === $current ) {
						return null;
					}
					if ( ! isset( $locked[ $current->day_local ] ) ) {
						return self::AGAIN;
					}
					$this->holds->delete( $current->id );
					$this->give_back( $current->day_local, $current->demand, 'held' );
					$this->changed( $current->day_local, $locked );
					return $current;
				}
			);
			if ( self::AGAIN === $hold ) {
				continue;
			}
			if ( $hold instanceof Hold ) {
				$this->fire_released( array( array( $hold, $reason ) ) );
				return true;
			}
			return false;
		}
		throw new DatabaseError( 'The hold kept moving while it was being released.' );
	}

	/**
	 * Row ids of some products on a date.
	 *
	 * @param string $day_local   Store-local `Y-m-d`.
	 * @param int[]  $product_ids Product ids (0 = the whole bakery).
	 * @return array<int, int> Product id => row id.
	 */
	private function ids( string $day_local, array $product_ids ): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
			$wpdb->prepare(
				'SELECT id, product_id FROM %i WHERE day_local = %s AND product_id IN (' . implode( ',', array_fill( 0, count( $product_ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One %d per product.
				array_merge( array( Tables::name( 'day_load' ), $day_local ), $product_ids )
			),
			ARRAY_A
		);
		$ids  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$ids[ (int) $row['product_id'] ] = (int) $row['id'];
		}
		ksort( $ids, SORT_NUMERIC );
		return $ids;
	}

	/**
	 * Locks dates in date order (inside the transaction): each date's bakery row, `FOR UPDATE`. Every command on a
	 * date takes this lock before it reads or writes anything else of that date. Empty strings are skipped.
	 *
	 * @param string[] $days Store-local `Y-m-d`.
	 * @return array<string, int> Date => id of its bakery row, for the dates that have one.
	 * @throws DatabaseError On a failed query.
	 */
	private function lock( array $days ): array {
		global $wpdb;
		$days = array_values( array_unique( array_filter( $days, static fn( string $day ): bool => '' !== $day ) ) );
		sort( $days, SORT_STRING );
		$locked = array();
		foreach ( $days as $day ) {
			$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE day_local = %s AND product_id = 0 FOR UPDATE', Tables::name( 'day_load' ), $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			if ( null === $id ) {
				if ( '' !== (string) $wpdb->last_error ) {
					throw DatabaseError::last();
				}
				continue;
			}
			$locked[ $day ] = (int) $id;
		}
		return $locked;
	}

	/**
	 * The conditional UPDATEs of one take, in ascending product-id order with the bakery row first (inside the
	 * transaction, the date locked). Returns TAKEN or OVERBOOKED.
	 *
	 * @param array<int, int> $ids    Product id => row id (ensure()).
	 * @param Demand          $demand Units to take.
	 * @param string          $column `held` or `booked`.
	 * @param array<int, int> $limits Product id => limit (0 = none).
	 * @param array<int, int> $own    Product id => units the taker already holds on this date, which do not count
	 *                                against it.
	 * @param bool            $force  Take past a limit.
	 * @throws Refused When a row has no room and `$force` is off.
	 * @throws DatabaseError On a failed query.
	 */
	private function take( array $ids, Demand $demand, string $column, array $limits, array $own, bool $force ): int {
		global $wpdb;
		$column = 'booked' === $column ? 'booked' : 'held';
		$result = self::TAKEN;
		$now    = Clock::sql( Clock::now() );
		foreach ( $demand->to_array() as $product_id => $units ) {
			$id = $ids[ $product_id ] ?? 0;
			if ( $id <= 0 ) {
				throw new DatabaseError( 'A day-load row is missing: call ensure() first.' );
			}
			$limit = $limits[ $product_id ] ?? 0;
			if ( $limit > 0 ) {
				$taken = Transaction::rows(
					$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
						$wpdb->prepare(
							'UPDATE %i SET %i = %i + %d, version = version + 1, updated_at = %s WHERE id = %d AND booked + held + %d <= %d',
							Tables::name( 'day_load' ),
							$column,
							$column,
							$units,
							$now,
							$id,
							$units,
							$limit + ( $own[ $product_id ] ?? 0 )
						)
					)
				);
				if ( 1 === $taken ) {
					continue;
				}
				if ( ! $force ) {
					throw new Refused( (int) $product_id );
				}
				$result = self::OVERBOOKED;
			}
			$taken = Transaction::rows(
				$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
					$wpdb->prepare(
						'UPDATE %i SET %i = %i + %d, version = version + 1, updated_at = %s WHERE id = %d',
						Tables::name( 'day_load' ),
						$column,
						$column,
						$units,
						$now,
						$id
					)
				)
			);
			if ( 1 !== $taken ) {
				throw new DatabaseError( 'A day-load row is missing: call ensure() first.' );
			}
		}
		return $result;
	}

	/**
	 * Gives units back on a date, never below zero (inside the transaction, the date locked).
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @param Demand $demand    Units.
	 * @param string $column    `held` or `booked`.
	 * @throws DatabaseError On a failed query.
	 */
	private function give_back( string $day_local, Demand $demand, string $column ): void {
		global $wpdb;
		$column = 'booked' === $column ? 'booked' : 'held';
		$now    = Clock::sql( Clock::now() );
		foreach ( $demand->to_array() as $product_id => $units ) {
			Transaction::rows(
				$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
					$wpdb->prepare(
						'UPDATE %i SET %i = IF(%i >= %d, %i - %d, 0), version = version + 1, updated_at = %s WHERE day_local = %s AND product_id = %d',
						Tables::name( 'day_load' ),
						$column,
						$column,
						$units,
						$column,
						$units,
						$now,
						$day_local,
						$product_id
					)
				)
			);
		}
	}

	/**
	 * Turns held units into booked ones, never below zero (inside the transaction, the date locked).
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @param Demand $demand    Units.
	 * @throws DatabaseError On a failed query.
	 */
	private function to_booked( string $day_local, Demand $demand ): void {
		global $wpdb;
		$now = Clock::sql( Clock::now() );
		foreach ( $demand->to_array() as $product_id => $units ) {
			Transaction::rows( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET held = IF(held >= %d, held - %d, 0), booked = booked + %d, version = version + 1, updated_at = %s WHERE day_local = %s AND product_id = %d', Tables::name( 'day_load' ), $units, $units, $units, $now, $day_local, $product_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		}
	}

	/**
	 * Deletes the expired holds on a date (the date is locked) and gives their units back.
	 *
	 * @param string   $day_local Store-local `Y-m-d`.
	 * @param int|null $keep      A hold that stays (it is being renewed).
	 * @return array<int, array{0: Hold, 1: string}> Released holds with the reason, for the hooks.
	 * @throws DatabaseError On a failed query.
	 */
	private function release_expired_on( string $day_local, ?int $keep ): array {
		$released = array();
		foreach ( $this->holds->expired_on( $day_local, Clock::now() ) as $hold ) {
			if ( null !== $keep && $hold->id === $keep ) {
				continue;
			}
			$this->holds->delete( $hold->id );
			$this->give_back( $day_local, $hold->demand, 'held' );
			$released[] = array( $hold, 'expired' );
		}
		return $released;
	}

	/**
	 * Writes the change-feed row for a date.
	 *
	 * @param string             $day_local Store-local `Y-m-d`.
	 * @param array<string, int> $locked    Date => id of its bakery row (lock()).
	 * @throws DatabaseError On a failed insert.
	 */
	private function changed( string $day_local, array $locked ): void {
		EventLog::record( 'date.load', 'day_load', $locked[ $day_local ] ?? null, array( 'date' => $day_local ) );
	}

	/**
	 * Fires `lwbakery_date_held` (after the commit).
	 *
	 * @param Hold $hold Hold.
	 */
	private function fire_held( Hold $hold ): void {
		Transaction::after_commit(
			static function () use ( $hold ): void {
				/**
				 * A cart took or renewed a hold on a date (after the commit).
				 *
				 * @since 0.1.0
				 * @param Hold $hold Hold: its date, time window, demand and expiry.
				 */
				do_action( 'lwbakery_date_held', $hold ); // Hooks::DATE_HELD.
			}
		);
	}

	/**
	 * Fires `lwbakery_date_released` for released holds (after the commit).
	 *
	 * @param array<int, array{0: Hold, 1: string}> $released Holds and reasons.
	 */
	private function fire_released( array $released ): void {
		foreach ( $released as [ $hold, $reason ] ) {
			Transaction::after_commit(
				function () use ( $hold, $reason ): void {
					$order = null === $hold->order_id ? null : wc_get_order( $hold->order_id );
					$this->fire_released_now( $hold->day_local, $hold->demand, $order instanceof WC_Order ? $order : null, $reason );
				}
			);
		}
	}

	/**
	 * Fires `lwbakery_date_released`.
	 *
	 * @param string        $day_local Date.
	 * @param Demand        $demand    Units given back.
	 * @param WC_Order|null $order     Order, when one held or booked them.
	 * @param string        $reason    Reason.
	 */
	private function fire_released_now( string $day_local, Demand $demand, ?WC_Order $order, string $reason ): void {
		/**
		 * A hold or a booking gave its units back (after the commit).
		 *
		 * @since 0.1.0
		 * @param string        $day_local Store-local `Y-m-d`.
		 * @param Demand        $demand    The units given back.
		 * @param WC_Order|null $order     Order, when one held or booked them; null for a cart's hold.
		 * @param string        $reason    `expired`, `changed`, `cancelled`, `refunded`, `failed` or `moved`.
		 */
		do_action( 'lwbakery_date_released', $day_local, $demand, $order, $reason ); // Hooks::DATE_RELEASED.
	}

	/**
	 * A take rolls back as a whole only when it owns its transaction.
	 *
	 * @throws LogicException When called inside another transaction.
	 */
	private static function alone(): void {
		if ( Transaction::active() ) {
			throw new LogicException( 'DayLoad commands open their own transaction: call them outside Transaction::run().' );
		}
	}
}
