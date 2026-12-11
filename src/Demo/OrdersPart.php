<?php
/**
 * Demo part: orders over the next two weeks.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Demo;

use LogicWeft\Bakery\Bakelist\StatusChange;
use LogicWeft\Bakery\Calendar\Availability;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\OptionSelection;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Options\OptionGroupRepository;
use LogicWeft\Bakery\Options\Pricing;
use LogicWeft\Bakery\Printing\PrintMarks;
use LogicWeft\Bakery\Setup\Setup;
use LogicWeft\Bakery\Woo\Methods;
use LogicWeft\Bakery\Woo\Module;
use Throwable;
use WC_Order;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Product;
use WC_Product_Variable;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Bakery\Vendor\WcOpsCore\Demo\DemoPart;
use LogicWeft\Bakery\Vendor\WcOpsCore\Demo\DemoRecorder;
use LogicWeft\Bakery\Vendor\WcOpsCore\Money\Money;

/**
 * Sixteen orders (DemoData::plan) from today over the next two weeks, every one through the real services: a
 * WooCommerce order (CRUD, so both order storages) whose lines carry their options as the checkout writes them
 * (priced by Options\Pricing), its due date given through Woo\OrderDates::assign(), so the capacity guard counts
 * its units (D-208), then moved along by the bake status machine (Bakelist\StatusChange) to New, In progress,
 * Ready, Collected or Delivered; one is cancelled in WooCommerce and gives its units back. A day the bakery is
 * closed moves the order on to the next open day; an order the day has no room for is left out.
 *
 * Nothing is emailed: WooCommerce's emails and wp_mail() are off while it seeds. Orders get the demo flag and are
 * deleted with the demo, with their log rows; the day-load rows the demo created go too while nothing real is
 * counted on them.
 */
final class OrdersPart implements DemoPart {

	/**
	 * How far past its planned day an order may move to find an open day.
	 */
	private const SEARCH_DAYS = 14;

	/**
	 * Part id.
	 */
	public function id(): string {
		return 'orders';
	}

	/**
	 * Manifest kinds.
	 *
	 * @return list<string>
	 */
	public function kinds(): array {
		return array( 'orders', 'day_load' );
	}

	/**
	 * Seeds the orders.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 * @throws Throwable What a service threw (the runner undoes the demo).
	 */
	public function seed( AuditContext $context, DemoRecorder $recorder ): void {
		$mute   = static fn(): bool => false;
		$emails = self::woocommerce_emails();
		foreach ( $emails as $id ) {
			add_filter( 'woocommerce_email_enabled_' . $id, $mute, 999 );
		}
		add_filter( 'pre_wp_mail', $mute, 999 );
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		if ( function_exists( 'WC' ) ) {
			WC()->payment_gateways(); // Cash on delivery's payment-complete status (completed) keeps a processing order unpaid.
		}
		$today  = Day::of( $context->now, wp_timezone() );
		$last   = Day::add( $today, 14 + self::SEARCH_DAYS );
		$before = DemoRows::load_ids( $today, $last );
		try {
			$this->place_all( $context, $recorder, $today );
		} finally {
			foreach ( array_diff( DemoRows::load_ids( $today, $last ), $before ) as $id ) {
				$recorder->record( 'day_load', (int) $id );
			}
			remove_filter( 'pre_wp_mail', $mute, 999 );
			foreach ( $emails as $id ) {
				remove_filter( 'woocommerce_email_enabled_' . $id, $mute, 999 );
			}
		}
	}

	/**
	 * Places every planned order.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 * @param string       $today    Today, store-local `Y-m-d`.
	 */
	private function place_all( AuditContext $context, DemoRecorder $recorder, string $today ): void {
		$products = self::products();
		if ( array() === $products ) {
			return;
		}
		$groups       = self::groups();
		$availability = new Availability();
		$dates        = Module::dates();
		foreach ( DemoData::plan() as $n => $row ) {
			$day = self::open_day( $availability, Day::add( $today, $row['day'] ), $row['method'] );
			if ( null === $day ) {
				continue;
			}
			$order = $this->order( $recorder, $row, $products, $groups, $n );
			if ( null === $order ) {
				continue;
			}
			$windows = Methods::windows( $row['method'] );
			$window  = array() === $windows ? '' : $windows[ $n % count( $windows ) ];
			if ( true !== $dates->assign( $order, $day, $window ) ) {
				$order->delete( true ); // The day is full of the shop's own orders: leave this one out.
				continue;
			}
			$order_id = (int) $order->get_id();
			$path     = DemoData::path( $row['status'] );
			if ( array() !== $path ) {
				PrintMarks::order_sheets( array( $order_id ) ); // Staff print the order sheet before they start.
			}
			foreach ( $path as $to ) {
				StatusChange::apply(
					$order_id,
					$to,
					null,
					array(
						'caps'    => null,
						'user_id' => $context->user_id,
					)
				);
			}
			if ( DemoData::CANCELLED === $row['status'] ) {
				$fresh = wc_get_order( $order_id );
				if ( $fresh instanceof WC_Order ) {
					$fresh->update_status( 'cancelled' ); // The order sync gives the units back and cancels the bake status.
				}
			}
		}
	}

