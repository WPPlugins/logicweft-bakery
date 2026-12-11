<?php
/**
 * Options on cart lines and order lines.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Domain\Amount;
use LogicWeft\Bakery\Domain\OptionPricing;
use LogicWeft\Bakery\Domain\OptionSelection;
use LogicWeft\Bakery\Domain\OrderMeta;
use WC_Cart;
use WC_Order_Item_Product;
use WC_Product;
use WeakMap;
use WP_Error;

/**
 * Carries a customer's choices from the product page to the order, for the classic pages and for the Store API
 * alike (Plattivo's cart item data is the model):
 *
 * - `woocommerce_add_to_cart_validation` refuses a selection the product's groups do not allow, with a sentence per
 *   group;
 * - `woocommerce_add_cart_item_data` keeps the selection on the line as `lwbakery_options` (`input`: group id =>
 *   option id, option ids or text), so two different cakes are two cart lines and the same cake twice is one;
 * - `woocommerce_before_calculate_totals` works the selection out again from the groups and prices as they are now
 *   (Options\Pricing) and sets the line's unit price to the product's price plus the options, every time totals
 *   are calculated; `woocommerce_cart_loaded_from_session` does the same on requests that only show the cart (the
 *   mini cart), where WooCommerce reuses the stored totals;
 * - `woocommerce_order_again_cart_item_data` hands "Order again" the choices of the earlier order, checked and
 *   priced as they are now;
 * - `woocommerce_check_cart_items` and `woocommerce_store_api_cart_errors` stop the checkout while a line's
 *   selection no longer fits its groups (an option switched off, a group that became required);
 * - `woocommerce_checkout_create_order_line_item` (the classic checkout and the Store API both create order lines
 *   through `WC_Checkout::create_order_line_items()`) writes the snapshot `_lwbakery_options` and one visible meta
 *   row per group.
 *
 * Typed text is plain text: it is escaped wherever this class hands it to WooCommerce for display.
 */
final class CartOptions {

	/**
	 * Cart item data key: `{ input, rows?, extra?, errors? }`.
	 */
	public const KEY = 'lwbakery_options';

	/**
	 * The last selection add-to-cart refused in this request, for the product page to show again.
	 *
	 * @var array{product_id: int, raw: array<int|string, mixed>, errors: array<int, string>}|null
	 */
	private ?array $refused = null;

	/**
	 * Prices this class set on cart products in this request: product => its own price and the price set.
	 *
	 * @var WeakMap<WC_Product, array{base: string, set: string}>
	 */
	private WeakMap $applied;

	/**
	 * Creates the integration.
	 *
	 * @param Pricing $pricing The pricing service.
	 */
	public function __construct( private readonly Pricing $pricing ) {
		$this->applied = new WeakMap();
	}

