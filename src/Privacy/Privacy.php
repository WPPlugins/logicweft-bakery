<?php
/**
 * WordPress privacy tools.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Privacy;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Bakery\Capacity\Holds;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\OptionSelection;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Woo\Labels;
use WC_Order;
use WC_Order_Item_Product;
use WP_User;

/**
 * A personal-data exporter and eraser for what the plugin keeps about a customer (docs/spec.md "Security, privacy
 * and performance"): on their orders the due date, time window, method and bake status; on each order line the
 * option choices and whatever the customer typed (the message on the cake); and the date held for an order that
 * is not paid yet. Orders are found as WooCommerce's own tools find them: by billing email, and by the customer
 * account with that email. The order itself (name, address, items) is WooCommerce's to export and erase.
 *
 * Erasing replaces the typed text, the only thing here a customer writes freely, in both places it is kept on an
 * order line: the option snapshot (`_lwbakery_options`) and the visible row WooCommerce shows. Chosen options (a
 * flavour, a size), the due date and the bake status stay, without personal data, so the bake list's totals and
 * the day's counts stay correct. An order that is still to be made keeps its message until it is handed over or
 * cancelled, and the eraser says so. A hold keeps the date, time window and units, a keyed hash of the cart's
 * session id and, once checkout creates the order, its id; it is exported with an unpaid order and not erased, as it
 * is deleted when the order is booked or after a few minutes.
 */
final class Privacy {

	public const PAGE = 20;