	/**
	 * Creates one processing order (paid, or cash on delivery) with its lines and flags it. Null when none of its
	 * products exists any more.
	 *
	 * @param DemoRecorder               $recorder Recorder.
	 * @param array<string, mixed>       $row      A row of DemoData::plan().
	 * @param array<string, WC_Product>  $products Demo products by key.
	 * @param array<string, OptionGroup> $groups   Demo option groups by key.
	 * @param int                        $n        Plan row number.
	 */
	private function order( DemoRecorder $recorder, array $row, array $products, array $groups, int $n ): ?WC_Order {
		$people   = DemoData::customers();
		$person   = $people[ $n % count( $people ) ];
		$streets  = DemoData::streets();
		$delivery = Method::DELIVERY === $row['method'];
		$order    = new WC_Order();
		$order->set_created_via( 'lwbakery-demo' );
		$order->set_currency( get_woocommerce_currency() );
		$address = array(
			'first_name' => $person[0],
			'last_name'  => $person[1],
			'address_1'  => ( 3 + 7 * $n ) . ' ' . $streets[ $n % count( $streets ) ],
			'city'       => WC()->countries->get_base_city(),
			'postcode'   => WC()->countries->get_base_postcode(),
			'country'    => WC()->countries->get_base_country(),
			'state'      => WC()->countries->get_base_state(),
		);
		$order->set_address(
			$address + array(
				'email' => DemoData::email( $n ),
				'phone' => DemoData::phone( $n ),
			),
			'billing'
		);
		if ( $delivery ) {
			$order->set_address( $address, 'shipping' );
		}
		$lines = 0;
		foreach ( $row['lines'] as $line ) {
			$item = self::line( $line, $products, $groups );
			if ( null !== $item ) {
				$order->add_item( $item );
				++$lines;
			}
		}
		if ( 0 === $lines ) {
			return null;
		}
		$shipping = new WC_Order_Item_Shipping();
		$shipping->set_method_title( $delivery ? __( 'Delivery', 'logicweft-bakery' ) : __( 'Collect at the bakery', 'logicweft-bakery' ) );
		$shipping->set_method_id( $delivery ? 'flat_rate' : Methods::PICKUP_IDS[0] );
		$shipping->set_total( $delivery ? '4' : '0' );
		$order->add_item( $shipping );
		$order->set_payment_method( $row['cod'] ? 'cod' : '' );
		$order->set_payment_method_title( $row['cod'] ? __( 'Cash on delivery', 'logicweft-bakery' ) : __( 'Paid online (demo)', 'logicweft-bakery' ) );
		$order->calculate_totals();
		$order->set_status( 'processing' );
		$recorder->flag_object( 'orders', $order );
		if ( $row['cod'] && null !== $order->get_date_paid() ) {
			$order->set_date_paid( null );
			$order->save();
		}
		return $order;
	}

	/**
	 * One order line: the product (or the size's variation), its quantity and, where the product asks for options,
	 * the choices checked and priced by the one pricing path and written as the checkout writes them.
	 *
	 * @param array{0: string, 1: int, 2: int, 3: int, 4: int[], 5: string} $line     Product key, size index, quantity, flavour index, extras indexes, message.
	 * @param array<string, WC_Product>                                     $products Demo products by key.
	 * @param array<string, OptionGroup>                                    $groups   Demo option groups by key.
	 */
	private static function line( array $line, array $products, array $groups ): ?WC_Order_Item_Product {
		[ $key, $size, $quantity, $flavour, $extras, $message ] = $line;
		$product = $products[ $key ] ?? null;
		if ( $product instanceof WC_Product_Variable ) {
			$children = array_values( $product->get_children() );
			$child    = array() === $children ? null : wc_get_product( $children[ max( 0, $size ) % count( $children ) ] );
			$product  = $child instanceof WC_Product ? $child : null;
		}
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$raw = array();
		if ( $flavour >= 0 && isset( $groups[ DemoData::FLAVOUR ] ) ) {
			$option = $groups[ DemoData::FLAVOUR ]->options[ $flavour ] ?? null;
			if ( null !== $option ) {
				$raw[ $groups[ DemoData::FLAVOUR ]->id ] = $option->id;
			}
		}
		if ( array() !== $extras && isset( $groups[ DemoData::EXTRAS ] ) ) {
			$ids = array();
			foreach ( $extras as $index ) {
				$option = $groups[ DemoData::EXTRAS ]->options[ $index ] ?? null;
				if ( null !== $option ) {
					$ids[] = $option->id;
				}
			}
			$raw[ $groups[ DemoData::EXTRAS ]->id ] = $ids;
		}
		if ( '' !== $message && isset( $groups[ DemoData::MESSAGE ] ) ) {
			$raw[ $groups[ DemoData::MESSAGE ]->id ] = $message;
		}
		$pricing     = Pricing::instance();
		[ $options ] = $pricing->asks( $product ) ? $pricing->price( $product, $raw ) : array( null );
		$unit        = (string) $product->get_price( 'edit' );
		if ( $options instanceof OptionSelection && ! $options->is_empty() ) {
			$unit = Pricing::unit_price( $unit, $options->extra() ) ?? $unit;
		}
		$total = Money::of( '' === $unit ? '0' : $unit )->times( $quantity )->to_decimal( wc_get_price_decimals() );
		$item  = new WC_Order_Item_Product();
		$item->set_product( $product );
		$item->set_quantity( $quantity );
		$item->set_subtotal( $total );
		$item->set_total( $total );
		if ( $options instanceof OptionSelection && ! $options->is_empty() ) {
			$item->add_meta_data( OrderMeta::ITEM_OPTIONS, $options->to_meta(), true );
			foreach ( $options->display_rows() as [ $label, $value ] ) {
				$item->add_meta_data( $label, $value );
			}
		}
		return $item;
	}

