<?php
/**
 * The Operator App's change feed: `wp_lwbakery_events`.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator;

use LogicWeft\Bakery\Install\Installer;
use LogicWeft\Bakery\Install\Schema;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\Feed\FeedSource;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; this class is the feed's reader, and the feed must be current.

/**
 * The change feed's reader (wc-ops-core ADR-001 §5) over `wp_lwbakery_events`, and its daily prune. Every change
 * writes its event with Capacity\EventLog::record() after it commits; the event types, entities and payloads are
 * the table in docs/rest.md "Change feed events". Payloads hold ids, dates and states only, never names, addresses,
 * notes or the text a customer typed. Events older than RETENTION_DAYS are pruned daily.
 */
final class Events implements FeedSource {

	public const RETENTION_DAYS = 14;

	public const PRUNED_OPTION = 'lwbakery_events_pruned_seq';

	public const PRUNE_HOOK = 'lwbakery_prune_events';

	public const GROUP = Installer::AS_GROUP;

	/**
	 * Hooks the daily prune.
	 */
	public static function register(): void {
		add_action( self::PRUNE_HOOK, array( new self(), 'prune' ) );
		add_action(
			'init',
			static function (): void {
				if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) && ! as_has_scheduled_action( self::PRUNE_HOOK, array(), self::GROUP ) ) {
					as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::PRUNE_HOOK, array(), self::GROUP );
				}
			}
		);
	}

	/**
	 * Full table name.
	 */
	private static function table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, 'events' );
	}

	/**
	 * The highest sequence number.
	 *
	 * @param int $scope Part of the shared library's FeedSource interface; not used.
	 */
	public function latest_seq( int $scope ): int {
		unset( $scope );
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i', self::table() ) );
	}

	/**
	 * Events after a sequence number, oldest first.
	 *
	 * @param int      $scope Part of the shared library's FeedSource interface; not used.
	 * @param int      $since Sequence number to start after.
	 * @param string[] $types Only these types; empty for all.
	 * @param int      $limit At most this many.
	 * @return array<int, array<string, mixed>>
	 */
	public function since( int $scope, int $since, array $types, int $limit ): array {
		unset( $scope );
		global $wpdb;
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE seq > %d ORDER BY seq ASC LIMIT %d', self::table(), $since, $limit ),
			ARRAY_A
		);
		$events = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( array() !== $types && ! in_array( (string) $row['type'], $types, true ) ) {
				continue;
			}
			$payload  = json_decode( (string) $row['payload_json'], true );
			$events[] = array(
				'seq'        => (int) $row['seq'],
				'type'       => (string) $row['type'],
				'entity'     => (string) $row['entity'],
				'entity_id'  => (int) $row['entity_id'],
				'payload'    => is_array( $payload ) ? $payload : array(),
				'created_at' => (string) $row['created_at'],
			);
		}
		return $events;
	}

	/**
	 * The highest sequence number pruned so far.
	 */
	public function pruned_seq(): int {
		return (int) get_option( self::PRUNED_OPTION, 0 );
	}

	/**
	 * Deletes events older than the retention, remembering the highest deleted seq so clients behind it reset.
	 */
	public function prune(): void {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
		$max    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i WHERE created_at < %s', self::table(), $cutoff ) );
		if ( $max <= 0 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seq <= %d', self::table(), $max ) );
		update_option( self::PRUNED_OPTION, max( $max, $this->pruned_seq() ), false );
	}
}
