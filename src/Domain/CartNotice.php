<?php
/**
 * The notice a cart needs.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * A cart's notice is the longest notice of its made-to-order products, and the date picker names the product that
 * sets it. `product_id` is 0 when the cart has no such product. Immutable and pure.
 */
final class CartNotice {

	/**
	 * Creates the result; use longest() or of().
	 *
	 * @param int $minutes    The longest notice, in minutes.
	 * @param int $product_id The product that sets it (the parent's id for a variation); 0 for none.
	 */
	public function __construct(
		public readonly int $minutes,
		public readonly int $product_id,
	) {
	}

	/**
	 * The longest notice among the rules of a cart's made-to-order products. Each rule gives its own notice, or the
	 * default when it sets none. When two products need the same notice the one listed first is named.
	 *
	 * @param ProductRule[] $rules           The rules of the cart's made-to-order products, in cart order.
	 * @param int           $default_minutes The setting `default_notice_minutes`.
	 */
	public static function longest( array $rules, int $default_minutes ): self {
		$minutes = array();
		foreach ( $rules as $rule ) {
			if ( $rule instanceof ProductRule && ! isset( $minutes[ $rule->product_id ] ) ) {
				$minutes[ $rule->product_id ] = $rule->notice( $default_minutes );
			}
		}
		return self::of( $minutes );
	}

	/**
	 * The longest of a set of notices already worked out per product (for example after a filter changed them).
	 *
	 * @param array<int, int> $minutes Product id => minutes, in cart order.
	 */
	public static function of( array $minutes ): self {
		$longest = 0;
		$product = 0;
		foreach ( $minutes as $product_id => $value ) {
			$value = max( 0, min( ProductRule::MAX_NOTICE_MINUTES, (int) $value ) );
			if ( 0 === $product || $value > $longest ) {
				$longest = $value;
				$product = (int) $product_id;
			}
		}
		return new self( $longest, $product );
	}
}
