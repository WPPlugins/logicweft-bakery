<?php
/**
 * How an order reaches the customer.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * The two methods an order can have, kept in order meta (OrderMeta::METHOD). The plugin registers no shipping
 * methods: the method is read from the WooCommerce shipping rate the customer chose, a local pickup rate being
 * `pickup` and any other rate `delivery`; an order that needs no shipping is `pickup`.
 */
final class Method {

	public const PICKUP   = 'pickup';
	public const DELIVERY = 'delivery';

	/**
	 * Both methods.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array( self::PICKUP, self::DELIVERY );
	}

	/**
	 * Whether a value is a method.
	 *
	 * @param string $method Value.
	 */
	public static function exists( string $method ): bool {
		return self::PICKUP === $method || self::DELIVERY === $method;
	}
}
