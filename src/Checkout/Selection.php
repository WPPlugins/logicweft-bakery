<?php
/**
 * Choosing a date at checkout.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

use DateTimeImmutable;
use LogicWeft\Bakery\Calendar\Availability;
use LogicWeft\Bakery\Capacity\Clock;
use LogicWeft\Bakery\Capacity\DayLoad;
use LogicWeft\Bakery\Capacity\Holds;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\DueDate;
use LogicWeft\Bakery\Domain\Hold;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Woo\Methods;
use LogicWeft\Bakery\Woo\OrderDates;
use WC_Cart;
use WC_Order;
use WP_Error;

/**
 * The one validation and hold service behind the block checkout (Store API), the classic checkout and
 * `POST public/hold`, so both checkouts accept and refuse exactly the same things:
 *
 * - selecting a date checks that the cart needs one, the date's state for this cart (Calendar\Availability) and
 *   the time window, then takes or renews the cart's hold;
 * - a cart change (a quantity, a product added or removed, another shipping method) re-takes the hold for the
 *   new demand; when it no longer fits the hold is released and the picker asks for another date;
 * - validating a checkout skips carts that need no date, and refuses a missing date, a missing time when the
 *   method has time windows, and a date that is too soon, closed or full;
 * - placing the order renews the hold (or takes the units again) and hands it to the order.
 */
final class Selection {

	/**
	 * Whether refresh() is running (it changes the hold, which must not start another refresh).
	 *
	 * @var bool
	 */
	private static bool $refreshing = false;

	/**
	 * Which dates a cart can have.
	 *
	 * @var Availability
	 */
	private readonly Availability $availability;

	/**
	 * Order dates.
	 *
	 * @var OrderDates
	 */
	private readonly OrderDates $orders;

	/**
	 * Constructor.
	 *
	 * @param DayLoad           $guard        Capacity guard.
	 * @param Holds             $holds        Hold rows.
	 * @param Availability|null $availability Which dates a cart can have.
	 * @param OrderDates|null   $orders       Order dates.
	 */
	public function __construct(
		private readonly DayLoad $guard = new DayLoad(),
		private readonly Holds $holds = new Holds(),
		?Availability $availability = null,
		?OrderDates $orders = null
	) {
		$this->availability = $availability ?? new Availability( $guard );
		$this->orders       = $orders ?? new OrderDates( $guard, $holds, $this->availability );
	}

	/**
	 * Selects a date for the cart: takes or renews its hold and remembers the choice.
	 *
	 * @param string       $date   Store-local `Y-m-d`.
	 * @param string       $window Time window as `HH:MM-HH:MM`, or "" for none (yet).
	 * @param WC_Cart|null $cart   Cart.
	 * @return Hold|WP_Error
	 */
	public function select( string $date, string $window, ?WC_Cart $cart ) {
		if ( ! Day::valid( $date ) ) {
			return new WP_Error( 'lwbakery_bad_date', __( 'That date is not valid. Choose a date from the calendar.', 'logicweft-bakery' ), array( 'status' => 400 ) );
		}
		$need = CartDemand::of( $cart );
		if ( ! $need->needs_date ) {
			return new WP_Error( 'lwbakery_no_date_needed', __( 'Nothing in your cart needs a date.', 'logicweft-bakery' ), array( 'status' => 400 ) );
		}
		$method = Methods::of_cart( $cart );
		if ( '' !== $window && ! in_array( $window, Methods::windows( $method ), true ) ) {
			return self::bad_window();
		}
		$key = CartSession::cart_key();
		if ( null === $key ) {
			return new WP_Error( 'lwbakery_no_session', __( 'Your session expired. Reload the page and try again.', 'logicweft-bakery' ), array( 'status' => 400 ) );
		}
		$this->adopt( $key, $cart );
		$state = $this->availability->state( $date, $need->demand, $need->notice->minutes, $method, $cart, $this->holds->for_cart( $key ) );
		if ( DueDate::OPEN !== $state ) {
			return self::unavailable( $state );
		}
		$hold = $this->guard->hold( $key, $date, $window, $need->demand, self::expiry() );
		if ( null === $hold ) {
			return OrderDates::full_error();
		}
		CartSession::set_choice( $date, $window );
		return $hold;
	}

