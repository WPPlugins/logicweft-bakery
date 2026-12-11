<?php
/**
 * The Operator App's screens.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator;

use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\Screens\Screen;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\Screens\ScreenRegistry;

/**
 * The screen catalogue (docs/spec.md "Operator App"). Each screen needs one capability, so a role sees only what
 * it may do: everyone who reads orders gets the Bake list and the Calendar; More holds the shortcuts, the device
 * settings and sign out. The order screen opens from the bake list and is no tab of its own. JavaScript routes
 * registered with `LwbakeryOps.registerRoute()` show under More.
 */
final class Screens {

	/**
	 * Every screen: path, capability, placement and priority. Labels come from label().
	 *
	 * @return array<string, array{path: string, capability: string, placement: string, priority: int}>
	 */
	public static function catalogue(): array {
		return array(
			'bake-list' => self::screen( '/bake-list', Roles::CAP_VIEW_ORDERS, Screen::BAR, 10 ),
			'calendar'  => self::screen( '/calendar', Roles::CAP_VIEW_ORDERS, Screen::BAR, 20 ),
			'more'      => self::screen( '/more', Roles::CAP_USE_OPERATOR_APP, Screen::MORE, 900 ),
		);
	}

	/**
	 * A screen's translated tab label.
	 *
	 * @param string $id Screen id.
	 */
	public static function label( string $id ): string {
		return match ( $id ) {
			'bake-list' => __( 'Bake list', 'logicweft-bakery' ),
			'calendar'  => __( 'Calendar', 'logicweft-bakery' ),
			'more'      => __( 'More', 'logicweft-bakery' ),
			default     => $id,
		};
	}

	/**
	 * Registers the screens.
	 *
	 * @param ScreenRegistry $registry The app's registry.
	 */
	public static function register( ScreenRegistry $registry ): void {
		foreach ( self::catalogue() as $id => $screen ) {
			$registry->register( $id, $screen + array( 'label' => self::label( $id ) ) );
		}
	}

	/**
	 * One catalogue entry.
	 *
	 * @param string $path       Route.
	 * @param string $capability Needed to open it.
	 * @param string $placement  Screen::BAR or Screen::MORE.
	 * @param int    $priority   Lower first.
	 * @return array{path: string, capability: string, placement: string, priority: int}
	 */
	private static function screen( string $path, string $capability, string $placement, int $priority ): array {
		return array(
			'path'       => $path,
			'capability' => $capability,
			'placement'  => $placement,
			'priority'   => $priority,
		);
	}
}
