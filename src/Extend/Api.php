<?php
/**
 * The public extension API version and fixed names.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Extend;

/**
 * What another plugin may rely on. It declares the API range it supports and checks it with is_compatible() on
 * `lwbakery_loaded`. VERSION follows semver and is separate from the plugin version: a minor bump adds hooks or
 * methods, a major bump removes or changes them (after a deprecation release). Before API 1.0 it is 0.x and may
 * still change. Every hook is listed in docs/hooks.md.
 */
final class Api {

	public const VERSION = '0.1.0';

	public const REST_NAMESPACE = 'lwbakery/v1';

	/**
	 * Top-level admin menu slug; other screens are added as submenus of it.
	 */
	public const MENU_SLUG = 'logicweft-bakery';

	/**
	 * Operator App script handle; a module bundle from another plugin declares it as a dependency so it loads after the shell.
	 */
	public const OPERATOR_SCRIPT_HANDLE = 'lwbakery-operator';

	/**
	 * The Operator App's JS module registry global: registerRoute, registerOrderAction, registerOrderPanel.
	 */
	public const OPERATOR_JS_GLOBAL = 'LwbakeryOps';

	/**
	 * Whether this API version is inside [min, below) — e.g. is_compatible( '0.1.0', '1.0.0' ).
	 *
	 * @param string      $min   Lowest supported version, inclusive.
	 * @param string|null $below First unsupported version, exclusive; null for no upper bound.
	 * @param string      $have  Version to test; this API's by default.
	 */
	public static function is_compatible( string $min, ?string $below = null, string $have = self::VERSION ): bool {
		if ( version_compare( $have, $min, '<' ) ) {
			return false;
		}
		return null === $below || version_compare( $have, $below, '<' );
	}
}
