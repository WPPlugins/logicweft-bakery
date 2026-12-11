<?php
/**
 * `wp lwbakery …`: demo and maintenance commands.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Cli;

use LogicWeft\Bakery\Capacity\Jobs;
use LogicWeft\Bakery\Setup\Setup;
use LogicWeft\Bakery\Vendor\WcOpsCore\Demo\DemoCommand;
use WP_CLI;

/**
 * Registered only when WP-CLI runs:
 * - `wp lwbakery demo create|seed|remove|reset --user=<admin>`: the shared library's DemoCommand over the demo
 *   bakery (`create` is `seed`); the user needs the plugin's settings capability;
 * - `wp lwbakery demo status`: whether the demo is loaded and what it holds;
 * - `wp lwbakery reconcile [--all]`: the capacity guard's reconcile now, for today and the next 7 days, or with
 *   `--all` from yesterday to a year ahead (the nightly run);
 * - `wp lwbakery doctor`: the readiness checks of the setup wizard, one per line.
 * Output is WP-CLI's, untranslated, as WP-CLI's own is.
 */
final class Commands {

	/**
	 * Registers the commands when WP-CLI runs.
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( WP_CLI::class ) ) {
			return;
		}
		$demo = new DemoCommand( Setup::demo(), 'lwbakery demo', Setup::CAPABILITY, Setup::context( ... ) );
		$demo->register();
		WP_CLI::add_command(
			'lwbakery demo create',
			static function ( array $args, array $assoc_args ) use ( $demo ): void {
				$demo->seed( $args, $assoc_args );
			},
			array( 'shortdesc' => 'Loads the demo bakery (nothing when it is loaded). Run with --user.' )
		);
		WP_CLI::add_command( 'lwbakery demo status', array( self::class, 'status' ), array( 'shortdesc' => 'Says whether the demo bakery is loaded and what it holds.' ) );
		WP_CLI::add_command(
			'lwbakery reconcile',
			array( self::class, 'reconcile' ),
			array(
				'shortdesc' => 'Recounts the booked and held units of today and the next 7 days and repairs any drift.',
				'synopsis'  => array(
					array(
						'type'        => 'flag',
						'name'        => 'all',
						'description' => 'Recount from yesterday to a year ahead, as the nightly run does.',
						'optional'    => true,
					),
				),
			)
		);
		WP_CLI::add_command( 'lwbakery doctor', array( self::class, 'doctor' ), array( 'shortdesc' => 'Runs the readiness checks: versions, permalinks, the checkout page, a made-to-order product, shipping methods.' ) );
	}

	/**
	 * `demo status`.
	 */
	public static function status(): void {
		$status = Setup::demo()->status();
		if ( ! $status['loaded'] ) {
			WP_CLI::log( 'The demo bakery is not loaded.' );
			return;
		}
		$parts = array();
		foreach ( $status['counts'] as $kind => $count ) {
			$parts[] = $count . ' ' . $kind;
		}
		WP_CLI::log( sprintf( 'The demo bakery is loaded (%1$s UTC): %2$s.', $status['at'] ?? 'not finished', implode( ', ', $parts ) ) );
	}

	/**
	 * `reconcile [--all]`.
	 *
	 * @param array<int, string>         $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Flags.
	 */
	public static function reconcile( array $args, array $assoc_args ): void {
		unset( $args );
		$drift = isset( $assoc_args['all'] ) ? Jobs::reconcile_nightly() : Jobs::reconcile_hourly();
		if ( array() === $drift ) {
			WP_CLI::success( 'All day counters are correct.' );
			return;
		}
		foreach ( $drift as $counts ) {
			WP_CLI::log( sprintf( '%1$s, product %2$d: booked %3$d → %4$d, held %5$d → %6$d', $counts['date'], $counts['product_id'], $counts['booked'][0], $counts['booked'][1], $counts['held'][0], $counts['held'][1] ) );
		}
		WP_CLI::success( sprintf( 'Repaired %d counters.', count( $drift ) ) );
	}

	/**
	 * `doctor`: every readiness check with its result; ends with an error when a requirement fails.
	 */
	public static function doctor(): void {
		$failed = 0;
		foreach ( Setup::readiness()->checks() as $check ) {
			$data = array();
			foreach ( $check['data'] as $key => $value ) {
				$data[] = $key . '=' . ( is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : ( is_scalar( $value ) ? (string) $value : '' ) );
			}
			$result  = true === $check['ok'] ? 'ok' : ( false === $check['ok'] ? 'FAIL' : 'info' );
			$failed += false === $check['ok'] ? 1 : 0;
			WP_CLI::log( sprintf( '%1$-14s %2$-5s %3$s', $check['id'], $result, implode( ' ', $data ) ) );
		}
		WP_CLI::log( sprintf( '%1$-14s %2$-5s', 'setup', Setup::complete() ? 'ok' : 'todo' ) );
		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( '%d checks need attention.', $failed ) );
		}
		WP_CLI::success( 'The bakery is ready to take orders for a date.' );
	}
}
