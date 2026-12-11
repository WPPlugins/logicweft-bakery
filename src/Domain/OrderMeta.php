<?php
/**
 * Order and order line meta keys.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

/**
 * The keys LogicWeft Bakery keeps on a WooCommerce order and on its lines. Read and write order keys only through
 * `WC_Order` CRUD (`get_meta()`, `update_meta_data()`, `save()`) and `wc_get_orders()` meta queries, so HPOS and
 * the older storage both work; line keys through `WC_Order_Item` CRUD. An order has these keys only when its cart
 * needed a due date. Times are UTC `Y-m-d H:i:s`. The leading underscore keeps them out of the custom fields box.
 */
final class OrderMeta {

	/**
	 * The due date: a store-local `Y-m-d`.
	 */
	public const DUE_DATE = '_lwbakery_due_date';

	/**
	 * The time window as `HH:MM-HH:MM` (Domain\TimeWindow), or "" when the customer was asked for none.
	 */
	public const TIME_WINDOW = '_lwbakery_time_window';

	/**
	 * `pickup` or `delivery` (Domain\Method).
	 */
	public const METHOD = '_lwbakery_method';

	/**
	 * The units the order holds on its due date, as Domain\Demand JSON. The key exists only while the order holds
	 * them: it is saved when the order is booked and deleted when the booking is released.
	 */
	public const DEMAND = '_lwbakery_demand';

	/**
	 * The bake status (Domain\BakeStatus), set to `new` when the order is first booked.
	 */
	public const STATUS = '_lwbakery_status';

	/**
	 * When the bake status last changed.
	 */
	public const STATUS_AT = '_lwbakery_status_at';

	/**
	 * When staff last marked the order sheet printed.
	 */
	public const PRINTED_AT = '_lwbakery_printed_at';

	/**
	 * A counter that goes up with every change to the keys above; a write that carries an older number is refused.
	 */
	public const VERSION = '_lwbakery_version';

	/**
	 * `1` when a payment arrived after the order's hold ran out and its date was full by then; cleared when staff
	 * move the order or add it to the day anyway.
	 */
	public const DATE_CONFLICT = '_lwbakery_date_conflict';

	/**
	 * Order line meta: the options chosen for the line, as Domain\OptionSelection JSON.
	 */
	public const ITEM_OPTIONS = '_lwbakery_options';

	/**
	 * Every order key (not the line key), for queries, the privacy exporter and the eraser.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::DUE_DATE,
			self::TIME_WINDOW,
			self::METHOD,
			self::DEMAND,
			self::STATUS,
			self::STATUS_AT,
			self::PRINTED_AT,
			self::VERSION,
			self::DATE_CONFLICT,
		);
	}
}
