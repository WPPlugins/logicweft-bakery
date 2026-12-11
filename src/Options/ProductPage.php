<?php
/**
 * Option fields on the product page.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Domain\Amount;
use LogicWeft\Bakery\Domain\Option;
use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\OptionPricing;
use LogicWeft\Bakery\Domain\Values;
use WC_AJAX;
use WC_Product;
use LogicWeft\Bakery\Vendor\WcOpsCore\Assets\Assets;
use LogicWeft\Bakery\Vendor\WcOpsCore\Assets\ViteManifest;

/**
 * Prints a product's option groups inside its add-to-cart form (`woocommerce_before_add_to_cart_button`), for
 * simple and variable products: radio buttons or a select for a single choice, checkboxes for several, a text input
 * with a character count for typed text. The fields are plain HTML from templates/product/options.php and work
 * without JavaScript; a small script (apps/product, no React) shows the price with the chosen options, counts
 * characters and keeps the form's nonce fresh on cached pages. It loads only on products that ask for something.
 *
 * A product whose options include a required one cannot be added from a product list: its button there leads to
 * the product page.
 */
final class ProductPage {

	/**
	 * A single choice with up to this many options is radio buttons; with more it is a select.
	 */
	public const RADIO_MAX = 6;

	/**
	 * The `wc-ajax` action that hands the form a fresh nonce.
	 */
	public const NONCE_ENDPOINT = 'lwbakery_options_nonce';

	/**
	 * The asset layer, once made.
	 *
	 * @var Assets|null
	 */
	private ?Assets $assets = null;

	/**
	 * Creates the page integration.
	 *
	 * @param Pricing     $pricing The pricing service.
	 * @param CartOptions $cart    The cart integration (knows a selection it has just refused).
	 */
	public function __construct( private readonly Pricing $pricing, private readonly CartOptions $cart ) {
	}

