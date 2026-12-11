<?php
/**
 * Words for a refused selection.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\OptionPricing;

/**
 * Turns the codes of Domain\OptionPricing into sentences a customer can act on. Plain text: the caller escapes.
 */
final class Messages {

	/**
	 * The sentence for one group's error.
	 *
	 * @param OptionGroup $group Group.
	 * @param string      $code  One of the OptionPricing codes.
	 */
	public static function for_group( OptionGroup $group, string $code ): string {
		switch ( $code ) {
			case OptionPricing::REQUIRED:
				if ( OptionGroup::TEXT === $group->kind ) {
					/* translators: %s: what the customer is asked for, e.g. "Message on the cake". */
					return sprintf( __( 'Fill in “%s”.', 'logicweft-bakery' ), $group->label );
				}
				/* translators: %s: what the customer is asked for, e.g. "Flavour". */
				return sprintf( __( 'Choose an option for “%s”.', 'logicweft-bakery' ), $group->label );
			case OptionPricing::TOO_FEW:
				return sprintf(
					/* translators: 1: number of options, 2: what the customer is asked for, e.g. "Toppings". */
					_n( 'Choose at least %1$d option for “%2$s”.', 'Choose at least %1$d options for “%2$s”.', max( 1, $group->min_select ), 'logicweft-bakery' ),
					max( 1, $group->min_select ),
					$group->label
				);
			case OptionPricing::TOO_MANY:
				return sprintf(
					/* translators: 1: number of options, 2: what the customer is asked for, e.g. "Toppings". */
					_n( 'Choose no more than %1$d option for “%2$s”.', 'Choose no more than %1$d options for “%2$s”.', max( 1, $group->max_select ), 'logicweft-bakery' ),
					max( 1, $group->max_select ),
					$group->label
				);
			case OptionPricing::TOO_LONG:
				return sprintf(
					/* translators: 1: what the customer is asked for, e.g. "Message on the cake", 2: number of characters. */
					_n( '“%1$s” can be %2$d character at most.', '“%1$s” can be %2$d characters at most.', $group->max_length, 'logicweft-bakery' ),
					$group->label,
					$group->max_length
				);
			default:
				/* translators: %s: what the customer is asked for, e.g. "Flavour". */
				return sprintf( __( 'A choice for “%s” is no longer available. Choose again.', 'logicweft-bakery' ), $group->label );
		}
	}

	/**
	 * The sentences for a refused selection, in the groups' order.
	 *
	 * @param OptionGroup[]      $groups The product's groups.
	 * @param array<int, string> $errors Group id => code.
	 * @return array<int, string> Group id => sentence.
	 */
	public static function for_errors( array $groups, array $errors ): array {
		$messages = array();
		foreach ( $groups as $group ) {
			if ( isset( $errors[ $group->id ] ) ) {
				$messages[ $group->id ] = self::for_group( $group, $errors[ $group->id ] );
			}
		}
		return $messages;
	}
}
