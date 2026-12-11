<?php
/**
 * Three option groups to start from.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup;

use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Options\OptionGroupRepository;
use RuntimeException;

/**
 * The setup wizard's starter option groups: Flavour and Filling (one choice each) and Message on the cake (typed,
 * up to 40 characters). None adds to the price; the owner renames, prices and extends them on the Option groups
 * screen. They are created once: the wizard remembers their ids and reuses the ones that still exist.
 */
final class StarterGroups {

	/**
	 * The key under which the setup progress remembers the groups' ids.
	 */
	public const REMEMBERED = 'starter_groups';

	/**
	 * The groups as OptionGroup::validate() takes them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function data(): array {
		return array(
			array(
				'name'     => __( 'Flavours', 'logicweft-bakery' ),
				'label'    => __( 'Flavour', 'logicweft-bakery' ),
				'kind'     => OptionGroup::SINGLE,
				'required' => true,
				'options'  => array(
					array(
						'name'       => __( 'Vanilla', 'logicweft-bakery' ),
						'is_default' => true,
					),
					array( 'name' => __( 'Chocolate', 'logicweft-bakery' ) ),
					array( 'name' => __( 'Lemon', 'logicweft-bakery' ) ),
					array( 'name' => __( 'Red velvet', 'logicweft-bakery' ) ),
				),
			),
			array(
				'name'     => __( 'Fillings', 'logicweft-bakery' ),
				'label'    => __( 'Filling', 'logicweft-bakery' ),
				'kind'     => OptionGroup::SINGLE,
				'required' => true,
				'options'  => array(
					array(
						'name'       => __( 'Buttercream', 'logicweft-bakery' ),
						'is_default' => true,
					),
					array( 'name' => __( 'Jam and buttercream', 'logicweft-bakery' ) ),
					array( 'name' => __( 'Chocolate ganache', 'logicweft-bakery' ) ),
				),
			),
			array(
				'name'       => __( 'Cake message', 'logicweft-bakery' ),
				'label'      => __( 'Message on the cake', 'logicweft-bakery' ),
				'kind'       => OptionGroup::TEXT,
				'required'   => false,
				'max_length' => 40,
			),
		);
	}

	/**
	 * The ids of the starter groups, creating the ones that do not exist (yet, or any more).
	 *
	 * @return int[]
	 * @throws RuntimeException When a group cannot be saved.
	 */
	public static function ensure(): array {
		$repo     = new OptionGroupRepository();
		$progress = Setup::progress();
		$known    = array_values( array_filter( array_map( 'intval', (array) $progress->value( self::REMEMBERED ) ) ) );
		$existing = array() === $known ? array() : array_keys( $repo->find_many( $known ) );
		if ( array() !== $existing ) {
			return array_values( array_intersect( $known, $existing ) );
		}
		$ids = array();
		foreach ( self::data() as $data ) {
			[ $group ] = OptionGroup::validate( $data );
			$saved     = $group instanceof OptionGroup ? $repo->create( $group ) : null;
			if ( ! $saved instanceof OptionGroup ) {
				throw new RuntimeException( 'A starter option group could not be saved.' );
			}
			$ids[] = $saved->id;
		}
		$progress->remember( self::REMEMBERED, $ids );
		return $ids;
	}
}
