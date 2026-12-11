<?php
/**
 * Demo part: option groups, products and a closed day.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Demo;

use LogicWeft\Bakery\Calendar\ClosureRepository;
use LogicWeft\Bakery\Domain\Closure;
use LogicWeft\Bakery\Domain\Day;
use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Options\OptionGroupRepository;
use LogicWeft\Bakery\Setup\Setup;
use RuntimeException;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use LogicWeft\Bakery\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Bakery\Vendor\WcOpsCore\Demo\DemoPart;
use LogicWeft\Bakery\Vendor\WcOpsCore\Demo\DemoRecorder;

/**
 * The demo's catalogue (DemoData), made through the same services as the screens: three option groups through
 * OptionGroup::validate() and the repository; a celebration cake as a variable product with three sizes (a
 * product-level "Size" attribute, so no global attribute is created), a cupcake box and a loaf cake, each made to
 * order with its own notice and daily limit saved as its rule through `WC_Product`, and a sourdough loaf that is
 * not made to order; and one closed day ten days from today through the closures repository. Products carry the
 * demo flag; groups and the closure are listed by id. Removal deletes only those.
 */
final class CatalogPart implements DemoPart {

	/**
	 * How many days from today the demo's closed day is.
	 */
	public const CLOSED_IN_DAYS = 10;

	/**
	 * Part id.
	 */
	public function id(): string {
		return 'catalog';
	}

	/**
	 * Manifest kinds.
	 *
	 * @return list<string>
	 */
	public function kinds(): array {
		return array( 'option_groups', 'products', 'closures' );
	}

	/**
	 * Seeds the groups, the products and the closed day.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 * @throws RuntimeException When a group or the closed day cannot be saved (the runner undoes the demo).
	 */
	public function seed( AuditContext $context, DemoRecorder $recorder ): void {
		$repo   = new OptionGroupRepository();
		$groups = array();
		foreach ( DemoData::groups() as $key => $data ) {
			[ $group ] = OptionGroup::validate( $data );
			$saved     = $group instanceof OptionGroup ? $repo->create( $group ) : null;
			if ( ! $saved instanceof OptionGroup ) {
				throw new RuntimeException( 'A demo option group could not be saved.' );
			}
			$groups[ $key ] = $saved->id;
			$recorder->record( 'option_groups', $saved->id );
		}

		foreach ( DemoData::products() as $row ) {
			$product = array() === $row['sizes'] ? new WC_Product_Simple() : new WC_Product_Variable();
			$product->set_name( $row['name'] );
			$product->set_short_description( $row['about'] );
			$product->set_status( 'publish' );
			$product->set_catalog_visibility( 'visible' );
			if ( $product instanceof WC_Product_Variable ) {
				$attribute = new WC_Product_Attribute();
				$attribute->set_name( __( 'Size', 'logicweft-bakery' ) );
				$attribute->set_options( array_map( 'strval', array_keys( $row['sizes'] ) ) );
				$attribute->set_visible( true );
				$attribute->set_variation( true );
				$product->set_attributes( array( $attribute ) );
			} else {
				$product->set_regular_price( $row['price'] );
			}
			$rule = new ProductRule( 0, $row['made'], $row['notice'], $row['limit'], array_map( static fn( string $key ): int => $groups[ $key ], $row['groups'] ) );
			foreach ( $rule->to_meta() as $key => $value ) {
				$product->update_meta_data( $key, $value );
			}
			$recorder->flag_object( 'products', $product );
			if ( $product instanceof WC_Product_Variable ) {
				foreach ( $row['sizes'] as $size => $price ) {
					$variation = new WC_Product_Variation();
					$variation->set_parent_id( $product->get_id() );
					$variation->set_attributes( array( sanitize_title( __( 'Size', 'logicweft-bakery' ) ) => (string) $size ) );
					$variation->set_regular_price( $price );
					$variation->set_status( 'publish' );
					$variation->save();
				}
				WC_Product_Variable::sync( $product->get_id() );
			}
		}

		$day           = Day::add( Day::of( $context->now, wp_timezone() ), self::CLOSED_IN_DAYS );
		[ $closure ]   = Closure::validate(
			array(
				'starts_on' => $day,
				'ends_on'   => $day,
				'reason'    => __( 'Staff day out (demo)', 'logicweft-bakery' ),
			),
			0,
			1,
			$context->user_id > 0 ? $context->user_id : null
		);
		$saved_closure = $closure instanceof Closure ? ( new ClosureRepository() )->add( $closure ) : null;
		if ( ! $saved_closure instanceof Closure ) {
			throw new RuntimeException( 'The demo closed day could not be saved.' );
		}
		$recorder->record( 'closures', $saved_closure->id );
	}

	/**
	 * Removes the closed day, the products still flagged and the option groups.
	 *
	 * @param AuditContext             $context Context.
	 * @param array<string, list<int>> $ids     Ids by kind.
	 */
	public function remove( AuditContext $context, array $ids ): void {
		$closures = new ClosureRepository();
		foreach ( $ids['closures'] ?? array() as $id ) {
			if ( null !== $closures->find( (int) $id ) ) {
				$closures->remove( (int) $id );
			}
		}
		DemoRows::forget( 'closure', $ids['closures'] ?? array() );
		foreach ( $this->flagged( $ids['products'] ?? array() ) as $product ) {
			$product->delete( true );
		}
		$groups = new OptionGroupRepository();
		foreach ( $ids['option_groups'] ?? array() as $id ) {
			if ( null !== $groups->find( (int) $id ) ) {
				$groups->delete( (int) $id );
			}
		}
	}

	/**
	 * How many of the demo's closed days, flagged products and option groups are left.
	 *
	 * @param array<string, list<int>> $ids Ids by kind.
	 */
	public function remaining( array $ids ): int {
		$left     = count( $this->flagged( $ids['products'] ?? array() ) );
		$closures = new ClosureRepository();
		foreach ( $ids['closures'] ?? array() as $id ) {
			$left += null === $closures->find( (int) $id ) ? 0 : 1;
		}
		return $left + count( ( new OptionGroupRepository() )->find_many( array_map( 'intval', $ids['option_groups'] ?? array() ) ) );
	}

	/**
	 * The products among ids that still carry the demo flag.
	 *
	 * @param int[] $ids Product ids.
	 * @return WC_Product[]
	 */
	private function flagged( array $ids ): array {
		$flag = Setup::demo()->flag();
		$out  = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( $product instanceof WC_Product && $flag->is_object( $product ) ) {
				$out[] = $product;
			}
		}
		return $out;
	}
}
