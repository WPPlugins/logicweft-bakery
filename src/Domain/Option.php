<?php
/**
 * One choice of an option group.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * A row of `wp_lwbakery_options`: a choice in a single or multiple group ("Vanilla", "Gold candles") and what it
 * adds to the price of one unit. Immutable and pure.
 */
final class Option {

	/**
	 * Longest name, in characters.
	 */
	public const MAX_NAME = 190;

	/**
	 * Creates the option; use from_row() or validate().
	 *
	 * @param int    $id         Row id (0 before it is saved).
	 * @param int    $group_id   Its group.
	 * @param string $name       Name the customer sees.
	 * @param string $price      What it adds to one unit: a decimal string (Domain\Amount).
	 * @param bool   $is_default Whether the product page starts with it chosen.
	 * @param int    $sort_order Position in the group, lowest first.
	 * @param bool   $active     Whether customers can choose it.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $group_id,
		public readonly string $name,
		public readonly string $price = '0',
		public readonly bool $is_default = false,
		public readonly int $sort_order = 0,
		public readonly bool $active = true,
	) {
	}

	/**
	 * From a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(int) ( $row['group_id'] ?? 0 ),
			(string) ( $row['name'] ?? '' ),
			Amount::of( $row['price'] ?? '0' ),
			! empty( $row['is_default'] ),
			(int) ( $row['sort_order'] ?? 0 ),
			! array_key_exists( 'active', $row ) || ! empty( $row['active'] ),
		);
	}

	/**
	 * Validates one option the admin screen sent (docs/rest.md `Option`).
	 *
	 * @param array<string, mixed> $data     Values: id?, name, price?, is_default?, sort_order?, active?.
	 * @param int                  $group_id Its group (0 while the group is new).
	 * @param int                  $position Position in the list sent, used when no sort_order is given.
	 * @return array{0: self|null, 1: array<string, string>} The option, or null and field => code (`required`,
	 *                                                       `invalid`, `range`, `too_long`).
	 */
	public static function validate( array $data, int $group_id = 0, int $position = 0 ): array {
		$errors = array();
		$id     = Values::whole( $data['id'] ?? 0, 0, PHP_INT_MAX );
		if ( null === $id ) {
			$errors['id'] = 'invalid';
		}
		$name = Values::text( $data['name'] ?? null );
		if ( null === $name ) {
			$errors['name'] = isset( $data['name'] ) ? 'invalid' : 'required';
		} elseif ( '' === $name ) {
			$errors['name'] = 'required';
		} elseif ( Values::length( $name ) > self::MAX_NAME ) {
			$errors['name'] = 'too_long';
		}
		$price = Amount::parse( $data['price'] ?? '0' );
		if ( null === $price ) {
			$errors['price'] = 'invalid';
		}
		$sort = Values::whole( $data['sort_order'] ?? $position, 0, OptionGroup::MAX_SORT );
		if ( null === $sort ) {
			$errors['sort_order'] = 'range';
		}
		if ( array() !== $errors ) {
			return array( null, $errors );
		}
		return array(
			new self( (int) $id, $group_id, (string) $name, (string) $price, Values::bool( $data['is_default'] ?? false ), (int) $sort, Values::bool( $data['active'] ?? true ) ),
			array(),
		);
	}

	/**
	 * The same option with another price.
	 *
	 * @param string $price Decimal string; anything that is not a price counts as "0".
	 */
	public function with_price( string $price ): self {
		return new self( $this->id, $this->group_id, $this->name, Amount::of( $price ), $this->is_default, $this->sort_order, $this->active );
	}

	/**
	 * The REST shape (docs/rest.md `Option`).
	 *
	 * @return array{id: int, name: string, price: string, is_default: bool, sort_order: int, active: bool}
	 */
	public function to_array(): array {
		return array(
			'id'         => $this->id,
			'name'       => $this->name,
			'price'      => $this->price,
			'is_default' => $this->is_default,
			'sort_order' => $this->sort_order,
			'active'     => $this->active,
		);
	}

	/**
	 * The database columns that hold its values.
	 *
	 * @return array{group_id: int, name: string, price: string, is_default: int, sort_order: int, active: int}
	 */
	public function to_row(): array {
		return array(
			'group_id'   => $this->group_id,
			'name'       => $this->name,
			'price'      => $this->price,
			'is_default' => $this->is_default ? 1 : 0,
			'sort_order' => $this->sort_order,
			'active'     => $this->active ? 1 : 0,
		);
	}
}
