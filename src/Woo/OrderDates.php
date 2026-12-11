<?php
/**
 * An order's due date.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Calendar\Availability;
use LogicWeft\Bakery\Capacity\Audit;
use LogicWeft\Bakery\Capacity\Clock;
use LogicWeft\Bakery\Capacity\DayLoad;
use LogicWeft\Bakery\Capacity\EventLog;
use LogicWeft\Bakery\Capacity\Holds;
use LogicWeft\Bakery\Capacity\OrderLock;
use LogicWeft\Bakery\Capacity\Transaction;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\DateMover;
use LogicWeft\Bakery\Domain\DatePolicy;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Settings\Settings;
use WC_Order;
use WP_Error;

/**
 * Keeps an order's due date (order meta, through WC_Order CRUD only) in step with the capacity guard
 * (docs/spec.md "Holds during checkout"):
 *
 * - checkout secures the cart's hold (taking the units again when it ran out) and hands it to the order;
 * - a booked status (setting `booked_statuses`) turns the hold into a booking and saves what the order holds in
 *   `_lwbakery_demand`; when the hold is gone (a late payment) the units are taken again, or the order is flagged
 *   `_lwbakery_date_conflict` when the date is full by then: never overbooked silently;
 * - a failed, cancelled, fully refunded, trashed or deleted order gives its units back, loses `_lwbakery_demand`
 *   (D-021) and its bake status becomes `cancelled`;
 * - a move by staff takes the units on the new date first, then gives the old ones back, and is audited: this
 *   class is the plugin's Domain\DateMover;
 * - an order without a due date (made in wp-admin, or by code) gets one with assign(), through the same guard.
 * - a booked order whose lines are edited or partly refunded holds the units of its lines again (resize()), or is
 *   flagged when its date has no room for more (D-409).
 *
 * The bake status is only ever set here to `new` (a booking) or `cancelled` (a release), through
 * BakeStatus::can_sync(). Orders are saved outside the guard's transaction; hooks fire after the save.
 */
final class OrderDates implements DateMover {

	public const DATE_FULL_CODE = 'lwbakery_date_full';

	/**
	 * Which dates staff may use.
	 *
	 * @var Availability
	 */
	private readonly Availability $availability;

	/**
	 * Constructor.
	 *
	 * @param DayLoad           $guard        Capacity guard.
	 * @param Holds             $holds        Hold rows.
	 * @param Availability|null $availability Which dates are closed.
	 */
	public function __construct(
		private readonly DayLoad $guard = new DayLoad(),
		private readonly Holds $holds = new Holds(),
		?Availability $availability = null
	) {
		$this->availability = $availability ?? new Availability( $guard );
	}

