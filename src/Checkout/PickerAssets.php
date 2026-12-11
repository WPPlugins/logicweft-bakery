<?php
/**
 * The date picker's script and config.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Rest\Permissions;
use LogicWeft\Bakery\Vendor\WcOpsCore\Assets\ViteManifest;

/**
 * Registers the date picker (apps/checkout, built to assets/checkout as one classic script found through its Vite
 * manifest) with WordPress's React as dependencies, and its config (`window.LwbakeryCheckout`) as an inline
 * script. The block checkout loads it as a WooCommerce Blocks integration; the classic checkout enqueues it.
 */
final class PickerAssets {

	public const HANDLE        = 'lwbakery-checkout';
	public const BLOCK_HANDLE  = 'lwbakery-checkout-block';
	public const EDITOR_HANDLE = 'lwbakery-checkout-editor';

	/**
	 * Extra dependencies per handle: the same file runs in the classic checkout, the block checkout and the editor.
	 */
	private const DEPS = array(
		self::HANDLE        => array(),
		self::BLOCK_HANDLE  => array( 'wc-blocks-checkout', 'wc-blocks-data-store', 'wc-settings', 'wp-data' ),
		self::EDITOR_HANDLE => array( 'wc-blocks-checkout', 'wp-blocks', 'wp-block-editor', 'wp-data' ),
	);

	/**
	 * Registers the script; false when the app is not built.
	 */
	public static function register(): bool {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return true;
		}
		$root     = dirname( __DIR__, 2 ) . '/';
		$manifest = new ViteManifest( $root . 'assets/', plugins_url( 'assets/', $root . 'logicweft-bakery.php' ) );
		$entry    = $manifest->entry( 'checkout', 'src/main.tsx' );
		if ( null === $entry ) {
			return false;
		}
		$deps    = array( 'react', 'react-dom', 'react-jsx-runtime', 'wp-i18n' );
		$version = defined( 'LWBAKERY_VERSION' ) ? (string) constant( 'LWBAKERY_VERSION' ) : '0';
		foreach ( self::DEPS as $handle => $extra ) {
			wp_register_script( $handle, $entry['module'], array_merge( $deps, $extra ), $version, true );
			wp_set_script_translations( $handle, 'logicweft-bakery' );
			wp_add_inline_script( $handle, 'window.LwbakeryCheckout = ' . wp_json_encode( self::config() ) . ';', 'before' );
		}
		$styles = $entry['styles'];
		$built  = wp_json_file_decode( $root . 'assets/checkout/.vite/manifest.json', array( 'associative' => true ) );
		if ( is_array( $built ) && isset( $built['style.css']['file'] ) && is_string( $built['style.css']['file'] ) ) {
			$styles[] = $manifest->asset_url( 'checkout', $built['style.css']['file'] ); // One stylesheet for the whole picker (cssCodeSplit off).
		}
		foreach ( array_values( array_unique( $styles ) ) as $i => $url ) {
			wp_register_style( self::HANDLE . '-' . $i, $url, array(), $version );
		}
		return true;
	}

	/**
	 * Enqueues the script and its styles.
	 */
	public static function enqueue(): void {
		if ( ! self::register() ) {
			return;
		}
		wp_enqueue_script( self::HANDLE );
		foreach ( self::styles() as $style ) {
			wp_enqueue_style( $style );
		}
	}

	/**
	 * Registered style handles.
	 *
	 * @return string[]
	 */
	public static function styles(): array {
		$out = array();
		$i   = 0;
		while ( true ) {
			$handle = self::HANDLE . '-' . $i;
			if ( ! wp_style_is( $handle, 'registered' ) ) {
				return $out;
			}
			$out[] = $handle;
			++$i;
		}
	}

	/**
	 * The picker's config.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		return array(
			'rest'      => esc_url_raw( rest_url( Api::REST_NAMESPACE . '/' ) ),
			'nonce'     => wp_create_nonce( Permissions::PUBLIC_NONCE_ACTION ),
			// Without the REST nonce, WordPress answers a signed-in customer's REST request as a guest.
			'restNonce' => wp_create_nonce( 'wp_rest' ),
			'namespace' => StoreApi::NAMESPACE,
			'timezone'  => wp_timezone_string(),
			'locale'    => str_replace( '_', '-', determine_locale() ),
			'weekStart' => (int) get_option( 'start_of_week', 1 ),
		);
	}
}
