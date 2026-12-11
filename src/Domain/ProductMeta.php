<?php
/**
 * Product meta keys.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * The keys LogicWeft Bakery keeps on a WooCommerce product: its rule (Domain\ProductRule). They sit on the parent
 * product; a variation follows its parent. Read and write them only through `WC_Product` CRUD (`get_meta()`,
 * `update_meta_data()`, `save()`). Every value is a scalar, so product duplication and CSV export and import keep
 * them. The leading underscore keeps them out of the custom fields box.
 */
final class ProductMeta {

	/**
	 * `yes` or `no`: whether an order for the product needs a due date.
	 */
	public const MADE_TO_ORDER = '_lwbakery_made_to_order';

	/**
	 * Minutes of notice the product needs; 0 = the store default (setting `default_notice_minutes`).
	 */
	public const NOTICE_MINUTES = '_lwbakery_notice_minutes';

	/**
	 * Most units of the product per due date; 0 = no limit of its own.
	 */
	public const DAILY_LIMIT = '_lwbakery_daily_limit';

	/**
	 * The option groups shown on the product page, in order: group ids separated by commas ("3,1,7").
	 */
	public const OPTION_GROUPS = '_lwbakery_option_groups';

	/**
	 * Every key.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_values( ( new \ReflectionClass( self::class ) )->getConstants() );
	}
}
