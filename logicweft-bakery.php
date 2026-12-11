<?php
/**
 * Plugin Name:          LogicWeft Bakery – Custom Cake Orders, Lead Times and Pre-Orders for WooCommerce
 * Plugin URI:           https://logicweft.com/plugins
 * Description:          Custom cake orders and bakery pre-orders on WooCommerce: a notice period and a daily limit per product, cake options and a message on the cake, a pickup or delivery date at checkout, and a bake list for each day.
 * Version:              1.0.0
 * Author:               LogicWeft
 * Author URI:           https://logicweft.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          logicweft-bakery
 * Domain Path:          /languages
 * Requires at least:    6.6
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.5
 * WC tested up to:      11.3
 *
 * @package LogicWeft\Bakery
 */

defined( 'ABSPATH' ) || exit;

define( 'LWBAKERY_VERSION', '1.0.0' );
define( 'LWBAKERY_FILE', __FILE__ );
define( 'LWBAKERY_PATH', plugin_dir_path( __FILE__ ) );
define( 'LWBAKERY_URL', plugin_dir_url( __FILE__ ) );

require_once LWBAKERY_PATH . 'logicweft-bakery-autoload.php';

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LWBAKERY_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', LWBAKERY_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! \LogicWeft\Bakery\Requirements::met() ) {
			return; // Requirements shows its single admin notice.
		}
		\LogicWeft\Bakery\Plugin::boot();
	}
);

register_activation_hook( __FILE__, array( \LogicWeft\Bakery\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \LogicWeft\Bakery\Install\Installer::class, 'deactivate' ) );
