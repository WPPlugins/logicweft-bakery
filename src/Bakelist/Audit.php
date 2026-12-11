<?php
/**
 * The audit log for staff changes to orders.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Bakery\Install\Schema;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditEntry;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\WpdbAuditStore;

/**
 * Writes and reads `wp_lwbakery_audit_log` through the shared library's audit store (docs/rest.md "Audit log
 * actions"): who changed what on an order, from which state to which, with the offline queue's op id. The row's
 * day is today on the store's calendar.
 */
final class Audit {

	public const STATUS = 'order.status';

	public const ENTITY_ORDER = 'order';

	/**
	 * An op id as the Operator App makes them: letters, digits and hyphens, 8 to 64 characters.
	 */
	public const OP_ID = '/^[A-Za-z0-9-]{8,64}$/';

	/**
	 * The store over the plugin's audit table.
	 */
	public static function store(): WpdbAuditStore {
		global $wpdb;
		return new WpdbAuditStore( $wpdb, Schema::table( $wpdb->prefix, 'audit_log' ) );
	}

	/**
	 * A usable op id, or null.
	 *
	 * @param mixed $op_id What the request sent.
	 */
	public static function op_id( mixed $op_id ): ?string {
		return is_string( $op_id ) && 1 === preg_match( self::OP_ID, $op_id ) ? $op_id : null;
	}

	/**
	 * Writes one row and returns its id.
	 *
	 * @param string      $action    What happened, e.g. "order.status".
	 * @param string      $entity    What it happened to.
	 * @param int         $entity_id Its id.
	 * @param mixed       $before    State before (JSON-encodable).
	 * @param mixed       $after     State after.
	 * @param int         $user_id   Who did it (0 for the system).
	 * @param string|null $op_id     The offline queue's op id.
	 * @param string|null $reason    A note.
	 */
	public static function record( string $action, string $entity, int $entity_id, mixed $before, mixed $after, int $user_id, ?string $op_id = null, ?string $reason = null ): int {
		return self::store()->add(
			new AuditEntry(
				Schema::LIBRARY_KEY,
				Dates::today(),
				$user_id > 0 ? $user_id : null,
				null,
				$op_id,
				$action,
				$entity,
				$entity_id,
				$before,
				$after,
				null,
				null === $reason || '' === $reason ? null : mb_substr( $reason, 0, 255 ),
				null,
				null,
				new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) )
			)
		);
	}

	/**
	 * Whether a change with this op id is already recorded for the order (a replayed offline write).
	 *
	 * @param int    $order_id Order id.
	 * @param string $op_id    Op id.
	 */
	public static function has_op( int $order_id, string $op_id ): bool {
		foreach ( self::store()->for_entity( self::ENTITY_ORDER, $order_id, 100 ) as $row ) {
			if ( (string) ( $row['op_id'] ?? '' ) === $op_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * An order's bake status history, newest first (docs/rest.md `OrderDetail.history`).
	 *
	 * @param int $order_id Order id.
	 * @return array<int, array{at: string, user: string, from: string, to: string, reason: string}>
	 */
	public static function history( int $order_id ): array {
		$out = array();
		foreach ( self::store()->for_entity( self::ENTITY_ORDER, $order_id, 50 ) as $row ) {
			if ( self::STATUS !== ( $row['action'] ?? '' ) ) {
				continue;
			}
			$user  = isset( $row['actor_user_id'] ) ? get_userdata( (int) $row['actor_user_id'] ) : false;
			$out[] = array(
				'at'     => (string) Dates::moment( (string) ( $row['created_at'] ?? '' ) ),
				'user'   => $user ? (string) $user->display_name : '',
				'from'   => self::status_in( (string) ( $row['before_json'] ?? '' ) ),
				'to'     => self::status_in( (string) ( $row['after_json'] ?? '' ) ),
				'reason' => (string) ( $row['reason_text'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * The bake status in one side of an `order.status` row: the status itself as a JSON string (docs/rest.md), or
	 * "" for none.
	 *
	 * @param string $json `before_json` or `after_json`.
	 */
	private static function status_in( string $json ): string {
		$value = '' === $json ? null : json_decode( $json, true );
		if ( is_array( $value ) ) {
			$value = $value['status'] ?? '';
		}
		return is_string( $value ) ? $value : '';
	}
}
