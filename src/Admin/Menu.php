<?php
/**
 * The admin menu.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Admin;

use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;

/**
 * The top-level "Bakery" menu. Each area (option groups, closed days, settings) adds a submenu to Api::MENU_SLUG
 * from its own class; other plugins add their screens the same way. The top page is an overview with links into
 * the areas.
 */
final class Menu {

	/**
	 * Hooks the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add' ), 9 );
	}

	/**
	 * Adds the top-level page.
	 */
	public static function add(): void {
		add_menu_page(
			__( 'LogicWeft Bakery', 'logicweft-bakery' ),
			__( 'Bakery', 'logicweft-bakery' ),
			Roles::CAP_VIEW_ORDERS,
			Api::MENU_SLUG,
			array( self::class, 'render' ),
			'dashicons-food',
			56
		);
		add_submenu_page( Api::MENU_SLUG, __( 'Overview', 'logicweft-bakery' ), __( 'Overview', 'logicweft-bakery' ), Roles::CAP_VIEW_ORDERS, Api::MENU_SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Renders the overview page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Roles::CAP_VIEW_ORDERS ) ) {
			return;
		}
		echo '<div class="wrap lwbakery-admin"><h1>' . esc_html__( 'LogicWeft Bakery', 'logicweft-bakery' ) . '</h1>';
		echo '<p>' . esc_html__( 'Made-to-order products with a notice period and a daily limit, cake options, a pickup or delivery date at checkout and a bake list for each day, on WooCommerce.', 'logicweft-bakery' ) . '</p>';
		/**
		 * Prints overview panels (each area adds its own).
		 *
		 * @since 0.1.0
		 */
		do_action( 'lwbakery_admin_overview' ); // Hooks::ADMIN_OVERVIEW.
		echo '</div>';
	}

	/**
	 * Whether the current admin screen belongs to the plugin (the activation notice is limited to these, D-417):
	 * the overview, and every submenu page whose slug starts with `logicweft-bakery` or `lwbakery-`.
	 */
	public static function is_plugin_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}
		return str_contains( (string) $screen->id, Api::MENU_SLUG ) || str_contains( (string) $screen->id, '_page_lwbakery-' );
	}
}
