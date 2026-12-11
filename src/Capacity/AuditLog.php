<?php
/**
 * Reading the audit log.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

/**
 * Audit rows of one object, newest first (the admin order panel's history).
 */
final class AuditLog {

	/**
	 * Rows for an entity.
	 *
	 * @param string $entity    Entity, e.g. "order".
	 * @param int    $entity_id Id.
	 * @param int    $limit     Most rows.
	 * @return array<int, array{action: string, before: string, after: string, reason: string, user: int, at: string}>
	 */
	public static function for_entity( string $entity, int $entity_id, int $limit = 20 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT action, before_json, after_json, reason_code, actor_user_id, created_at FROM %i WHERE entity = %s AND entity_id = %d ORDER BY id DESC LIMIT %d', Tables::name( 'audit_log' ), $entity, $entity_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; a short history on one screen.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'action' => (string) $row['action'],
				'before' => (string) ( $row['before_json'] ?? '' ),
				'after'  => (string) ( $row['after_json'] ?? '' ),
				'reason' => (string) ( $row['reason_code'] ?? '' ),
				'user'   => (int) ( $row['actor_user_id'] ?? 0 ),
				'at'     => (string) $row['created_at'],
			);
		}
		return $out;
	}
}
