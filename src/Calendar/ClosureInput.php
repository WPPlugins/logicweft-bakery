<?php
/**
 * A closure as a screen sends it.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Calendar;

use LogicWeft\Bakery\Domain\Closure;

/**
 * Builds a Domain\Closure from what the Closed days screen (or the Operator App's calendar) sent: the fields of a
 * new closure, or the changed fields of an existing one laid over it. Validation is Closure::validate(); on top of
 * it a closure may not already be over (`past`), which needs today's date. Pure.
 */
final class ClosureInput {

	/**
	 * Validates a new closure or a change to one.
	 *
	 * @param array<string, mixed> $data       `starts_on`, `ends_on` and `reason`; a key that is missing or null
	 *                                         keeps the current value when a closure is being changed.
	 * @param string               $today      Today in the store's time zone, `Y-m-d`.
	 * @param Closure|null         $current    The closure being changed, or null for a new one.
	 * @param int|null             $created_by The user adding a new closure.
	 * @return array{0: Closure|null, 1: array<string, string>} The closure, or null and field => code (`required`,
	 *                                                          `invalid`, `order`, `range`, `too_long`, `past`).
	 */
	public static function validate( array $data, string $today, ?Closure $current = null, ?int $created_by = null ): array {
		$fields = array();
		foreach ( array( 'starts_on', 'ends_on', 'reason' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$fields[ $key ] = $data[ $key ];
			} elseif ( null !== $current ) {
				$fields[ $key ] = $current->$key;
			}
		}
		// One day moved without its end: the closure stays one day long.
		if ( null !== $current && isset( $data['starts_on'] ) && ! isset( $data['ends_on'] ) && $current->starts_on === $current->ends_on ) {
			unset( $fields['ends_on'] );
		}

		[ $closure, $errors ] = Closure::validate( $fields, $current?->id ?? 0, $current?->version ?? 1, $current?->created_by ?? $created_by );
		if ( null !== $closure && $closure->ends_on < $today ) {
			return array( null, array( 'ends_on' => 'past' ) );
		}
		return array( $closure, $errors );
	}
}
