<?php
/**
 * Alert: a due date holds more units than a daily limit.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator\Alerts;

use DateTimeImmutable;
use LogicWeft\Bakery\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Bakery\Vendor\WcOpsCore\Alerts\AlertRule;

/**
 * A limit lowered below what is already ordered, or an order added although the day was full, leaves a product or
 * the whole bakery over its limit for that day (docs/spec.md "Rules").
 */
final class OverLimit implements AlertRule {

	public const ID = 'over_limit';

	/**
	 * Creates the rule for one bake list.
	 *
	 * @param string $day_local   The list's date, `Y-m-d`.
	 * @param int[]  $product_ids Products above their own limit that day.
	 * @param bool   $bakery      Whether the whole bakery is above its limit that day.
	 */
	public function __construct( private readonly string $day_local, private readonly array $product_ids, private readonly bool $bakery ) {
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
		$count = count( $this->product_ids ) + ( $this->bakery ? 1 : 0 );
		if ( 0 === $count ) {
			return null;
		}
		return new Alert(
			self::ID,
			Alert::WARN,
			$count,
			'/calendar',
			array(
				'date'     => $this->day_local,
				'products' => array_values( $this->product_ids ),
				'bakery'   => $this->bakery,
			)
		);
	}
}
