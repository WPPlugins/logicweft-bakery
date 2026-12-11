<?php
/**
 * Raw rows the demo leaves in the plugin's own tables.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Demo;

use LogicWeft\Bakery\Capacity\Tables;

/**
 * The day-load rows the demo's orders created and the log rows the demo wrote (audit log and change feed),
 * deleted with the demo. Day-load rows go only while nothing is booked or held on them, so a real order that took
 * units on a demo day keeps its count. One prepared statement per id: the demo has a few dozen rows.
 */
final class DemoRows {

	/**
	 * The ids of the day-load rows of the dates from $from to $to.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 * @return int[]
	 */
	public static function load_ids( string $from, string $to ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE day_local BETWEEN %s AND %s', Tables::name( 'day_load' ), $from, $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; listing what the demo adds.
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Deletes empty day-load rows among ids.
	 *
	 * @param int[] $ids Day-load ids.
	 * @return int Rows deleted.
	 */
	public static function delete_empty_loads( array $ids ): int {
		global $wpdb;
		$deleted = 0;
		foreach ( self::ids( $ids ) as $id ) {
			$deleted += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d AND booked = 0 AND held = 0', Tables::name( 'day_load' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		}
		return $deleted;
	}

	/**
	 * Counts empty day-load rows among ids.
	 *
	 * @param int[] $ids Day-load ids.
	 */
	public static function count_empty_loads( array $ids ): int {
		global $wpdb;
		$count = 0;
		foreach ( self::ids( $ids ) as $id ) {
			$count += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d AND booked = 0 AND held = 0', Tables::name( 'day_load' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; checking the demo is gone.
		}
		return $count;
	}

	/**
	 * Deletes the audit-log and change-feed rows about some orders, closures or day-load rows.
	 *
	 * @param string $entity `order`, `closure` or `day_load`.
	 * @param int[]  $ids    Their ids.
	 */
	public static function forget( string $entity, array $ids ): void {
		global $wpdb;
		foreach ( self::ids( $ids ) as $id ) {
			foreach ( array( 'audit_log', 'events' ) as $table ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE entity = %s AND entity_id = %d', Tables::name( $table ), $entity, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
			}
		}
	}

	/**
	 * Positive unique ids.
	 *
	 * @param int[] $ids Ids.
	 * @return int[]
	 */
	private static function ids( array $ids ): array {
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
	}
}
