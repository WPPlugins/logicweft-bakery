<?php
/**
 * Words for bake statuses and methods.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\Method;

/**
 * Translated names for order notes and print views (the Operator App has its own words, Operator\Words).
 */
final class Labels {

	/**
	 * Bake status => name.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			BakeStatus::NEW         => __( 'New', 'logicweft-bakery' ),
			BakeStatus::IN_PROGRESS => __( 'In progress', 'logicweft-bakery' ),
			BakeStatus::READY       => __( 'Ready', 'logicweft-bakery' ),
			BakeStatus::COLLECTED   => __( 'Collected', 'logicweft-bakery' ),
			BakeStatus::DELIVERED   => __( 'Delivered', 'logicweft-bakery' ),
			BakeStatus::CANCELLED   => __( 'Cancelled', 'logicweft-bakery' ),
		);
	}

	/**
	 * One status's name.
	 *
	 * @param string $status Bake status.
	 */
	public static function status( string $status ): string {
		return self::statuses()[ $status ] ?? $status;
	}

	/**
	 * A method's name.
	 *
	 * @param string $method `pickup` or `delivery`.
	 */
	public static function method( string $method ): string {
		return Method::DELIVERY === $method ? __( 'Delivery', 'logicweft-bakery' ) : __( 'Pickup', 'logicweft-bakery' );
	}
}
