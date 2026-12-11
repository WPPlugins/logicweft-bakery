<?php
/**
 * The bake status state machine.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * Where an order is between checkout and the customer, stored in order meta (OrderMeta::STATUS) and separate from
 * the WooCommerce order status: new → in progress → ready → collected (pickup) or delivered (delivery).
 *
 * Two parties change it, each with its own rule. Staff move an order forward one step, or back one step from in
 * progress or ready: can(). The order sync follows the WooCommerce order: it sets `new` when the order is first
 * booked, `cancelled` when the order is cancelled, failed or fully refunded, and `new` again when a cancelled
 * order is paid: can_sync(). Staff never set `cancelled`. Labels are not here: callers translate. Pure, so every
 * transition is unit tested.
 */
final class BakeStatus {

	public const NEW         = 'new';
	public const IN_PROGRESS = 'in_progress';
	public const READY       = 'ready';
	public const COLLECTED   = 'collected';
	public const DELIVERED   = 'delivered';
	public const CANCELLED   = 'cancelled';

	/**
	 * Every status, in bake list order.
	 */
	private const ALL = array( self::NEW, self::IN_PROGRESS, self::READY, self::COLLECTED, self::DELIVERED, self::CANCELLED );

	/**
	 * Every status, in bake list order.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return self::ALL;
	}

	/**
	 * Whether a status exists.
	 *
	 * @param string $status Status.
	 */
	public static function exists( string $status ): bool {
		return in_array( $status, self::ALL, true );
	}

	/**
	 * The one step forward from a status for an order of a method, or null when there is none.
	 *
	 * @param string $from   Current status.
	 * @param string $method `pickup` or `delivery` (Domain\Method).
	 */
	public static function next( string $from, string $method ): ?string {
		switch ( $from ) {
			case self::NEW:
				return self::IN_PROGRESS;
			case self::IN_PROGRESS:
				return self::READY;
			case self::READY:
				if ( Method::PICKUP === $method ) {
					return self::COLLECTED;
				}
				return Method::DELIVERY === $method ? self::DELIVERED : null;
			default:
				return null;
		}
	}

	/**
	 * The one step back staff may take from a status, or null when there is none.
	 *
	 * @param string $from Current status.
	 */
	public static function previous( string $from ): ?string {
		if ( self::IN_PROGRESS === $from ) {
			return self::NEW;
		}
		return self::READY === $from ? self::IN_PROGRESS : null;
	}

	/**
	 * The statuses staff may move an order of a method to: the step forward and the step back.
	 *
	 * @param string $from   Current status.
	 * @param string $method `pickup` or `delivery`.
	 * @return string[]
	 */
	public static function allowed( string $from, string $method ): array {
		return array_values( array_filter( array( self::next( $from, $method ), self::previous( $from ) ) ) );
	}

	/**
	 * Whether staff may move an order of $method from $from to $to.
	 *
	 * @param string $from   Current status.
	 * @param string $to     Wanted status.
	 * @param string $method `pickup` or `delivery`.
	 */
	public static function can( string $from, string $to, string $method ): bool {
		return in_array( $to, self::allowed( $from, $method ), true );
	}

	/**
	 * Whether the order sync may set $to on an order whose status is $from ("" for an order with none yet).
	 *
	 * @param string $from Current status, or "".
	 * @param string $to   `new` or `cancelled`.
	 */
	public static function can_sync( string $from, string $to ): bool {
		if ( self::NEW === $to ) {
			return '' === $from || self::CANCELLED === $from;
		}
		if ( self::CANCELLED === $to ) {
			return self::exists( $from ) && self::CANCELLED !== $from;
		}
		return false;
	}

	/**
	 * Whether the order is finished: handed over or cancelled.
	 *
	 * @param string $status Status.
	 */
	public static function is_final( string $status ): bool {
		return in_array( $status, array( self::COLLECTED, self::DELIVERED, self::CANCELLED ), true );
	}
}