	/**
	 * Clears the cart's choice and gives its units back.
	 */
	public function clear(): void {
		$key = CartSession::cart_key();
		if ( null !== $key && null !== CartSession::choice() ) {
			$this->guard->release_cart( $key, 'changed' );
		}
		CartSession::set_choice( null );
	}

	/**
	 * The cart's hold while it has not run out, or null. No query for a cart that has chosen no date.
	 */
	public function hold(): ?Hold {
		$key = CartSession::cart_key();
		if ( null === $key || null === CartSession::choice() ) {
			return null;
		}
		$hold = $this->holds->for_cart( $key );
		return null !== $hold && ! $hold->expired( Clock::now() ) ? $hold : null;
	}

	/**
	 * Brings the cart's hold in line with the cart after it changed: releases it when the cart needs no date any
	 * more; re-takes it when the demand changed; drops a time window the cart's method does not offer; and
	 * releases it when the date is no longer open for the cart or the new demand does not fit (the picker then
	 * asks for another date). Does nothing, and runs no query, for a cart that has chosen no date.
	 *
	 * @param WC_Cart|null $cart Cart.
	 */
	public function refresh( ?WC_Cart $cart ): void {
		if ( self::$refreshing || null === $cart || null === CartSession::choice() ) {
			return;
		}
		$key = CartSession::cart_key();
		if ( null === $key ) {
			return;
		}
		self::$refreshing = true;
		try {
			$need = CartDemand::of( $cart );
			if ( ! $need->needs_date ) {
				$this->clear();
				return;
			}
			$hold = $this->holds->for_cart( $key );
			if ( null === $hold ) {
				return; // It ran out, or checkout handed it to an order: the choice stays for the next attempt.
			}
			$method = Methods::of_cart( $cart );
			$window = in_array( $hold->time_window, Methods::windows( $method ), true ) ? $hold->time_window : '';
			if ( $hold->demand->equals( $need->demand ) && $window === $hold->time_window ) {
				return;
			}
			$state = $this->availability->state( $hold->day_local, $need->demand, $need->notice->minutes, $method, $cart, $hold );
			$again = DueDate::OPEN === $state ? $this->guard->hold( $key, $hold->day_local, $window, $need->demand, self::expiry() ) : null;
			if ( null === $again ) {
				$this->clear();
				return;
			}
			CartSession::set_choice( $again->day_local, $again->time_window );
		} finally {
			self::$refreshing = false;
		}
	}

	/**
	 * Checks a checkout. Returns what to place (`date`, `window`, `method`, `demand`), null when the cart needs no
	 * date, or an error.
	 *
	 * @param WC_Cart|null $cart   Cart.
	 * @param string|null  $date   Posted date (null or "": the cart's hold, else the session's choice).
	 * @param string|null  $window Posted time window (null: the hold's or the session's).
	 * @param string|null  $method The order's method (null: the cart's).
	 * @return array{date: string, window: string, method: string, demand: Demand}|WP_Error|null
	 */
	public function validate( ?WC_Cart $cart, ?string $date, ?string $window, ?string $method = null ) {
		$this->refresh( $cart );
		$need = CartDemand::of( $cart );
		if ( ! $need->needs_date ) {
			return null;
		}
		$method = null !== $method && Method::exists( $method ) ? $method : Methods::of_cart( $cart );
		$key    = CartSession::cart_key();
		if ( null !== $key ) {
			$this->adopt( $key, $cart );
		}
		$own     = null === $key ? null : $this->holds->for_cart( $key );
		$choice  = CartSession::choice();
		$date    = null === $date || '' === $date ? ( $own?->day_local ?? $choice['date'] ?? '' ) : $date;
		$windows = Methods::windows( $method );
		if ( '' === $date ) {
			return new WP_Error(
				'lwbakery_date_required',
				Method::DELIVERY === $method ? __( 'Choose a delivery date.', 'logicweft-bakery' ) : __( 'Choose a pickup date.', 'logicweft-bakery' ),
				array( 'status' => 400 )
			);
		}
		if ( ! Day::valid( $date ) ) {
			return new WP_Error( 'lwbakery_bad_date', __( 'That date is not valid. Choose a date from the calendar.', 'logicweft-bakery' ), array( 'status' => 400 ) );
		}
		if ( null === $window ) {
			$window = null !== $own && $own->day_local === $date ? $own->time_window : ( null !== $choice && $choice['date'] === $date ? $choice['window'] : '' );
			$window = in_array( $window, $windows, true ) ? $window : '';
		}
		if ( array() === $windows ) {
			$window = ''; // The method asks for no time.
		} elseif ( '' === $window ) {
			return new WP_Error( 'lwbakery_window_required', __( 'Choose a time.', 'logicweft-bakery' ), array( 'status' => 400 ) );
		} elseif ( ! in_array( $window, $windows, true ) ) {
			return self::bad_window();
		}
		$state = $this->availability->state( $date, $need->demand, $need->notice->minutes, $method, $cart, $own );
		if ( DueDate::OPEN !== $state ) {
			return self::unavailable( $state );
		}
		return array(
			'date'   => $date,
			'window' => $window,
			'method' => $method,
			'demand' => $need->demand,
		);
	}

