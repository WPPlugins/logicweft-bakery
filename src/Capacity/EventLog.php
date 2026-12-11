<?php
/**
 * Change-feed rows.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

/**
 * Writes `wp_lwbakery_events` rows (the core change feed's `domain.action` types) inside the transaction of the
 * change, so the Operator App's feed never shows a change that was rolled back.
 */
final class EventLog {

	/**
	 * Records one event.
	 *
	 * @param string               $type      e.g. "date.load", "order.booked" (docs/rest.md "Change feed events").
	 * @param string               $entity    e.g. "day_load", "order".
	 * @param int|null             $entity_id Id.
	 * @param array<string, mixed> $payload   Small payload (ids and numbers, never personal data).
	 * @throws DatabaseError On a failed insert.
	 */
	public static function record( string $type, string $entity, ?int $entity_id, array $payload = array() ): void {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; written inside the change's transaction.
			Tables::name( 'events' ),
			array(
				'type'          => substr( $type, 0, 48 ),
				'entity'        => substr( $entity, 0, 32 ),
				'entity_id'     => $entity_id,
				'payload_json'  => array() === $payload ? null : wp_json_encode( $payload ),
				'actor_user_id' => get_current_user_id() > 0 ? get_current_user_id() : null,
				'created_at'    => Clock::sql( Clock::now() ),
			)
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
	}
}
