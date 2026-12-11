<?php
/**
 * The Operator App on the shared library's shell.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Operator;

use Automattic\WooCommerce\Utilities\OrderUtil;
use LogicWeft\Bakery\Bakelist\Dates;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Printing\PrintPage;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Vendor\WcOpsCore\Assets\ViteManifest;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\AppDefinition;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\ManifestData;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\ManifestEndpoint;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\OperatorApp;
use LogicWeft\Bakery\Vendor\WcOpsCore\Operator\ShellStrings;

/**
 * `/{app_slug}/` (default `/bakery-app/`, filter `lwbakery_app_slug`): the staff PWA (docs/spec.md "Operator
 * App"). The shared library serves the shell, login and staff gate, service worker and manifest; this class gives
 * it Bakery's names, words, screens, config and its own shell template, which adds the `LwbakeryOps` registry and
 * fires `lwbakery_operator_enqueue` so other code can print module bundles after it.
 */
final class App {

	public const CONFIG_GLOBAL = 'LWBAKERY_OPERATOR';

	public const ROOT_ID = 'lwbakery-operator';

	/**
	 * Surface colour of the splash screen (apps/ui tokens `--lwbakery-surface`).
	 */
	private const BACKGROUND_COLOR = '#faf7f2';

	/**
	 * Brand colour (apps/ui tokens `--lwbakery-brand`).
	 */
	private const BRAND_COLOR = '#1e6b4f';

	/**
	 * The app, once built.
	 *
	 * @var OperatorApp|null
	 */
	private static ?OperatorApp $app = null;

	/**
	 * Hooks the shell, the manifest route and the no-cache rules.
	 */
	public static function register(): void {
		self::app()->register();
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_action( 'template_redirect', array( self::class, 'mark_no_cache' ), -1 );
	}

	/**
	 * The shared library's app for Bakery.
	 */
	public static function app(): OperatorApp {
		if ( null === self::$app ) {
			self::$app = new OperatorApp( self::definition() );
		}
		return self::$app;
	}

	/**
	 * Bakery's app definition.
	 */
	public static function definition(): AppDefinition {
		return new AppDefinition(
			prefix: 'lwbakery',
			rest_namespace: Api::REST_NAMESPACE,
			slug: array( self::class, 'slug' )( ... ),
			staff_capabilities: array( Roles::CAP_USE_OPERATOR_APP ),
			assets: self::assets(),
			version: LWBAKERY_VERSION,
			config_global: self::CONFIG_GLOBAL,
			config: array( self::class, 'config' )( ... ),
			manifest: array( self::class, 'manifest' )( ... ),
			strings: array( self::class, 'strings' )( ... ),
			screens: array( Screens::class, 'register' )( ... ),
			root_id: self::ROOT_ID,
			body_class: 'lwbakery-operator-page',
			template: self::root_path() . 'templates/operator/shell.php',
		);
	}

	/**
	 * The built app (assets/operator).
	 */
	public static function assets(): ViteManifest {
		// A developer's Vite server, only on a local development site (WP_ENVIRONMENT_TYPE 'local').
		$dev = 'local' === wp_get_environment_type() && defined( 'LWBAKERY_VITE_DEV' ) && is_string( LWBAKERY_VITE_DEV ) ? LWBAKERY_VITE_DEV : null;
		return new ViteManifest( self::root_path() . 'assets/', self::root_url() . 'assets/', $dev );
	}

	/**
	 * The plugin folder, with a trailing slash.
	 */
	public static function root_path(): string {
		return dirname( __DIR__, 2 ) . '/';
	}

	/**
	 * The plugin folder's URL, with a trailing slash.
	 */
	public static function root_url(): string {
		return plugin_dir_url( dirname( __DIR__, 2 ) . '/logicweft-bakery.php' );
	}

	/**
	 * The app's URL slug: the `app_slug` setting, filterable.
	 */
	public static function slug(): string {
		/**
		 * The Operator App's URL slug (default from the `app_slug` setting, "bakery-app").
		 *
		 * @since 0.1.0
		 * @param string $slug Slug.
		 */
		$slug = (string) apply_filters( 'lwbakery_app_slug', (string) Settings::get( Settings::APP_SLUG ) ); // Hooks::APP_SLUG.
		return sanitize_title( $slug );
	}

	/**
	 * Whether a request path is the app's (works before the query is parsed).
	 *
	 * @param string $request_path Request path, e.g. "/bakery-app/calendar".
	 */
	public static function is_app_path( string $request_path ): bool {
		$app = untrailingslashit( self::app()->app_path() );
		return str_starts_with( $request_path, $app . '/' ) || $request_path === $app;
	}

