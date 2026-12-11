<?php
/**
 * Block checkout: the date picker inner block.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Checkout;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * The `lwbakery/date-picker` inner block of the Checkout block. Its script registers the block with WooCommerce's
 * checkout block registry (frontend) and the block editor. A checkout page saved without the block gets it after the
 * shipping or pickup options, the way WooCommerce adds its own newer inner blocks to older pages.
 */
final class BlockIntegration implements IntegrationInterface {

	public const BLOCK = 'lwbakery/date-picker';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action(
			'woocommerce_blocks_checkout_block_registration',
			static function ( $registry ): void {
				if ( is_object( $registry ) && method_exists( $registry, 'register' ) ) {
					$registry->register( new self() );
				}
			}
		);
		add_filter( 'render_block_woocommerce/checkout', array( self::class, 'add_block' ), 10, 1 );
	}

	/**
	 * Integration name.
	 */
	public function get_name(): string {
		return 'lwbakery-date-picker';
	}

	/**
	 * Registers the script and styles. WooCommerce calls this on every request, so the styles are enqueued only where
	 * the picker shows: the checkout page, a page whose Checkout block renders, and the block editor.
	 */
	public function initialize(): void {
		PickerAssets::register();
		add_action(
			'wp_enqueue_scripts',
			static function (): void {
				if ( function_exists( 'is_checkout' ) && is_checkout() ) {
					self::enqueue_styles();
				}
			}
		);
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_styles' ) );
	}

	/**
	 * Enqueues the picker's styles.
	 */
	public static function enqueue_styles(): void {
		if ( ! PickerAssets::register() ) {
			return;
		}
		foreach ( PickerAssets::styles() as $style ) {
			wp_enqueue_style( $style );
		}
	}

	/**
	 * Frontend script handles.
	 *
	 * @return string[]
	 */
	public function get_script_handles(): array {
		return PickerAssets::register() ? array( PickerAssets::BLOCK_HANDLE ) : array();
	}

	/**
	 * Editor script handles.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles(): array {
		return PickerAssets::register() ? array( PickerAssets::EDITOR_HANDLE ) : array();
	}

	/**
	 * Script data (the config is an inline script instead).
	 *
	 * @return array<string, mixed>
	 */
	public function get_script_data(): array {
		return array();
	}

	/**
	 * Adds the picker block after the shipping or pickup options when the page does not have it.
	 *
	 * @param string $content Rendered checkout block.
	 */
	public static function add_block( $content ): string {
		$content = (string) $content;
		self::enqueue_styles();
		if ( str_contains( $content, 'data-block-name="' . self::BLOCK . '"' ) ) {
			return $content;
		}
		$block = '<div data-block-name="' . esc_attr( self::BLOCK ) . '" class="wp-block-lwbakery-date-picker"></div>';
		foreach ( array( 'woocommerce/checkout-shipping-methods-block', 'woocommerce/checkout-pickup-options-block', 'woocommerce/checkout-billing-address-block', 'woocommerce/checkout-contact-information-block' ) as $after ) {
			$regex = '/<div[^<]*?data-block-name="' . preg_quote( $after, '/' ) . '"[^>]*?><\/div>/mi';
			if ( 1 === preg_match( $regex, $content ) ) {
				return (string) preg_replace( $regex, '$0' . $block, $content, 1 );
			}
		}
		return $content;
	}
}
