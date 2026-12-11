<?php
/**
 * Bake list totals.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\OptionGroup;

/**
 * What to bake for one due date (docs/rest.md `BakeList.totals`): for each made-to-order parent product the units
 * across its order lines, the same units split by variation, and for each option group how many units chose each
 * value ("Chocolate × 4, Vanilla × 2"). A line of two cakes with "Chocolate" adds two. Typed text (the message on
 * a cake) is never added up: it stays with its order, and `texts` only counts the lines that carry one. Lines of
 * cancelled orders and lines that are not made to order are left out. Counts come from order lines only. Pure, so
 * it is unit tested; Bakelist\Orders::lines() reads the lines from WooCommerce.
 */
final class Totals {

	/**
	 * Totals for the lines of one due date.
	 *
	 * @param array<int, array<string, mixed>> $lines Lines, each `{ status, product_id, product_name, variation_id,
	 *                                                variation_name, qty, made_to_order, options }`: `status` is the
	 *                                                order's bake status, `product_id` the parent product's id and
	 *                                                `options` the rows of Domain\OptionSelection.
	 * @return array{units: int, products: array<int, array{product_id: int, name: string, units: int, variations: array<int, array{variation_id: int, name: string, units: int}>, options: array<int, array{group_id: int, label: string, kind: string, values: array<int, array{value: string, units: int}>}>, texts: int}>}
	 */
	public static function of( array $lines ): array {
		$products = array();
		$units    = 0;
		foreach ( $lines as $line ) {
			$product_id = (int) ( $line['product_id'] ?? 0 );
			$qty        = (int) ( $line['qty'] ?? 0 );
			if ( BakeStatus::CANCELLED === ( $line['status'] ?? '' ) || true !== ( $line['made_to_order'] ?? false ) || $product_id < 1 || $qty < 1 ) {
				continue;
			}
			$units                            += $qty;
			$products[ $product_id ]         ??= array(
				'product_id' => $product_id,
				'name'       => (string) ( $line['product_name'] ?? '' ),
				'units'      => 0,
				'variations' => array(),
				'options'    => array(),
				'texts'      => 0,
			);
			$products[ $product_id ]['units'] += $qty;

			$variation_id = (int) ( $line['variation_id'] ?? 0 );
			if ( $variation_id > 0 ) {
				$products[ $product_id ]['variations'][ $variation_id ]         ??= array(
					'variation_id' => $variation_id,
					'name'         => (string) ( $line['variation_name'] ?? '' ),
					'units'        => 0,
				);
				$products[ $product_id ]['variations'][ $variation_id ]['units'] += $qty;
			}

			$has_text = false;
			foreach ( is_array( $line['options'] ?? null ) ? $line['options'] : array() as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$kind   = (string) ( $row['kind'] ?? '' );
				$values = array_values( array_filter( array_map( 'strval', (array) ( $row['values'] ?? array() ) ), static fn( string $v ): bool => '' !== $v ) );
				if ( array() === $values ) {
					continue;
				}
				if ( OptionGroup::TEXT === $kind ) {
					$has_text = true;
					continue;
				}
				$group_id = (int) ( $row['group_id'] ?? 0 );
				$products[ $product_id ]['options'][ $group_id ] ??= array(
					'group_id' => $group_id,
					'label'    => (string) ( $row['label'] ?? '' ),
					'kind'     => $kind,
					'values'   => array(),
				);
				foreach ( array_unique( $values ) as $value ) {
					$products[ $product_id ]['options'][ $group_id ]['values'][ $value ] = ( $products[ $product_id ]['options'][ $group_id ]['values'][ $value ] ?? 0 ) + $qty;
				}
			}
			if ( $has_text ) {
				++$products[ $product_id ]['texts'];
			}
		}

		$out = array();
		foreach ( $products as $product ) {
			$variations = array_values( $product['variations'] );
			usort( $variations, static fn( array $a, array $b ): int => array( self::fold( $a['name'] ), $a['variation_id'] ) <=> array( self::fold( $b['name'] ), $b['variation_id'] ) );
			$options = array();
			foreach ( $product['options'] as $group ) {
				$values = array();
				foreach ( $group['values'] as $value => $count ) {
					$values[] = array(
						'value' => (string) $value,
						'units' => (int) $count,
					);
				}
				usort( $values, static fn( array $a, array $b ): int => array( $b['units'], self::fold( $a['value'] ) ) <=> array( $a['units'], self::fold( $b['value'] ) ) );
				$options[] = array(
					'group_id' => $group['group_id'],
					'label'    => $group['label'],
					'kind'     => $group['kind'],
					'values'   => $values,
				);
			}
			$out[] = array(
				'product_id' => $product['product_id'],
				'name'       => $product['name'],
				'units'      => $product['units'],
				'variations' => $variations,
				'options'    => $options,
				'texts'      => $product['texts'],
			);
		}
		usort( $out, static fn( array $a, array $b ): int => array( self::fold( $a['name'] ), $a['product_id'] ) <=> array( self::fold( $b['name'] ), $b['product_id'] ) );

		return array(
			'units'    => $units,
			'products' => $out,
		);
	}

	/**
	 * A name in the form names are compared in: lower case.
	 *
	 * @param string $name Name.
	 */
	private static function fold( string $name ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}
}