	public const GROUP = 'lwbakery-orders';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( PolicyText::class, 'add' ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( $exporters ): array {
		$exporters                = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::GROUP ] = array(
			'exporter_friendly_name' => __( 'Bakery order dates and cake options', 'logicweft-bakery' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( $erasers ): array {
		$erasers                = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::GROUP ] = array(
			'eraser_friendly_name' => __( 'Messages on cakes and other typed options', 'logicweft-bakery' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exporter: the plugin's data on each of the person's orders, PAGE orders at a time.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$orders = self::orders( (string) $email, max( 1, (int) $page ) );
		$holds  = new Holds();
		$data   = array();
		foreach ( $orders as $order ) {
			$day   = Lookup::due_date( $order );
			$lines = self::lines( $order );
			if ( null === $day && array() === $lines ) {
				continue;
			}
			$status = Lookup::status( $order );
			$method = Lookup::method( $order );
			$window = Lookup::time_window( $order );
			$hold   = $holds->for_order( (int) $order->get_id() );
			$pairs  = array(
				__( 'Order', 'logicweft-bakery' )          => '#' . $order->get_order_number(),
				__( 'Due date', 'logicweft-bakery' )       => null === $day ? '' : Labels::day( $day ),
				__( 'Time', 'logicweft-bakery' )           => TimeWindow::label( $window ),
				__( 'Method', 'logicweft-bakery' )         => null === $method ? '' : Labels::method( $method ),
				__( 'Bakery status', 'logicweft-bakery' )  => null === $status ? '' : Labels::status( $status ),
				__( 'Status changed', 'logicweft-bakery' ) => self::local( $order->get_meta( OrderMeta::STATUS_AT, true ) ),
				__( 'Date held until', 'logicweft-bakery' ) => null === $hold ? '' : self::local( $hold->expires_at->format( 'Y-m-d H:i:s' ) ),
			);
			foreach ( $lines as $name => $options ) {
				$pairs[ $name ] = $options;
			}
			$data[] = array(
				'group_id'          => self::GROUP,
				'group_label'       => __( 'Bakery order dates and cake options', 'logicweft-bakery' ),
				'group_description' => __( 'The pickup or delivery date of your orders, how far each got, and the options and messages you chose for each item.', 'logicweft-bakery' ),
				'item_id'           => 'lwbakery-order-' . (int) $order->get_id(),
				'data'              => self::pairs( $pairs ),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $orders ) < self::PAGE,
		);
	}

	/**
	 * Eraser: the typed text on the lines of the person's orders that are no longer to be made.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{items_removed: int, items_retained: int, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		$orders   = self::orders( (string) $email, max( 1, (int) $page ) );
		$removed  = 0;
		$retained = 0;
		$kept     = false;
		$messages = array();
		foreach ( $orders as $order ) {
			$typed = self::typed( $order );
			if ( null !== Lookup::due_date( $order ) || array() !== self::lines( $order ) ) {
				$kept = true;
			}
			if ( array() === $typed ) {
				continue;
			}
			if ( self::still_to_make( $order ) ) {
				$retained += count( $typed );
				/* translators: %s: order number. */
				$messages[] = sprintf( __( 'Order #%s is still to be made, so the text typed for it was kept. Erase again once it is handed over or cancelled.', 'logicweft-bakery' ), $order->get_order_number() );
				continue;
			}
			foreach ( $typed as $item ) {
				self::erase_item( $item );
				++$removed;
			}
		}
		if ( $kept ) {
			$messages[] = __( 'The due date, bakery status and chosen options of each order were kept without personal data, so the bakery\'s day counts stay correct. The orders themselves are handled by WooCommerce.', 'logicweft-bakery' );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => count( $orders ) < self::PAGE,
		);
	}

	/**
	 * Replaces the typed text of one order line in the option snapshot and in the visible rows that repeat it.
	 * A visible row is one the options wrote: its key and value equal a pair of OptionSelection::display_rows().
	 *
	 * @param WC_Order_Item_Product $item Order line.
	 */
	public static function erase_item( WC_Order_Item_Product $item ): void {
		$selection = OptionSelection::from_item( $item );
		$rows      = array();
		$visible   = array();
		foreach ( $selection->rows() as $row ) {
			if ( OptionGroup::TEXT === $row['kind'] ) {
				$visible[]     = array( $row['label'], implode( ', ', $row['values'] ) );
				$row['values'] = array( self::erased() );
			}
			$rows[] = $row;
		}
		foreach ( $item->get_meta_data() as $meta ) {
			$data = $meta->get_data();
			if ( in_array( array( (string) $data['key'], is_scalar( $data['value'] ) ? (string) $data['value'] : '' ), $visible, true ) ) {
				$item->update_meta_data( (string) $data['key'], self::erased(), (int) $data['id'] );
			}
		}
		$item->update_meta_data( OrderMeta::ITEM_OPTIONS, ( new OptionSelection( $rows ) )->to_meta() );
		$item->save();
	}

	/**
	 * What erased text is replaced with (WordPress's own word for it).
	 */
	public static function erased(): string {
		return function_exists( 'wp_privacy_anonymize_data' ) ? (string) wp_privacy_anonymize_data( 'text', '' ) : '[deleted]';
	}

	/**
	 * Whether the bakery still has to make the order: it is new, in progress or ready, and WooCommerce has not
	 * finished, cancelled or refunded it.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function still_to_make( WC_Order $order ): bool {
		$status = Lookup::status( $order );
		if ( null === $status || BakeStatus::is_final( $status ) ) {
			return false;
		}
		return ! in_array( $order->get_status(), array( 'completed', 'cancelled', 'refunded', 'failed', 'trash' ), true );
	}

	/**
	 * The order's lines that carry typed text which is not erased yet.
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order_Item_Product[]
	 */
	private static function typed( WC_Order $order ): array {
		$out = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			foreach ( OptionSelection::from_item( $item )->texts() as $text ) {
				if ( self::erased() !== $text ) {
					$out[] = $item;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * The options of each line that has any: line name => "Flavour: Chocolate; Message on the cake: Happy 30th".
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, string>
	 */
	private static function lines( WC_Order $order ): array {
		$out = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$rows = OptionSelection::from_item( $item )->display_rows();
			if ( array() === $rows ) {
				continue;
			}
			$name = html_entity_decode( (string) $item->get_name(), ENT_QUOTES, 'UTF-8' );
			while ( isset( $out[ $name ] ) ) {
				$name .= ' ';
			}
			$out[ $name ] = implode( '; ', array_map( static fn( array $row ): string => $row[0] . ': ' . $row[1], $rows ) );
		}
		return $out;
	}

	/**
	 * The person's orders, one page: by billing email and by the account with that email.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return WC_Order[]
	 */
	private static function orders( string $email, int $page ): array {
		if ( '' === $email || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$customer = array( $email );
		$user     = get_user_by( 'email', $email );
		if ( $user instanceof WP_User ) {
			$customer[] = (int) $user->ID;
		}
		$orders = wc_get_orders(
			array(
				'limit'    => self::PAGE,
				'page'     => $page,
				'customer' => $customer,
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'type'     => 'shop_order',
				'status'   => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ),
			)
		);
		return array_values( array_filter( is_array( $orders ) ? $orders : array(), static fn( $o ): bool => $o instanceof WC_Order ) );
	}

	/**
	 * Name/value pairs, leaving out empty values.
	 *
	 * @param array<string, mixed> $values Label => value.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function pairs( array $values ): array {
		$out = array();
		foreach ( $values as $name => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$out[] = array(
				'name'  => trim( (string) $name ),
				'value' => (string) $value,
			);
		}
		return $out;
	}

	/**
	 * A stored UTC time in the store's time zone, or '' when empty.
	 *
	 * @param mixed $utc `Y-m-d H:i:s` (UTC) or empty.
	 */
	private static function local( mixed $utc ): string {
		if ( ! is_string( $utc ) || '' === $utc || str_starts_with( $utc, '0000' ) ) {
			return '';
		}
		$time = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $utc, new DateTimeZone( 'UTC' ) );
		if ( false === $time ) {
			return $utc;
		}
		$text = wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $time->getTimestamp() );
		return is_string( $text ) ? $text : $utc;
	}
}