	/**
	 * The first day from $day on which staff may put an order, or null when none is open soon.
	 *
	 * @param Availability $availability Which dates are closed.
	 * @param string       $day          Planned day.
	 * @param string       $method       `pickup` or `delivery`.
	 */
	private static function open_day( Availability $availability, string $day, string $method ): ?string {
		for ( $i = 0; $i <= self::SEARCH_DAYS; $i++ ) {
			$candidate = Day::add( $day, $i );
			if ( ! $availability->closed_for_staff( $candidate, $method ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * The demo's products by DemoData key, in the order the catalogue part made them.
	 *
	 * @return array<string, WC_Product>
	 */
	private static function products(): array {
		$out  = array();
		$keys = array_keys( DemoData::products() );
		foreach ( Setup::demo_ids( 'products' ) as $index => $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product && isset( $keys[ $index ] ) ) {
				$out[ $keys[ $index ] ] = $product;
			}
		}
		return $out;
	}

	/**
	 * The demo's option groups by DemoData key.
	 *
	 * @return array<string, OptionGroup>
	 */
	private static function groups(): array {
		$out  = array();
		$keys = array_keys( DemoData::groups() );
		$repo = new OptionGroupRepository();
		foreach ( Setup::demo_ids( 'option_groups' ) as $index => $id ) {
			$group = $repo->find( $id );
			if ( null !== $group && isset( $keys[ $index ] ) ) {
				$out[ $keys[ $index ] ] = $group;
			}
		}
		return $out;
	}

	/**
	 * WooCommerce's email ids, switched off while seeding.
	 *
	 * @return string[]
	 */
	private static function woocommerce_emails(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		$ids = array();
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof \WC_Email ) {
				$ids[] = (string) $email->id;
			}
		}
		return $ids;
	}

	/**
	 * Removes the orders still flagged, their log rows, and the demo's empty day-load rows.
	 *
	 * @param AuditContext             $context Context.
	 * @param array<string, list<int>> $ids     Ids by kind.
	 */
	public function remove( AuditContext $context, array $ids ): void {
		$orders = $ids['orders'] ?? array();
		foreach ( $this->flagged( $orders ) as $order ) {
			$order->delete( true ); // Gives its units back (Woo\OrderStatusSync on woocommerce_before_delete_order).
		}
		DemoRows::forget( 'order', $orders );
		DemoRows::forget( 'day_load', $ids['day_load'] ?? array() );
		DemoRows::delete_empty_loads( $ids['day_load'] ?? array() );
	}

	/**
	 * How many flagged orders and empty demo day-load rows are left.
	 *
	 * @param array<string, list<int>> $ids Ids by kind.
	 */
	public function remaining( array $ids ): int {
		return count( $this->flagged( $ids['orders'] ?? array() ) ) + DemoRows::count_empty_loads( $ids['day_load'] ?? array() );
	}

	/**
	 * The orders among ids that still carry the demo flag.
	 *
	 * @param int[] $ids Order ids.
	 * @return WC_Order[]
	 */
	private function flagged( array $ids ): array {
		$flag = Setup::demo()->flag();
		$out  = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( (int) $id );
			if ( $order instanceof WC_Order && $flag->is_object( $order ) ) {
				$out[] = $order;
			}
		}
		return $out;
	}
}
