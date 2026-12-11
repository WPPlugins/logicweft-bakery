<?php
/**
 * The units a cart or an order needs on its due date.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * For each made-to-order product, the sum of the quantities of its lines; a variation counts toward its parent, so
 * the keys are parent product ids. Key 0 is the whole bakery: the sum of all of them. That is the shape the
 * capacity guard takes in one transaction, in ascending key order with 0 first, and what a hold row and an order
 * (OrderMeta::DEMAND) store as JSON, for example `{"0":5,"41":3,"57":2}`. Immutable and pure.
 */
final class Demand {

	/**
	 * Key of the bakery-wide count.
	 */
	public const BAKERY = 0;

	/**
	 * Creates the demand; use from_lines(), from_json() or none().
	 *
	 * @param array<int, int> $products Product id => units (every id and number above zero), in ascending id order.
	 */
	private function __construct( private readonly array $products ) {
	}

	/**
	 * A demand for nothing.
	 */
	public static function none(): self {
		return new self( array() );
	}

	/**
	 * From the made-to-order lines of a cart or an order. The caller has already left out products that need no
	 * due date and turned a variation's id into its parent's. Lines with no product or no quantity are skipped.
	 *
	 * @param array<int, array<string, mixed>> $lines Lines, each `{ product_id: int, quantity: int }`.
	 */
	public static function from_lines( array $lines ): self {
		$products = array();
		foreach ( $lines as $line ) {
			$product_id = (int) ( $line['product_id'] ?? 0 );
			$quantity   = (int) ( $line['quantity'] ?? 0 );
			if ( $product_id > 0 && $quantity > 0 ) {
				$products[ $product_id ] = ( $products[ $product_id ] ?? 0 ) + $quantity;
			}
		}
		ksort( $products, SORT_NUMERIC );
		return new self( $products );
	}

	/**
	 * From product id => units. Key 0 and anything not above zero are ignored: the bakery-wide count is always
	 * worked out again.
	 *
	 * @param array<int|string, mixed> $products Product id => units.
	 */
	public static function from_array( array $products ): self {
		$lines = array();
		foreach ( $products as $product_id => $quantity ) {
			if ( ( is_int( $product_id ) || 1 === preg_match( '/^\d{1,18}$/', (string) $product_id ) ) && is_numeric( $quantity ) ) {
				$lines[] = array(
					'product_id' => (int) $product_id,
					'quantity'   => (int) $quantity,
				);
			}
		}
		return self::from_lines( $lines );
	}

	/**
	 * From stored JSON. Anything unreadable is a demand for nothing.
	 *
	 * @param string $json JSON written by to_json().
	 */
	public static function from_json( string $json ): self {
		$data = '' === $json ? null : json_decode( $json, true );
		return is_array( $data ) ? self::from_array( $data ) : self::none();
	}

	/**
	 * Product id => units, with key 0 (the sum) first and the products after it in ascending id order. Empty for a
	 * demand for nothing.
	 *
	 * @return array<int, int>
	 */
	public function to_array(): array {
		if ( array() === $this->products ) {
			return array();
		}
		return array( self::BAKERY => $this->total() ) + $this->products;
	}

	/**
	 * The JSON of to_array(); `{}` for a demand for nothing.
	 */
	public function to_json(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure domain code with no WordPress calls; whole numbers only.
		return (string) json_encode( (object) $this->to_array() );
	}

	/**
	 * Whether it asks for nothing.
	 */
	public function is_empty(): bool {
		return array() === $this->products;
	}

	/**
	 * Units across every product: the bakery-wide count.
	 */
	public function total(): int {
		return (int) array_sum( $this->products );
	}

	/**
	 * Units of one product; with 0, the bakery-wide count.
	 *
	 * @param int $product_id Product id, or 0.
	 */
	public function quantity( int $product_id ): int {
		return self::BAKERY === $product_id ? $this->total() : ( $this->products[ $product_id ] ?? 0 );
	}

	/**
	 * The products, without the bakery-wide key: product id => units, in ascending id order.
	 *
	 * @return array<int, int>
	 */
	public function products(): array {
		return $this->products;
	}

	/**
	 * Whether two demands ask for the same units.
	 *
	 * @param Demand $other Other demand.
	 */
	public function equals( Demand $other ): bool {
		return $this->products === $other->products;
	}
}
