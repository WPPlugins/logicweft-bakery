<?php
/**
 * The bake list of one due date and the calendar of the next weeks.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use LogicWeft\Bakery\Capacity\DayLoad;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\Closure;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Operator\Alerts\AlertList;
use LogicWeft\Bakery\Operator\OrderCards;
use LogicWeft\Bakery\Printing\PrintMarks;
use LogicWeft\Bakery\Settings\Settings;
use WC_Order;
use WC_Product;

/**
 * Builds the `BakeList` and `Calendar` responses (docs/rest.md). Everything is counted from the WooCommerce orders
 * due on a date, never from the day-load counters; only the units in live cart holds come from the capacity
 * module, through Extend\Lookup::day_load(), and the limits are the ones the guard reads (Capacity\DayLoad::limit()).
 */
final class Board {

	/**
	 * The orders on a date's bake list (cancelled orders and orders still waiting for payment left out), each with
	 * its lines, read in one order query.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @return array<int, array{order: WC_Order, lines: array<int, array<string, mixed>>, waiting: bool}> `waiting`:
	 *         the order was paid after its date filled up and holds no units; it is listed but not baked or counted.
	 */
	public static function listed( string $day_local ): array {
		$out = array();
		foreach ( Orders::for_date( $day_local ) as $order ) {
			if ( Orders::listed( $order ) ) {
				$out[] = array(
					'order'   => $order,
					'lines'   => Orders::lines( $order ),
					'waiting' => Orders::waiting( $order ),
				);
			}
		}
		return $out;
	}

	/**
	 * The lines to bake among listed orders: those of orders that hold their place on the day.
	 *
	 * @param array<int, array{order: WC_Order, lines: array<int, array<string, mixed>>, waiting: bool}> $listed Entries from listed().
	 * @return array<int, array<string, mixed>>
	 */
	public static function lines( array $listed ): array {
		$lines = array();
		foreach ( $listed as $entry ) {
			if ( ! $entry['waiting'] ) {
				$lines = array_merge( $lines, $entry['lines'] );
			}
		}
		return $lines;
	}

	/**
	 * The bake list of a date: totals by product with the option breakdown, then the orders.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @return array<string, mixed>
	 */
	public static function bake_list( string $day_local ): array {
		$cards     = array();
		$conflicts = array();
		$counts    = array_fill_keys( array_diff( BakeStatus::all(), array( BakeStatus::CANCELLED ) ), 0 );
		$listed    = self::listed( $day_local );
		foreach ( $listed as $entry ) {
			$card    = OrderCards::card( $entry['order'], $entry['lines'] );
			$cards[] = $card;
			if ( ! $entry['waiting'] && isset( $counts[ $card['status'] ] ) ) {
				++$counts[ $card['status'] ];
			}
			if ( $card['conflict'] ) {
				$conflicts[] = (int) $card['id'];
			}
		}
		usort( $cards, array( self::class, 'compare' ) );

		$totals = Totals::of( self::lines( $listed ) );
		$rows   = array();
		$over   = array();
		foreach ( $totals['products'] as $product ) {
			$limit = DayLoad::limit( $product['product_id'], $day_local );
			if ( $limit > 0 && $product['units'] > $limit ) {
				$over[] = $product['product_id'];
			}
			$rows[] = array(
				'product_id' => $product['product_id'],
				'name'       => $product['name'],
				'units'      => $product['units'],
				'limit'      => $limit,
				'variations' => $product['variations'],
				'options'    => $product['options'],
				'texts'      => $product['texts'],
			);
		}
		$limit = DayLoad::limit( Demand::BAKERY, $day_local );

		return array(
			'date'       => $day_local,
			'today'      => Dates::today(),
			'timezone'   => wp_timezone_string(),
			'closed'     => Dates::weekday_closed( $day_local ) || null !== self::closure( self::closures( $day_local, $day_local ), $day_local ),
			'totals'     => $rows,
			'load'       => array(
				'units' => $totals['units'],
				'limit' => $limit,
			),
			'counts'     => $counts,
			'orders'     => $cards,
			'alerts'     => AlertList::for_day( $day_local, $conflicts, $over, $limit > 0 && $totals['units'] > $limit ),
			'printed_at' => Dates::moment( (string) PrintMarks::bake_list_printed( $day_local ) ),
		);
	}

