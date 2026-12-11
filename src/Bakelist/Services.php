<?php
/**
 * The services of other areas the staff screens work through.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use LogicWeft\Bakery\Domain\ClosureReader;
use LogicWeft\Bakery\Domain\ClosureWriter;
use LogicWeft\Bakery\Domain\DateMover;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Settings\Settings;

/**
 * One place that holds what the Operator App needs from the capacity module and the closures repository, through
 * the Domain interfaces only: the mover that changes an order's date (`use_mover()`) and the reader and writer of
 * closed days (`use_closures()`). Plugin.php hands them in when the plugin boots; tests hand in fixtures. Until
 * one is set, the route that needs it answers `501 lwbakery_unavailable` and the calendar shows no closures.
 */
final class Services {

	/**
	 * Moves an order to another date.
	 *
	 * @var DateMover|null
	 */
	private static ?DateMover $mover = null;

	/**
	 * Reads closed days.
	 *
	 * @var ClosureReader|null
	 */
	private static ?ClosureReader $closure_reader = null;

	/**
	 * Adds and removes closed days.
	 *
	 * @var ClosureWriter|null
	 */
	private static ?ClosureWriter $closure_writer = null;

	/**
	 * The mover, or null when none is set.
	 */
	public static function mover(): ?DateMover {
		return self::$mover;
	}

	/**
	 * Sets the mover behind `POST ops/orders/{id}/move` (null to unset).
	 *
	 * @param DateMover|null $mover Mover.
	 */
	public static function use_mover( ?DateMover $mover ): void {
		self::$mover = $mover;
	}

	/**
	 * The reader of closed days, or null when none is set.
	 */
	public static function closures(): ?ClosureReader {
		return self::$closure_reader;
	}

	/**
	 * The writer of closed days, or null when none is set.
	 */
	public static function closure_writer(): ?ClosureWriter {
		return self::$closure_writer;
	}

	/**
	 * Sets the reader and writer of closed days behind the calendar (null to unset). One repository usually
	 * implements both.
	 *
	 * @param ClosureReader|null $reader Reader.
	 * @param ClosureWriter|null $writer Writer.
	 */
	public static function use_closures( ?ClosureReader $reader, ?ClosureWriter $writer ): void {
		self::$closure_reader = $reader;
		self::$closure_writer = $writer;
	}

	/**
	 * The time windows the settings offer for a method, in their stored form.
	 *
	 * @param string $method `pickup` or `delivery`.
	 * @return string[]
	 */
	public static function windows( string $method ): array {
		$stored = Settings::get( Method::DELIVERY === $method ? Settings::DELIVERY_WINDOWS : Settings::PICKUP_WINDOWS );
		return TimeWindow::from_lines( is_array( $stored ) ? $stored : array() );
	}
}