	/**
	 * Places the order's date: renews the cart's hold (or takes the units again) and hands it to the order. The
	 * caller saves the order.
	 *
	 * @param WC_Order                                                            $order     Order (with an id).
	 * @param array{date: string, window: string, method: string, demand: Demand} $validated What validate() returned.
	 * @return true|WP_Error
	 */
	public function place( WC_Order $order, array $validated ) {
		$key = CartSession::cart_key() ?? DayLoad::order_key( (int) $order->get_id(), wp_salt() );
		return $this->orders->checkout( $order, $validated['date'], $validated['window'], $validated['method'], $validated['demand'], $key );
	}

	/**
	 * A customer who goes through checkout again for the order they could not pay (WooCommerce resumes that order
	 * when the cart is unchanged) gets the order's hold back as the cart's, so the retry renews those units and
	 * never competes with them. Runs only when the customer chooses a date or places the order.
	 *
	 * @param string       $key  Cart key.
	 * @param WC_Cart|null $cart Cart.
	 */
	private function adopt( string $key, ?WC_Cart $cart ): void {
		if ( null === $cart || ! CartSession::ready() ) {
			return;
		}
		$order_id = absint( WC()->session->get( 'order_awaiting_payment' ) );
		$order_id = $order_id > 0 ? $order_id : absint( WC()->session->get( 'store_api_draft_order', 0 ) );
		if ( $order_id <= 0 || null === $this->holds->for_order( $order_id ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( ! $order->has_status( 'checkout-draft' ) && ! ( $order->has_status( array( 'pending', 'failed' ) ) && $order->has_cart_hash( $cart->get_cart_hash() ) ) ) {
			return;
		}
		if ( null !== $this->holds->for_cart( $key ) ) {
			$this->guard->release_order_hold( $order_id, 'changed' );
			return;
		}
		$this->guard->reclaim( $order_id, $key );
	}

	/**
	 * A hold as docs/rest.md `Selected`, or null.
	 *
	 * @param Hold|null $hold Hold.
	 * @return array{date: string, window: string, expires_at: string}|null
	 */
	public static function selected( ?Hold $hold ): ?array {
		if ( null === $hold ) {
			return null;
		}
		return array(
			'date'       => $hold->day_local,
			'window'     => $hold->time_window,
			'expires_at' => $hold->expires_at->setTimezone( wp_timezone() )->format( DATE_ATOM ),
		);
	}

	/**
	 * A new hold's expiry.
	 */
	public static function expiry(): DateTimeImmutable {
		return Clock::now()->modify( '+' . OrderDates::hold_minutes() . ' minutes' );
	}

	/**
	 * The error for a date that cannot be chosen.
	 *
	 * @param string $state `too_soon`, `closed` or `full`.
	 */
	private static function unavailable( string $state ): WP_Error {
		if ( DueDate::FULL === $state ) {
			return OrderDates::full_error();
		}
		return new WP_Error(
			'lwbakery_date_unavailable',
			DueDate::TOO_SOON === $state ? __( 'That date is too soon for this order. Please choose a later date.', 'logicweft-bakery' ) : __( 'We are closed on that date. Please choose another date.', 'logicweft-bakery' ),
			array(
				'status' => 409,
				'state'  => DueDate::TOO_SOON === $state ? DueDate::TOO_SOON : DueDate::CLOSED,
			)
		);
	}

	/**
	 * The error for a time window the method does not offer.
	 */
	private static function bad_window(): WP_Error {
		return new WP_Error( 'lwbakery_bad_window', __( 'That time is not offered. Choose another time.', 'logicweft-bakery' ), array( 'status' => 400 ) );
	}
}
