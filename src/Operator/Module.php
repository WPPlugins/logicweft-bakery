<?php
/**
 * The Operator App, the bake list and printing.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator;

use LogicWeft\Bakery\Bakelist\Orders;
use LogicWeft\Bakery\Printing\PrintPage;
use LogicWeft\Bakery\Rest\OpsBakeListController;
use LogicWeft\Bakery\Rest\OpsCalendarController;
use LogicWeft\Bakery\Rest\OpsFeedController;
use LogicWeft\Bakery\Rest\OpsOrdersController;
use LogicWeft\Bakery\Rest\OpsPrintController;

/**
 * Registers everything this area owns, so Plugin.php needs one line.
 */
final class Module {

	/**
	 * Hooks the app, the change feed, the staff routes and the print views.
	 */
	public static function register(): void {
		App::register();
		NoCache::register();
		Events::register();
		Orders::register();
		PrintPage::register();
		add_action(
			'rest_api_init',
			static function (): void {
				OpsFeedController::routes();
				OpsBakeListController::routes();
				OpsOrdersController::routes();
				OpsCalendarController::routes();
				OpsPrintController::routes();
			}
		);
	}
}
