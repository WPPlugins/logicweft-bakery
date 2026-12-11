<?php
/**
 * Order sheets: one page per cake.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Printing;

use LogicWeft\Bakery\Domain\OptionGroup;

/**
 * Splits an order into the sheets the bakery works from (docs/decisions.md D-300): one sheet for each made-to-order
 * line, so each cake has its own page with its options and its message, however many cakes the order holds. A
 * line of two identical cakes is one sheet that says "2". The order's other lines (candles, a card) are listed on
 * every sheet, so whoever hands the order over sees them. An order with no made-to-order line gets one sheet that
 * lists everything. Typed text is passed through unchanged; the template escapes it. Pure, so it is unit tested.
 */
final class OrderSheets {

	/**
	 * The sheets of one order.
	 *
	 * @param array<string, mixed>             $order The order's heading: number, customer, phone, method, due date,
	 *                                                window, note and so on; copied onto every sheet as `order`.
	 * @param array<int, array<string, mixed>> $lines Its lines from Bakelist\Orders::lines().
	 * @return array<int, array{order: array<string, mixed>, line: array{name: string, sku: string, qty: int, options: array<int, array{label: string, value: string}>, messages: array<int, array{label: string, text: string}>}|null, others: array<int, array{name: string, qty: int}>, sheet: int, sheets: int}>
	 */
	public static function split( array $order, array $lines ): array {
		$made   = array();
		$others = array();
		foreach ( $lines as $line ) {
			if ( (int) ( $line['qty'] ?? 0 ) < 1 ) {
				continue;
			}
			if ( true === ( $line['made_to_order'] ?? false ) ) {
				$made[] = self::line( $line );
			} else {
				$others[] = array(
					'name' => (string) ( $line['name'] ?? '' ),
					'qty'  => (int) $line['qty'],
				);
			}
		}
		if ( array() === $made ) {
			return array(
				array(
					'order'  => $order,
					'line'   => null,
					'others' => $others,
					'sheet'  => 1,
					'sheets' => 1,
				),
			);
		}
		$sheets = array();
		foreach ( $made as $i => $line ) {
			$sheets[] = array(
				'order'  => $order,
				'line'   => $line,
				'others' => $others,
				'sheet'  => $i + 1,
				'sheets' => count( $made ),
			);
		}
		return $sheets;
	}

	/**
	 * One made-to-order line as a sheet prints it: the chosen options as label and value, and each typed text (the
	 * message on the cake) apart, exactly as typed.
	 *
	 * @param array<string, mixed> $line A line from Bakelist\Orders::lines().
	 * @return array{name: string, sku: string, qty: int, options: array<int, array{label: string, value: string}>, messages: array<int, array{label: string, text: string}>}
	 */
	public static function line( array $line ): array {
		$options  = array();
		$messages = array();
		foreach ( is_array( $line['options'] ?? null ) ? $line['options'] : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$values = array_values( array_map( 'strval', (array) ( $row['values'] ?? array() ) ) );
			if ( array() === $values ) {
				continue;
			}
			if ( OptionGroup::TEXT === ( $row['kind'] ?? '' ) ) {
				$messages[] = array(
					'label' => (string) ( $row['label'] ?? '' ),
					'text'  => $values[0],
				);
			} else {
				$options[] = array(
					'label' => (string) ( $row['label'] ?? '' ),
					'value' => implode( ', ', $values ),
				);
			}
		}
		foreach ( is_array( $line['meta'] ?? null ) ? $line['meta'] : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['key'], $entry['value'] ) ) {
				$options[] = array(
					'label' => (string) $entry['key'],
					'value' => (string) $entry['value'],
				);
			}
		}
		return array(
			'name'     => (string) ( $line['name'] ?? '' ),
			'sku'      => (string) ( $line['sku'] ?? '' ),
			'qty'      => (int) ( $line['qty'] ?? 0 ),
			'options'  => $options,
			'messages' => $messages,
		);
	}
}
