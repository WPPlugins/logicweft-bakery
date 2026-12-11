<?php
/**
 * Roles and capabilities.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Install;

/**
 * The three bakery roles (docs/spec.md "Roles and capabilities"). Administrators and WooCommerce shop managers get
 * every capability. Every REST route and admin action checks one of these capabilities, never a role name. map()
 * is pure for tests.
 */
final class Roles {

	public const VERSION        = 1;
	public const VERSION_OPTION = 'lwbakery_roles_version';

	public const OWNER   = 'lwbakery_owner';
	public const MANAGER = 'lwbakery_manager';
	public const BAKER   = 'lwbakery_baker';

	/**
	 * The settings screen.
	 */
	public const CAP_MANAGE_SETTINGS = 'lwbakery_manage_settings';

	/**
	 * Option groups and the Bakery tab of the product editor.
	 */
	public const CAP_MANAGE_OPTIONS = 'lwbakery_manage_options';

	/**
	 * Closed days.
	 */
	public const CAP_MANAGE_CALENDAR = 'lwbakery_manage_calendar';

	/**
	 * Reading the bake list, an order and the calendar.
	 */
	public const CAP_VIEW_ORDERS = 'lwbakery_view_orders';

	/**
	 * Bake status changes up to Ready (and one step back), and print marks.
	 */
	public const CAP_BAKE = 'lwbakery_bake';

	/**
	 * Marking a Ready order Collected or Delivered.
	 */
	public const CAP_HANDOVER = 'lwbakery_handover';

	/**
	 * Moving an order to another date.
	 */
	public const CAP_MOVE_ORDERS = 'lwbakery_move_orders';

	/**
	 * Opening the Operator App.
	 */
	public const CAP_USE_OPERATOR_APP = 'lwbakery_use_operator_app';

	/**
	 * Roles besides ours that get every capability of this plugin.
	 */
	public const FULL_ACCESS_ROLES = array( 'administrator', 'shop_manager' );

	/**
	 * WordPress and WooCommerce capabilities for the owner and manager, who also work in wp-admin: the dashboard
	 * itself (WooCommerce keeps users without `view_admin_dashboard` out of it), orders, and editing products, where
	 * the notice period, the daily limit and the option groups of a product are set.
	 */
	private const ADMIN_CAPS = array(
		'view_admin_dashboard',
		'read_shop_order',
		'edit_shop_order',
		'edit_shop_orders',
		'edit_others_shop_orders',
		'edit_published_shop_orders',
		'read_private_shop_orders',
		'read_product',
		'edit_product',
		'edit_products',
		'edit_others_products',
		'edit_published_products',
		'edit_private_products',
		'read_private_products',
	);

	/**
	 * Every capability of this plugin.
	 *
	 * @return string[]
	 */
	public static function capabilities(): array {
		return array(
			self::CAP_MANAGE_SETTINGS,
			self::CAP_MANAGE_OPTIONS,
			self::CAP_MANAGE_CALENDAR,
			self::CAP_VIEW_ORDERS,
			self::CAP_BAKE,
			self::CAP_HANDOVER,
			self::CAP_MOVE_ORDERS,
			self::CAP_USE_OPERATOR_APP,
		);
	}

	/**
	 * Role => capabilities (each granted true).
	 *
	 * @return array<string, string[]>
	 */
	public static function map(): array {
		$manager = array_values( array_diff( self::capabilities(), array( self::CAP_MANAGE_SETTINGS ) ) );
		return array(
			self::OWNER   => array_merge( array( 'read', 'manage_woocommerce', 'view_woocommerce_reports', 'publish_products' ), self::ADMIN_CAPS, self::capabilities() ),
			self::MANAGER => array_merge( array( 'read' ), self::ADMIN_CAPS, $manager ),
			self::BAKER   => array( 'read', self::CAP_VIEW_ORDERS, self::CAP_BAKE, self::CAP_HANDOVER, self::CAP_USE_OPERATOR_APP ),
		);
	}

	/**
	 * Translated role names.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::OWNER   => __( 'Bakery owner', 'logicweft-bakery' ),
			self::MANAGER => __( 'Bakery manager', 'logicweft-bakery' ),
			self::BAKER   => __( 'Baker', 'logicweft-bakery' ),
		);
	}

	/**
	 * Creates or refreshes the roles and gives administrators and shop managers every capability. Idempotent.
	 */
	public static function install(): void {
		$labels = self::labels();
		foreach ( self::map() as $role => $caps ) {
			remove_role( $role ); // Refresh: a later version may change a role's capabilities.
			add_role( $role, $labels[ $role ], array_fill_keys( $caps, true ) );
		}
		foreach ( self::FULL_ACCESS_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::capabilities() as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	/**
	 * Reinstalls the roles when this version changed them.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Removes the roles and the capabilities given to administrators and shop managers.
	 */
	public static function uninstall(): void {
		foreach ( array_keys( self::map() ) as $role ) {
			remove_role( $role );
		}
		foreach ( self::FULL_ACCESS_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::capabilities() as $cap ) {
					$role->remove_cap( $cap );
				}
			}
		}
		delete_option( self::VERSION_OPTION );
	}
}
