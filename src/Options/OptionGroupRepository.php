<?php
/**
 * Option groups in the database.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Domain\Option;
use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Install\Schema;
use LogicWeft\Bakery\Rest\AdminResponses;
use RuntimeException;
use Throwable;
use WP_Error;
use wpdb;

/**
 * Reads and writes `wp_lwbakery_option_groups` and `wp_lwbakery_options`. A group is always read and written with
 * its options: a write replaces the group's options in one transaction (an option with an id of the group is
 * updated, one without is added, the rest are deleted), bumps the group's `version` and refuses a stale one with
 * `409 lwbakery_conflict` and the current group. Every query is prepared. Groups read in a request are remembered
 * until the next write, so a cart with several lines of the same cake reads them once.
 */
final class OptionGroupRepository implements GroupSource {

	/**
	 * Most groups a list returns.
	 */
	public const MAX_GROUPS = 1000;

	/**
	 * Groups read in this request: id => group, or null when there is none.
	 *
	 * @var array<int, OptionGroup|null>
	 */
	private static array $memo = array();

	/**
	 * Every group, inactive ones too, by `sort_order` then id, each with all its options.
	 *
	 * @return OptionGroup[]
	 */
	public function all(): array {
		$db   = self::db();
		$rows = (array) $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY sort_order, id LIMIT %d', self::table( 'option_groups' ), self::MAX_GROUPS ), ARRAY_A );
		return array_values( $this->build( $rows ) );
	}

	/**
	 * One group with its options, or null.
	 *
	 * @param int $id Group id.
	 */
	public function find( int $id ): ?OptionGroup {
		return $this->find_many( array( $id ) )[ $id ] ?? null;
	}

	/**
	 * The groups with these ids, each with all its options, in the order asked. Ids that no longer exist are left
	 * out.
	 *
	 * @param int[] $ids Group ids.
	 * @return array<int, OptionGroup> Keyed by group id.
	 */
	public function find_many( array $ids ): array {
		$ids     = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
		$missing = array_values( array_filter( $ids, static fn( int $id ): bool => ! array_key_exists( $id, self::$memo ) ) );
		if ( array() !== $missing ) {
			$db   = self::db();
			$rows = (array) $db->get_results(
				$db->prepare(
					sprintf( 'SELECT * FROM %%i WHERE id IN (%s)', implode( ',', array_fill( 0, count( $missing ), '%d' ) ) ),
					array_merge( array( self::table( 'option_groups' ) ), $missing )
				),
				ARRAY_A
			);
			$this->build( $rows );
			foreach ( $missing as $id ) {
				if ( ! array_key_exists( $id, self::$memo ) ) {
					self::$memo[ $id ] = null;
				}
			}
		}
		$found = array();
		foreach ( $ids as $id ) {
			if ( null !== self::$memo[ $id ] ) {
				$found[ $id ] = self::$memo[ $id ];
			}
		}
		return $found;
	}

	/**
	 * The sort order that puts a new group after every other.
	 */
	public function next_sort_order(): int {
		$db = self::db();
		return min( OptionGroup::MAX_SORT, (int) $db->get_var( $db->prepare( 'SELECT COALESCE(MAX(sort_order), -1) + 1 FROM %i', self::table( 'option_groups' ) ) ) );
	}

	/**
	 * Saves a new group with its options.
	 *
	 * @param OptionGroup $group Group built by OptionGroup::validate() (its id and its options' ids are ignored).
	 * @return OptionGroup|WP_Error The saved group with its ids and version 1.
	 */
	public function create( OptionGroup $group ) {
		$db  = self::db();
		$now = current_time( 'mysql', true );
		$id  = $this->transaction(
			static function () use ( $db, $group, $now ) {
				self::must(
					$db->insert(
						self::table( 'option_groups' ),
						$group->to_row() + array(
							'version'    => 1,
							'created_at' => $now,
							'updated_at' => $now,
						),
						array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%s', '%s' )
					)
				);
				$id = (int) $db->insert_id;
				foreach ( $group->options as $option ) {
					self::insert_option( $db, $id, $option, $now );
				}
				return $id;
			}
		);
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		return $this->find( (int) $id ) ?? AdminResponses::not_saved();
	}

	/**
	 * Saves a changed group and replaces its options, when the group is still at $version.
	 *
	 * @param OptionGroup $group   Group with the new values and the full list of options.
	 * @param int         $version Version the change was made from.
	 * @return OptionGroup|WP_Error The saved group; `lwbakery_conflict` (409) with the current group when someone
	 *                              else changed it, `lwbakery_not_found` (404) when it is gone.
	 */
	public function update( OptionGroup $group, int $version ) {
		$db     = self::db();
		$now    = current_time( 'mysql', true );
		$result = $this->transaction(
			static function () use ( $db, $group, $version, $now ) {
				$row     = $group->to_row();
				$changed = self::must(
					$db->query(
						$db->prepare(
							'UPDATE %i SET name = %s, label = %s, kind = %s, required = %d, min_select = %d, max_select = %d, max_length = %d, price = %s, sort_order = %d, active = %d, version = version + 1, updated_at = %s WHERE id = %d AND version = %d',
							self::table( 'option_groups' ),
							$row['name'],
							$row['label'],
							$row['kind'],
							$row['required'],
							$row['min_select'],
							$row['max_select'],
							$row['max_length'],
							$row['price'],
							$row['sort_order'],
							$row['active'],
							$now,
							$group->id,
							$version
						)
					)
				);
				if ( 1 !== $changed ) {
					return false;
				}
				$existing = array_map( 'intval', (array) $db->get_col( $db->prepare( 'SELECT id FROM %i WHERE group_id = %d', self::table( 'options' ), $group->id ) ) );
				$kept     = array();
				foreach ( $group->options as $option ) {
					if ( $option->id > 0 && in_array( $option->id, $existing, true ) && ! in_array( $option->id, $kept, true ) ) {
						self::must(
							$db->update(
								self::table( 'options' ),
								array( 'group_id' => $group->id ) + $option->to_row() + array( 'updated_at' => $now ),
								array(
									'id'       => $option->id,
									'group_id' => $group->id,
								),
								array( '%d', '%s', '%s', '%d', '%d', '%d', '%s' ),
								array( '%d', '%d' )
							)
						);
						$kept[] = $option->id;
					} else {
						self::insert_option( $db, $group->id, $option, $now );
					}
				}
				foreach ( array_diff( $existing, $kept ) as $gone ) {
					self::must( $db->query( $db->prepare( 'DELETE FROM %i WHERE id = %d AND group_id = %d', self::table( 'options' ), $gone, $group->id ) ) );
				}
				return true;
			}
		);
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		$current = $this->find( $group->id );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		return true === $result ? $current : AdminResponses::conflict( $current->to_array() );
	}

