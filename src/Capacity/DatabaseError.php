<?php
/**
 * A failed query.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

use RuntimeException;

/**
 * Thrown when a day-load query fails, so the transaction rolls back instead of committing half a change.
 */
final class DatabaseError extends RuntimeException {

	/**
	 * The error of the last $wpdb query.
	 */
	public static function last(): self {
		global $wpdb;
		$message = (string) $wpdb->last_error;
		return new self( '' === $message ? 'Database query failed.' : $message );
	}

	/**
	 * Whether retrying the transaction may succeed: a deadlock, a lock wait timeout, or MariaDB's snapshot isolation
	 * (`innodb_snapshot_isolation`, on by default since 11.6) refusing a lock on a row that changed after the
	 * transaction's first plain read.
	 */
	public function retryable(): bool {
		$message = strtolower( $this->getMessage() );
		return str_contains( $message, 'deadlock' ) || str_contains( $message, 'lock wait timeout' ) || str_contains( $message, 'record has changed since last read' );
	}

	/**
	 * Whether a unique key refused an insert: another request wrote the same row first.
	 */
	public function duplicate(): bool {
		return str_contains( strtolower( $this->getMessage() ), 'duplicate entry' );
	}
}
