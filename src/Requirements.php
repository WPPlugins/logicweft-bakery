<?php
/**
 * Minimum versions.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery;

/**
 * Checks PHP, WordPress and WooCommerce before the plugin boots. When something is missing the plugin does
 * nothing but show one admin notice saying what.
 */
final class Requirements {

	public const PHP = '8.1';
	public const WP  = '6.6';
	public const WC  = '9.5';

	/**
	 * What is missing, as translated sentences; empty when everything is met.
	 *
	 * @param string      $php PHP version.
	 * @param string      $wp  WordPress version.
	 * @param string|null $wc  WooCommerce version, null when WooCommerce is not active.
	 * @return string[]
	 */
	public static function missing( string $php, string $wp, ?string $wc ): array {
		$missing = array();
		if ( version_compare( $php, self::PHP, '<' ) ) {
			/* translators: 1: required PHP version, 2: running PHP version. */
			$missing[] = sprintf( __( 'LogicWeft Bakery needs PHP %1$s or later; this site runs %2$s.', 'logicweft-bakery' ), self::PHP, $php );
		}
		if ( version_compare( $wp, self::WP, '<' ) ) {
			/* translators: 1: required WordPress version, 2: running WordPress version. */
			$missing[] = sprintf( __( 'LogicWeft Bakery needs WordPress %1$s or later; this site runs %2$s.', 'logicweft-bakery' ), self::WP, $wp );
		}
		if ( null === $wc ) {
			$missing[] = __( 'LogicWeft Bakery needs WooCommerce. Install and activate WooCommerce.', 'logicweft-bakery' );
		} elseif ( version_compare( $wc, self::WC, '<' ) ) {
			/* translators: 1: required WooCommerce version, 2: running WooCommerce version. */
			$missing[] = sprintf( __( 'LogicWeft Bakery needs WooCommerce %1$s or later; this site runs %2$s.', 'logicweft-bakery' ), self::WC, $wc );
		}
		return $missing;
	}

	/**
	 * Whether this site meets them; when not, queues an error notice for the Plugins screen (D-417).
	 */
	public static function met(): bool {
		$missing = self::missing( PHP_VERSION, (string) get_bloginfo( 'version' ), defined( 'WC_VERSION' ) ? (string) WC_VERSION : null );
		if ( array() === $missing ) {
			return true;
		}
		add_action(
			'admin_notices',
			static function () use ( $missing ): void {
				$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
				if ( ! current_user_can( 'activate_plugins' ) || null === $screen || 'plugins' !== $screen->id ) {
					return;
				}
				wp_admin_notice(
					implode( ' ', array_map( 'esc_html', $missing ) ),
					array( 'type' => 'error' )
				);
			}
		);
		return false;
	}
}
