<?php
/**
 * The cart's date choice in the WooCommerce session.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Hold;
use LogicWeft\Bakery\Domain\TimeWindow;

/**
 * The cart key (a keyed hash of WooCommerce's session customer id, so the holds table never stores the id itself)
 * and the date and time window the customer chose, both from WooCommerce's session. The hold row is what keeps the
 * units; the session's copy lets checkout take them again after a hold ran out, and tells the cart hooks whether
 * there is a hold to look for at all.
 */
final class CartSession {

	public const CHOICE_KEY = 'lwbakery_date';

	/**
	 * Whether a WooCommerce session is loaded.
	 */
	public static function ready(): bool {
		return function_exists( 'WC' ) && null !== WC()->session;
	}

	/**
	 * The cart key, or null without a session.
	 */
	public static function cart_key(): ?string {
		if ( ! self::ready() ) {
			return null;
		}
		$id = (string) WC()->session->get_customer_id();
		return '' === $id ? null : Hold::cart_key( $id, wp_salt() );
	}

	/**
	 * The chosen date and time window, or null.
	 *
	 * @return array{date: string, window: string}|null
	 */
	public static function choice(): ?array {
		if ( ! self::ready() ) {
			return null;
		}
		$choice = WC()->session->get( self::CHOICE_KEY );
		if ( ! is_array( $choice ) || ! is_string( $choice['date'] ?? null ) || ! Day::valid( $choice['date'] ) ) {
			return null;
		}
		$window = is_string( $choice['window'] ?? null ) && TimeWindow::valid( $choice['window'] ) ? $choice['window'] : '';
		return array(
			'date'   => $choice['date'],
			'window' => $window,
		);
	}

	/**
	 * Saves the chosen date and time window; null clears them.
	 *
	 * @param string|null $date   Store-local `Y-m-d`, or null.
	 * @param string      $window `HH:MM-HH:MM`, or "".
	 */
	public static function set_choice( ?string $date, string $window = '' ): void {
		if ( ! self::ready() ) {
			return;
		}
		WC()->session->set(
			self::CHOICE_KEY,
			null === $date ? null : array(
				'date'   => $date,
				'window' => $window,
			)
		);
	}
}
