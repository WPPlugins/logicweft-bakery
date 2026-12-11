<?php
/**
 * A closed period.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwbakery_closures`: the bakery takes no orders for the store-local days from `starts_on` to
 * `ends_on`, both included (a holiday, a week away). Whole days only. Immutable and pure.
 */
final class Closure {

	/**
	 * Longest reason, in characters.
	 */
	public const MAX_REASON = 190;

	/**
	 * Most days in one closure.
	 */
	public const MAX_DAYS = 366;

	/**
	 * Creates the closure; use from_row() or validate().
	 *
	 * @param int      $id         Row id (0 before it is saved).
	 * @param string   $starts_on  First closed day, `Y-m-d`.
	 * @param string   $ends_on    Last closed day, `Y-m-d`.
	 * @param string   $reason     Staff note.
	 * @param int|null $created_by User who added it.
	 * @param int      $version    Row version.
	 * @throws InvalidArgumentException When a day is not valid or the closure ends before it starts.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $starts_on,
		public readonly string $ends_on,
		public readonly string $reason = '',
		public readonly ?int $created_by = null,
		public readonly int $version = 1,
	) {
		if ( ! Day::valid( $starts_on ) || ! Day::valid( $ends_on ) ) {
			throw new InvalidArgumentException( 'A closure runs between two calendar days written Y-m-d.' );
		}
		if ( $ends_on < $starts_on ) {
			throw new InvalidArgumentException( 'A closure cannot end before it starts.' );
		}
	}

	/**
	 * From a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row's days are not valid.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['starts_on'] ?? '' ),
			(string) ( $row['ends_on'] ?? '' ),
			(string) ( $row['reason'] ?? '' ),
			isset( $row['created_by'] ) && (int) $row['created_by'] > 0 ? (int) $row['created_by'] : null,
			max( 1, (int) ( $row['version'] ?? 1 ) ),
		);
	}

	/**
	 * Validates what a screen sent (docs/rest.md `Closure`). `ends_on` may be left out for a single day. Whether the
	 * closure is already over is the caller's check, as it needs today's date.
	 *
	 * @param array<string, mixed> $data       Values: starts_on, ends_on?, reason?.
	 * @param int                  $id         Id of the closure being edited (0 for a new one).
	 * @param int                  $version    Its version.
	 * @param int|null             $created_by User adding it.
	 * @return array{0: self|null, 1: array<string, string>} The closure, or null and field => code (`required`,
	 *                                                       `invalid`, `order`, `range`, `too_long`).
	 */
	public static function validate( array $data, int $id = 0, int $version = 1, ?int $created_by = null ): array {
		$errors = array();
		$starts = $data['starts_on'] ?? null;
		$ends   = $data['ends_on'] ?? null;
		$reason = $data['reason'] ?? '';
		if ( null === $starts || '' === $starts ) {
			$errors['starts_on'] = 'required';
		} elseif ( ! is_string( $starts ) || ! Day::valid( $starts ) ) {
			$errors['starts_on'] = 'invalid';
		}
		if ( null === $ends || '' === $ends ) {
			$ends = $starts;
		} elseif ( ! is_string( $ends ) || ! Day::valid( $ends ) ) {
			$errors['ends_on'] = 'invalid';
		}
		$reason = Values::text( $reason );
		if ( null === $reason ) {
			$errors['reason'] = 'invalid';
		} elseif ( Values::length( $reason ) > self::MAX_REASON ) {
			$errors['reason'] = 'too_long';
		}
		if ( ! isset( $errors['starts_on'] ) && ! isset( $errors['ends_on'] ) ) {
			if ( $ends < $starts ) {
				$errors['ends_on'] = 'order';
			} elseif ( Day::diff( (string) $starts, (string) $ends ) >= self::MAX_DAYS ) {
				$errors['ends_on'] = 'range';
			}
		}
		if ( array() !== $errors ) {
			return array( null, $errors );
		}
		return array( new self( $id, (string) $starts, (string) $ends, (string) $reason, $created_by, max( 1, $version ) ), array() );
	}

	/**
	 * Whether a day is inside the closure.
	 *
	 * @param string $day Store-local `Y-m-d`.
	 */
	public function covers( string $day ): bool {
		return $day >= $this->starts_on && $day <= $this->ends_on;
	}

	/**
	 * The REST shape (docs/rest.md `Closure`).
	 *
	 * @return array{id: int, starts_on: string, ends_on: string, reason: string, version: int}
	 */
	public function to_array(): array {
		return array(
			'id'        => $this->id,
			'starts_on' => $this->starts_on,
			'ends_on'   => $this->ends_on,
			'reason'    => $this->reason,
			'version'   => $this->version,
		);
	}

	/**
	 * The database columns that hold its values.
	 *
	 * @return array{starts_on: string, ends_on: string, reason: string, created_by: int|null}
	 */
	public function to_row(): array {
		return array(
			'starts_on'  => $this->starts_on,
			'ends_on'    => $this->ends_on,
			'reason'     => $this->reason,
			'created_by' => $this->created_by,
		);
	}
}