	/**
	 * Hooks WooCommerce.
	 */
	public function register(): void {
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), 10, 6 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 3 );
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'reprice' ), 20 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'reprice' ), 20 );
		add_filter( 'woocommerce_order_again_cart_item_data', array( $this, 'order_again' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart' ) );
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'store_api_errors' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_line_item' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hidden_meta' ) );
		add_filter( 'woocommerce_order_item_display_meta_value', array( $this, 'display_meta_value' ), 10, 3 );
	}

	/**
	 * Refuses an add to cart whose selection the product's groups do not allow.
	 *
	 * @param bool|mixed                $passed         Passed so far.
	 * @param int|string                $product_id     Product.
	 * @param int|string                $quantity       Quantity.
	 * @param int|string                $variation_id   Variation.
	 * @param array<string, mixed>|null $variations     Attributes.
	 * @param array<string, mixed>|null $cart_item_data Cart item data, when the caller has any (the Store API).
	 */
	public function validate( $passed, $product_id, $quantity = 1, $variation_id = 0, $variations = null, $cart_item_data = null ): bool {
		unset( $quantity, $variations );
		if ( ! $passed ) {
			return false;
		}
		$product = wc_get_product( (int) $variation_id > 0 ? (int) $variation_id : (int) $product_id );
		if ( ! $product instanceof WC_Product ) {
			return true;
		}
		$groups = $this->pricing->groups( $product );
		if ( array() === $groups ) {
			return true;
		}
		$raw = self::raw( is_array( $cart_item_data ) ? ( $cart_item_data[ self::KEY ] ?? null ) : null );
		if ( false === $raw ) {
			wc_add_notice( esc_html__( 'Your session expired. Reload the page and choose your options again.', 'logicweft-bakery' ), 'error' );
			return false;
		}
		[ $selection, $errors ] = OptionPricing::price( $groups, $raw );
		if ( null !== $selection ) {
			return true;
		}
		foreach ( Messages::for_errors( $groups, $errors ) as $message ) {
			wc_add_notice( esc_html( $message ), 'error' );
		}
		$this->refused = array(
			'product_id' => (int) $product_id,
			'raw'        => $raw,
			'errors'     => $errors,
		);
		return false;
	}

	/**
	 * Keeps the selection on the cart line.
	 *
	 * @param array<string, mixed>|mixed $data         Cart item data.
	 * @param int|string                 $product_id   Product.
	 * @param int|string                 $variation_id Variation.
	 * @return array<string, mixed>
	 */
	public function add_cart_item_data( $data, $product_id, $variation_id = 0 ): array {
		$data  = (array) $data;
		$given = $data[ self::KEY ] ?? null;
		unset( $data[ self::KEY ] );

		$product = wc_get_product( (int) $variation_id > 0 ? (int) $variation_id : (int) $product_id );
		if ( ! $product instanceof WC_Product ) {
			return $data;
		}
		$groups = $this->pricing->groups( $product );
		if ( array() === $groups ) {
			return $data;
		}
		$raw = self::raw( $given );
		if ( false === $raw ) {
			return $data;
		}
		[ $selection ] = OptionPricing::price( $groups, $raw );
		if ( null === $selection ) {
			// The validation step refuses this add where there is one. A line added past it keeps what was asked,
			// so the cart and the checkout can say what is wrong with it.
			$data[ self::KEY ] = array( 'input' => $raw );
		} elseif ( ! $selection->is_empty() ) {
			$data[ self::KEY ] = array( 'input' => Pricing::input( $selection ) );
		}
		return $data;
	}

	/**
	 * "Order again": the choices of the earlier order line become the new line's selection. They go through the
	 * same validation and pricing as any other, so an option that is gone refuses that line.
	 *
	 * @param array<string, mixed>|mixed  $data Cart item data.
	 * @param WC_Order_Item_Product|mixed $item The earlier order line.
	 * @return array<string, mixed>
	 */
	public function order_again( $data, $item = null ): array {
		$data = (array) $data;
		if ( $item instanceof WC_Order_Item_Product ) {
			$selection = OptionSelection::from_item( $item );
			if ( ! $selection->is_empty() ) {
				$data[ self::KEY ] = array( 'input' => Pricing::input( $selection ) );
			}
		}
		return $data;
	}

	/**
	 * Works every line's selection out again and sets its unit price: the product's own price plus its options at
	 * their current prices. A line whose selection no longer fits keeps the price it last had and is flagged.
	 *
	 * @param WC_Cart|mixed $cart Cart.
	 */
	public function reprice( $cart ): void {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		foreach ( $cart->cart_contents as $key => $item ) {
			$product = $item['data'] ?? null;
			$stored  = is_array( $item[ self::KEY ] ?? null ) ? $item[ self::KEY ] : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$groups = $this->pricing->groups( $product );
			if ( null === $stored && array() === $groups ) {
				continue;
			}
			$input                  = is_array( $stored['input'] ?? null ) ? $stored['input'] : array();
			[ $selection, $errors ] = OptionPricing::price( $groups, $input );
			if ( null === $selection ) {
				$extra                                    = Amount::of( $stored['extra'] ?? '0' );
				$cart->cart_contents[ $key ][ self::KEY ] = array(
					'input'  => $input,
					'rows'   => is_array( $stored['rows'] ?? null ) ? $stored['rows'] : array(),
					'extra'  => $extra,
					'errors' => $errors,
				);
			} else {
				$extra = $selection->extra();
				if ( null === $stored && $selection->is_empty() ) {
					continue;
				}
				$cart->cart_contents[ $key ][ self::KEY ] = array(
					'input' => $input,
					'rows'  => $selection->rows(),
					'extra' => $extra,
				);
			}
			$this->set_price( $product, $extra );
		}
	}

	/**
	 * Shows the choices under the line in the cart and at checkout (classic templates and the blocks).
	 *
	 * @param array<int, array<string, mixed>>|mixed $item_data Item data.
	 * @param array<string, mixed>|mixed             $cart_item Cart item.
	 * @return array<int, array<string, mixed>>
	 */
	public function item_data( $item_data, $cart_item ): array {
		$item_data = (array) $item_data;
		$rows      = is_array( $cart_item ) ? ( $cart_item[ self::KEY ]['rows'] ?? null ) : null;
		if ( ! is_array( $rows ) ) {
			return $item_data;
		}
		foreach ( ( new OptionSelection( $rows ) )->display_rows() as [ $label, $value ] ) {
			// WooCommerce prints the value as HTML, so the plain text is escaped here.
			$item_data[] = array(
				'key'     => $label,
				'value'   => esc_html( $value ),
				'display' => esc_html( $value ),
			);
		}
		return $item_data;
	}

	/**
	 * Classic cart and checkout: a notice for every line that cannot be ordered as it is, which stops the checkout.
	 */
	public function check_cart(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart instanceof WC_Cart ) {
			return;
		}
		foreach ( $this->problems( WC()->cart ) as $problem ) {
			wc_add_notice( esc_html( $problem ), 'error' );
		}
	}

	/**
	 * Store API (the Cart and Checkout blocks): the same problems as errors, which stop the checkout.
	 *
	 * @param WP_Error|mixed $errors Errors to add to.
	 * @param WC_Cart|mixed  $cart   Cart.
	 */
	public function store_api_errors( $errors, $cart ): void {
		if ( ! $errors instanceof WP_Error || ! $cart instanceof WC_Cart ) {
			return;
		}
		foreach ( $this->problems( $cart ) as $problem ) {
			$errors->add( 'lwbakery_options_invalid', esc_html( $problem ) );
		}
	}

	/**
	 * Why lines of a cart cannot be ordered as they are: one sentence per line, empty when all can. Checked against
	 * the groups as they are now, not against what the line remembers.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return string[] Plain text.
	 */
	public function problems( WC_Cart $cart ): array {
		$problems = array();
		foreach ( $cart->get_cart() as $item ) {
			$product = $item['data'] ?? null;
			$stored  = is_array( $item[ self::KEY ] ?? null ) ? $item[ self::KEY ] : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$groups = $this->pricing->groups( $product );
			if ( null === $stored && array() === $groups ) {
				continue;
			}
			[ $selection, $errors ] = OptionPricing::price( $groups, is_array( $stored['input'] ?? null ) ? $stored['input'] : array() );
			if ( null !== $selection ) {
				continue;
			}
			$messages   = array_values( Messages::for_errors( $groups, $errors ) );
			$problems[] = sprintf(
				/* translators: 1: product name, 2: what is wrong, a full sentence such as "Choose an option for “Flavour”." */
				__( '“%1$s” cannot be ordered as it is in your cart. %2$s Remove it and add it again from its page.', 'logicweft-bakery' ),
				$product->get_name(),
				$messages[0] ?? ''
			);
		}
		return $problems;
	}

	/**
	 * Writes the selection on the order line: the snapshot and one visible row per group.
	 *
	 * @param WC_Order_Item_Product|mixed $item          Order line.
	 * @param string|mixed                $cart_item_key Cart key.
	 * @param array<string, mixed>|mixed  $values        Cart item.
	 */
	public function order_line_item( $item, $cart_item_key, $values ): void {
		unset( $cart_item_key );
		$stored = is_array( $values ) && is_array( $values[ self::KEY ] ?? null ) ? $values[ self::KEY ] : null;
		if ( ! $item instanceof WC_Order_Item_Product || null === $stored ) {
			return;
		}
		// The rows were worked out when this request calculated the cart's totals, so they match the line's price.
		if ( is_array( $stored['rows'] ?? null ) ) {
			$selection = new OptionSelection( $stored['rows'] );
		} else {
			$product   = $values['data'] ?? null;
			$selection = $product instanceof WC_Product ? $this->pricing->price( $product, is_array( $stored['input'] ?? null ) ? $stored['input'] : array() )[0] : null;
		}
		if ( null === $selection || $selection->is_empty() ) {
			return;
		}
		$item->add_meta_data( OrderMeta::ITEM_OPTIONS, $selection->to_meta(), true );
		foreach ( $selection->display_rows() as [ $label, $value ] ) {
			$item->add_meta_data( $label, $value );
		}
	}

	/**
	 * Keeps the snapshot out of the line's meta table in wp-admin, where the visible rows already say it.
	 *
	 * @param string[]|mixed $keys Hidden keys.
	 * @return string[]
	 */
	public function hidden_meta( $keys ): array {
		return array_values( array_unique( array_merge( (array) $keys, array( OrderMeta::ITEM_OPTIONS ) ) ) );
	}

	/**
	 * Prints a line's option rows as plain text wherever WooCommerce shows line meta (it would print them as HTML).
	 *
	 * @param string|mixed $display_value What WooCommerce would print.
	 * @param object|mixed $meta          The meta row.
	 * @param object|mixed $item          The order line.
	 * @return string|mixed
	 */
	public function display_meta_value( $display_value, $meta = null, $item = null ) {
		if ( ! $item instanceof WC_Order_Item_Product || ! is_object( $meta ) || ! isset( $meta->key, $meta->value ) || ! is_string( $meta->value ) ) {
			return $display_value;
		}
		foreach ( OptionSelection::from_item( $item )->display_rows() as [ $label, $value ] ) {
			// WooCommerce URL-decodes meta before it formats it; compare like with like.
			if ( rawurldecode( $label ) === (string) $meta->key && rawurldecode( $value ) === $meta->value ) {
				return esc_html( $value );
			}
		}
		return $display_value;
	}

	/**
	 * The selection add-to-cart refused in this request for a product, or null.
	 *
	 * @param int $product_id Product id (the parent's for a variation).
	 * @return array{raw: array<int|string, mixed>, errors: array<int, string>}|null
	 */
	public function refused( int $product_id ): ?array {
		if ( null === $this->refused || $this->refused['product_id'] !== $product_id ) {
			return null;
		}
		return array(
			'raw'    => $this->refused['raw'],
			'errors' => $this->refused['errors'],
		);
	}

	/**
	 * The raw selection of this request: what the product form posted, else what the caller passed as cart item
	 * data (`lwbakery_options` => `{ input }`), else nothing.
	 *
	 * @param mixed $given The `lwbakery_options` cart item data the caller passed, if any.
	 * @return array<int, string|string[]>|false False when the form's nonce is missing or has run out.
	 */
	private static function raw( $given ) {
		$posted = PostedSelection::read();
		if ( null !== $posted ) {
			return $posted;
		}
		return PostedSelection::clean( is_array( $given ) ? ( $given['input'] ?? null ) : null, false );
	}

	/**
	 * Sets a cart product's unit price to its own price plus the options. The product object lives for the whole
	 * request and totals may be calculated several times, so the product's own price is remembered: when the
	 * product still carries the price set here, the options are added to the remembered price, not to the sum.
	 *
	 * @param WC_Product $product The cart line's product.
	 * @param string     $extra   What the options add to one unit.
	 */
	private function set_price( WC_Product $product, string $extra ): void {
		$current = (string) $product->get_price( 'edit' );
		$applied = $this->applied[ $product ] ?? null;
		$base    = null !== $applied && $applied['set'] === $current ? $applied['base'] : $current;
		if ( null === $applied && Amount::is_zero( $extra ) ) {
			return;
		}
		$price = Pricing::unit_price( $base, $extra );
		if ( null === $price ) {
			return;
		}
		$product->set_price( $price );
		$this->applied[ $product ] = array(
			'base' => $base,
			'set'  => (string) $product->get_price( 'edit' ),
		);
	}
}