	/**
	 * Whether the order holds its units on its due date (`_lwbakery_demand` is set).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function is_booked( WC_Order $order ): bool {
		return '' !== (string) $order->get_meta( OrderMeta::DEMAND, true );
	}

	/**
	 * Whether a late payment found the order's date full.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function has_conflict( WC_Order $order ): bool {
		return ! in_array( (string) $order->get_meta( OrderMeta::DATE_CONFLICT, true ), array( '', '0' ), true );
	}

	/**
	 * Checkout: secures the cart's units (renewing the hold, or taking them again when it ran out) and hands the
	 * hold to the order. Writes the due date, time window and method on the order object; the caller saves.
	 * Returns a 409 error with the "filled up" message when the date is full. An order that already holds its
	 * units keeps its date.
	 *
	 * @param WC_Order $order       Order (saved, with an id).
	 * @param string   $day_local   Chosen date, store-local `Y-m-d`.
	 * @param string   $time_window Chosen time window, or "".
	 * @param string   $method      `pickup` or `delivery`.
	 * @param Demand   $demand      The cart's demand.
	 * @param string   $cart_key    Cart key.
	 * @return true|WP_Error
	 */
	public function checkout( WC_Order $order, string $day_local, string $time_window, string $method, Demand $demand, string $cart_key ) {
		if ( self::is_booked( $order ) ) {
			return true;
		}
		$expires = Clock::now()->modify( '+' . self::hold_minutes() . ' minutes' );
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$hold = $this->guard->hold( $cart_key, $day_local, $time_window, $demand, $expires );
			if ( null === $hold ) {
				return self::full_error();
			}
			$attached = $this->guard->attach( $cart_key, (int) $order->get_id(), wp_salt(), $expires );
			if ( null !== $attached ) {
				$order->update_meta_data( OrderMeta::DUE_DATE, $attached->day_local );
				$order->update_meta_data( OrderMeta::TIME_WINDOW, $time_window );
				$order->update_meta_data( OrderMeta::METHOD, $method );
				$order->delete_meta_data( OrderMeta::DATE_CONFLICT );
				self::touch( $order );
				return true;
			}
		}
		return self::full_error();
	}

	/**
	 * Brings the order's units in line with its status: booked statuses book them; failed, cancelled, refunded and
	 * trash give them back; anything else (pending) keeps the hold until it runs out.
	 *
	 * @param WC_Order $order Order.
	 */
	public function sync( WC_Order $order ): void {
		if ( null === Lookup::due_date( $order ) ) {
			return;
		}
		$status = $order->get_status();
		if ( in_array( $status, self::booked_statuses(), true ) ) {
			$this->booked( $order );
		} elseif ( in_array( $status, array( 'failed', 'cancelled', 'refunded', 'trash' ), true ) ) {
			$this->released( $order, 'refunded' === $status ? 'refunded' : ( 'failed' === $status ? 'failed' : 'cancelled' ) );
		}
	}

	/**
	 * The order reached a booked status: its hold becomes a booking, or a late payment takes the units again, or
	 * the order is flagged with a date conflict when the date is full. Running it again changes nothing.
	 *
	 * @param WC_Order $order Order.
	 */
	public function booked( WC_Order $order ): void {
		OrderLock::with(
			(int) $order->get_id(),
			function () use ( $order ): void {
				$order->read_meta_data( true ); // Another request may have booked it a moment ago.
				$day = Lookup::due_date( $order );
				if ( null === $day || self::is_booked( $order ) ) {
					return;
				}
				$order_id = (int) $order->get_id();
				$hold     = $this->guard->convert( $order_id );
				$note     = '';
				if ( null !== $hold ) {
					$demand = $hold->demand;
					$day    = $hold->day_local;
				} else {
					$demand = OrderDemand::of( $order );
					if ( DayLoad::REFUSED === $this->guard->book( $day, $demand ) ) {
						$this->conflict( $order, $day );
						return;
					}
					$note = __( 'The payment arrived after the hold on the due date had run out. The date still had room and is booked again.', 'logicweft-bakery' );
				}
				$order->update_meta_data( OrderMeta::DUE_DATE, $day );
				$order->update_meta_data( OrderMeta::DEMAND, $demand->to_json() );
				$order->delete_meta_data( OrderMeta::DATE_CONFLICT );
				$from = self::set_status( $order, BakeStatus::NEW );
				self::touch( $order );
				if ( '' !== $note ) {
					$order->add_order_note( $note );
				}
				$order->save();
				Transaction::run(
					static function () use ( $order_id, $day ): void {
						EventLog::record( 'order.booked', 'order', $order_id, array( 'date' => $day ) );
					}
				);
				self::status_changed( $order, $from, BakeStatus::NEW );
				self::fire_booked( $order, $day, $demand );
			}
		);
	}

	/**
	 * The order failed, was cancelled, fully refunded, trashed or deleted: its units are given back,
	 * `_lwbakery_demand` goes and its bake status becomes `cancelled`. Running it again changes nothing.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $reason `cancelled`, `failed` or `refunded`.
	 */
	public function released( WC_Order $order, string $reason ): void {
		OrderLock::with(
			(int) $order->get_id(),
			function () use ( $order, $reason ): void {
				$order->read_meta_data( true );
				$day = Lookup::due_date( $order );
				if ( null === $day ) {
					return;
				}
				$order_id = (int) $order->get_id();
				if ( ! self::is_booked( $order ) ) {
					$this->guard->release_order_hold( $order_id, $reason );
					if ( self::has_conflict( $order ) ) {
						$order->delete_meta_data( OrderMeta::DATE_CONFLICT );
						self::touch( $order );
						$order->save();
					}
					return;
				}
				$demand = Lookup::demand( $order );
				$order->delete_meta_data( OrderMeta::DEMAND );
				$order->delete_meta_data( OrderMeta::DATE_CONFLICT );
				$from = self::set_status( $order, BakeStatus::CANCELLED );
				self::touch( $order );
				$order->save();
				$this->guard->release_booking( $day, $demand, $reason, $order );
				Transaction::run(
					static function () use ( $order_id, $day, $reason ): void {
						EventLog::record(
							'order.released',
							'order',
							$order_id,
							array(
								'date'   => $day,
								'reason' => $reason,
							)
						);
					}
				);
				self::status_changed( $order, $from, BakeStatus::CANCELLED );
			}
		);
	}

	/**
	 * Moves the order to another date or time window (Domain\DateMover). The customer's notice does not apply.
	 *
	 * - An order that holds its units takes them on the new date first and gives the old ones back in the same
	 *   transaction.
	 * - A paid order that holds nothing (its payment came late and the date was full) books its units on the new
	 *   date; that clears the conflict.
	 * - An order that is not paid yet moves its hold, so the units stay kept until it is paid.
	 *
	 * @param WC_Order $order       An order with a due date.
	 * @param string   $day_local   The new date, store-local `Y-m-d`, today or later.
	 * @param string   $time_window The new time window as `HH:MM-HH:MM`, or "" for none.
	 * @param bool     $force       Add the order even though the date is full (audited as `order.overbooked`).
	 * @return true|WP_Error
	 */
	public function move( WC_Order $order, string $day_local, string $time_window, bool $force = false ) {
		return OrderLock::with(
			(int) $order->get_id(),
			function () use ( $order, $day_local, $time_window, $force ) {
				$order->read_meta_data( true );
				return $this->move_locked( $order, $day_local, $time_window, $force );
			}
		);
	}

	/**
	 * Gives a due date to an order that has none: one made in wp-admin (a phone order) or by code (an import, the
	 * demo data). An order in a booked status books its units through the guard now; any other order gets the date
	 * and books when it is paid. The units are those of the order's made-to-order lines. An order that already has
	 * a due date is moved instead.
	 *
	 * @param WC_Order $order       Order (saved, with an id).
	 * @param string   $day_local   The date, store-local `Y-m-d`, today or later.
	 * @param string   $time_window The time window as `HH:MM-HH:MM`, or "" for none.
	 * @param bool     $force       Add the order even though the date is full (audited as `order.overbooked`).
	 * @return true|WP_Error True, or the errors of move() and `lwbakery_no_date_needed` (422) for an order without
	 *                       a made-to-order product.
	 */
	public function assign( WC_Order $order, string $day_local, string $time_window, bool $force = false ) {
		return OrderLock::with(
			(int) $order->get_id(),
			function () use ( $order, $day_local, $time_window, $force ) {
				$order->read_meta_data( true );
				if ( null !== Lookup::due_date( $order ) ) {
					return $this->move_locked( $order, $day_local, $time_window, $force );
				}
				return $this->assign_locked( $order, $day_local, $time_window, $force );
			}
		);
	}

	/**
	 * The order's lines changed after it was booked (items edited in wp-admin, or some units refunded): what it
	 * holds on its date is brought in line with its lines (OrderDemand). Fewer units give the difference back; more
	 * units are taken when the date has room, and when it has none the order keeps what it held and is flagged
	 * `_lwbakery_date_conflict` for staff, who move it or add it to the day in the Operator App. Never overbooks,
	 * never stops the save. An order that holds nothing is left alone: it counts its lines when it books.
	 *
	 * @param WC_Order $order Order.
	 */
	public function resize( WC_Order $order ): void {
		OrderLock::with(
			(int) $order->get_id(),
			function () use ( $order ): void {
				$order->read_meta_data( true );
				$day = Lookup::due_date( $order );
				if ( null === $day || ! self::is_booked( $order ) ) {
					return;
				}
				$held   = Lookup::demand( $order );
				$wanted = OrderDemand::of( $order );
				if ( $held->equals( $wanted ) ) {
					if ( self::has_conflict( $order ) ) {
						// Its lines are back to what it holds: nothing waits for staff any more.
						$order->delete_meta_data( OrderMeta::DATE_CONFLICT );
						self::touch( $order );
						$order->save();
					}
					return;
				}
				$order_id = (int) $order->get_id();
				$before   = (object) $held->to_array();
				$after    = (object) $wanted->to_array();
				if ( DayLoad::REFUSED === $this->guard->change_booking( $day, $held, $day, $wanted ) ) {
					if ( self::has_conflict( $order ) ) {
						return;
					}
					$order->update_meta_data( OrderMeta::DATE_CONFLICT, '1' );
					self::touch( $order );
					$order->add_order_note( __( 'This order\'s items now need more units than its due date has room for. It keeps the units it had. Move it to another date, or add it to the day anyway.', 'logicweft-bakery' ) );
					$order->save();
					Transaction::run(
						static function () use ( $order_id, $day, $before, $after ): void {
							Audit::record(
								'order.conflict',
								'order',
								$order_id,
								null,
								array(
									'date'   => $day,
									'held'   => $before,
									'wanted' => $after,
								),
								'items_changed'
							);
						}
					);
					return;
				}
				$order->update_meta_data( OrderMeta::DEMAND, $wanted->to_json() );
				$order->delete_meta_data( OrderMeta::DATE_CONFLICT );
				self::touch( $order );
				$order->save();
				Transaction::run(
					static function () use ( $order_id, $before, $after ): void {
						Audit::record( 'order.units', 'order', $order_id, $before, $after, 'items_changed' );
					}
				);
			}
		);
	}

	/**
	 * Booked statuses (setting `booked_statuses`).
	 *
	 * @return string[]
	 */
	public static function booked_statuses(): array {
		return array_values( array_map( 'strval', (array) Settings::get( Settings::BOOKED_STATUSES ) ) );
	}

	/**
	 * Hold length in minutes.
	 */
	public static function hold_minutes(): int {
		return max( 5, min( 60, (int) Settings::get( Settings::HOLD_MINUTES ) ) );
	}

	/**
	 * The "filled up" error.
	 *
	 * @param bool $staff Worded for staff.
	 */
	public static function full_error( bool $staff = false ): WP_Error {
		return new WP_Error(
			self::DATE_FULL_CODE,
			$staff ? __( 'That day is full. Choose another date, or add the order even though the day is full.', 'logicweft-bakery' ) : __( 'That day has just filled up. Please choose another date.', 'logicweft-bakery' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * The move, with the order's lock held and its meta read afresh.
	 *
	 * @param WC_Order $order       Order.
	 * @param string   $day_local   New date.
	 * @param string   $time_window New time window.
	 * @param bool     $force       Add even though the date is full.
	 * @return true|WP_Error
	 */
	private function move_locked( WC_Order $order, string $day_local, string $time_window, bool $force ) {
		$from = Lookup::due_date( $order );
		if ( null === $from ) {
			return new WP_Error( 'lwbakery_not_found', __( 'This order has no due date.', 'logicweft-bakery' ), array( 'status' => 404 ) );
		}
		$method = Lookup::method( $order ) ?? Methods::of_order( $order );
		$error  = self::staff_date_error( $day_local, $time_window, $method );
		if ( null !== $error ) {
			return $error;
		}
		$from_window = Lookup::time_window( $order );
		$conflict    = self::has_conflict( $order );
		if ( $from === $day_local && $from_window === $time_window && ! $conflict ) {
			return true;
		}
		if ( $from !== $day_local && $this->availability->closed_for_staff( $day_local, $method ) ) {
			return self::closed_error();
		}

		$order_id    = (int) $order->get_id();
		$result      = DayLoad::TAKEN;
		$booked_now  = false;
		$status_from = null;
		$demand      = Demand::none();
		if ( self::is_booked( $order ) ) {
			$demand = Lookup::demand( $order );
			if ( $conflict ) {
				// Its lines grew and its date had no room for the difference (resize()): the move takes what the
				// lines need now, on the new date or, with "add even though the day is full", on its own.
				$wanted = OrderDemand::of( $order );
				$result = $this->guard->change_booking( $from, $demand, $day_local, $wanted, $force );
				if ( DayLoad::REFUSED !== $result ) {
					$order->update_meta_data( OrderMeta::DEMAND, $wanted->to_json() );
					$demand = $wanted;
				}
			} else {
				$result = $this->guard->move_booking( $from, $day_local, $demand, $force );
			}
		} elseif ( in_array( $order->get_status(), self::booked_statuses(), true ) ) {
			$demand = OrderDemand::of( $order );
			$result = $this->guard->book( $day_local, $demand, $force );
			if ( DayLoad::REFUSED !== $result ) {
				$this->guard->release_order_hold( $order_id, 'moved' );
				$order->update_meta_data( OrderMeta::DEMAND, $demand->to_json() );
				$status_from = self::set_status( $order, BakeStatus::NEW );
				$booked_now  = true;
			}
		} elseif ( $from !== $day_local ) {
			$hold = $this->holds->for_order( $order_id );
			if ( null !== $hold ) {
				$expires = max( $hold->expires_at, Clock::now()->modify( '+' . self::hold_minutes() . ' minutes' ) );
				if ( null === $this->guard->hold( $hold->cart_key, $day_local, $time_window, $hold->demand, $expires ) ) {
					if ( ! $force ) {
						return self::full_error( true );
					}
					// The date is full and staff said to add the order anyway: it gets the date without a hold. When it is paid it books if there is room by then, else it is flagged as a date conflict.
					$this->guard->release_order_hold( $order_id, 'moved' );
				}
			}
		}
		if ( DayLoad::REFUSED === $result ) {
			return self::full_error( true );
		}

		$forced = DayLoad::OVERBOOKED === $result;
		$order->update_meta_data( OrderMeta::DUE_DATE, $day_local );
		$order->update_meta_data( OrderMeta::TIME_WINDOW, $time_window );
		$order->delete_meta_data( OrderMeta::DATE_CONFLICT );
		self::touch( $order );
		$order->save();
		Transaction::run(
			static function () use ( $order_id, $from, $from_window, $day_local, $time_window, $forced, $booked_now ): void {
				$before = array(
					'date'   => $from,
					'window' => $from_window,
				);
				$after  = array(
					'date'   => $day_local,
					'window' => $time_window,
				);
				Audit::record( 'order.moved', 'order', $order_id, $before, $after );
				if ( $forced ) {
					Audit::record( 'order.overbooked', 'order', $order_id, null, $after, 'forced' );
				}
				EventLog::record(
					'order.moved',
					'order',
					$order_id,
					array(
						'from' => $from,
						'to'   => $day_local,
					)
				);
				if ( $booked_now ) {
					EventLog::record( 'order.booked', 'order', $order_id, array( 'date' => $day_local ) );
				}
			}
		);
		$order->add_order_note(
			sprintf(
				/* translators: %s: due date, with the time window when there is one. */
				__( 'Due date changed to %s.', 'logicweft-bakery' ),
				Labels::due( $day_local, $time_window )
			),
			0,
			true
		);
		if ( $booked_now ) {
			self::status_changed( $order, $status_from, BakeStatus::NEW );
			self::fire_booked( $order, $day_local, $demand );
		}
		/**
		 * Staff moved an order to another date or time window (after the save and the audit).
		 *
		 * @since 0.1.0
		 * @param WC_Order $order    Order.
		 * @param string   $from_day Old date, store-local `Y-m-d`.
		 * @param string   $to_day   New date; the same as `$from_day` when only the time window changed.
		 * @param bool     $forced   Added although the new date was full.
		 */
		do_action( 'lwbakery_order_moved', $order, $from, $day_local, $forced ); // Hooks::ORDER_MOVED.
		return true;
	}

	/**
	 * Gives a date to an order that has none, with the order's lock held and its meta read afresh.
	 *
	 * @param WC_Order $order       Order.
	 * @param string   $day_local   Date.
	 * @param string   $time_window Time window.
	 * @param bool     $force       Add even though the date is full.
	 * @return true|WP_Error
	 */
	private function assign_locked( WC_Order $order, string $day_local, string $time_window, bool $force ) {
		$method = Methods::of_order( $order );
		$error  = self::staff_date_error( $day_local, $time_window, $method );
		if ( null !== $error ) {
			return $error;
		}
		$demand = OrderDemand::of( $order );
		if ( $demand->is_empty() ) {
			return new WP_Error( 'lwbakery_no_date_needed', __( 'None of this order\'s products is made to order, so it needs no due date.', 'logicweft-bakery' ), array( 'status' => 422 ) );
		}
		if ( $this->availability->closed_for_staff( $day_local, $method ) ) {
			return self::closed_error();
		}
		$order_id = (int) $order->get_id();
		$books    = in_array( $order->get_status(), self::booked_statuses(), true );
		$result   = $books ? $this->guard->book( $day_local, $demand, $force ) : DayLoad::TAKEN;
		if ( DayLoad::REFUSED === $result ) {
			return self::full_error( true );
		}
		$forced      = DayLoad::OVERBOOKED === $result;
		$status_from = null;
		$order->update_meta_data( OrderMeta::DUE_DATE, $day_local );
		$order->update_meta_data( OrderMeta::TIME_WINDOW, $time_window );
		$order->update_meta_data( OrderMeta::METHOD, $method );
		if ( $books ) {
			$order->update_meta_data( OrderMeta::DEMAND, $demand->to_json() );
			$status_from = self::set_status( $order, BakeStatus::NEW );
		}
		self::touch( $order );
		$order->save();
		Transaction::run(
			static function () use ( $order_id, $day_local, $time_window, $forced, $books ): void {
				$after = array(
					'date'   => $day_local,
					'window' => $time_window,
				);
				Audit::record( 'order.moved', 'order', $order_id, null, $after );
				if ( $forced ) {
					Audit::record( 'order.overbooked', 'order', $order_id, null, $after, 'forced' );
				}
				if ( $books ) {
					EventLog::record( 'order.booked', 'order', $order_id, array( 'date' => $day_local ) );
				}
			}
		);
		$order->add_order_note(
			sprintf(
				/* translators: %s: due date, with the time window when there is one. */
				__( 'Due date set to %s.', 'logicweft-bakery' ),
				Labels::due( $day_local, $time_window )
			),
			0,
			true
		);
		if ( $books ) {
			self::status_changed( $order, $status_from, BakeStatus::NEW );
			self::fire_booked( $order, $day_local, $demand );
		}
		return true;
	}

	/**
	 * What is wrong with a date or time window staff gave, before the calendar is asked: null when nothing is.
	 *
	 * @param string $day_local   Date.
	 * @param string $time_window Time window, or "".
	 * @param string $method      `pickup` or `delivery`.
	 */
	private static function staff_date_error( string $day_local, string $time_window, string $method ): ?WP_Error {
		$today = Day::of( Clock::now(), wp_timezone() );
		if ( ! Day::valid( $day_local ) || $day_local < $today || Day::diff( $today, $day_local ) > DatePolicy::MAX_DAYS_AHEAD ) {
			return new WP_Error( 'lwbakery_bad_date', __( 'Choose a date from today up to a year ahead.', 'logicweft-bakery' ), array( 'status' => 422 ) );
		}
		if ( '' !== $time_window && ! in_array( $time_window, Methods::windows( $method ), true ) ) {
			return new WP_Error( 'lwbakery_bad_window', __( 'That time is not offered. Choose another time.', 'logicweft-bakery' ), array( 'status' => 422 ) );
		}
		return null;
	}

	/**
	 * The error for a closed date.
	 */
	private static function closed_error(): WP_Error {
		return new WP_Error( 'lwbakery_date_closed', __( 'The bakery is closed on that date. Choose another date.', 'logicweft-bakery' ), array( 'status' => 422 ) );
	}

	/**
	 * A late payment found the date full: flags the order once, with a note and an audit row.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $day   Its due date.
	 */
	private function conflict( WC_Order $order, string $day ): void {
		if ( self::has_conflict( $order ) ) {
			return;
		}
		$order->update_meta_data( OrderMeta::DATE_CONFLICT, '1' );
		self::touch( $order );
		$order->add_order_note( __( 'The payment arrived after the hold on the due date had run out, and that day is now full. Move this order to another date, or add it to the day anyway.', 'logicweft-bakery' ) );
		$order->save();
		$order_id = (int) $order->get_id();
		Transaction::run(
			static function () use ( $order_id, $day ): void {
				Audit::record( 'order.conflict', 'order', $order_id, null, array( 'date' => $day ), 'late_payment' );
			}
		);
	}

	/**
	 * Sets the bake status on the order object when the order sync may (BakeStatus::can_sync()); the caller saves.
	 * Returns the old status ("" for none), or null when nothing changed.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $to    `new` or `cancelled`.
	 */
	private static function set_status( WC_Order $order, string $to ): ?string {
		$from = (string) $order->get_meta( OrderMeta::STATUS, true );
		if ( $from === $to || ! BakeStatus::can_sync( $from, $to ) ) {
			return null;
		}
		$order->update_meta_data( OrderMeta::STATUS, $to );
		$order->update_meta_data( OrderMeta::STATUS_AT, Clock::sql( Clock::now() ) );
		return $from;
	}

	/**
	 * Raises the order's version: something of its due date, units or bake status changed.
	 *
	 * @param WC_Order $order Order (the caller saves).
	 */
	private static function touch( WC_Order $order ): void {
		$order->update_meta_data( OrderMeta::VERSION, (string) ( max( 0, (int) $order->get_meta( OrderMeta::VERSION, true ) ) + 1 ) );
	}

	/**
	 * Audits a bake status change made by the order sync and fires `lwbakery_status_changed` (after the save).
	 *
	 * @param WC_Order    $order Order.
	 * @param string|null $from  Old status ("" for none), or null when nothing changed.
	 * @param string      $to    New status.
	 */
	private static function status_changed( WC_Order $order, ?string $from, string $to ): void {
		if ( null === $from ) {
			return;
		}
		$order_id = (int) $order->get_id();
		Transaction::run(
			static function () use ( $order_id, $from, $to ): void {
				Audit::record( 'order.status', 'order', $order_id, '' === $from ? null : $from, $to, 'order_sync' );
				EventLog::record( 'order.status', 'order', $order_id, array( 'status' => $to ) );
			}
		);
		if ( '' === $from ) {
			return; // A first booking starts at `new`: not a change.
		}
		/**
		 * Any bake status change (after the save and the audit).
		 *
		 * @since 0.1.0
		 * @param WC_Order $order Order.
		 * @param string   $from  Old status.
		 * @param string   $to    New status.
		 */
		do_action( 'lwbakery_status_changed', $order, $from, $to ); // Hooks::STATUS_CHANGED.
	}

	/**
	 * Fires `lwbakery_date_booked` (after the save).
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $day    Its due date.
	 * @param Demand   $demand The units it holds.
	 */
	private static function fire_booked( WC_Order $order, string $day, Demand $demand ): void {
		/**
		 * An order's hold became a booking, or a late payment took its units again (after the save).
		 *
		 * @since 0.1.0
		 * @param WC_Order $order     Order.
		 * @param string   $day_local Its due date, store-local `Y-m-d`.
		 * @param Demand   $demand    The units it holds on that date.
		 */
		do_action( 'lwbakery_date_booked', $order, $day, $demand ); // Hooks::DATE_BOOKED.
	}
}
