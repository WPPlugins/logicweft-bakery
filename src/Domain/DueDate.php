<?php
/**
 * A date the picker shows.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use InvalidArgumentException;

/**
 * One store-local day with what the picker says about it. Only an `open` day can be chosen; the others are shown
 * as unavailable with their reason, never hidden. When more than one reason applies the day is `closed` before it
 * is `too_soon`, and `full` only when it would otherwise be open. Immutable and pure.
 */
final class DueDate {

	/**
	 * The date can be chosen.
	 */
	public const OPEN = 'open';

	/**
	 * The date is inside the cart's notice.
	 */
	public const TOO_SOON = 'too_soon';

	/**
	 * The bakery is closed that weekday or the date is inside a closure.
	 */
	public const CLOSED = 'closed';

	/**
	 * The date has no room left for the cart.
	 */
	public const FULL = 'full';

	public const STATES = array( self::OPEN, self::TOO_SOON, self::CLOSED, self::FULL );

	/**
	 * Creates the date.
	 *
	 * @param string $day   Store-local `Y-m-d`.
	 * @param string $state One of STATES.
	 * @throws InvalidArgumentException When the day or the state is not valid.
	 */
	public function __construct(
		public readonly string $day,
		public readonly string $state,
	) {
		if ( ! Day::valid( $day ) ) {
			throw new InvalidArgumentException( 'A due date is a calendar day written Y-m-d.' );
		}
		if ( ! in_array( $state, self::STATES, true ) ) {
			throw new InvalidArgumentException( 'Unknown due date state.' );
		}
	}

	/**
	 * Whether the date can be chosen.
	 */
	public function is_open(): bool {
		return self::OPEN === $this->state;
	}

	/**
	 * The same day in another state.
	 *
	 * @param string $state One of STATES.
	 */
	public function with_state( string $state ): self {
		return new self( $this->day, $state );
	}

	/**
	 * The REST shape (docs/rest.md `DateCard`).
	 *
	 * @return array{date: string, state: string}
	 */
	public function to_array(): array {
		return array(
			'date'  => $this->day,
			'state' => $this->state,
		);
	}
}
