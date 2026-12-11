<?php
/**
 * Capacity and checkout wiring.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Capacity\DayLoad;
use LogicWeft\Bakery\Capacity\Jobs;
use LogicWeft\Bakery\Checkout\BlockIntegration;
use LogicWeft\Bakery\Checkout\CartHooks;
use LogicWeft\Bakery\Checkout\ClassicFields;
use LogicWeft\Bakery\Checkout\StoreApi;
use LogicWeft\Bakery\Domain\DateMover;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Rest\PublicDatesController;

/**
 * Registers the capacity jobs, the WooCommerce integration (order sync, order display, the admin order panel and
 * orders list) and the checkout date picker, and gives Extend\Lookup its day-load reader.
 */
final class Module {

	/**
	 * The order dates service of this request.
	 *
	 * @var OrderDates|null
	 */
	private static ?OrderDates $dates = null;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		Lookup::use_day_load( static fn( string $day_local ): array => ( new DayLoad() )->day( $day_local ) );
		OrderQuery::register();
		Jobs::register();
		OrderStatusSync::register();
		OrderItemsSync::register();
		CartHooks::register();
		StoreApi::register();
		BlockIntegration::register();
		ClassicFields::register();
		PublicDatesController::register();
		OrderDisplay::register();
		if ( is_admin() ) {
			AdminOrderPanel::register();
			OrdersList::register();
		}
	}

	/**
	 * The service that books, releases and moves an order's units.
	 */
	public static function dates(): OrderDates {
		self::$dates ??= new OrderDates();
		return self::$dates;
	}

	/**
	 * The plugin's Domain\DateMover: the one way staff code changes an order's due date or time window.
	 */
	public static function date_mover(): DateMover {
		return self::dates();
	}
}
