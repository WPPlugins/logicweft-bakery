<?php
/**
 * Read-only lookups for other plugins.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Extend;

use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\OrderMeta;
use WC_Order;

/**
 * What an order asks of the bakery (its due date, time window, method, bake status and the units it holds), and
 * the units booked and held on a date. Order values are read through `WC_Order` only, so they work with HPOS on
 * and off.
 */
final class Lookup {

	/**
	 * Reads the load of a date: product id (0 = the whole bakery) => booked and held units.
	 *
	 * @var (callable(string): array<int, array{booked: int, held: int}>)|null
	 */
	private static $day_load = null;

	/**
	 * The order's due date as a store-local `Y-m-d`, or null when the order has none.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function due_date( WC_Order $order ): ?string {
		$day = (string) $order->get_meta( OrderMeta::DUE_DATE, true );
		return Day::valid( $day ) ? $day : null;
	}

	/**
	 * The order's time window as `HH:MM-HH:MM`, or "" when it has none.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function time_window( WC_Order $order ): string {
		return (string) $order->get_meta( OrderMeta::TIME_WINDOW, true );
	}

	/**
	 * `pickup` or `delivery`, or null for an order without a due date.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function method( WC_Order $order ): ?string {
		$method = (string) $order->get_meta( OrderMeta::METHOD, true );
		return Method::exists( $method ) ? $method : null;
	}

	/**
	 * The order's bake status (Domain\BakeStatus), or null before it is booked.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function status( WC_Order $order ): ?string {
		$status = (string) $order->get_meta( OrderMeta::STATUS, true );
		return BakeStatus::exists( $status ) ? $status : null;
	}

	/**
	 * The units the order holds on its due date; empty when it holds none (not booked yet, or released).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function demand( WC_Order $order ): Demand {
		return Demand::from_json( (string) $order->get_meta( OrderMeta::DEMAND, true ) );
	}

	/**
	 * Units booked and held on a date: product id => `{ booked, held }`, with product 0 for the whole bakery.
	 * Only products with a daily limit, and the bakery when it has one, are counted; a date nobody took is empty.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @return array<int, array{booked: int, held: int}>
	 */
	public static function day_load( string $day_local ): array {
		if ( null === self::$day_load || ! Day::valid( $day_local ) ) {
			return array();
		}
		return ( self::$day_load )( $day_local );
	}

	/**
	 * Sets the reader behind day_load(). The capacity module registers its own when the plugin boots.
	 *
	 * @param callable $reader Takes a store-local `Y-m-d` and returns product id => `{ booked, held }`.
	 *
	 * @phpstan-param callable(string): array<int, array{booked: int, held: int}> $reader
	 */
	public static function use_day_load( callable $reader ): void {
		self::$day_load = $reader;
	}
}