	/**
	 * The calendar: units and orders per day against the limits, closed days and the closures that touch the range.
	 *
	 * @param string $from First day, store-local `Y-m-d`.
	 * @param int    $days Days, 1 to 62.
	 * @return array<string, mixed>
	 */
	public static function calendar( string $from, int $days ): array {
		$days     = max( 1, min( 62, $days ) );
		$to       = Day::add( $from, $days - 1 );
		$closures = self::closures( $from, $to );
		$booked   = array();
		foreach ( Orders::between( $from, $to ) as $order ) {
			$day = Lookup::due_date( $order );
			if ( null === $day || ! Orders::listed( $order ) ) {
				continue;
			}
			$demand = Lookup::demand( $order );
			if ( $demand->is_empty() ) {
				continue; // It holds no units on the day (paid after the date filled up): staff decide first.
			}
			$booked[ $day ] ??= array(
				'orders'   => 0,
				'units'    => 0,
				'products' => array(),
			);
			++$booked[ $day ]['orders'];
			$booked[ $day ]['units'] += $demand->total();
			foreach ( $demand->products() as $product_id => $units ) {
				$booked[ $day ]['products'][ $product_id ] = ( $booked[ $day ]['products'][ $product_id ] ?? 0 ) + $units;
			}
		}

		$out = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$day      = Day::add( $from, $i );
			$weekday  = Dates::weekday_closed( $day );
			$closure  = self::closure( $closures, $day );
			$load     = Lookup::day_load( $day );
			$products = array();
			foreach ( $booked[ $day ]['products'] ?? array() as $product_id => $units ) {
				$limit = DayLoad::limit( (int) $product_id, $day );
				if ( $limit > 0 ) {
					$products[] = array(
						'product_id' => (int) $product_id,
						'name'       => self::product_name( (int) $product_id ),
						'units'      => (int) $units,
						'limit'      => $limit,
					);
				}
			}
			usort( $products, static fn( array $a, array $b ): int => array( $a['name'], $a['product_id'] ) <=> array( $b['name'], $b['product_id'] ) );
			$out[] = array(
				'date'           => $day,
				'closed'         => $weekday || null !== $closure,
				'weekday_closed' => $weekday,
				'closure'        => null === $closure ? null : $closure->to_array(),
				'units'          => (int) ( $booked[ $day ]['units'] ?? 0 ),
				'held'           => (int) ( $load[0]['held'] ?? 0 ),
				'orders'         => (int) ( $booked[ $day ]['orders'] ?? 0 ),
				'limit'          => DayLoad::limit( Demand::BAKERY, $day ),
				'products'       => $products,
			);
		}

		return array(
			'from'     => $from,
			'today'    => Dates::today(),
			'timezone' => wp_timezone_string(),
			'limit'    => max( 0, (int) Settings::get( Settings::DAILY_LIMIT ) ),
			'days'     => $out,
			'closures' => array_map( static fn( Closure $closure ): array => $closure->to_array(), $closures ),
		);
	}

	/**
	 * Bake list order: by time window (orders without one first), then status, then order number.
	 *
	 * @param array<string, mixed> $a An `OrderCard`.
	 * @param array<string, mixed> $b An `OrderCard`.
	 */
	public static function compare( array $a, array $b ): int {
		$rank = array_flip( BakeStatus::all() );
		$by   = array( (string) ( $a['window']['value'] ?? '' ), $rank[ $a['status'] ] ?? 99 ) <=> array( (string) ( $b['window']['value'] ?? '' ), $rank[ $b['status'] ] ?? 99 );
		return 0 !== $by ? $by : strnatcmp( (string) $a['number'], (string) $b['number'] );
	}

	/**
	 * The closures that touch a range of days; none when no reader is set.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return Closure[]
	 */
	private static function closures( string $from, string $to ): array {
		$reader = Services::closures();
		return null === $reader ? array() : array_values( $reader->between( $from, $to ) );
	}

	/**
	 * The first closure that covers a day, or null.
	 *
	 * @param Closure[] $closures Closures.
	 * @param string    $day      Store-local `Y-m-d`.
	 */
	private static function closure( array $closures, string $day ): ?Closure {
		foreach ( $closures as $closure ) {
			if ( $closure->covers( $day ) ) {
				return $closure;
			}
		}
		return null;
	}

	/**
	 * A product's name, or "#id" when it no longer exists.
	 *
	 * @param int $product_id Product id.
	 */
	private static function product_name( int $product_id ): string {
		$product = wc_get_product( $product_id );
		return $product instanceof WC_Product ? (string) $product->get_name() : '#' . $product_id;
	}
}
