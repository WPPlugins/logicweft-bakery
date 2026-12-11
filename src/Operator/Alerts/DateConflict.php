<?php
/**
 * Alert: orders whose late payment found their date full.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator\Alerts;

use DateTimeImmutable;
use LogicWeft\Bakery\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Bakery\Vendor\WcOpsCore\Alerts\AlertRule;

/**
 * The checkout flags `_lwbakery_date_conflict` instead of overbooking silently; staff move the order to another
 * date or add it to its day anyway.
 */
final class DateConflict implements AlertRule {

	public const ID = 'date_conflict';

	/**
	 * Creates the rule for one bake list.
	 *
	 * @param int[] $order_ids The flagged orders on the list.
	 */
	public function __construct( private readonly array $order_ids ) {
	}

	/**
	 * Rule id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * The alert, or null.
	 *
	 * @param int               $scope Part of the shared library's rule interface; not used.
	 * @param DateTimeImmutable $now   Now.
	 */
	public function evaluate( int $scope, DateTimeImmutable $now ): ?Alert {
		unset( $scope, $now );
		$ids = array_values( $this->order_ids );
		return array() === $ids ? null : new Alert( self::ID, Alert::DANGER, count( $ids ), '/order/' . $ids[0], array( 'orders' => $ids ) );
	}
}
