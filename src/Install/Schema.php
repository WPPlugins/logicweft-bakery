<?php
/**
 * The plugin's tables.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Install;

use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\Schema as AuditSchema;

/**
 * `CREATE TABLE` statements for dbDelta: every table the plugin owns (docs/spec.md "Data model"). Pure PHP, so the
 * statements are unit tested without WordPress. States and kinds are VARCHAR, never ENUM; a due date is a
 * store-local DATE (`day_local`), other times are UTC DATETIME; prices are DECIMAL(19,4). Orders stay WooCommerce
 * orders and product rules stay product meta (Domain\OrderMeta, Domain\ProductMeta), never a table here.
 *
 * No table, column or index may be named with a word MySQL 8 or MariaDB reserves (`window`, `rank`, `order`,
 * `group`, `groups`, `key`, `rows` and the like): the time window column is `time_window`, the date column
 * `day_local`, the order of rows `sort_order`. A unit test checks every name against the reserved words of both
 * (tests/unit/fixtures/reserved-words.php).
 *
 * Schema changes are numbered: bump VERSION, edit the statements (dbDelta adds new columns and keys on the next
 * upgrade) and add a Migrations step for any data change. Running the same version twice changes nothing.
 */
final class Schema {

	/**
	 * Schema version, stored in the `lwbakery_db_version` option after a successful install.
	 */
	public const VERSION = 1;

	/**
	 * The fixed key the shared operations library requires on its audit rows (its `scope_id` column). It is the
	 * same on every site and is never shown or chosen.
	 */
	public const LIBRARY_KEY = 1;

	/**
	 * Short table names, without `$wpdb->prefix` and the plugin prefix.
	 */
	public const TABLES = array(
		'option_groups',
		'options',
		'day_load',
		'holds',
		'closures',
		'events',
		'audit_log',
	);

	/**
	 * The plugin's table prefix, e.g. "wp_lwbakery".
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`, e.g. "wp_".
	 */
	public static function prefix( string $wpdb_prefix ): string {
		return $wpdb_prefix . 'lwbakery';
	}

	/**
	 * Full table names keyed by short name.
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`.
	 * @return array<string, string>
	 */
	public static function names( string $wpdb_prefix ): array {
		$names = array();
		foreach ( self::TABLES as $table ) {
			$names[ $table ] = self::prefix( $wpdb_prefix ) . '_' . $table;
		}
		return $names;
	}

	/**
	 * One full table name.
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`.
	 * @param string $table       Short name from TABLES.
	 */
	public static function table( string $wpdb_prefix, string $table ): string {
		return self::names( $wpdb_prefix )[ $table ];
	}

	/**
	 * Every statement, one table each, formatted for dbDelta (two spaces before PRIMARY KEY, one key per line).
	 *
	 * @param string $wpdb_prefix     `$wpdb->prefix`.
	 * @param string $charset_collate `$wpdb->get_charset_collate()`.
	 * @return string[]
	 */
	public static function statements( string $wpdb_prefix, string $charset_collate ): array {
		$t = self::names( $wpdb_prefix );
		$c = $charset_collate;

		return array(
			// A reusable set of choices for a product: one choice (single), several (multiple) or typed text (text).
			// name is for staff, label for customers. min_select and max_select apply to multiple (max 0 = no
			// maximum); max_length and price apply to text, where price is added when the customer types something.
			"CREATE TABLE {$t['option_groups']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  label varchar(190) NOT NULL,
  kind varchar(16) NOT NULL DEFAULT 'single',
  required tinyint(1) unsigned NOT NULL DEFAULT 0,
  min_select smallint(5) unsigned NOT NULL DEFAULT 0,
  max_select smallint(5) unsigned NOT NULL DEFAULT 0,
  max_length smallint(5) unsigned NOT NULL DEFAULT 0,
  price decimal(19,4) NOT NULL DEFAULT 0,
  sort_order int(11) NOT NULL DEFAULT 0,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY active_sort (active,sort_order)
) {$c};",
			// The choices of a single or multiple group. price is added to the line for each unit.
			"CREATE TABLE {$t['options']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  group_id bigint(20) unsigned NOT NULL,
  name varchar(190) NOT NULL,
  price decimal(19,4) NOT NULL DEFAULT 0,
  is_default tinyint(1) unsigned NOT NULL DEFAULT 0,
  sort_order int(11) NOT NULL DEFAULT 0,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY group_sort (group_id,sort_order)
) {$c};",
			// Units on a due date: one row per date and product, and product 0 for the whole bakery. booked and
			// held change only inside the capacity transaction (conditional UPDATEs); a reconcile job recomputes
			// them from orders and holds. Rows are created when a date is first held. Limits are not stored here:
			// they are read when a place is taken.
			"CREATE TABLE {$t['day_load']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day_local date NOT NULL,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  booked int(10) unsigned NOT NULL DEFAULT 0,
  held int(10) unsigned NOT NULL DEFAULT 0,
  version int(10) unsigned NOT NULL DEFAULT 1,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY day_product (day_local,product_id)
) {$c};",
			// One hold per cart (cart_key is a keyed hash of WooCommerce's session customer id). demand is the JSON
			// of Domain\Demand: what the cart holds on day_local. order_id is set when checkout creates the order;
			// the hold becomes a booking when the order reaches a booked status.
			"CREATE TABLE {$t['holds']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  cart_key char(64) NOT NULL,
  day_local date NOT NULL,
  time_window varchar(32) NOT NULL DEFAULT '',
  demand text NOT NULL,
  order_id bigint(20) unsigned NULL,
  expires_at datetime NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY cart_key (cart_key),
  KEY day_local (day_local),
  KEY order_id (order_id),
  KEY expires_at (expires_at)
) {$c};",
			// Closed days: whole store-local days from starts_on to ends_on, both included.
			"CREATE TABLE {$t['closures']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  starts_on date NOT NULL,
  ends_on date NOT NULL,
  reason varchar(190) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY ends_starts (ends_on,starts_on)
) {$c};",
			// Change feed for the Operator App (wc-ops-core ADR-001 §5).
			"CREATE TABLE {$t['events']} (
  seq bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(48) NOT NULL,
  entity varchar(32) NOT NULL,
  entity_id bigint(20) unsigned NULL,
  payload_json longtext NULL,
  actor_user_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (seq),
  KEY created_at (created_at)
) {$c};",
			AuditSchema::audit_log( $t['audit_log'], $c ),
		);
	}
}
