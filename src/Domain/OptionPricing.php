<?php
/**
 * Checks and prices the options chosen for a product.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * The one place a customer's choices are checked against a product's option groups and priced, used when a product
 * goes into the cart, on every cart total and again at checkout. Pure: the caller loads the groups (and may change
 * their prices first) and decides what to do with the result.
 *
 * Rules, per group in the order given:
 * - a group that is not active, or a choice group none of whose options is active, asks for nothing and is left out;
 * - `single`: one active option of the group. Nothing chosen is `required` when the group is required;
 * - `multiple`: active options of the group, each once. None is `required` when the group needs at least one;
 *   fewer than `min_select` is `too_few`; more than `max_select` (when it is not 0) is `too_many`;
 * - `text`: one line of plain text. Empty is `required` when the group is required; more than `max_length`
 *   characters is `too_long` (it is never cut short);
 * - an option that is not an active option of its group, or a value of the wrong shape, is `invalid`.
 *
 * Choices for groups the product does not have are ignored. Prices add up exactly, as decimal strings.
 */
final class OptionPricing {

	public const REQUIRED = 'required';
	public const TOO_FEW  = 'too_few';
	public const TOO_MANY = 'too_many';
	public const TOO_LONG = 'too_long';
	public const INVALID  = 'invalid';

	/**
	 * Checks a raw selection and prices it.
	 *
	 * @param OptionGroup[]            $groups The product's groups, in the order its page shows them.
	 * @param array<int|string, mixed> $raw    Group id => an option id (single), a list of option ids (multiple) or
	 *                                         the typed text (text).
	 * @return array{0: OptionSelection|null, 1: array<int, string>} The selection (its extra() is the price added to
	 *                                         one unit), or null and group id => code.
	 */
	public static function price( array $groups, array $raw ): array {
		$rows   = array();
		$errors = array();
		foreach ( $groups as $group ) {
			if ( ! $group instanceof OptionGroup || ! self::asks( $group ) ) {
				continue;
			}
			$value  = $raw[ $group->id ] ?? ( $raw[ (string) $group->id ] ?? null );
			$result = OptionGroup::TEXT === $group->kind ? self::text( $group, $value ) : self::choices( $group, $value );
			if ( is_string( $result ) ) {
				$errors[ $group->id ] = $result;
			} elseif ( null !== $result ) {
				$rows[] = $result;
			}
		}
		if ( array() !== $errors ) {
			return array( null, $errors );
		}
		return array( new OptionSelection( $rows ), array() );
	}

	/**
	 * Whether a group asks the customer for anything now.
	 *
	 * @param OptionGroup $group Group.
	 */
	public static function asks( OptionGroup $group ): bool {
		if ( ! $group->active ) {
			return false;
		}
		return OptionGroup::TEXT === $group->kind || array() !== $group->active_options();
	}

	/**
	 * The selection a product page starts with: every asked group's default options, as price() takes them.
	 *
	 * @param OptionGroup[] $groups The product's groups.
	 * @return array<int, int|int[]> Group id => option id (single) or option ids (multiple).
	 */
	public static function defaults( array $groups ): array {
		$raw = array();
		foreach ( $groups as $group ) {
			if ( ! $group instanceof OptionGroup || ! self::asks( $group ) || OptionGroup::TEXT === $group->kind ) {
				continue;
			}
			$ids = array();
			foreach ( $group->active_options() as $option ) {
				if ( $option->is_default ) {
					$ids[] = $option->id;
				}
			}
			if ( OptionGroup::SINGLE === $group->kind ) {
				if ( array() !== $ids ) {
					$raw[ $group->id ] = $ids[0];
				}
			} elseif ( array() !== $ids ) {
				$raw[ $group->id ] = 0 === $group->max_select ? $ids : array_slice( $ids, 0, $group->max_select );
			}
		}
		return $raw;
	}

	/**
	 * A typed text: its row, null when nothing was typed and nothing is required, or an error code.
	 *
	 * @param OptionGroup $group Text group.
	 * @param mixed       $value Raw value.
	 * @return array<string, mixed>|string|null
	 */
	private static function text( OptionGroup $group, mixed $value ) {
		if ( null === $value ) {
			$value = '';
		}
		$text = Values::text( $value );
		if ( null === $text ) {
			return self::INVALID;
		}
		if ( '' === $text ) {
			return $group->required ? self::REQUIRED : null;
		}
		if ( Values::length( $text ) > min( $group->max_length, OptionGroup::MAX_TEXT_LENGTH ) ) {
			return self::TOO_LONG;
		}
		return array(
			'group_id'   => $group->id,
			'label'      => $group->label,
			'kind'       => $group->kind,
			'values'     => array( $text ),
			'option_ids' => array(),
			'price'      => $group->price,
		);
	}

	/**
	 * Chosen options: their row, null when none was chosen and none is required, or an error code.
	 *
	 * @param OptionGroup $group Single or multiple group.
	 * @param mixed       $value Raw value: an id, a list of ids, "" or null.
	 * @return array<string, mixed>|string|null
	 */
	private static function choices( OptionGroup $group, mixed $value ) {
		if ( null === $value || '' === $value ) {
			$value = array();
		} elseif ( ! is_array( $value ) ) {
			$value = array( $value );
		}
		$chosen = array();
		foreach ( $value as $id ) {
			$id = Values::whole( $id, 1, PHP_INT_MAX );
			if ( null === $id ) {
				return self::INVALID;
			}
			$chosen[ $id ] = true;
		}
		$single = OptionGroup::SINGLE === $group->kind;
		$min    = $single ? ( $group->required ? 1 : 0 ) : max( $group->min_select, $group->required ? 1 : 0 );
		$max    = $single ? 1 : $group->max_select;

		$picked = array();
		foreach ( $group->active_options() as $option ) { // In the group's own order, whatever order they were chosen in.
			if ( isset( $chosen[ $option->id ] ) ) {
				$picked[] = $option;
				unset( $chosen[ $option->id ] );
			}
		}
		if ( array() !== $chosen ) {
			return self::INVALID; // Not an active option of this group.
		}
		$count = count( $picked );
		if ( 0 === $count ) {
			return $min > 0 ? self::REQUIRED : null;
		}
		if ( $max > 0 && $count > $max ) {
			return self::TOO_MANY;
		}
		if ( $count < $min ) {
			return self::TOO_FEW;
		}
		return array(
			'group_id'   => $group->id,
			'label'      => $group->label,
			'kind'       => $group->kind,
			'values'     => array_map( static fn( Option $option ): string => $option->name, $picked ),
			'option_ids' => array_map( static fn( Option $option ): int => $option->id, $picked ),
			'price'      => Amount::sum( array_map( static fn( Option $option ): string => $option->price, $picked ) ),
		);
	}
}
