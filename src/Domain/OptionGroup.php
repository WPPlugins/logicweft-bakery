<?php
/**
 * A reusable group of options.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * A row of `wp_lwbakery_option_groups` with its options: what a product page asks the customer ("Flavour",
 * "Extras", "Message on the cake"). One group can be attached to many products. Three kinds:
 *
 * - `single`: one of its options. `max_select` is 1; `min_select` is 1 when required, else 0.
 * - `multiple`: several of its options, from `min_select` to `max_select` (0 = no maximum). It is required exactly
 *   when `min_select` is 1 or more.
 * - `text`: something the customer types, up to `max_length` characters; `price` is added when they type anything.
 *   It has no options.
 *
 * validate() brings a group into that form, so stored rows are always consistent. Immutable and pure.
 */
final class OptionGroup {

	public const SINGLE   = 'single';
	public const MULTIPLE = 'multiple';
	public const TEXT     = 'text';

	public const KINDS = array( self::SINGLE, self::MULTIPLE, self::TEXT );

	/**
	 * Longest name and label, in characters.
	 */
	public const MAX_NAME = 190;

	/**
	 * Most options in one group.
	 */
	public const MAX_OPTIONS = 100;

	/**
	 * Longest text a text group may allow, in characters.
	 */
	public const MAX_TEXT_LENGTH = 500;

	/**
	 * Characters a text group allows when the screen sends no `max_length`.
	 */
	public const DEFAULT_TEXT_LENGTH = 40;

	/**
	 * Highest sort order.
	 */
	public const MAX_SORT = 100000;

	/**
	 * Its options, in order (sort_order, then id).
	 *
	 * @var Option[]
	 */
	public readonly array $options;

