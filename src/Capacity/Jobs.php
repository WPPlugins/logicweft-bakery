<?php
/**
 * Scheduled capacity jobs.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Capacity;

use LogicWeft\Bakery\Domain\DatePolicy;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Install\Installer;

/**
 * Action Scheduler jobs (never WP-Cron timing for anything customer-facing):
 *
 * - every minute, expired holds are released (availability already ignores them before that);
 * - hourly, the counters of today and the next 7 days are reconciled;
 * - nightly, the counters of every date an order can be on (yesterday to a year ahead) are reconciled.
 */
final class Jobs {

	public const RELEASE_HOLDS     = 'lwbakery_release_holds';
	public const RECONCILE_HOURLY  = 'lwbakery_reconcile_hourly';
	public const RECONCILE_NIGHTLY = 'lwbakery_reconcile_nightly';

	/**
	 * Days after today the hourly reconcile covers.
	 */
	public const HOURLY_DAYS = 7;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( self::RELEASE_HOLDS, array( self::class, 'run' ) );
		add_action( self::RECONCILE_HOURLY, array( self::class, 'run' ) );
		add_action( self::RECONCILE_NIGHTLY, array( self::class, 'run' ) );
		add_action( 'admin_init', array( self::class, 'schedule' ) );
		add_action( 'action_scheduler_before_process_queue', array( self::class, 'schedule' ) );
		add_action( 'lwbakery_activated', array( self::class, 'schedule' ) );
	}

	/**
	 * Runs the job of the current Action Scheduler hook.
	 */
	public static function run(): void {
		match ( current_action() ) {
			self::RELEASE_HOLDS     => self::release_holds(),
			self::RECONCILE_HOURLY  => self::reconcile_hourly(),
			self::RECONCILE_NIGHTLY => self::reconcile_nightly(),
			default                 => null,
		};
	}

	/**
	 * Schedules the recurring jobs once.
	 */
	public static function schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$jobs = array(
			self::RELEASE_HOLDS     => array( time() + MINUTE_IN_SECONDS, MINUTE_IN_SECONDS ),
			self::RECONCILE_HOURLY  => array( time() + HOUR_IN_SECONDS, HOUR_IN_SECONDS ),
			self::RECONCILE_NIGHTLY => array( (int) ( new \DateTimeImmutable( 'tomorrow 03:15', wp_timezone() ) )->getTimestamp(), DAY_IN_SECONDS ),
		);
		foreach ( $jobs as $hook => [ $start, $interval ] ) {
			if ( false === as_has_scheduled_action( $hook, array(), Installer::AS_GROUP ) ) {
				as_schedule_recurring_action( $start, $interval, $hook, array(), Installer::AS_GROUP, true );
			}
		}
	}

	/**
	 * Releases expired holds. Returns how many.
	 */
	public static function release_holds(): int {
		return ( new DayLoad() )->release_expired();
	}

	/**
	 * Reconciles today and the next 7 days.
	 *
	 * @return array<int, array{date: string, product_id: int, booked: array{0: int, 1: int}, held: array{0: int, 1: int}}>
	 */
	public static function reconcile_hourly(): array {
		$today = Day::of( Clock::now(), wp_timezone() );
		return Reconcile::dates( $today, Day::add( $today, self::HOURLY_DAYS ) );
	}

	/**
	 * Reconciles every date an order can be on: yesterday to the furthest date staff may move an order to.
	 *
	 * @return array<int, array{date: string, product_id: int, booked: array{0: int, 1: int}, held: array{0: int, 1: int}}>
	 */
	public static function reconcile_nightly(): array {
		$today = Day::of( Clock::now(), wp_timezone() );
		return Reconcile::dates( Day::add( $today, -1 ), Day::add( $today, DatePolicy::MAX_DAYS_AHEAD ) );
	}
}
