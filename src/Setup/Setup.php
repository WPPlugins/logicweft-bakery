<?php
/**
 * The setup wizard and the demo bakery, on the shared library's Setup and Demo.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Bakery\Cli\Commands;
use LogicWeft\Bakery\Demo\CatalogPart;
use LogicWeft\Bakery\Demo\OrdersPart;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Install\Schema;
use LogicWeft\Bakery\Operator\App;
use LogicWeft\Bakery\Requirements;
use LogicWeft\Bakery\Setup\Steps\DemoStep;
use LogicWeft\Bakery\Setup\Steps\FinishStep;
use LogicWeft\Bakery\Setup\Steps\MethodsStep;
use LogicWeft\Bakery\Setup\Steps\ProductStep;
use LogicWeft\Bakery\Setup\Steps\SellingStep;
use LogicWeft\Bakery\Setup\Steps\StaffStep;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Bakery\Vendor\WcOpsCore\Demo\DemoRunner;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\Readiness;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupProgress;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupSteps;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\Wizard;

/**
 * Builds the shared library's wizard and demo runner for the bakery (as LogicWeft Dispatch does): the steps
 * selling, methods, product, staff, demo and finish (the final one), more steps through `lwbakery_setup_steps`;
 * the demo parts catalog and orders, more parts through `lwbakery_demo_parts`. The settings, the option groups,
 * the closures and the capacity guard run their own transactions and fire their hooks after their own commit, so
 * the library's transaction callable runs the callback as it is; a failed demo part is undone by the runner from
 * what it recorded.
 */
final class Setup {

	public const PREFIX = 'lwbakery';

	public const FINAL_STEP = 'finish';

	public const CAPABILITY = Roles::CAP_MANAGE_SETTINGS;

	/**
	 * The wizard, built once.
	 *
	 * @var Wizard|null
	 */
	private static ?Wizard $wizard = null;

	/**
	 * The demo runner, built once.
	 *
	 * @var DemoRunner|null
	 */
	private static ?DemoRunner $demo = null;

	/**
	 * Hooks the wizard screen, the overview panels and the WP-CLI commands.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			SetupPage::register();
			Overview::register();
		}
		Commands::register();
	}

	/**
	 * Setup progress (options `lwbakery_setup` and `lwbakery_setup_complete`).
	 */
	public static function progress(): SetupProgress {
		return new SetupProgress( self::PREFIX, self::FINAL_STEP );
	}

	/**
	 * Whether setup is finished.
	 */
	public static function complete(): bool {
		return self::progress()->complete();
	}

	/**
	 * The wizard.
	 */
	public static function wizard(): Wizard {
		self::$wizard ??= new Wizard(
			self::progress(),
			static function ( SetupSteps $steps ): void {
				$steps->register( new SellingStep() );
				$steps->register( new MethodsStep() );
				$steps->register( new ProductStep() );
				$steps->register( new StaffStep() );
				$steps->register( new DemoStep() );
				/**
				 * Registers more setup steps (the shared library's SetupStep); the Finish step stays last.
				 *
				 * @since 1.0.0
				 * @param SetupSteps $steps The steps.
				 */
				do_action( 'lwbakery_setup_steps', $steps ); // Hooks::SETUP_STEPS.
				$steps->register( new FinishStep() );
			},
			self::transaction(),
			static fn( string $capability ): bool => current_user_can( self::CAPABILITY ) && current_user_can( $capability )
		);
		return self::$wizard;
	}

	/**
	 * The demo bakery.
	 */
	public static function demo(): DemoRunner {
		self::$demo ??= new DemoRunner(
			self::PREFIX,
			static function (): array {
				$parts = array( new CatalogPart(), new OrdersPart() );
				/**
				 * Demo parts (the shared library's DemoPart) in seeding order; parts are removed in reverse order.
				 *
				 * @since 1.0.0
				 * @param \LogicWeft\Bakery\Vendor\WcOpsCore\Demo\DemoPart[] $parts Parts.
				 */
				return array_values( (array) apply_filters( 'lwbakery_demo_parts', $parts ) ); // Hooks::DEMO_PARTS.
			},
			self::transaction()
		);
		return self::$demo;
	}

	/**
	 * The readiness checks: the shared library's site checks, then the bakery's own.
	 */
	public static function readiness(): Readiness {
		return new Readiness( Requirements::WC, Requirements::WP, Requirements::PHP, Closure::fromCallable( array( Checks::class, 'bakery' ) ) );
	}

	/**
	 * The shared library's command context for a user.
	 *
	 * @param int $user_id User id.
	 */
	public static function context( int $user_id ): AuditContext {
		return new AuditContext( Schema::LIBRARY_KEY, $user_id, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * The demo's manifest ids of one kind.
	 *
	 * @param string $kind Kind.
	 * @return int[]
	 */
	public static function demo_ids( string $kind ): array {
		$manifest = get_option( self::demo()->option(), array() );
		return is_array( $manifest ) && is_array( $manifest[ $kind ] ?? null ) ? array_values( array_map( 'intval', $manifest[ $kind ] ) ) : array();
	}

	/**
	 * The Operator App's address.
	 */
	public static function app_url(): string {
		return App::app()->app_url();
	}

	/**
	 * Runs the callback as it is (see the class comment).
	 *
	 * @return Closure(Closure(): mixed): mixed
	 */
	private static function transaction(): Closure {
		return static fn( Closure $callback ): mixed => $callback();
	}

	/**
	 * Forgets the built objects (tests).
	 */
	public static function reset(): void {
		self::$wizard = null;
		self::$demo   = null;
	}
}
