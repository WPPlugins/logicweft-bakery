<?php
/**
 * Closed days in the database.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicWeft\Bakery\Domain\Closure;
use LogicWeft\Bakery\Domain\ClosureReader;
use LogicWeft\Bakery\Domain\ClosureWriter;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Install\Schema;
use LogicWeft\Bakery\Rest\AdminResponses;
use Throwable;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditEntry;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\WpdbAuditStore;
use WP_Error;
use wpdb;

/**
 * Reads and writes `wp_lwbakery_closures`: whole store-local days from `starts_on` to `ends_on`, both included.
 * It is the reader the date picker's availability asks (one query for a range) and the writer behind the Closed
 * days screen and the Operator App's calendar. A changed or removed row is checked against its `version`: a stale
 * one answers `409 lwbakery_conflict` with the current closure. Every change writes a `closure.changed` event to
 * the change feed and a row to the audit log (docs/rest.md "Change feed events"); a failed event or audit write
 * never undoes the change. Every query is prepared.
 */
final class ClosureRepository implements ClosureReader, ClosureWriter {

	/**
	 * Most closures a list returns.
	 */
	public const MAX_ROWS = 1000;

	/**
	 * Days of history the list can include.
	 */
	public const PAST_DAYS = 90;

	/**
	 * The closures that cover at least one day from $from to $to, both included, ordered by first day.
	 *
	 * @param string $from First day, store-local `Y-m-d`.
	 * @param string $to   Last day, store-local `Y-m-d`.
	 * @return Closure[]
	 */
	public function between( string $from, string $to ): array {
		if ( ! Day::valid( $from ) || ! Day::valid( $to ) || $to < $from ) {
			return array();
		}
		$db = self::db();
		return self::closures( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE starts_on <= %s AND ends_on >= %s ORDER BY starts_on, id LIMIT %d', self::table( 'closures' ), $to, $from, self::MAX_ROWS ), ARRAY_A ) );
	}

	/**
	 * The closures that have not ended before a day, ordered by first day.
	 *
	 * @param string $today Today in the store's time zone, `Y-m-d`.
	 * @param bool   $past  Whether to add those that ended in the last PAST_DAYS days.
	 * @return Closure[]
	 */
	public function upcoming( string $today, bool $past = false ): array {
		if ( ! Day::valid( $today ) ) {
			return array();
		}
		$db    = self::db();
		$since = $past ? Day::add( $today, -self::PAST_DAYS ) : $today;
		return self::closures( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE ends_on >= %s ORDER BY starts_on, id LIMIT %d', self::table( 'closures' ), $since, self::MAX_ROWS ), ARRAY_A ) );
	}

	/**
	 * One closure, or null.
	 *
	 * @param int $id Closure id.
	 */
	public function find( int $id ): ?Closure {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'closures' ), $id ), ARRAY_A );
		return is_array( $row ) ? ( self::closures( array( $row ) )[0] ?? null ) : null;
	}

	/**
	 * Saves a new closure (id 0) built by Closure::validate() or ClosureInput::validate().
	 *
	 * @param Closure $closure Closure to add; `created_by` is the signed-in user when it has none.
	 * @return Closure|WP_Error The saved closure with its id and version 1, or `lwbakery_not_saved` (500).
	 */
	public function add( Closure $closure ) {
		$db   = self::db();
		$now  = current_time( 'mysql', true );
		$user = $closure->created_by ?? ( get_current_user_id() > 0 ? get_current_user_id() : null );
		$row  = array(
			'starts_on'  => $closure->starts_on,
			'ends_on'    => $closure->ends_on,
			'reason'     => $closure->reason,
			'version'    => 1,
			'created_at' => $now,
			'updated_at' => $now,
		);
		$form = array( '%s', '%s', '%s', '%d', '%s', '%s' );
		if ( null !== $user ) {
			$row['created_by'] = $user;
			$form[]            = '%d';
		}
		if ( false === $db->insert( self::table( 'closures' ), $row, $form ) ) {
			return AdminResponses::not_saved();
		}
		$saved = $this->find( (int) $db->insert_id );
		if ( null === $saved ) {
			return AdminResponses::not_saved();
		}
		self::event( $saved, false );
		self::audit( 'closure.added', $saved->id, null, $saved->to_array(), $saved->reason );
		return $saved;
	}

	/**
	 * Saves a changed closure when it is still at $version.
	 *
	 * @param Closure $closure Closure with the new values.
	 * @param int     $version Version the change was made from.
	 * @return Closure|WP_Error The saved closure; `lwbakery_not_found` (404), or `lwbakery_conflict` (409) with the
	 *                          current closure in `data.current`.
	 */
	public function update( Closure $closure, int $version ) {
		$db     = self::db();
		$before = $this->find( $closure->id );
		if ( null === $before ) {
			return AdminResponses::not_found();
		}
		$changed = $db->query(
			$db->prepare(
				'UPDATE %i SET starts_on = %s, ends_on = %s, reason = %s, version = version + 1, updated_at = %s WHERE id = %d AND version = %d',
				self::table( 'closures' ),
				$closure->starts_on,
				$closure->ends_on,
				$closure->reason,
				current_time( 'mysql', true ),
				$closure->id,
				$version
			)
		);
		if ( false === $changed ) {
			return AdminResponses::not_saved();
		}
		$current = $this->find( $closure->id );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		if ( 1 !== $changed ) {
			return AdminResponses::conflict( $current->to_array() );
		}
		self::event( $current, false );
		self::audit( 'closure.changed', $current->id, $before->to_array(), $current->to_array(), $current->reason );
		return $current;
	}

	/**
	 * Removes a closure.
	 *
	 * @param int      $id      Closure id.
	 * @param int|null $version The version the screen last saw, or null to remove whatever is there.
	 * @return true|WP_Error True; `lwbakery_not_found` (404) or, when $version is stale, `lwbakery_conflict` (409)
	 *                       with the current closure in `data.current`.
	 */
	public function remove( int $id, ?int $version = null ) {
		$db     = self::db();
		$before = $this->find( $id );
		if ( null === $before ) {
			return AdminResponses::not_found();
		}
		$sql     = null === $version
			? $db->prepare( 'DELETE FROM %i WHERE id = %d', self::table( 'closures' ), $id )
			: $db->prepare( 'DELETE FROM %i WHERE id = %d AND version = %d', self::table( 'closures' ), $id, $version );
		$deleted = $db->query( $sql );
		if ( false === $deleted ) {
			return AdminResponses::not_saved();
		}
		if ( 1 !== $deleted ) {
			$current = $this->find( $id );
			return null === $current ? AdminResponses::not_found() : AdminResponses::conflict( $current->to_array() );
		}
		self::event( $before, true );
		self::audit( 'closure.removed', $before->id, $before->to_array(), null, $before->reason );
		return true;
	}

	/**
	 * Closures from rows; a row that no longer makes a valid closure is skipped.
	 *
	 * @param array<int, mixed> $rows Rows.
	 * @return Closure[]
	 */
	private static function closures( array $rows ): array {
		$closures = array();
		foreach ( $rows as $row ) {
			try {
				$closures[] = Closure::from_row( (array) $row );
			} catch ( InvalidArgumentException ) {
				continue;
			}
		}
		return $closures;
	}

	/**
	 * Writes the `closure.changed` feed event: ids, dates and a flag only.
	 *
	 * @param Closure $closure The closure as it is now (or was, when deleted).
	 * @param bool    $deleted Whether it was removed.
	 */
	private static function event( Closure $closure, bool $deleted ): void {
		$db = self::db();
		$db->insert(
			self::table( 'events' ),
			array(
				'type'         => 'closure.changed',
				'entity'       => 'closure',
				'entity_id'    => $closure->id,
				'payload_json' => (string) wp_json_encode(
					array(
						'starts_on' => $closure->starts_on,
						'ends_on'   => $closure->ends_on,
						'deleted'   => $deleted,
					)
				),
				'created_at'   => current_time( 'mysql', true ),
			) + ( get_current_user_id() > 0 ? array( 'actor_user_id' => get_current_user_id() ) : array() ),
			get_current_user_id() > 0 ? array( '%s', '%s', '%d', '%s', '%s', '%d' ) : array( '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Writes an audit row through the shared library's audit store, dated by the store-local day, as the signed-in
	 * user. A failed write is logged and never stops the change.
	 *
	 * @param string                    $action    `closure.added`, `closure.changed` or `closure.removed`.
	 * @param int                       $id        Closure id.
	 * @param array<string, mixed>|null $before    The closure before, or null.
	 * @param array<string, mixed>|null $after     The closure after, or null.
	 * @param string                    $reason    The closure's staff note.
	 */
	private static function audit( string $action, int $id, ?array $before, ?array $after, string $reason ): void {
		$db   = self::db();
		$now  = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$user = get_current_user_id();
		try {
			( new WpdbAuditStore( $db, self::table( 'audit_log' ) ) )->add(
				new AuditEntry(
					Schema::LIBRARY_KEY,
					$now->setTimezone( wp_timezone() )->format( 'Y-m-d' ),
					$user > 0 ? $user : null,
					null,
					null,
					$action,
					'closure',
					$id,
					$before,
					$after,
					null,
					'' === $reason ? null : mb_substr( $reason, 0, 255 ),
					null,
					null,
					$now
				)
			);
		} catch ( Throwable $error ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( 'Audit entry not written: ' . $error->getMessage(), array( 'source' => 'logicweft-bakery' ) );
			}
		}
	}

	/**
	 * A full table name.
	 *
	 * @param string $table Short name.
	 */
	private static function table( string $table ): string {
		return Schema::table( self::db()->prefix, $table );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
