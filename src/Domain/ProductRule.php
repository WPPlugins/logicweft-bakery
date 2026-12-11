<?php
/**
 * What a product asks of the bakery.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use WC_Product;

/**
 * A product's rule, read from its meta (Domain\ProductMeta): whether it is made to order, the notice it needs, the
 * most units the bakery makes of it per day and the option groups its page shows. The rule sits on the parent
 * product; a variation has its parent's rule and counts toward its parent's limit, so `product_id` is always the
 * parent's id. Immutable. Everything is pure except of(), the one reader that calls WooCommerce.
 */
final class ProductRule {

	/**
	 * The longest notice: 60 days.
	 */
	public const MAX_NOTICE_MINUTES = 86400;

	/**
	 * The highest daily limit.
	 */
	public const MAX_DAILY_LIMIT = 100000;

	/**
	 * Most option groups on one product.
	 */
	public const MAX_OPTION_GROUPS = 50;

	/**
	 * Creates the rule; use of() or from_meta().
	 *
	 * @param int   $product_id       Product id (the parent's for a variation).
	 * @param bool  $made_to_order    Whether an order for it needs a due date.
	 * @param int   $notice_minutes   Minutes of notice; 0 = the store default.
	 * @param int   $daily_limit      Most units per due date; 0 = no limit of its own.
	 * @param int[] $option_group_ids Option group ids, in the order the product page shows them.
	 */
	public function __construct(
		public readonly int $product_id,
		public readonly bool $made_to_order = false,
		public readonly int $notice_minutes = 0,
		public readonly int $daily_limit = 0,
		public readonly array $option_group_ids = array(),
	) {
	}

	/**
	 * The rule of a product. For a variation it is the parent's rule, read from the parent.
	 *
	 * @param WC_Product $product Product or variation.
	 */
	public static function of( WC_Product $product ): self {
		$parent_id = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : 0;
		if ( $parent_id > 0 ) {
			$parent = wc_get_product( $parent_id );
			if ( ! $parent instanceof WC_Product ) {
				return new self( $parent_id );
			}
			$product = $parent;
		}
		$meta = array();
		foreach ( ProductMeta::all() as $key ) {
			$meta[ $key ] = $product->get_meta( $key, true );
		}
		return self::from_meta( (int) $product->get_id(), $meta );
	}

	/**
	 * The rule in a set of meta values. Missing or unreadable values mean "not made to order", "the store's
	 * notice", "no limit" and "no option groups"; numbers are brought inside their bounds.
	 *
	 * @param int                  $product_id Product id (the parent's for a variation).
	 * @param array<string, mixed> $meta       ProductMeta key => stored value.
	 */
	public static function from_meta( int $product_id, array $meta ): self {
		$made = $meta[ ProductMeta::MADE_TO_ORDER ] ?? 'no';
		return new self(
			$product_id,
			'yes' === $made || true === $made,
			self::whole( $meta[ ProductMeta::NOTICE_MINUTES ] ?? 0, self::MAX_NOTICE_MINUTES ),
			self::whole( $meta[ ProductMeta::DAILY_LIMIT ] ?? 0, self::MAX_DAILY_LIMIT ),
			self::ids( $meta[ ProductMeta::OPTION_GROUPS ] ?? '' ),
		);
	}

	/**
	 * The meta values that store this rule: ProductMeta key => scalar.
	 *
	 * @return array<string, string|int>
	 */
	public function to_meta(): array {
		return array(
			ProductMeta::MADE_TO_ORDER  => $this->made_to_order ? 'yes' : 'no',
			ProductMeta::NOTICE_MINUTES => $this->notice_minutes,
			ProductMeta::DAILY_LIMIT    => $this->daily_limit,
			ProductMeta::OPTION_GROUPS  => implode( ',', $this->option_group_ids ),
		);
	}

	/**
	 * Whether an order for the product needs a due date.
	 *
	 * @param bool $all_made_to_order The setting `all_made_to_order`: every product needs one.
	 */
	public function needs_date( bool $all_made_to_order ): bool {
		return $this->made_to_order || $all_made_to_order;
	}

	/**
	 * The notice the product needs, in minutes.
	 *
	 * @param int $default_minutes The setting `default_notice_minutes`, used when the product sets none.
	 */
	public function notice( int $default_minutes ): int {
		$minutes = $this->notice_minutes > 0 ? $this->notice_minutes : $default_minutes;
		return max( 0, min( self::MAX_NOTICE_MINUTES, $minutes ) );
	}

	/**
	 * Option group ids from the stored value ("3,1,7") or from a list: positive whole numbers, each once, in order.
	 *
	 * @param mixed $value Stored string or a list of ids.
	 * @return int[]
	 */
	public static function ids( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = '' === trim( $value ) ? array() : explode( ',', $value );
		}
		$ids = array();
		foreach ( is_array( $value ) ? $value : array() as $id ) {
			if ( is_string( $id ) ) {
				$id = trim( $id );
			}
			if ( ( is_int( $id ) || ( is_string( $id ) && 1 === preg_match( '/^\d{1,18}$/', $id ) ) ) && (int) $id > 0 ) {
				$ids[ (int) $id ] = (int) $id;
			}
		}
		return array_slice( array_values( $ids ), 0, self::MAX_OPTION_GROUPS );
	}

	/**
	 * A whole number from 0 to $max; anything else is 0, anything above $max is $max.
	 *
	 * @param mixed $value Stored value.
	 * @param int   $max   Highest.
	 */
	private static function whole( mixed $value, int $max ): int {
		if ( is_string( $value ) && 1 === preg_match( '/^\d{1,18}$/', trim( $value ) ) ) {
			$value = (int) trim( $value );
		}
		return is_int( $value ) ? max( 0, min( $max, $value ) ) : 0;
	}
}
