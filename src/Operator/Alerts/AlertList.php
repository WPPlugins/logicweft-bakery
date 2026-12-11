<?php
/**
 * The bake list's alerts.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator\Alerts;

use LogicWeft\Bakery\Install\Schema;
use LogicWeft\Bakery\Vendor\WcOpsCore\Alerts\AlertCenter;
use LogicWeft\Bakery\Vendor\WcOpsCore\Alerts\AlertRules;

/**
 * The shared library's AlertCenter with the two rules of a bake list (docs/rest.md `BakeList.alerts`): orders
 * flagged with a date conflict, and a product or the bakery above its limit that day. Both are worked out from the
 * list's own orders, so they cost no query.
 */
final class AlertList {

	/**
	 * User meta the shared library keeps snoozed alerts in.
	 */
	public const SNOOZE_META = 'lwbakery_alert_snooze';

	/**
	 * The alerts of one bake list for the current user, most severe first.
	 *
	 * @param string $day_local    The list's date, `Y-m-d`.
	 * @param int[]  $conflict_ids Orders flagged with a date conflict.
	 * @param int[]  $over_ids     Products above their own limit.
	 * @param bool   $bakery_over  Whether the bakery is above its limit.
	 * @return array<int, array{id: string, rule: string, severity: string, count: int, link: string, data: array<string, mixed>}>
	 */
	public static function for_day( string $day_local, array $conflict_ids, array $over_ids, bool $bakery_over ): array {
		$center = new AlertCenter(
			static function ( AlertRules $rules ) use ( $day_local, $conflict_ids, $over_ids, $bakery_over ): void {
				$rules->register( new DateConflict( $conflict_ids ) );
				$rules->register( new OverLimit( $day_local, $over_ids, $bakery_over ) );
			},
			self::SNOOZE_META
		);
		return $center->list( Schema::LIBRARY_KEY, get_current_user_id() );
	}
}
