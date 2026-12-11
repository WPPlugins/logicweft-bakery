<?php
/**
 * Where closed periods are changed.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * Adds and removes closures for the screens that manage closed days (the admin screen and the Operator App's
 * calendar). The closures repository implements it together with ClosureReader; tests use a fixture. Orders already
 * due on a day that becomes closed keep their date.
 */
interface ClosureWriter {

	/**
	 * Saves a new closure (id 0) built by Closure::validate().
	 *
	 * @param Closure $closure Closure to add.
	 * @return Closure|\WP_Error The saved closure with its id, or an error with `data.status`.
	 */
	public function add( Closure $closure );

	/**
	 * Removes a closure.
	 *
	 * @param int      $id      Closure id.
	 * @param int|null $version The version the screen last saw, or null to remove whatever is there.
	 * @return true|\WP_Error True, or an error with `data.status`: `lwbakery_not_found` (404) or, when $version is
	 *                        stale, `lwbakery_conflict` (409) with the current closure in `data.current`.
	 */
	public function remove( int $id, ?int $version = null );
}
