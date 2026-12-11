<?php
/**
 * No closed periods.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Calendar;

use LogicWeft\Bakery\Domain\ClosureReader;

/**
 * The closure reader Availability uses until the closures repository is given to it with
 * Availability::use_closures(): a bakery with no closed periods.
 */
final class NoClosures implements ClosureReader {

	/**
	 * No closures.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return array{}
	 */
	public function between( string $from, string $to ): array {
		unset( $from, $to );
		return array();
	}
}
