<?php
/**
 * Setup step: finish.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup\Steps;

use LogicWeft\Bakery\Admin\ActivationNotice;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Setup\Setup;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * The last step: the checks again and the links to try the bakery. Saving finishes setup (the shared library's
 * SetupProgress) once the required steps are done, and puts the activation notice away, since it only points here.
 */
final class FinishStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'finish';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * The final step is never skipped.
	 */
	public function required(): bool {
		return true;
	}

	/**
	 * No fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array();
	}

	/**
	 * Links to try the bakery.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		return array(
			'app_url'  => Setup::app_url(),
			'shop_url' => function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '',
		);
	}

	/**
	 * Finishes setup.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 */
	public function save( AuditContext $context, array $data ): void {
		delete_option( ActivationNotice::OPTION );
	}
}
