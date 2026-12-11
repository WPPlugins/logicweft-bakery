<?php
/**
 * Setup step: the first made-to-order product.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup\Steps;

use LogicWeft\Bakery\Catalog\ProductRuleInput;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Options\OptionGroupRepository;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Setup\Checks;
use LogicWeft\Bakery\Setup\StarterGroups;
use RuntimeException;
use WC_Product;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * Marks one existing product (simple or variable) as made to order with its notice and daily limit, saved as the
 * product's rule through `WC_Product` like the product editor's Bakery tab, and optionally creates the starter
 * option groups (StarterGroups) and puts them on that product. Choosing no product and no groups saves nothing.
 * May be skipped.
 */
final class ProductStep implements SetupStep {

	/**
	 * Most products the list offers; any product can be set up in its own editor.
	 */
	public const LIST = 200;

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'product';
	}

	/**
	 * Capability on top of the setup one (the same as the product editor's Bakery tab).
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_OPTIONS;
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
			'product_id'   => array(
				'type' => 'int',
				'min'  => 0,
			),
			'notice_value' => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 1440,
			),
			'notice_unit'  => array(
				'type' => 'key',
				'enum' => array( ProductRuleInput::HOURS, ProductRuleInput::DAYS ),
			),
			'daily_limit'  => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => ProductRule::MAX_DAILY_LIMIT,
			),
			'starter'      => 'bool',
		);
	}

	/**
	 * Current values: the products to choose from, how many are made to order already, and the option groups.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		$products = array();
		$found    = function_exists( 'wc_get_products' ) ? wc_get_products(
			array(
				'status'  => array( 'publish', 'private', 'draft' ),
				'type'    => array( 'simple', 'variable' ),
				'limit'   => self::LIST,
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		) : array();
		foreach ( is_array( $found ) ? $found : array() as $product ) {
			if ( $product instanceof WC_Product ) {
				$products[ (int) $product->get_id() ] = html_entity_decode( (string) $product->get_name(), ENT_QUOTES, 'UTF-8' );
			}
		}
		[ $usual, $unit ] = ProductRuleInput::notice( (int) Settings::get( Settings::DEFAULT_NOTICE_MINUTES ) );
		return array(
			'products'      => $products,
			'made_to_order' => Checks::made_to_order_count(),
			'groups'        => count( ( new OptionGroupRepository() )->all() ),
			'usual_value'   => $usual,
			'usual_unit'    => $unit,
		);
	}

	/**
	 * Saves the product's rule and the starter groups.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When the product is not one the user may set up, or the notice is over 60 days.
	 */
	public function save( AuditContext $context, array $data ): void {
		$product_id = (int) ( $data['product_id'] ?? 0 );
		$product    = null;
		if ( $product_id > 0 ) {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) || ! current_user_can( 'edit_post', $product_id ) ) {
				self::refuse( 'product_id', 'invalid' );
			}
			$unit = ProductRuleInput::DAYS === ( $data['notice_unit'] ?? '' ) ? 1440 : 60;
			if ( (int) ( $data['notice_value'] ?? 0 ) * $unit > ProductRule::MAX_NOTICE_MINUTES ) {
				self::refuse( 'notice_value', 'range' );
			}
		}
		$groups = array();
		if ( true === ( $data['starter'] ?? false ) ) {
			try {
				$groups = StarterGroups::ensure();
			} catch ( RuntimeException ) {
				self::refuse( 'starter', 'not_saved' );
			}
		}
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$current = ProductRule::of( $product );
		$rule    = ProductRuleInput::rule(
			$product_id,
			array(
				'made_to_order' => true,
				'notice_value'  => (int) ( $data['notice_value'] ?? 0 ),
				'notice_unit'   => (string) ( $data['notice_unit'] ?? ProductRuleInput::HOURS ),
				'daily_limit'   => (int) ( $data['daily_limit'] ?? 0 ),
				'option_groups' => array_values( array_unique( array_merge( $current->option_group_ids, $groups ) ) ),
			)
		);
		foreach ( $rule->to_meta() as $key => $value ) {
			$product->update_meta_data( $key, $value );
		}
		$product->save();
	}

	/**
	 * Refuses the save for one field.
	 *
	 * @param string $field Field.
	 * @param string $code  Reason.
	 * @throws SetupRefusal Always.
	 */
	private static function refuse( string $field, string $code ): void {
		$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( $field => $code ) ) );
		throw $refusal;
	}
}
