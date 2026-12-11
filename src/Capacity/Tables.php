<?php
/**
 * Table names.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

use LogicWeft\Bakery\Install\Schema;

/**
 * Full names of the plugin's tables on this site.
 */
final class Tables {

	/**
	 * One table name, e.g. Tables::name( 'day_load' ) → "wp_lwbakery_day_load".
	 *
	 * @param string $table Short name from Schema::TABLES.
	 */
	public static function name( string $table ): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, $table );
	}
}
