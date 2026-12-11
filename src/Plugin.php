<?php
/**
 * The plugin.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery;

use LogicWeft\Bakery\Admin\ActivationNotice;
use LogicWeft\Bakery\Admin\InstallNotice;
use LogicWeft\Bakery\Admin\Menu;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Installer;

/**
 * Boots the plugin once its requirements are met. Each area registers itself here, one line each, under its
 * phase's comment (docs/progress.md "Ownership"); then `lwbakery_loaded` tells other plugins the API is ready.
 */
final class Plugin {

	/**
	 * Whether boot() ran.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hooks everything; safe to call twice.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Installer::maybe_upgrade(); // Translations: WordPress.org language packs load automatically.
		if ( Installer::failed() ) {
			// Without every table nothing would work: register only the notice that explains it.
			if ( is_admin() ) {
				InstallNotice::register();
			}
			return;
		}

		// Phase 2: options, product rules and admin screens.
		Options\Registrar::register();
		// Phase 3: capacity and checkout.
		Woo\Module::register();
		Calendar\Availability::use_closures( new Calendar\ClosureRepository() );
		// Phase 4: Operator App, bake list and printing.
		Operator\Module::register();
		Bakelist\Services::use_mover( Woo\Module::date_mover() );
		$closures = new Calendar\ClosureRepository();
		Bakelist\Services::use_closures( $closures, $closures );
		// Phase 5: setup, demo, privacy and WP-CLI.
		Setup\Setup::register();
		Privacy\Privacy::register();

		if ( is_admin() ) {
			Menu::register();
			ActivationNotice::register();
		}

		/**
		 * LogicWeft Bakery is booted. Plugins that build on it check Api::is_compatible() and register their hooks here.
		 *
		 * @since 0.1.0
		 * @param string $api_version Extend\Api::VERSION.
		 */
		do_action( 'lwbakery_loaded', Api::VERSION ); // Hooks::LOADED; fired by literal name so WPCS checks the prefix.
	}
}
