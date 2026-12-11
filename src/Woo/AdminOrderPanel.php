<?php
/**
 * The Bakery panel on the admin order screen.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Woo;

use LogicWeft\Bakery\Capacity\AuditLog;
use LogicWeft\Bakery\Capacity\Clock;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Install\Roles;
use WC_Order;
use WP_Error;
use WP_Post;

/**
 * A side panel on the order screen (HPOS and the posts storage) with the method, due date, time window, bake
 * status, a date conflict warning, "Move to another date" (through the capacity guard, with "Add even though the
 * day is full") and the order's Bakery history. An order made in wp-admin with a made-to-order product gets "Set a
 * due date" instead. Either runs when staff save the order, with its own nonce and the `lwbakery_move_orders`
 * capability.
 */
final class AdminOrderPanel {

	public const NONCE  = 'lwbakery_order_panel_nonce';
	public const ACTION = 'lwbakery_order_panel';
	public const DATE   = 'lwbakery_move_date';
	public const WINDOW = 'lwbakery_move_window';
	public const FORCE  = 'lwbakery_move_force';

	/**
	 * Notice of the last move, per user.
	 */
	private const NOTICE = 'lwbakery_move_notice';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save' ), 60, 1 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Adds the panel on both order screens.
	 */
	public static function add(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'lwbakery-order-panel', __( 'Bakery', 'logicweft-bakery' ), array( self::class, 'render' ), $screen, 'side', 'high' );
		}
	}

	/**
	 * Prints the panel.
	 *
	 * @param WC_Order|WP_Post|mixed $item Order (HPOS) or post.
	 */
	public static function render( $item ): void {
		$order = $item instanceof WC_Order ? $item : ( $item instanceof WP_Post ? wc_get_order( $item->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$line = OrderDisplay::line( $order );
		echo '<div class="lwbakery-order-panel">';
		if ( null === $line ) {
			if ( OrderDemand::of( $order )->is_empty() ) {
				echo '<p>' . esc_html__( 'This order needs no due date: none of its products is made to order.', 'logicweft-bakery' ) . '</p></div>';
				return;
			}
			echo '<p>' . esc_html__( 'This order has made-to-order products and no due date yet.', 'logicweft-bakery' ) . '</p>';
			if ( current_user_can( Roles::CAP_MOVE_ORDERS ) ) {
				self::move_form( $order, Methods::of_order( $order ) );
			}
			echo '</div>';
			return;
		}
		$status = Lookup::status( $order );
		echo '<p><strong>' . esc_html( $line['title'] ) . '</strong><br />' . esc_html( $line['value'] ) . '</p>';
		/* translators: %s: bake status, e.g. "In progress". */
		echo '<p>' . esc_html( sprintf( __( 'Status: %s', 'logicweft-bakery' ), null === $status ? __( 'Not booked yet', 'logicweft-bakery' ) : Labels::status( $status ) ) ) . '</p>';
		if ( OrderDates::has_conflict( $order ) ) {
			echo '<p class="lwbakery-order-panel__conflict"><span class="dashicons dashicons-warning" aria-hidden="true"></span> <strong>' . esc_html__( 'Date conflict: the payment arrived after this day filled up. Move the order to another date, or add it to the day anyway.', 'logicweft-bakery' ) . '</strong></p>';
		} elseif ( OrderDates::is_booked( $order ) ) {
			$units = Lookup::demand( $order )->total();
			/* translators: %d: number of made-to-order units the order holds on its due date. */
			echo '<p>' . esc_html( sprintf( _n( '%d unit booked on this date.', '%d units booked on this date.', $units, 'logicweft-bakery' ), $units ) ) . '</p>';
		} elseif ( in_array( $order->get_status(), OrderDates::booked_statuses(), true ) ) {
			echo '<p>' . esc_html__( 'The date is not booked yet.', 'logicweft-bakery' ) . '</p>';
		}
		if ( current_user_can( Roles::CAP_MOVE_ORDERS ) ) {
			self::move_form( $order, $line['method'] );
		}
		$history = AuditLog::for_entity( 'order', (int) $order->get_id(), 10 );
		if ( array() !== $history ) {
			echo '<details><summary>' . esc_html__( 'History', 'logicweft-bakery' ) . '</summary><ul>';
			foreach ( $history as $row ) {
				$user = $row['user'] > 0 ? get_userdata( $row['user'] ) : false;
				$who  = false === $user ? __( 'System', 'logicweft-bakery' ) : $user->display_name;
				$when = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['at'] . ' UTC' ) );
				echo '<li>' . esc_html( $when . ' · ' . self::history_text( $row ) . ' · ' . $who ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo '</div>';
	}

	/**
	 * Moves the order when staff saved it with another date or time window.
	 *
	 * @param int $order_id Order.
	 */
	public static function save( $order_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( '' === $nonce || false === wp_verify_nonce( $nonce, self::ACTION ) || ! current_user_can( Roles::CAP_MOVE_ORDERS ) ) {
			return;
		}
		$date   = isset( $_POST[ self::DATE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::DATE ] ) ) : '';
		$window = isset( $_POST[ self::WINDOW ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::WINDOW ] ) ) : '';
		$force  = ! empty( $_POST[ self::FORCE ] );
		$order  = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$current = Lookup::due_date( $order );
		if ( null === $current ) {
			if ( '' === $date ) {
				return; // No date given to an order that has none.
			}
			$result = Module::dates()->assign( $order, $date, $window, $force );
		} else {
			$date = '' === $date ? $current : $date;
			if ( $current === $date && Lookup::time_window( $order ) === $window && ! OrderDates::has_conflict( $order ) ) {
				return; // Nothing to move.
			}
			$result = Module::dates()->move( $order, $date, $window, $force );
		}
		set_transient( self::NOTICE . '_' . get_current_user_id(), $result instanceof WP_Error ? array( 'error', $result->get_error_message() ) : array( 'success', __( 'The order has its new due date.', 'logicweft-bakery' ) ), 60 );
	}

	/**
	 * Shows the result of the last move once, on the order screens only (D-417).
	 */
	public static function notice(): void {
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screens = array( 'shop_order', 'woocommerce_page_wc-orders' ); // The order screens with the older storage and with HPOS.
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		if ( null === $screen || ! in_array( $screen->id, $screens, true ) ) {
			return;
		}
		$key    = self::NOTICE . '_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || 2 !== count( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'error' === $notice[0] ? 'error' : 'success', esc_html( (string) $notice[1] ) );
	}

	/**
	 * Prints "Move to another date".
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $method Its method.
	 */
	private static function move_form( WC_Order $order, string $method ): void {
		$today   = Day::of( Clock::now(), wp_timezone() );
		$current = Lookup::time_window( $order );
		$windows = Methods::windows( $method );
		if ( '' !== $current && ! in_array( $current, $windows, true ) ) {
			$windows[] = $current; // No longer offered, but still this order's.
		}
		echo '<p><label for="lwbakery-move-date"><strong>' . esc_html( null === Lookup::due_date( $order ) ? __( 'Set a due date', 'logicweft-bakery' ) : __( 'Move to another date', 'logicweft-bakery' ) ) . '</strong></label><br />';
		printf( '<input type="date" id="lwbakery-move-date" name="%1$s" value="%2$s" min="%3$s" max="%4$s" />', esc_attr( self::DATE ), esc_attr( (string) Lookup::due_date( $order ) ), esc_attr( $today ), esc_attr( Day::add( $today, 365 ) ) );
		echo '</p>';
		if ( array() !== $windows ) {
			echo '<p><label for="lwbakery-move-window">' . esc_html__( 'Time', 'logicweft-bakery' ) . '</label><br />';
			echo '<select id="lwbakery-move-window" name="' . esc_attr( self::WINDOW ) . '">';
			echo '<option value="">' . esc_html__( 'No time window', 'logicweft-bakery' ) . '</option>';
			foreach ( $windows as $window ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $window ), selected( $window, $current, false ), esc_html( TimeWindow::label( $window ) ) );
			}
			echo '</select></p>';
		}
		echo '<p><label><input type="checkbox" name="' . esc_attr( self::FORCE ) . '" value="1" /> ' . esc_html__( 'Add even though the day is full', 'logicweft-bakery' ) . '</label></p>';
		wp_nonce_field( self::ACTION, self::NONCE, false );
		echo '<p class="description">' . esc_html__( 'The date is saved when you update the order. The notice period for customers does not apply.', 'logicweft-bakery' ) . '</p>';
	}

	/**
	 * A history row in words.
	 *
	 * @param array{action: string, before: string, after: string, reason: string, user: int, at: string} $row Row.
	 */
	private static function history_text( array $row ): string {
		$after = json_decode( $row['after'], true );
		$due   = is_array( $after ) && is_string( $after['date'] ?? null ) ? Labels::due( $after['date'], is_string( $after['window'] ?? null ) ? $after['window'] : '' ) : '';
		switch ( $row['action'] ) {
			case 'order.moved':
				/* translators: %s: due date, with the time window when there is one. */
				return sprintf( __( 'Moved to %s', 'logicweft-bakery' ), $due );
			case 'order.overbooked':
				/* translators: %s: due date. */
				return sprintf( __( 'Added to the full day %s', 'logicweft-bakery' ), $due );
			case 'order.conflict':
				/* translators: %s: due date. */
				return sprintf( __( 'Paid late; %s was full', 'logicweft-bakery' ), $due );
			case 'order.status':
				/* translators: %s: bake status, e.g. "In progress". */
				return sprintf( __( 'Status: %s', 'logicweft-bakery' ), Labels::status( is_string( $after ) ? $after : '' ) );
			default:
				return $row['action'];
		}
	}
}
