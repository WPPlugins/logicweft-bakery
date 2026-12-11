<?php
/**
 * Suggested privacy policy text.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Privacy;

/**
 * The text shown under Settings → Privacy → Policy guide, for the owner to adapt: what is kept with an order for a
 * date, the options and the message on a cake, who sees it, and export and erasure.
 */
final class PolicyText {

	/**
	 * `admin_init`: registers the text.
	 */
	public static function add(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'LogicWeft Bakery', 'logicweft-bakery' ), wp_kses_post( self::content() ) );
		}
	}

	/**
	 * The suggested text (HTML).
	 */
	public static function content(): string {
		$p = static fn( string $text ): string => '<p>' . esc_html( $text ) . '</p>';
		return '<h2>' . esc_html__( 'Orders made for a date', 'logicweft-bakery' ) . '</h2>'
			. '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Change it to match how your bakery takes and hands over orders.', 'logicweft-bakery' ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'logicweft-bakery' ) . '</strong></p>'
			. $p( __( 'When you order something we make for a date, we keep the pickup or delivery date and time you chose with your order, together with how far the order has got (new, in progress, ready, collected or delivered) and when that changed. We use this to make your order on time and to know how much we have to make each day.', 'logicweft-bakery' ) )
			. $p( __( 'We keep the options you chose for each item, such as a size or a flavour, and anything you type for us, such as the message on a cake. Please do not type more personal information into a message than you want written on the cake.', 'logicweft-bakery' ) )
			. $p( __( 'Our staff see your name, phone number, order notes, options and message, and for a delivery your address, so they can make your order and hand it over. If a member of staff taps your phone number, it is opened in the phone app of their own device.', 'logicweft-bakery' ) )
			. $p( __( 'While you check out, we hold the date you chose for a few minutes so that it cannot be sold to someone else. The hold records the date and time you chose, which products and how many, a code made from your shopping session (not your name or contact details) and, once you place the order, its order number. It is deleted when your order is booked, or when it runs out after a few minutes.', 'logicweft-bakery' ) )
			. $p( __( 'You can ask for a copy of the data we hold about you, or ask us to erase it. When we erase it, the messages and other text you typed for finished orders are removed; for an order we still have to make they are kept until it is handed over. The date, status and chosen options of past orders stay, without your details, so our records of how much we made each day stay correct. Orders and invoices are kept as the law requires.', 'logicweft-bakery' ) );
	}
}