	/**
	 * Tells page caches to leave the app alone (the shared library already sends no-store on its responses).
	 */
	public static function mark_no_cache(): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( '' !== (string) get_query_var( self::app()->query_var() ) || self::is_app_path( $path ) ) {
			NoCache::send();
		}
	}

	/**
	 * The user's Bakery capabilities.
	 *
	 * @return string[]
	 */
	public static function user_caps(): array {
		return array_values( array_filter( Roles::capabilities(), static fn( string $cap ): bool => current_user_can( $cap ) ) );
	}

	/**
	 * Bakery's config keys: the user, the capabilities that decide actions inside a screen, print links, shortcuts
	 * into wp-admin for those who may use them, and words.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$user   = wp_get_current_user();
		$caps   = self::user_caps();
		$manage = array() !== array_intersect( $caps, array( Roles::CAP_MANAGE_SETTINGS, Roles::CAP_MANAGE_OPTIONS, Roles::CAP_MANAGE_CALENDAR ) );
		$orders = current_user_can( OrderCards::CAP_EDIT_ORDERS );
		return array(
			'user'           => array(
				'id'   => $user->ID,
				'name' => $user->display_name,
				'role' => self::role_label( $caps ),
			),
			'caps'           => $caps,
			'logoutUrl'      => wp_specialchars_decode( wp_logout_url( self::app()->app_url() ) ), // wp_logout_url() returns it HTML-escaped; the config is JSON.
			'adminUrl'       => $manage ? admin_url( 'admin.php?page=' . Api::MENU_SLUG ) : null,
			'ordersUrl'      => $orders ? self::orders_url() : null,
			'printUrl'       => admin_url( 'admin-post.php' ),
			'printAction'    => PrintPage::ACTION,
			'printNonce'     => wp_create_nonce( PrintPage::ACTION ),
			'locale'         => str_replace( '_', '-', get_user_locale() ),
			'timezone'       => wp_timezone_string(),
			'today'          => Dates::today(),
			'weekStartsOn'   => max( 0, min( 6, (int) get_option( 'start_of_week', 1 ) ) ),
			'currency'       => get_woocommerce_currency(),
			'sound'          => (bool) Settings::get( Settings::NEW_ORDER_SOUND ),
			'pollMs'         => 15000,
			'registryGlobal' => Api::OPERATOR_JS_GLOBAL,
			'strings'        => Words::all(),
		);
	}

	/**
	 * WooCommerce's orders list in wp-admin, on either order storage.
	 */
	public static function orders_url(): string {
		$hpos = class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
		return admin_url( $hpos ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order' );
	}

	/**
	 * The user's role in words, by capability.
	 *
	 * @param string[] $caps The user's Bakery capabilities.
	 */
	public static function role_label( array $caps ): string {
		$labels = Roles::labels();
		if ( in_array( Roles::CAP_MANAGE_SETTINGS, $caps, true ) ) {
			return $labels[ Roles::OWNER ];
		}
		if ( in_array( Roles::CAP_MOVE_ORDERS, $caps, true ) ) {
			return $labels[ Roles::MANAGER ];
		}
		return $labels[ Roles::BAKER ];
	}

	/**
	 * Manifest names, colours and icons.
	 */
	public static function manifest(): ManifestData {
		$icons = self::root_url() . 'assets/operator/';
		return new ManifestData(
			name: __( 'Bakery', 'logicweft-bakery' ),
			short_name: __( 'Bakery', 'logicweft-bakery' ),
			theme_color: self::BRAND_COLOR,
			background_color: self::BACKGROUND_COLOR,
			icons: array(
				array(
					'src'   => $icons . 'icon-192.png',
					'sizes' => '192x192',
					'type'  => 'image/png',
				),
				array(
					'src'     => $icons . 'icon-512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any maskable',
				),
			),
		);
	}

	/**
	 * The shell's words, in the user's locale.
	 */
	public static function strings(): ShellStrings {
		return new ShellStrings(
			title: __( 'Bakery', 'logicweft-bakery' ),
			needs_javascript: __( 'Turn on JavaScript to use the Bakery app.', 'logicweft-bakery' ),
			not_built: __( 'The Bakery app is not built. Run pnpm build.', 'logicweft-bakery' ),
			forbidden_title: __( 'No access to the Bakery app', 'logicweft-bakery' ),
			forbidden_text: __( 'Your account is not a bakery staff account. Ask the bakery owner to give you a staff role.', 'logicweft-bakery' ),
			forbidden_link: __( 'Log in as someone else', 'logicweft-bakery' ),
		);
	}

	/**
	 * `GET lwbakery/v1/public/manifest`: public, as browsers fetch a manifest without credentials (wc-ops-core ADR-001 §3).
	 */
	public static function register_routes(): void {
		$endpoint = new ManifestEndpoint( self::app() );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/manifest',
			array(
				'methods'             => 'GET',
				'callback'            => array( $endpoint, 'respond' ),
				'permission_callback' => '__return_true',
				'args'                => ManifestEndpoint::args(),
			)
		);
	}
}
