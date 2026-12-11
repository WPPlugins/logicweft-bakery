<?php
/**
 * Where closed periods are read from.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * Reads closures for the code that works out which dates can be chosen. The closures repository implements it over
 * `wp_lwbakery_closures`; tests use a fixture.
 */
interface ClosureReader {

	/**
	 * The closures that cover at least one day from $from to $to, both included, ordered by first day.
	 *
	 * @param string $from First day, store-local `Y-m-d`.
	 * @param string $to   Last day, store-local `Y-m-d`.
	 * @return Closure[]
	 */
	public function between( string $from, string $to ): array;
}
