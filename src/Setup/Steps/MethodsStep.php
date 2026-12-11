<?php
/**
 * Setup step: pickup and delivery.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup\Steps;

use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\TimeWindow;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Setup\Checks;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * Pickup or delivery is the shipping method the customer chooses in WooCommerce (D-005): this step shows which
 * pickup and delivery methods the shop's shipping zones have, and saves the optional time windows of each, one
 * `HH:MM-HH:MM` per line. A line that is not a time window refuses the save instead of being dropped. May be
 * skipped.
 */
final class MethodsStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'methods';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * Setup can finish without it.
	 */
	public function required(): bool {
		return false;
	}

	/**
	 * Fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array(
			'pickup_windows'   => 'textarea',
			'delivery_windows' => 'textarea',
		);
	}

	/**
	 * Current values: the shop's shipping methods and the saved windows.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		$shipping = Checks::shipping();
		return array(
			'pickup_methods'   => $shipping[ Method::PICKUP ],
			'delivery_methods' => $shipping[ Method::DELIVERY ],
			'pickup_windows'   => array_map( 'strval', (array) Settings::get( Settings::PICKUP_WINDOWS ) ),
			'delivery_windows' => array_map( 'strval', (array) Settings::get( Settings::DELIVERY_WINDOWS ) ),
			'dispatch'         => defined( 'LWDISPATCH_VERSION' ), // Both plugins ask for a date at checkout (D-011).
		);
	}

	/**
	 * Saves the time windows.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When a line is not a time window or there are too many.
	 */
	public function save( AuditContext $context, array $data ): void {
		Settings::update(
			array(
				Settings::PICKUP_WINDOWS   => self::windows( 'pickup_windows', (string) ( $data['pickup_windows'] ?? '' ) ),
				Settings::DELIVERY_WINDOWS => self::windows( 'delivery_windows', (string) ( $data['delivery_windows'] ?? '' ) ),
			)
		);
	}

	/**
	 * The windows typed in one field.
	 *
	 * @param string $field Field name.
	 * @param string $text  One window per line.
	 * @return string[]
	 * @throws SetupRefusal When a line is not a time window or there are too many.
	 */
	private static function windows( string $field, string $text ): array {
		$windows = array();
		foreach ( (array) preg_split( '/\R/', $text ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$window = TimeWindow::normalise( $line );
			if ( null === $window ) {
				$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( $field => 'invalid' ) ) );
				throw $refusal;
			}
			$windows[ $window ] = $window;
		}
		if ( count( $windows ) > Settings::MAX_WINDOWS ) {
			$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( $field => 'range' ) ) );
			throw $refusal;
		}
		return array_values( $windows );
	}
}