	/**
	 * Creates the group; use from_row() or validate().
	 *
	 * @param int      $id         Row id (0 before it is saved).
	 * @param string   $name       Name staff see.
	 * @param string   $label      Label customers see.
	 * @param string   $kind       One of KINDS.
	 * @param bool     $required   Whether the customer must answer.
	 * @param int      $min_select Fewest options (multiple).
	 * @param int      $max_select Most options (multiple; 0 = no maximum).
	 * @param int      $max_length Most characters (text).
	 * @param string   $price      What typed text adds to one unit (text): a decimal string.
	 * @param int      $sort_order Position in lists, lowest first.
	 * @param bool     $active     Whether product pages show it.
	 * @param int      $version    Row version.
	 * @param Option[] $options    Its options.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $label,
		public readonly string $kind = self::SINGLE,
		public readonly bool $required = false,
		public readonly int $min_select = 0,
		public readonly int $max_select = 1,
		public readonly int $max_length = 0,
		public readonly string $price = '0',
		public readonly int $sort_order = 0,
		public readonly bool $active = true,
		public readonly int $version = 1,
		array $options = array(),
	) {
		$options = array_values( array_filter( $options, static fn( $option ): bool => $option instanceof Option ) );
		usort( $options, static fn( Option $a, Option $b ): int => array( $a->sort_order, $a->id ) <=> array( $b->sort_order, $b->id ) );
		$this->options = $options;
	}

	/**
	 * From a database row and the rows (or objects) of its options.
	 *
	 * @param array<string, mixed>                    $row     Group row.
	 * @param array<int, Option|array<string, mixed>> $options Its options.
	 */
	public static function from_row( array $row, array $options = array() ): self {
		$kind = (string) ( $row['kind'] ?? self::SINGLE );
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['name'] ?? '' ),
			(string) ( $row['label'] ?? '' ),
			in_array( $kind, self::KINDS, true ) ? $kind : self::SINGLE,
			! empty( $row['required'] ),
			max( 0, (int) ( $row['min_select'] ?? 0 ) ),
			max( 0, (int) ( $row['max_select'] ?? 0 ) ),
			max( 0, (int) ( $row['max_length'] ?? 0 ) ),
			Amount::of( $row['price'] ?? '0' ),
			(int) ( $row['sort_order'] ?? 0 ),
			! array_key_exists( 'active', $row ) || ! empty( $row['active'] ),
			max( 1, (int) ( $row['version'] ?? 1 ) ),
			array_map( static fn( $option ) => $option instanceof Option ? $option : Option::from_row( (array) $option ), $options ),
		);
	}

	/**
	 * Validates a group the admin screen sent, with its options (docs/rest.md `OptionGroup`), and brings it into
	 * its kind's form. Option errors are keyed `options.N.field`, N being the position in the list sent.
	 *
	 * @param array<string, mixed> $data    Values: name, label?, kind?, required?, min_select?, max_select?,
	 *                                      max_length?, price?, sort_order?, active?, options?.
	 * @param int                  $id      Id of the group being edited (0 for a new one).
	 * @param int                  $version Its version.
	 * @return array{0: self|null, 1: array<string, string>} The group, or null and field => code (`required`,
	 *                                                       `invalid`, `range`, `too_long`, `conflict`).
	 */
	public static function validate( array $data, int $id = 0, int $version = 1 ): array {
		$errors = array();

		$name = Values::text( $data['name'] ?? null );
		if ( null === $name ) {
			$errors['name'] = isset( $data['name'] ) ? 'invalid' : 'required';
		} elseif ( '' === $name ) {
			$errors['name'] = 'required';
		} elseif ( Values::length( $name ) > self::MAX_NAME ) {
			$errors['name'] = 'too_long';
		}
		$label = Values::text( $data['label'] ?? '' );
		if ( null === $label ) {
			$errors['label'] = 'invalid';
		} elseif ( Values::length( $label ) > self::MAX_NAME ) {
			$errors['label'] = 'too_long';
		} elseif ( '' === $label ) {
			$label = $name; // Customers see the staff name until a label is set.
		}
		$kind = $data['kind'] ?? self::SINGLE;
		if ( ! is_string( $kind ) || ! in_array( $kind, self::KINDS, true ) ) {
			$errors['kind'] = 'invalid';
			$kind           = self::SINGLE;
		}
		$sort = Values::whole( $data['sort_order'] ?? 0, 0, self::MAX_SORT );
		if ( null === $sort ) {
			$errors['sort_order'] = 'range';
		}
		$required = Values::bool( $data['required'] ?? false );
		$active   = Values::bool( $data['active'] ?? true );
		$sent     = $data['options'] ?? array();
		if ( ! is_array( $sent ) ) {
			$errors['options'] = 'invalid';
			$sent              = array();
		}

		$min     = 0;
		$max     = 0;
		$length  = 0;
		$price   = '0';
		$options = array();

		if ( self::TEXT === $kind ) {
			$length = Values::whole( $data['max_length'] ?? self::DEFAULT_TEXT_LENGTH, 1, self::MAX_TEXT_LENGTH );
			if ( null === $length ) {
				$errors['max_length'] = 'range';
			}
			$price = Amount::parse( $data['price'] ?? '0' );
			if ( null === $price ) {
				$errors['price'] = 'invalid';
			}
			if ( array() !== $sent ) {
				$errors['options'] = 'conflict'; // Typed text has no choices.
			}
		} else {
			[ $options, $option_errors ] = self::options( $sent, $id );
			$errors                     += $option_errors;
			if ( array() === $option_errors && ! isset( $errors['options'] ) && array() === $options ) {
				$errors['options'] = 'required';
			}
			$defaults = count( array_filter( $options, static fn( Option $o ): bool => $o->is_default && $o->active ) );
			if ( self::SINGLE === $kind ) {
				$min = $required ? 1 : 0;
				$max = 1;
			} else {
				$min = Values::whole( $data['min_select'] ?? 0, 0, self::MAX_OPTIONS );
				$max = Values::whole( $data['max_select'] ?? 0, 0, self::MAX_OPTIONS );
				if ( null === $min ) {
					$errors['min_select'] = 'range';
				}
				if ( null === $max ) {
					$errors['max_select'] = 'range';
				}
				if ( null !== $min && null !== $max ) {
					if ( $required && 0 === $min ) {
						$min = 1;
					}
					$required = $min >= 1;
					if ( $max > 0 && $min > $max ) {
						$errors['max_select'] = 'conflict';
					}
				}
			}
			if ( null !== $max && $max > 0 && $defaults > $max ) {
				$errors['options'] = 'conflict'; // More options start chosen than the customer may choose.
			}
		}

		if ( array() !== $errors ) {
			return array( null, $errors );
		}
		return array(
			new self( $id, (string) $name, (string) $label, $kind, $required, (int) $min, (int) $max, (int) $length, (string) $price, (int) $sort, $active, max( 1, $version ), $options ),
			array(),
		);
	}

	/**
	 * The options customers can choose now.
	 *
	 * @return Option[]
	 */
	public function active_options(): array {
		return array_values( array_filter( $this->options, static fn( Option $option ): bool => $option->active ) );
	}

	/**
	 * One of its options by id, or null.
	 *
	 * @param int $option_id Option id.
	 */
	public function option( int $option_id ): ?Option {
		foreach ( $this->options as $option ) {
			if ( $option->id === $option_id ) {
				return $option;
			}
		}
		return null;
	}

	/**
	 * Whether the group asks for one or more of its options (not typed text).
	 */
	public function is_choice(): bool {
		return self::TEXT !== $this->kind;
	}

	/**
	 * The same group with other options (for example after a filter changed their prices).
	 *
	 * @param Option[] $options Options.
	 */
	public function with_options( array $options ): self {
		return new self( $this->id, $this->name, $this->label, $this->kind, $this->required, $this->min_select, $this->max_select, $this->max_length, $this->price, $this->sort_order, $this->active, $this->version, $options );
	}

	/**
	 * The same group with another price for typed text.
	 *
	 * @param string $price Decimal string; anything that is not a price counts as "0".
	 */
	public function with_price( string $price ): self {
		return new self( $this->id, $this->name, $this->label, $this->kind, $this->required, $this->min_select, $this->max_select, $this->max_length, Amount::of( $price ), $this->sort_order, $this->active, $this->version, $this->options );
	}

	/**
	 * The REST shape (docs/rest.md `OptionGroup`).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'         => $this->id,
			'name'       => $this->name,
			'label'      => $this->label,
			'kind'       => $this->kind,
			'required'   => $this->required,
			'min_select' => $this->min_select,
			'max_select' => $this->max_select,
			'max_length' => $this->max_length,
			'price'      => $this->price,
			'sort_order' => $this->sort_order,
			'active'     => $this->active,
			'version'    => $this->version,
			'options'    => array_map( static fn( Option $option ): array => $option->to_array(), $this->options ),
		);
	}

	/**
	 * The database columns that hold the group's own values (not its options, id or version).
	 *
	 * @return array<string, string|int>
	 */
	public function to_row(): array {
		return array(
			'name'       => $this->name,
			'label'      => $this->label,
			'kind'       => $this->kind,
			'required'   => $this->required ? 1 : 0,
			'min_select' => $this->min_select,
			'max_select' => $this->max_select,
			'max_length' => $this->max_length,
			'price'      => $this->price,
			'sort_order' => $this->sort_order,
			'active'     => $this->active ? 1 : 0,
		);
	}

	/**
	 * Validates the options sent with a group.
	 *
	 * @param array<int|string, mixed> $sent     Options as sent.
	 * @param int                      $group_id The group's id.
	 * @return array{0: Option[], 1: array<string, string>} The options, and `options.N.field` => code.
	 */
	private static function options( array $sent, int $group_id ): array {
		if ( count( $sent ) > self::MAX_OPTIONS ) {
			return array( array(), array( 'options' => 'range' ) );
		}
		$options  = array();
		$errors   = array();
		$position = 0;
		foreach ( $sent as $one ) {
			if ( ! is_array( $one ) ) {
				$errors[ 'options.' . $position ] = 'invalid';
			} else {
				[ $option, $option_errors ] = Option::validate( $one, $group_id, $position );
				foreach ( $option_errors as $field => $code ) {
					$errors[ 'options.' . $position . '.' . $field ] = $code;
				}
				if ( null !== $option ) {
					$options[] = $option;
				}
			}
			++$position;
		}
		return array( $options, $errors );
	}
}
