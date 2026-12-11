<?php
/**
 * Registers options, product rules, closed days and the admin screens.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Catalog\ProductTab;
use LogicWeft\Bakery\Options\Admin\Screens;
use LogicWeft\Bakery\Rest\AdminClosuresController;
use LogicWeft\Bakery\Rest\AdminOptionGroupsController;
use LogicWeft\Bakery\Rest\AdminSettingsController;

/**
 * Hooks the option fields of the product page, the cart and order line integration, the Bakery tab of the product
 * editor, the admin routes (option groups, closed days, settings) and their screens.
 */
final class Registrar {

	/**
	 * The cart integration, once registered.
	 *
	 * @var CartOptions|null
	 */
	private static ?CartOptions $cart = null;

	/**
	 * Hooks everything; safe to call twice.
	 */
	public static function register(): void {
		if ( null !== self::$cart ) {
			return;
		}
		$pricing    = Pricing::instance();
		self::$cart = new CartOptions( $pricing );
		self::$cart->register();
		( new ProductPage( $pricing, self::$cart ) )->register();

		AdminOptionGroupsController::register();
		AdminClosuresController::register();
		AdminSettingsController::register();
		if ( is_admin() ) {
			ProductTab::register();
			Screens::register();
		}
	}

	/**
	 * The cart integration that is hooked into WooCommerce, or null before register().
	 */
	public static function cart(): ?CartOptions {
		return self::$cart;
	}
}
