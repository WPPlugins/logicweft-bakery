<?php
/**
 * The options chosen for one line.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use WC_Order_Item_Product;

/**
 * A snapshot of what the customer chose for one cart or order line: one row per answered group, in the order the
 * product page showed them. It is kept on the order line as JSON (OrderMeta::ITEM_OPTIONS), so the order still
 * says what was ordered after a group is renamed, repriced or deleted. Each row is
 *
 *     { group_id, label, kind, values, option_ids, price }
 *
 * `values` are the names of the chosen options, or the one typed text for a `text` group; `option_ids` are the
 * chosen options' ids (empty for text); `price` is what the row added to one unit, a decimal string. Text is
 * plain text of at most OptionGroup::MAX_TEXT_LENGTH characters: escape it wherever it is printed.
 * Immutable; pure except from_item().
 */
final class OptionSelection {

	/**
	 * The rows.
	 *
	 * @var array<int, array{group_id: int, label: string, kind: string, values: string[], option_ids: int[], price: string}>
	 */
	private readonly array $rows;

	/**
	 * Creates the selection from rows; unreadable rows are dropped.
	 *
	 * @param array<int|string, mixed> $rows Rows in the shape above.
	 */
	public function __construct( array $rows = array() ) {
		$clean = array();
		foreach ( $rows as $row ) {
			$row = is_array( $row ) ? self::row( $row ) : null;
			if ( null !== $row ) {
				$clean[] = $row;
			}
		}
		$this->rows = $clean;
	}

	/**
	 * From the stored meta value: the JSON written by to_meta(), or its decoded rows. Anything unreadable is an
	 * empty selection.
	 *
	 * @param mixed $meta Meta value.
	 */
	public static function from_meta( mixed $meta ): self {
		if ( is_string( $meta ) && '' !== $meta ) {
			$meta = json_decode( $meta, true );
		}
		return new self( is_array( $meta ) ? $meta : array() );
	}

	/**
	 * The options of an order line; empty when the line has none.
	 *
	 * @param WC_Order_Item_Product $item Order line.
	 */
	public static function from_item( WC_Order_Item_Product $item ): self {
		return self::from_meta( $item->get_meta( OrderMeta::ITEM_OPTIONS, true ) );
	}

	/**
	 * The JSON to store in OrderMeta::ITEM_OPTIONS; `[]` when nothing was chosen.
	 */
	public function to_meta(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure domain code with no WordPress calls; the rows are plain strings and numbers.
		return (string) json_encode( $this->rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * The rows, in the order the product page showed their groups.
	 *
	 * @return array<int, array{group_id: int, label: string, kind: string, values: string[], option_ids: int[], price: string}>
	 */
	public function rows(): array {
		return $this->rows;
	}

	/**
	 * The REST shape of the rows (docs/rest.md `LineOption`, before money formatting).
	 *
	 * @return array<int, array{group_id: int, label: string, kind: string, values: string[], option_ids: int[], price: string}>
	 */
	public function to_array(): array {
		return $this->rows;
	}

	/**
	 * Whether nothing was chosen.
	 */
	public function is_empty(): bool {
		return array() === $this->rows;
	}

	/**
	 * What the options add to the price of one unit: a decimal string.
	 */
	public function extra(): string {
		return Amount::sum( array_column( $this->rows, 'price' ) );
	}

	/**
	 * One `[ label, value ]` pair per row, for the visible meta of an order line and for print views. The value is
	 * the chosen names joined with ", ", or the typed text. Plain text: escape on output.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public function display_rows(): array {
		return array_map( static fn( array $row ): array => array( $row['label'], implode( ', ', $row['values'] ) ), $this->rows );
	}

	/**
	 * The text typed for the line's `text` groups, in order (the message on the cake), without empty ones.
	 *
	 * @return string[]
	 */
	public function texts(): array {
		$texts = array();
		foreach ( $this->rows as $row ) {
			if ( OptionGroup::TEXT === $row['kind'] && isset( $row['values'][0] ) ) {
				$texts[] = $row['values'][0];
			}
		}
		return $texts;
	}

	/**
	 * A row in its stored form, or null when it has no group, an unknown kind or no value.
	 *
	 * @param array<int|string, mixed> $row Row.
	 * @return array{group_id: int, label: string, kind: string, values: string[], option_ids: int[], price: string}|null
	 */
	private static function row( array $row ): ?array {
		$group_id = (int) ( $row['group_id'] ?? 0 );
		$kind     = $row['kind'] ?? '';
		$values   = array();
		foreach ( (array) ( $row['values'] ?? array() ) as $value ) {
			$value = Values::text( $value );
			if ( null !== $value && '' !== $value ) {
				$values[] = $value;
			}
		}
		if ( $group_id < 1 || ! is_string( $kind ) || ! in_array( $kind, OptionGroup::KINDS, true ) || array() === $values ) {
			return null;
		}
		$ids = array();
		foreach ( (array) ( $row['option_ids'] ?? array() ) as $id ) {
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$ids[] = (int) $id;
			}
		}
		return array(
			'group_id'   => $group_id,
			'label'      => Values::text( $row['label'] ?? '' ) ?? '',
			'kind'       => $kind,
			'values'     => OptionGroup::TEXT === $kind ? array( $values[0] ) : $values,
			'option_ids' => OptionGroup::TEXT === $kind ? array() : $ids,
			'price'      => Amount::of( $row['price'] ?? '0' ),
		);
	}
}
