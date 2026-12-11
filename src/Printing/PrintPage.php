<?php
/**
 * Print views: the day's bake list and order sheets.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Printing;

use LogicWeft\Bakery\Bakelist\Board;
use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Bakelist\Labels;
use LogicWeft\Bakery\Bakelist\Orders;
use LogicWeft\Bakery\Bakelist\Totals;
use LogicWeft\Bakery\Capacity\DayLoad;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\Demand;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Operator\NoCache;
use LogicWeft\Bakery\Operator\OrderCards;
use WC_Order;

/**
 * `admin-post.php?action=lwbakery_print` (WooCommerce lets every signed-in role reach admin-post.php): a plain,
 * printable page opened from the Operator App in a new tab, with a nonce and the baking capability. It prints
 * itself on load; the app then asks whether it printed and marks it. Styles and the print script are registered
 * handles printed by WordPress; everything else is escaped in templates/print/.
 */
final class PrintPage {

	public const ACTION = 'lwbakery_print';

	public const HANDLE = 'lwbakery-print';

	public const KIND_BAKE_LIST    = 'bake_list';
	public const KIND_ORDER_SHEETS = 'order_sheets';

	/**
	 * Most orders one request prints sheets for.
	 */
	public const MAX_ORDERS = 500;

	/**
	 * Hooks the action.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'serve' ) );
	}

	/**
	 * Checks the nonce and the capability, prints the page and stops.
	 */
	public static function serve(): void {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( Roles::CAP_BAKE ) ) {
			wp_die( esc_html__( 'You do not have permission to print this.', 'logicweft-bakery' ), '', array( 'response' => 403 ) );
		}
		$kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		$date = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$ids  = isset( $_GET['ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ) ) : array();

		NoCache::send();
		self::render( self::page( $kind, $date, array_values( $ids ) ) );
		exit;
	}

	/**
	 * The data of a print view.
	 *
	 * @param string $kind `bake_list` or `order_sheets`.
	 * @param string $date Store-local `Y-m-d`; anything else means today.
	 * @param int[]  $ids  Order ids for order sheets; empty for every order of the date.
	 * @return array<string, mixed>
	 */
	public static function page( string $kind, string $date, array $ids ): array {
		$date = Day::valid( $date ) ? $date : Dates::today();
		return self::KIND_BAKE_LIST === $kind ? self::bake_list( $date ) : self::order_sheets( $date, array_slice( array_map( 'intval', $ids ), 0, self::MAX_ORDERS ) );
	}

	/**
	 * Prints a print view: a whole document with its styles and its print script.
	 *
	 * @param array<string, mixed> $page Data from page().
	 */
	public static function render( array $page ): void {
		self::assets();
		load_template( dirname( __DIR__, 2 ) . '/templates/print/document.php', false, $page );
	}

	/**
	 * Registers the print stylesheet and the print-on-load script.
	 */
	private static function assets(): void {
		wp_register_style( self::HANDLE, false, array(), LWBAKERY_VERSION );
		wp_add_inline_style( self::HANDLE, self::css() );
		wp_register_script( self::HANDLE, false, array(), LWBAKERY_VERSION, true );
		wp_add_inline_script( self::HANDLE, 'document.querySelectorAll("[data-lwbakery-print]").forEach(function(b){b.addEventListener("click",function(){window.print();});});window.addEventListener("load",function(){setTimeout(function(){window.print();},150);});' );
	}

	/**
	 * Print CSS.
	 */
	private static function css(): string {
		return 'body{font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111;margin:24px}'
			. 'h1{font-size:22px;margin:0 0 4px}h2{font-size:17px;margin:20px 0 4px}h3{font-size:15px;margin:12px 0 2px}.lwbakery-print-muted{color:#555}'
			. 'table{border-collapse:collapse;width:100%;margin-top:8px}th,td{text-align:start;padding:6px 8px;border-bottom:1px solid #ccc;vertical-align:top}'
			. 'td.lwbakery-print-num,th.lwbakery-print-num{text-align:end;font-variant-numeric:tabular-nums;white-space:nowrap}.lwbakery-print-box{width:18px}'
			. '.lwbakery-print-sub{margin:2px 0 0;padding:0;list-style:none}.lwbakery-print-sub li{margin:0}'
			. '.lwbakery-print-sheet{page-break-after:always;break-after:page;margin-bottom:32px}.lwbakery-print-sheet:last-child{page-break-after:auto;break-after:auto}'
			. '.lwbakery-print-facts{display:grid;grid-template-columns:max-content 1fr;gap:4px 16px;margin:12px 0}.lwbakery-print-facts dt{font-weight:600}.lwbakery-print-facts dd{margin:0}'
			. '.lwbakery-print-qty{font-size:20px;font-weight:700}'
			. '.lwbakery-print-message{margin:12px 0;padding:14px 16px;border:2px solid #111;font-size:30px;line-height:1.25;font-weight:700;white-space:pre-wrap;overflow-wrap:anywhere;unicode-bidi:plaintext}'
			. '.lwbakery-print-message-label{margin:16px 0 0;font-weight:600}'
			. '.lwbakery-print-text{white-space:pre-wrap;overflow-wrap:anywhere;unicode-bidi:plaintext}'
			. '.lwbakery-print-bar{margin-bottom:16px}.lwbakery-print-bar button{font:inherit;padding:10px 16px;min-height:44px}'
			. '@media print{.lwbakery-print-bar{display:none}body{margin:0}}';
	}

	/**
	 * The bake list page of a date: totals by product with the option breakdown, then each order with its lines.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @return array<string, mixed>
	 */
	public static function bake_list( string $day_local ): array {
		$listed  = Board::listed( $day_local );
		$orders  = array();
		$waiting = array();
		foreach ( $listed as $entry ) {
			if ( $entry['waiting'] ) {
				// Paid after the date filled up and not yet accepted for the day: nothing to bake, but the list says so.
				$waiting[] = (string) $entry['order']->get_order_number();
				continue;
			}
			$orders[] = self::heading( $entry['order'] ) + array(
				'card'  => OrderCards::card( $entry['order'], $entry['lines'] ),
				'lines' => array_map(
					static fn( array $line ): array => OrderSheets::line( $line ) + array( 'made_to_order' => (bool) $line['made_to_order'] ),
					$entry['lines']
				),
			);
		}
		usort( $orders, static fn( array $a, array $b ): int => Board::compare( $a['card'], $b['card'] ) );
		$totals = Totals::of( Board::lines( $listed ) );
		foreach ( $totals['products'] as $i => $product ) {
			$totals['products'][ $i ]['limit'] = DayLoad::limit( $product['product_id'], $day_local );
		}
		return array(
			'template' => 'bake-list.php',
			'title'    => __( 'Bake list', 'logicweft-bakery' ),
			'date'     => Dates::text( $day_local ),
			'units'    => $totals['units'],
			'limit'    => DayLoad::limit( Demand::BAKERY, $day_local ),
			'products' => $totals['products'],
			'orders'   => $orders,
			'waiting'  => $waiting,
			'store'    => get_bloginfo( 'name' ),
		);
	}

	/**
	 * The order sheets page: the orders asked for, else every order on the date's bake list; one sheet per cake.
	 *
	 * @param string $day_local Store-local `Y-m-d`.
	 * @param int[]  $ids       Order ids; empty for the whole day.
	 * @return array<string, mixed>
	 */
	public static function order_sheets( string $day_local, array $ids ): array {
		if ( array() === $ids ) {
			$orders = array_map( static fn( array $entry ): WC_Order => $entry['order'], Board::listed( $day_local ) );
		} else {
			$orders = array_values( array_filter( array_map( array( Orders::class, 'get' ), $ids ), static fn( ?WC_Order $order ): bool => null !== $order && Orders::dated( $order ) ) );
		}
		$sheets = array();
		foreach ( $orders as $order ) {
			$sheets = array_merge( $sheets, OrderSheets::split( self::heading( $order ), Orders::lines( $order, true ) ) );
		}
		return array(
			'template' => 'order-sheets.php',
			'title'    => __( 'Order sheets', 'logicweft-bakery' ),
			'sheets'   => $sheets,
			'store'    => get_bloginfo( 'name' ),
		);
	}

	/**
	 * What every sheet and bake list row says about an order, in words.
	 *
	 * @param WC_Order $order Order.
	 * @return array{number: string, name: string, phone: string, method: string, due: string, window: string, status: string, note: string, address: string[]}
	 */
	public static function heading( WC_Order $order ): array {
		$method = Lookup::method( $order ) ?? Method::PICKUP;
		$due    = Lookup::due_date( $order );
		return array(
			'number'  => (string) $order->get_order_number(),
			'name'    => trim( $order->get_formatted_billing_full_name() ),
			'phone'   => (string) $order->get_billing_phone(),
			'method'  => Labels::method( $method ),
			'due'     => null === $due ? '' : Dates::text( $due ),
			'window'  => TimeWindow::label( Lookup::time_window( $order ) ),
			'status'  => Labels::status( Orders::status( $order ) ),
			'note'    => Orders::customer_note( $order ),
			'address' => Method::DELIVERY === $method ? OrderCards::address( $order ) : array(),
		);
	}
}