	/**
	 * Hooks WooCommerce.
	 */
	public function register(): void {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_on_product' ) );
		add_action( 'wc_ajax_' . self::NONCE_ENDPOINT, array( $this, 'send_nonce' ) );
		add_filter( 'woocommerce_product_supports', array( $this, 'supports' ), 10, 3 );
		add_filter( 'woocommerce_product_has_options', array( $this, 'has_options' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', array( $this, 'add_to_cart_url' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'add_to_cart_text' ), 10, 2 );
	}

	/**
	 * Prints the fields for the product being shown.
	 */
	public function render(): void {
		global $product;
		if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return;
		}
		$groups = $this->pricing->groups( $product );
		if ( array() === $groups ) {
			return;
		}
		$this->enqueue();
		load_template( plugin_dir_path( LWBAKERY_FILE ) . 'templates/product/options.php', false, $this->view( $product, $groups ) );
	}

	/**
	 * Loads the script and its stylesheet on a single product page whose product asks for something.
	 */
	public function enqueue_on_product(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$shown = wc_get_product( get_queried_object_id() );
		if ( $shown instanceof WC_Product && $shown->is_type( array( 'simple', 'variable' ) ) && $this->pricing->asks( $shown ) ) {
			$this->enqueue();
		}
	}

	/**
	 * Answers `?wc-ajax=lwbakery_options_nonce` with a nonce for the product form. A cached product page carries
	 * the nonce of the visitor it was built for; the script swaps in this one before the form is sent.
	 */
	public function send_nonce(): void {
		wp_send_json( array( 'nonce' => wp_create_nonce( PostedSelection::NONCE_ACTION ) ) );
	}

	/**
	 * Product lists add a product with one request; a product that needs a choice cannot be added that way.
	 *
	 * @param bool|mixed       $supports Whether the product supports the feature.
	 * @param string|mixed     $feature  Feature.
	 * @param WC_Product|mixed $product  Product.
	 */
	public function supports( $supports, $feature = '', $product = null ): bool {
		if ( $supports && 'ajax_add_to_cart' === $feature && $product instanceof WC_Product && $this->needs_page( $product ) ) {
			return false;
		}
		return (bool) $supports;
	}

	/**
	 * Tells WooCommerce (and its product blocks) that the product has options to choose on its page.
	 *
	 * @param bool|mixed       $has     Whether it has options.
	 * @param WC_Product|mixed $product Product.
	 */
	public function has_options( $has, $product = null ): bool {
		return $has || ( $product instanceof WC_Product && $this->needs_page( $product ) );
	}

	/**
	 * The button of a product that needs a choice leads to its page.
	 *
	 * @param string|mixed     $url     Add-to-cart URL.
	 * @param WC_Product|mixed $product Product.
	 */
	public function add_to_cart_url( $url, $product = null ): string {
		return $product instanceof WC_Product && $this->needs_page( $product ) ? (string) $product->get_permalink() : (string) $url;
	}

	/**
	 * The words on that button.
	 *
	 * @param string|mixed     $text    Button text.
	 * @param WC_Product|mixed $product Product.
	 */
	public function add_to_cart_text( $text, $product = null ): string {
		if ( $product instanceof WC_Product && $this->needs_page( $product ) && $product->is_purchasable() && $product->is_in_stock() ) {
			return __( 'Select options', 'logicweft-bakery' );
		}
		return (string) $text;
	}

	/**
	 * Everything the template prints.
	 *
	 * @param WC_Product    $product Product shown.
	 * @param OptionGroup[] $groups  Its groups.
	 * @return array<string, mixed>
	 */
	public function view( WC_Product $product, array $groups ): array {
		$refused = $this->cart->refused( (int) $product->get_id() );
		$raw     = null === $refused ? OptionPricing::defaults( $groups ) : $refused['raw'];
		$errors  = null === $refused ? array() : Messages::for_errors( $groups, $refused['errors'] );
		$simple  = $product->is_type( 'simple' ) && '' !== (string) $product->get_price();

		return array(
			'field'       => PostedSelection::FIELD,
			'nonce_field' => PostedSelection::NONCE_FIELD,
			'nonce'       => wp_create_nonce( PostedSelection::NONCE_ACTION ),
			'nonce_url'   => WC_AJAX::get_endpoint( self::NONCE_ENDPOINT ),
			'groups'      => array_map( fn( OptionGroup $group ): array => $this->group_view( $group, $product, $raw[ $group->id ] ?? ( $raw[ (string) $group->id ] ?? null ), $errors[ $group->id ] ?? '' ), $groups ),
			'money'       => array(
				'base'      => $simple ? self::amount( $product, (string) $product->get_price() ) : '',
				'decimals'  => wc_get_price_decimals(),
				'decimal'   => wc_get_price_decimal_separator(),
				'thousand'  => wc_get_price_thousand_separator(),
				'format'    => get_woocommerce_price_format(),
				'symbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'base_html' => $simple ? wc_price( (float) self::amount( $product, (string) $product->get_price() ) ) : '',
			),
		);
	}

	/**
	 * One group as the template prints it.
	 *
	 * @param OptionGroup $group   Group.
	 * @param WC_Product  $product Product shown.
	 * @param mixed       $chosen  What is chosen or typed now: an option id, a list of ids, or text.
	 * @param string      $error   Sentence to show under the group, or ''.
	 * @return array<string, mixed>
	 */
	private function group_view( OptionGroup $group, WC_Product $product, mixed $chosen, string $error ): array {
		$view = array(
			'id'       => $group->id,
			'label'    => $group->label,
			'kind'     => $group->kind,
			'required' => $group->required,
			'error'    => $error,
			'hint'     => '',
		);
		if ( OptionGroup::TEXT === $group->kind ) {
			return $view + array(
				'control'    => 'text',
				'value'      => is_string( $chosen ) ? (string) Values::text( $chosen ) : '',
				'max_length' => $group->max_length,
			) + self::price_view( $product, $group->price );
		}
		$ids     = array_map( 'strval', is_array( $chosen ) ? $chosen : ( null === $chosen || '' === $chosen ? array() : array( $chosen ) ) );
		$options = array_map(
			static fn( Option $option ): array => array(
				'id'      => $option->id,
				'name'    => $option->name,
				'checked' => in_array( (string) $option->id, $ids, true ),
			) + self::price_view( $product, $option->price ),
			$group->active_options()
		);
		if ( OptionGroup::MULTIPLE === $group->kind ) {
			return array( 'hint' => self::hint( $group ) ) + $view + array(
				'control' => 'checkbox',
				'options' => $options,
				'max'     => $group->max_select,
			);
		}
		return $view + array(
			'control' => count( $options ) > self::RADIO_MAX ? 'select' : 'radio',
			'options' => $options,
		);
	}

	/**
	 * A price as the page shows it: the amount for the script, and the words beside the choice.
	 *
	 * @param WC_Product $product Product shown (its tax class decides how the price is displayed).
	 * @param string     $price   What the choice adds to one unit.
	 * @return array{amount: string, price_html: string, price_text: string}
	 */
	private static function price_view( WC_Product $product, string $price ): array {
		if ( Amount::is_zero( $price ) ) {
			return array(
				'amount'     => '0',
				'price_html' => '',
				'price_text' => '',
			);
		}
		$amount = self::amount( $product, $price );
		$html   = wc_price( (float) $amount );
		return array(
			'amount'     => $amount,
			/* translators: %s: a price added to the product's price, e.g. £2.50. */
			'price_html' => sprintf( __( '+%s', 'logicweft-bakery' ), $html ),
			/* translators: %s: a price added to the product's price, e.g. £2.50. */
			'price_text' => sprintf( __( '+%s', 'logicweft-bakery' ), html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
		);
	}

	/**
	 * A price as the shop displays prices (with or without tax, by the shop's setting), with the shop's decimals.
	 * For display only: the cart adds the stored prices exactly.
	 *
	 * @param WC_Product $product Product shown.
	 * @param string     $price   Price as entered.
	 */
	private static function amount( WC_Product $product, string $price ): string {
		return (string) wc_format_decimal( wc_get_price_to_display( $product, array( 'price' => (float) $price ) ), wc_get_price_decimals() );
	}

	/**
	 * How many options a multiple-choice group takes, in words; '' when any number will do.
	 *
	 * @param OptionGroup $group Group.
	 */
	private static function hint( OptionGroup $group ): string {
		$min = $group->min_select;
		$max = $group->max_select;
		if ( $min > 0 && $max === $min ) {
			/* translators: %d: number of options. */
			return sprintf( _n( 'Choose %d.', 'Choose %d.', $min, 'logicweft-bakery' ), $min );
		}
		if ( $min > 0 && $max > 0 ) {
			/* translators: 1: fewest options, 2: most options. */
			return sprintf( __( 'Choose %1$d to %2$d.', 'logicweft-bakery' ), $min, $max );
		}
		if ( $min > 0 ) {
			/* translators: %d: number of options. */
			return sprintf( _n( 'Choose at least %d.', 'Choose at least %d.', $min, 'logicweft-bakery' ), $min );
		}
		if ( $max > 0 ) {
			/* translators: %d: number of options. */
			return sprintf( _n( 'Choose up to %d.', 'Choose up to %d.', $max, 'logicweft-bakery' ), $max );
		}
		return '';
	}

	/**
	 * Whether a product's list button must lead to its page: a simple product with a required option. (A variable
	 * product's button leads there already.)
	 *
	 * @param WC_Product $product Product.
	 */
	private function needs_page( WC_Product $product ): bool {
		return $product->is_type( 'simple' ) && $this->pricing->requires_choice( $product );
	}

	/**
	 * Enqueues apps/product through the asset layer; calling it again changes nothing.
	 */
	private function enqueue(): void {
		if ( null === $this->assets ) {
			$this->assets = new Assets( 'lwbakery', LWBAKERY_VERSION, new ViteManifest( plugin_dir_path( LWBAKERY_FILE ) . 'assets/', plugin_dir_url( LWBAKERY_FILE ) . 'assets/' ) );
		}
		$this->assets->app( 'product', 'src/main.ts' );
	}
}
