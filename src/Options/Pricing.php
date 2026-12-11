<?php
/**
 * A product's option groups and what a selection costs.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Domain\Amount;
use LogicWeft\Bakery\Domain\Option;
use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\OptionPricing;
use LogicWeft\Bakery\Domain\OptionSelection;
use LogicWeft\Bakery\Domain\ProductRule;
use Throwable;
use WC_Product;
use LogicWeft\Bakery\Vendor\WcOpsCore\Money\Money;

/**
 * The one pricing path: the product page, add to cart, every cart total, the checkout and the order line all ask
 * here. It reads the groups attached to a product (Domain\ProductRule, the parent's for a variation), leaves out
 * deleted and inactive ones, lets `lwbakery_product_option_groups` change the list and `lwbakery_option_price`
 * change each price, and hands the result to Domain\OptionPricing. It never writes.
 */
final class Pricing {

	/**
	 * The shared instance over the database.
	 *
	 * @var self|null
	 */
	private static ?self $shared = null;

	/**
	 * Creates the service.
	 *
	 * @param GroupSource $source Where groups are read from.
	 */
	public function __construct( private readonly GroupSource $source ) {
	}

	/**
	 * The service over the plugin's tables.
	 */
	public static function instance(): self {
		if ( null === self::$shared ) {
			self::$shared = new self( new OptionGroupRepository() );
		}
		return self::$shared;
	}

	/**
	 * The groups a product asks for, in the product's order, with the prices that apply to it. Groups that ask for
	 * nothing now (inactive, or a choice group without an active option) are left out.
	 *
	 * @param WC_Product $product Product or variation; prices are worked out for this one.
	 * @return OptionGroup[]
	 */
	public function groups( WC_Product $product ): array {
		$ids = ProductRule::of( $product )->option_group_ids;
		if ( array() === $ids && ! has_filter( 'lwbakery_product_option_groups' ) ) {
			return array();
		}
		$found  = array() === $ids ? array() : $this->source->find_many( $ids );
		$groups = array();
		foreach ( $ids as $id ) {
			if ( isset( $found[ $id ] ) && $found[ $id ]->active ) {
				$groups[] = $found[ $id ];
			}
		}

		$parent = $product;
		if ( $product->is_type( 'variation' ) ) {
			$loaded = wc_get_product( $product->get_parent_id() );
			$parent = $loaded instanceof WC_Product ? $loaded : $product;
		}
		/**
		 * The option groups a product asks for.
		 *
		 * @since 0.1.0
		 * @param OptionGroup[] $groups  Active groups, in the product's order.
		 * @param WC_Product    $product The product (the parent for a variation).
		 */
		$filtered = apply_filters( 'lwbakery_product_option_groups', $groups, $parent ); // Hooks::PRODUCT_OPTION_GROUPS.

		$asked = array();
		foreach ( (array) $filtered as $group ) {
			if ( $group instanceof OptionGroup && ! isset( $asked[ $group->id ] ) && OptionPricing::asks( $group ) ) {
				$asked[ $group->id ] = $this->priced( $group, $product );
			}
		}
		return array_values( $asked );
	}

	/**
	 * Checks a raw selection against a product's groups and prices it.
	 *
	 * @param WC_Product               $product Product or variation.
	 * @param array<int|string, mixed> $raw     Group id => an option id, a list of option ids, or the typed text.
	 * @return array{0: OptionSelection|null, 1: array<int, string>} The selection, or null and group id => code
	 *                                          (Domain\OptionPricing).
	 */
	public function price( WC_Product $product, array $raw ): array {
		return OptionPricing::price( $this->groups( $product ), $raw );
	}

	/**
	 * Whether the product's page asks for anything.
	 *
	 * @param WC_Product $product Product or variation.
	 */
	public function asks( WC_Product $product ): bool {
		return array() !== $this->groups( $product );
	}

	/**
	 * Whether the customer must choose or type something before the product can go into the cart.
	 *
	 * @param WC_Product $product Product or variation.
	 */
	public function requires_choice( WC_Product $product ): bool {
		foreach ( $this->groups( $product ) as $group ) {
			if ( $group->required || ( OptionGroup::MULTIPLE === $group->kind && $group->min_select > 0 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The raw selection that stands for a priced one: what price() takes to give the same rows again.
	 *
	 * @param OptionSelection $selection Selection.
	 * @return array<int, int|int[]|string> Group id => option id (single), option ids (multiple) or text.
	 */
	public static function input( OptionSelection $selection ): array {
		$input = array();
		foreach ( $selection->rows() as $row ) {
			if ( OptionGroup::TEXT === $row['kind'] ) {
				$input[ $row['group_id'] ] = $row['values'][0];
			} elseif ( OptionGroup::SINGLE === $row['kind'] ) {
				$input[ $row['group_id'] ] = $row['option_ids'][0] ?? 0;
			} else {
				$input[ $row['group_id'] ] = $row['option_ids'];
			}
		}
		return $input;
	}

	/**
	 * A product's unit price with its options: both are plain decimal strings, added exactly.
	 *
	 * @param string $base  The product's own price ("30", "29.99").
	 * @param string $extra What the options add (Domain\Amount).
	 * @return string|null The sum without trailing zeros, or null when $base is not a number.
	 */
	public static function unit_price( string $base, string $extra ): ?string {
		$base = trim( $base );
		if ( 1 !== preg_match( '/^-?\d+(\.\d+)?$/', $base ) ) {
			return null;
		}
		if ( 1 === preg_match( '/\.\d{5,}$/', $base ) ) {
			$base = number_format( (float) $base, Money::SCALE, '.', '' );
		}
		try {
			$sum = Money::of( $base )->plus( Money::of( Amount::of( $extra ) ) )->to_decimal( Money::SCALE );
		} catch ( Throwable $e ) {
			return null;
		}
		return str_contains( $sum, '.' ) ? rtrim( rtrim( $sum, '0' ), '.' ) : $sum;
	}

	/**
	 * A group with the prices that apply to one product, after `lwbakery_option_price`.
	 *
	 * @param OptionGroup $group   Group.
	 * @param WC_Product  $product Product or variation.
	 */
	private function priced( OptionGroup $group, WC_Product $product ): OptionGroup {
		if ( ! has_filter( 'lwbakery_option_price' ) ) {
			return $group;
		}
		if ( OptionGroup::TEXT === $group->kind ) {
			return $group->with_price( self::filtered_price( $group->price, $group, $group, $product ) );
		}
		return $group->with_options(
			array_map(
				static fn( Option $option ): Option => $option->with_price( self::filtered_price( $option->price, $option, $group, $product ) ),
				$group->options
			)
		);
	}

	/**
	 * One price after the filter; a result that is not a price leaves it as it was.
	 *
	 * @param string             $price   Stored price.
	 * @param Option|OptionGroup $item    The option, or the text group.
	 * @param OptionGroup        $group   Its group.
	 * @param WC_Product         $product Product or variation.
	 */
	private static function filtered_price( string $price, Option|OptionGroup $item, OptionGroup $group, WC_Product $product ): string {
		/**
		 * What a choice adds to one unit of a product.
		 *
		 * @since 0.1.0
		 * @param string             $price   Decimal string, zero or more.
		 * @param Option|OptionGroup $item    The option, or a text group for its typed-text price.
		 * @param OptionGroup        $group   The option's group.
		 * @param WC_Product         $product The product, or the variation in the cart.
		 */
		$filtered = apply_filters( 'lwbakery_option_price', $price, $item, $group, $product ); // Hooks::OPTION_PRICE.
		return Amount::parse( $filtered ) ?? $price;
	}
}