	/**
	 * Deletes a group and its options, when the group is still at $version (any version when null). Products that
	 * list the group keep its id in their meta; unknown ids are ignored when a product is read.
	 *
	 * @param int      $id      Group id.
	 * @param int|null $version Version the deletion was asked from.
	 * @return true|WP_Error True; `lwbakery_conflict` (409) with the current group, or `lwbakery_not_found` (404).
	 */
	public function delete( int $id, ?int $version = null ) {
		$db     = self::db();
		$result = $this->transaction(
			static function () use ( $db, $id, $version ) {
				$sql = null === $version
					? $db->prepare( 'DELETE FROM %i WHERE id = %d', self::table( 'option_groups' ), $id )
					: $db->prepare( 'DELETE FROM %i WHERE id = %d AND version = %d', self::table( 'option_groups' ), $id, $version );
				if ( 1 !== self::must( $db->query( $sql ) ) ) {
					return false;
				}
				self::must( $db->query( $db->prepare( 'DELETE FROM %i WHERE group_id = %d', self::table( 'options' ), $id ) ) );
				return true;
			}
		);
		if ( true === $result || $result instanceof WP_Error ) {
			return $result;
		}
		$current = $this->find( $id );
		return null === $current ? AdminResponses::not_found() : AdminResponses::conflict( $current->to_array() );
	}

	/**
	 * Drops what this request remembers (after a write, and in tests).
	 */
	public static function forget(): void {
		self::$memo = array();
	}

	/**
	 * Groups from their rows, each with its options, remembered for this request.
	 *
	 * @param array<int, mixed> $rows Group rows.
	 * @return array<int, OptionGroup> Keyed by id, in the rows' order.
	 */
	private function build( array $rows ): array {
		$rows = array_values( array_filter( array_map( static fn( $row ): array => (array) $row, $rows ), static fn( array $row ): bool => (int) ( $row['id'] ?? 0 ) > 0 ) );
		if ( array() === $rows ) {
			return array();
		}
		$ids      = array_map( static fn( array $row ): int => (int) $row['id'], $rows );
		$db       = self::db();
		$options  = (array) $db->get_results(
			$db->prepare(
				sprintf( 'SELECT * FROM %%i WHERE group_id IN (%s) ORDER BY group_id, sort_order, id', implode( ',', array_fill( 0, count( $ids ), '%d' ) ) ),
				array_merge( array( self::table( 'options' ) ), $ids )
			),
			ARRAY_A
		);
		$by_group = array();
		foreach ( $options as $option ) {
			$option                                  = (array) $option;
			$by_group[ (int) $option['group_id'] ][] = Option::from_row( $option );
		}
		$groups = array();
		foreach ( $rows as $row ) {
			$id                = (int) $row['id'];
			$groups[ $id ]     = OptionGroup::from_row( $row, $by_group[ $id ] ?? array() );
			self::$memo[ $id ] = $groups[ $id ];
		}
		return $groups;
	}

	/**
	 * Adds one option to a group.
	 *
	 * @param wpdb   $db       Database.
	 * @param int    $group_id Group id.
	 * @param Option $option   Option (its id is ignored).
	 * @param string $now      UTC `Y-m-d H:i:s`.
	 * @throws RuntimeException When the database refuses the row.
	 */
	private static function insert_option( wpdb $db, int $group_id, Option $option, string $now ): void {
		self::must(
			$db->insert(
				self::table( 'options' ),
				array( 'group_id' => $group_id ) + $option->to_row() + array(
					'created_at' => $now,
					'updated_at' => $now,
				),
				array( '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
			)
		);
	}

	/**
	 * Runs writes in one transaction. The work returns its result, or false for "nothing matched" (rolled back and
	 * returned as false); a database error rolls back and comes back as `lwbakery_not_saved`.
	 *
	 * @param callable $work The writes.
	 * @return mixed|WP_Error
	 */
	private function transaction( callable $work ) {
		$db = self::db();
		$db->query( 'START TRANSACTION' );
		try {
			$result = $work();
			if ( false === $result ) {
				$db->query( 'ROLLBACK' );
			} else {
				self::must( $db->query( 'COMMIT' ) );
			}
		} catch ( Throwable $error ) {
			$db->query( 'ROLLBACK' );
			$result = AdminResponses::not_saved();
		}
		self::forget();
		return $result;
	}

	/**
	 * The result of a write, or an exception when the database refused it.
	 *
	 * @param int|bool $result What wpdb returned.
	 * @throws RuntimeException When it is false.
	 */
	private static function must( $result ): int {
		if ( false === $result ) {
			throw new RuntimeException( 'The database refused a write.' );
		}
		return (int) $result;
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
