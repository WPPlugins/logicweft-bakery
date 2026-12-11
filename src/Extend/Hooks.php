<?php
/**
 * Public hook names.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Extend;

/**
 * Every public action and filter name, so code fires and listens through one constant and docs/hooks.md lists the
 * same set (a unit test keeps them equal). Fire hooks by their literal name next to a `// Hooks::NAME` comment so
 * WPCS checks the prefix. Treat as public API: deprecate before removing. Names for later phases are reserved here
 * so parallel phases agree on them; arguments for every hook: docs/hooks.md.
 */
final class Hooks {

	// Lifecycle.
	public const LOADED      = 'lwbakery_loaded';
	public const ACTIVATED   = 'lwbakery_activated';
	public const DEACTIVATED = 'lwbakery_deactivated';

	// Date actions, fired after commit.
	public const DATE_HELD     = 'lwbakery_date_held';
	public const DATE_BOOKED   = 'lwbakery_date_booked';
	public const DATE_RELEASED = 'lwbakery_date_released';
	public const ORDER_MOVED   = 'lwbakery_order_moved';

	// Bake status actions, fired after commit.
	public const STATUS_CHANGED  = 'lwbakery_status_changed';
	public const ORDER_READY     = 'lwbakery_order_ready';
	public const ORDER_COLLECTED = 'lwbakery_order_collected';
	public const ORDER_DELIVERED = 'lwbakery_order_delivered';

	// Policy filters.
	public const AVAILABLE_DATES       = 'lwbakery_available_dates';
	public const CART_DEMAND           = 'lwbakery_cart_demand';
	public const NOTICE_MINUTES        = 'lwbakery_notice_minutes';
	public const DAILY_LIMIT           = 'lwbakery_daily_limit';
	public const PICKUP_METHOD_IDS     = 'lwbakery_pickup_method_ids';
	public const PRODUCT_OPTION_GROUPS = 'lwbakery_product_option_groups';
	public const OPTION_PRICE          = 'lwbakery_option_price';

	// Registries.
	public const SETTINGS_TABS     = 'lwbakery_settings_tabs';
	public const SETTINGS_SCHEMA   = 'lwbakery_settings_schema';
	public const SETUP_STEPS       = 'lwbakery_setup_steps';
	public const SETUP_LABELS      = 'lwbakery_setup_labels';
	public const SETUP_RENDER_STEP = 'lwbakery_setup_render_step';
	public const DEMO_PARTS        = 'lwbakery_demo_parts';
	public const ORDER_PANELS      = 'lwbakery_order_panels';

	// Admin.
	public const ADMIN_OVERVIEW = 'lwbakery_admin_overview';

	// Operator App.
	public const OPERATOR_ENQUEUE = 'lwbakery_operator_enqueue';
	public const APP_SLUG         = 'lwbakery_app_slug';

	/**
	 * Every public hook name.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_values( ( new \ReflectionClass( self::class ) )->getConstants() );
	}
}
