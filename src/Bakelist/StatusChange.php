<?php
/**
 * Changes an order's bake status.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use LogicWeft\Bakery\Capacity\EventLog;
use LogicWeft\Bakery\Capacity\Transaction;
use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\OrderMeta;
use LogicWeft\Bakery\Extend\Lookup;
use LogicWeft\Bakery\Settings\Settings;
use WC_Order;

/**
 * The only writer of staff changes to `_lwbakery_status` (CLAUDE.md): one change runs under the order's lock and
 * in one transaction, checks the order's version, the state machine (Domain\BakeStatus::can()) and the capability
 * for the change (Transitions), writes the status, its time and the next version, and writes an audit row. After
 * the commit it records `order.status` on the change feed, adds an order note, fires the status actions
 * (docs/hooks.md) and, with "complete on handover" on, completes the WooCommerce order when it is collected or
 * delivered.
 *
 * Replays are safe: when the order already has the asked status, or the audit log already holds the request's op
 * id, the call answers with the order unchanged, so an offline change that did reach the server before the
 * connection dropped is not applied twice.
 */
final class StatusChange {

	/**
	 * Changes the status.
	 *
	 * @param int                  $order_id Order id.
	 * @param string               $to       Next status.
	 * @param int|null             $version  The version the screen saw; null skips the check.
	 * @param array<string, mixed> $context  `caps` (string[]|null: null skips the capability check), `user_id`,
	 *                                       `op_id` (the offline queue's id for this change).
	 * @throws ChangeError When the change is refused.
	 */
	public static function apply( int $order_id, string $to, ?int $version, array $context = array() ): Outcome {
		return OrderLock::with(
			$order_id,
			static fn(): Outcome => Transaction::run( static fn(): Outcome => self::write( $order_id, $to, $version, $context ) )
		);
	}

	/**
	 * The change, inside the lock and transaction.
	 *
	 * @param int                  $order_id Order id.
	 * @param string               $to       Next status.
	 * @param int|null             $version  Version seen.
	 * @param array<string, mixed> $context  Context.
	 * @throws ChangeError When the change is refused.
	 */
	private static function write( int $order_id, string $to, ?int $version, array $context ): Outcome {
		$order  = Orders::get( $order_id );
		$method = null === $order ? null : Lookup::method( $order );
		if ( null === $order || null === $method || ! Orders::dated( $order ) ) {
			$error = new ChangeError( ChangeError::NOT_FOUND ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$from    = Orders::status( $order );
		$current = Orders::version( $order );
		$op_id   = Audit::op_id( $context['op_id'] ?? null );
		if ( $from === $to || ( null !== $op_id && Audit::has_op( $order_id, $op_id ) ) ) {
			return new Outcome( $order, $from, $from, false );
		}
		if ( null !== $version && $current !== $version ) {
			$error = new ChangeError( ChangeError::CONFLICT, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		if ( Orders::waiting( $order ) ) {
			// Baking an order that holds no place on its day would overbook the day without anyone deciding to.
			$error = new ChangeError( ChangeError::WAITING, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		if ( ! BakeStatus::can( $from, $to, $method ) ) {
			$error = new ChangeError( ChangeError::TRANSITION, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$caps = $context['caps'] ?? null;
		if ( is_array( $caps ) && ! Transitions::allowed( $to, $caps ) ) {
			$error = new ChangeError( ChangeError::FORBIDDEN, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}

		$user_id = (int) ( $context['user_id'] ?? get_current_user_id() );
		$order->update_meta_data( OrderMeta::STATUS, $to );
		$order->update_meta_data( OrderMeta::STATUS_AT, Dates::now_utc() );
		$order->update_meta_data( OrderMeta::VERSION, (string) ( $current + 1 ) );
		$order->save();

		Audit::record(
			Audit::STATUS,
			Audit::ENTITY_ORDER,
			$order_id,
			$from,
			$to,
			$user_id,
			$op_id
		);

		Transaction::after_commit(
			static function () use ( $order_id, $from, $to, $user_id ): void {
				EventLog::record( 'order.status', 'order', $order_id, array( 'status' => $to ) );
				$fresh = Orders::get( $order_id );
				if ( null !== $fresh ) {
					self::after( $fresh, $from, $to, $user_id );
				}
			}
		);

		return new Outcome( $order, $from, $to, true );
	}

	/**
	 * Note, actions and order completion after the commit.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $from    Status before.
	 * @param string   $to      Status now.
	 * @param int      $user_id Who.
	 */
	private static function after( WC_Order $order, string $from, string $to, int $user_id ): void {
		$order->add_order_note(
			sprintf(
				/* translators: 1: previous bake status, 2: new bake status. */
				__( 'Bake status: %1$s → %2$s.', 'logicweft-bakery' ),
				Labels::status( $from ),
				Labels::status( $to )
			),
			0,
			$user_id > 0
		);

		/**
		 * Any bake status change, after it is saved and audited.
		 *
		 * @since 0.1.0
		 * @param WC_Order $order Order.
		 * @param string   $from  Status before.
		 * @param string   $to    Status now.
		 */
		do_action( 'lwbakery_status_changed', $order, $from, $to ); // Hooks::STATUS_CHANGED.

		switch ( Transitions::milestone( $to ) ) {
			case BakeStatus::READY:
				/**
				 * The order became Ready.
				 *
				 * @since 0.1.0
				 * @param WC_Order $order Order.
				 */
				do_action( 'lwbakery_order_ready', $order ); // Hooks::ORDER_READY.
				break;
			case BakeStatus::COLLECTED:
				/**
				 * A pickup order was handed over.
				 *
				 * @since 0.1.0
				 * @param WC_Order $order   Order.
				 * @param int      $user_id Who handed it over.
				 */
				do_action( 'lwbakery_order_collected', $order, $user_id ); // Hooks::ORDER_COLLECTED.
				break;
			case BakeStatus::DELIVERED:
				/**
				 * A delivery order was marked delivered.
				 *
				 * @since 0.1.0
				 * @param WC_Order $order   Order.
				 * @param int      $user_id Who marked it delivered.
				 */
				do_action( 'lwbakery_order_delivered', $order, $user_id ); // Hooks::ORDER_DELIVERED.
				break;
		}

		if ( in_array( $to, array( BakeStatus::COLLECTED, BakeStatus::DELIVERED ), true ) && (bool) Settings::get( Settings::COMPLETE_ON_HANDOVER ) && ! $order->has_status( array( 'completed', 'cancelled', 'refunded', 'failed' ) ) ) {
			$order->update_status( 'completed', __( 'Completed on handover by LogicWeft Bakery.', 'logicweft-bakery' ) );
		}
	}
}
