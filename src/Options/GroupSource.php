<?php
/**
 * Where option groups are read from.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Domain\OptionGroup;

/**
 * Reads option groups for the pricing service. The repository implements it over the plugin's tables; unit tests
 * use a fixture.
 */
interface GroupSource {

	/**
	 * The groups with these ids, each with all its options. Ids that no longer exist are left out.
	 *
	 * @param int[] $ids Group ids.
	 * @return array<int, OptionGroup> Keyed by group id.
	 */
	public function find_many( array $ids ): array;
}
