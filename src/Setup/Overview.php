<?php
/**
 * Bakery → Overview: setup, the next two days, quick links.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup;

use LogicWeft\Bakery\Bakelist\Board;
use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Operator\App;
use LogicWeft\Bakery\Operator\OrderCards;
use LogicWeft\Bakery\Options\Admin\Screens;

/**
 * The panels the plugin itself prints on `lwbakery_admin_overview`: the setup progress with the readiness checks
 * (for users who manage the settings), what there is to make today and tomorrow with a link to the Operator App
 * (for users who see orders), and links to the plugin's screens the user may open. Read only.
 */
final class Overview {

	/**
	 * Hooks the panels.
	 */
	public static function register(): void {
		add_action( 'lwbakery_admin_overview', array( self::class, 'setup' ), 5 ); // Hooks::ADMIN_OVERVIEW.
		add_action( 'lwbakery_admin_overview', array( self::class, 'days' ), 10 ); // Hooks::ADMIN_OVERVIEW.
		add_action( 'lwbakery_admin_overview', array( self::class, 'links' ), 15 ); // Hooks::ADMIN_OVERVIEW.
	}

	/**
	 * Setup progress, the readiness checks, the demo's state and the wizard's link.
	 */
	public static function setup(): void {
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			return;
		}
		$complete       = Setup::complete();
		[ $done, $all ] = SetupPage::progress();
		echo '<div class="card" style="max-width:900px">';
		echo '<h2>' . esc_html( $complete ? __( 'Setup', 'logicweft-bakery' ) : __( 'Set up your bakery', 'logicweft-bakery' ) ) . '</h2>';
		if ( $complete ) {
			echo '<p>' . esc_html__( 'Setup is finished.', 'logicweft-bakery' ) . '</p>';
		} else {
			/* translators: 1: steps done, 2: all steps. */
			echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d steps done: how you sell, pickup and delivery, your first made-to-order product, staff, and a demo bakery to try it with.', 'logicweft-bakery' ), $done, $all ) ) . '</p>';
		}
		SetupPage::render_readiness( true );
		if ( Setup::demo()->loaded() ) {
			echo '<p>' . esc_html__( 'The demo bakery is loaded. Remove it before you take real orders.', 'logicweft-bakery' ) . '</p>';
		}
		printf(
			'<p><a class="button%1$s" href="%2$s">%3$s</a></p>',
			$complete ? '' : ' button-primary',
			esc_url( SetupPage::url( $complete ? SetupPage::DONE : '' ) ),
			esc_html( $complete ? __( 'Review setup', 'logicweft-bakery' ) : ( $done > 0 ? __( 'Continue setup', 'logicweft-bakery' ) : __( 'Start setup', 'logicweft-bakery' ) ) )
		);
		echo '</div>';
	}

	/**
	 * Today's and tomorrow's orders and units, from the same reader as the Operator App's bake list.
	 */
	public static function days(): void {
		if ( ! current_user_can( Roles::CAP_VIEW_ORDERS ) ) {
			return;
		}
		$today = Dates::today();
		$app   = current_user_can( Roles::CAP_USE_OPERATOR_APP ) ? Setup::app_url() : '';
		echo '<div class="card" style="max-width:900px">';
		echo '<h2>' . esc_html__( 'To make', 'logicweft-bakery' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Day', 'logicweft-bakery' ), __( 'Orders', 'logicweft-bakery' ), __( 'Units', 'logicweft-bakery' ), __( 'Still to finish', 'logicweft-bakery' ), __( 'Bake list', 'logicweft-bakery' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( array( $today, Day::add( $today, 1 ) ) as $index => $day ) {
			$list  = Board::bake_list( $day );
			$limit = (int) $list['load']['limit'];
			$units = (int) $list['load']['units'];
			$open  = (int) ( $list['counts']['new'] ?? 0 ) + (int) ( $list['counts']['in_progress'] ?? 0 );
			/* translators: 1: units to make, 2: daily limit. */
			$load = $limit > 0 ? sprintf( __( '%1$d of %2$d', 'logicweft-bakery' ), $units, $limit ) : (string) $units;
			echo '<tr><th scope="row">' . esc_html( ( 0 === $index ? __( 'Today', 'logicweft-bakery' ) : __( 'Tomorrow', 'logicweft-bakery' ) ) . ' · ' . Dates::text( $day ) );
			if ( true === $list['closed'] ) {
				echo ' <em>' . esc_html__( '(closed)', 'logicweft-bakery' ) . '</em>';
			}
			echo '</th><td>' . esc_html( (string) count( $list['orders'] ) ) . '</td><td>' . esc_html( $load ) . '</td><td>' . esc_html( (string) $open ) . '</td><td>';
			if ( '' !== $app ) {
				printf(
					'<a href="%1$s">%2$s</a>',
					esc_url( add_query_arg( 'date', $day, $app . 'bake-list' ) ),
					esc_html__( 'Open in the Operator App', 'logicweft-bakery' )
				);
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Units are the made-to-order items of the orders due that day. "Still to finish" counts orders that are new or in progress.', 'logicweft-bakery' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Links to the screens the user may open.
	 */
	public static function links(): void {
		$links = array();
		if ( current_user_can( Roles::CAP_USE_OPERATOR_APP ) ) {
			$links[] = array( Setup::app_url(), __( 'Operator App (bake list, orders, calendar)', 'logicweft-bakery' ) );
		}
		foreach ( Screens::screens() as $id => $screen ) {
			if ( current_user_can( $screen[2] ) ) {
				$links[] = array( Screens::url( $id ), $screen[1] );
			}
		}
		if ( current_user_can( Roles::CAP_MANAGE_OPTIONS ) ) {
			$links[] = array( admin_url( 'edit.php?post_type=product' ), __( 'Products (each product\'s Bakery tab: made to order, notice, daily limit, option groups)', 'logicweft-bakery' ) );
		}
		if ( current_user_can( OrderCards::CAP_EDIT_ORDERS ) ) {
			$links[] = array( App::orders_url(), __( 'WooCommerce orders (with the due date column)', 'logicweft-bakery' ) );
		}
		if ( array() === $links ) {
			return;
		}
		echo '<div class="card" style="max-width:900px"><h2>' . esc_html__( 'Go to', 'logicweft-bakery' ) . '</h2><ul class="ul-disc">';
		foreach ( $links as [ $url, $label ] ) {
			printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( $url ), esc_html( $label ) );
		}
		echo '</ul></div>';
	}
}
