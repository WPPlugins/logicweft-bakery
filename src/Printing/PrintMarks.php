<?php
/**
 * Which order sheets and bake lists were printed.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Printing;

use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Bakelist\Orders;
use LogicWeft\Bakery\Capacity\EventLog;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\OrderMeta;

/**
 * A browser cannot tell a page whether the printer printed, so staff confirm and the app marks it: an order's
 * sheets on the order (`_lwbakery_printed_at`), a day's bake list in one small option that keeps the dates from
 * KEEP_DAYS days ago onward. Orders without a mark show under "Order sheets to print" on the bake list. A mark is
 * not a change to the order's state, so it leaves `_lwbakery_version` alone and never makes a status change stale.
 */
final class PrintMarks {

	public const OPTION = 'lwbakery_printed_bake_lists';

	public const KEEP_DAYS = 14;

	public const KIND_ORDER_SHEET = 'order_sheet';
	public const KIND_BAKE_LIST   = 'bake_list';

	/**
	 * Marks orders' sheets printed now and returns the ids marked (orders without a due date are skipped).
	 *
	 * @param int[] $ids Order ids.
	 * @return array{ids: int[], printed_at: string} The ids marked and the UTC time.
	 */
	public static function order_sheets( array $ids ): array {
		$done = array();
		$now  = Dates::now_utc();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$order = Orders::get( $id );
			if ( null === $order || ! Orders::dated( $order ) ) {
				continue;
			}
			$order->update_meta_data( OrderMeta::PRINTED_AT, $now );
			$order->save();
			$done[] = $id;
			EventLog::record( 'order.printed', 'order', $id, array( 'kind' => self::KIND_ORDER_SHEET ) );
		}
		return array(
			'ids'        => $done,
			'printed_at' => $now,
		);
	}

	/**
	 * Marks a date's bake list printed now and returns the UTC time.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 */
	public static function bake_list( string $day_local ): string {
		$now   = Dates::now_utc();
		$keep  = Day::add( Dates::today(), -self::KEEP_DAYS );
		$marks = array_filter( self::all(), static fn( string $day ): bool => $day >= $keep, ARRAY_FILTER_USE_KEY );

		$marks[ $day_local ] = $now;
		update_option( self::OPTION, $marks, false );
		EventLog::record( 'bake_list.printed', 'bake_list', null, array( 'date' => $day_local ) );
		return $now;
	}

	/**
	 * When a date's bake list was last marked printed (UTC), or null.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 */
	public static function bake_list_printed( string $day_local ): ?string {
		return self::all()[ $day_local ] ?? null;
	}

	/**
	 * Every mark: date => UTC time.
	 *
	 * @return array<string, string>
	 */
	private static function all(): array {
		$marks = get_option( self::OPTION, array() );
		return is_array( $marks ) ? array_filter( $marks, 'is_string' ) : array();
	}
}
