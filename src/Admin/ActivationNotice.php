<?php
/**
 * The one notice after activation.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Admin;

use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Options\Admin\Screens;
use LogicWeft\Bakery\Setup\Setup;
use LogicWeft\Bakery\Setup\SetupPage;

/**
 * A single dismissible "set up your bakery" notice after activation, shown only on the plugin's own screens (not on
 * the setup wizard itself), until it is dismissed or setup is finished. It links to the setup wizard. On the Plugins
 * screen the plugin's row links to the wizard until setup is finished, then to the settings. Nothing else nags.
 */
final class ActivationNotice {

	public const OPTION = 'lwbakery_activation_notice';
	private const NONCE = 'lwbakery_dismiss_activation';

	/**
	 * Hooks the notice and its dismiss action.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_lwbakery_dismiss_activation', array( self::class, 'dismiss' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LWBAKERY_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * `plugin_action_links_{file}`: "Set up" until setup is finished, then "Settings", for those who manage them.
	 *
	 * @param array<int|string, string> $links The row's links.
	 * @return array<int|string, string>
	 */
	public static function action_links( array $links ): array {
		if ( ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			return $links;
		}
		$link = Setup::complete()
			? sprintf( '<a href="%1$s">%2$s</a>', esc_url( Screens::url( 'settings' ) ), esc_html__( 'Settings', 'logicweft-bakery' ) )
			: sprintf( '<a href="%1$s">%2$s</a>', esc_url( SetupPage::url() ), esc_html__( 'Set up', 'logicweft-bakery' ) );
		return array( 'lwbakery' => $link ) + $links;
	}

	/**
	 * Prints the notice where allowed.
	 */
	public static function render(): void {
		if ( ! get_option( self::OPTION ) || Setup::complete() || ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) || ! self::allowed_screen() ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=lwbakery_dismiss_activation' ), self::NONCE );
		$start   = SetupPage::url();
		wp_admin_notice(
			sprintf(
				'%1$s <a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a>',
				esc_html__( 'LogicWeft Bakery is active. Mark your made-to-order products and set their notice to start taking orders for a date.', 'logicweft-bakery' ),
				esc_url( $start ),
				esc_html__( 'Set up your bakery', 'logicweft-bakery' ),
				esc_url( $dismiss ),
				esc_html__( 'Dismiss', 'logicweft-bakery' )
			),
			array( 'type' => 'info' )
		);
	}

	/**
	 * Dismisses it for the site.
	 */
	public static function dismiss(): void {
		check_admin_referer( self::NONCE );
		if ( current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			delete_option( self::OPTION );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * The plugin's own screens only, not the setup wizard (WordPress.org guideline 11, D-417).
	 */
	public static function allowed_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}
		if ( str_contains( (string) $screen->id, SetupPage::SLUG ) ) {
			return false;
		}
		return Menu::is_plugin_screen();
	}
}
