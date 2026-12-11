<?php
/**
 * A date that has no room.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

use RuntimeException;

/**
 * Thrown inside the day-load transaction when one conditional UPDATE changed no row: the date is full for that
 * demand. The transaction rolls back, so the rows already updated in the same take go back too; DayLoad catches
 * it and answers "refused".
 */
final class Refused extends RuntimeException {

	/**
	 * Creates the refusal.
	 *
	 * @param int $product_id The product whose limit refused (0 = the whole bakery).
	 */
	public function __construct( public readonly int $product_id ) {
		parent::__construct( 'The date is full.' );
	}
}
