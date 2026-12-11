<?php
/**
 * The Bakery tab of the product editor.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Catalog;

use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Options\Admin\Screens;
use LogicWeft\Bakery\Options\OptionGroupRepository;
use LogicWeft\Bakery\Settings\Settings;
use WC_Product;
use WP_Post;

/**
 * A "Bakery" tab in the product data box of simple and variable products, for users who may manage options
 * (`lwbakery_manage_options`): made to order, the notice the product needs, its daily limit and the option groups
 * its page shows, in order. The rule is saved while WooCommerce saves the product
 * (`woocommerce_admin_process_product_object`, which WooCommerce fires after it has checked the product form's
 * nonce and that the user may edit the product) as the product meta of Domain\ProductMeta, through `WC_Product`.
 * The tab carries its own nonce as well, so nothing is saved from a form that did not show the tab.
 */
final class ProductTab {

	public const NONCE_ACTION = 'lwbakery_product_rule';
	public const NONCE_FIELD  = 'lwbakery_product_rule_nonce';

	public const TAB    = 'lwbakery';
	public const TARGET = 'lwbakery_product_data';

	/**
	 * Hooks the product editor.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_product_data_tabs', array( self::class, 'tabs' ) );
		add_action( 'woocommerce_product_data_panels', array( self::class, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
	}

	/**
	 * On the product editor: lets the chosen option groups be dragged into order. WooCommerce makes only its search
	 * fields sortable, so the same few lines run for this field (jQuery UI Sortable on the chosen items; after a
	 * drop the select's options are put in the shown order, which is the order the form posts).
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'product' !== $screen->id || ! wp_script_is( 'wc-enhanced-select', 'registered' ) || ! current_user_can( Roles::CAP_MANAGE_OPTIONS ) ) {
			return;
		}
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_add_inline_script(
			'wc-enhanced-select',
			'jQuery( function ( $ ) {'
			. 'var $select = $( "#lwbakery_option_groups" );'
			. 'function sortable() {'
			. 'var $list = $select.next( ".select2-container" ).find( "ul.select2-selection__rendered" );'
			. 'if ( ! $select.length || ! $.fn.sortable || ! $list.length || $list.hasClass( "ui-sortable" ) ) { return; }'
			. '$list.sortable( { placeholder: "ui-state-highlight select2-selection__choice", forcePlaceholderSize: true, items: "li:not(.select2-search__field)", tolerance: "pointer", stop: function () {'
			. '$( $list.find( ".select2-selection__choice" ).get().reverse() ).each( function () {'
			. 'var data = $( this ).data( "data" );'
			. 'if ( data ) { $select.prepend( $select.find( "option" ).filter( function () { return this.value === String( data.id ); } ).first() ); }'
			. '} );'
			. '} } );'
			. '}'
			. 'sortable();'
			. '$( document.body ).on( "wc-enhanced-select-init", sortable );'
			. '} );'
		);
	}

	/**
	 * Adds the tab.
	 *
	 * @param array<string, array<string, mixed>>|mixed $tabs Product data tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function tabs( $tabs ): array {
		$tabs = (array) $tabs;
		if ( current_user_can( Roles::CAP_MANAGE_OPTIONS ) ) {
			$tabs[ self::TAB ] = array(
				'label'    => __( 'Bakery', 'logicweft-bakery' ),
				'target'   => self::TARGET,
				'class'    => array( 'show_if_simple', 'show_if_variable' ),
				'priority' => 65,
			);
		}
		return $tabs;
	}

	/**
	 * Prints the tab's fields.
	 */
	public static function panel(): void {
		global $post;
		if ( ! current_user_can( Roles::CAP_MANAGE_OPTIONS ) || ! $post instanceof WP_Post ) {
			return;
		}
		$product = wc_get_product( $post->ID );
		$rule    = $product instanceof WC_Product ? ProductRule::of( $product ) : new ProductRule( (int) $post->ID );

		[ $notice, $unit ]      = ProductRuleInput::notice( $rule->notice_minutes );
		[ $usual, $usual_unit ] = ProductRuleInput::notice( (int) Settings::get( Settings::DEFAULT_NOTICE_MINUTES ) );

		echo '<div id="' . esc_attr( self::TARGET ) . '" class="panel woocommerce_options_panel hidden">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );

		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			array(
				'id'          => 'lwbakery_made_to_order',
				'label'       => __( 'Made to order', 'logicweft-bakery' ),
				'description' => __( 'Customers choose a pickup or delivery date for this product at checkout.', 'logicweft-bakery' ),
				'value'       => $rule->made_to_order ? 'yes' : 'no',
				'cbvalue'     => 'yes',
			)
		);
		echo '<p class="form-field lwbakery_notice_field"><label for="lwbakery_notice_value">' . esc_html__( 'Notice needed', 'logicweft-bakery' ) . '</label>';
		echo '<input type="number" class="short" style="width:6em" id="lwbakery_notice_value" name="lwbakery_notice_value" min="0" max="1440" step="1" value="' . esc_attr( (string) $notice ) . '" /> ';
		echo '<label for="lwbakery_notice_unit" class="screen-reader-text">' . esc_html__( 'Unit of the notice', 'logicweft-bakery' ) . '</label>';
		echo '<select id="lwbakery_notice_unit" name="lwbakery_notice_unit" style="width:auto;float:none">';
		echo '<option value="' . esc_attr( ProductRuleInput::HOURS ) . '"' . selected( $unit, ProductRuleInput::HOURS, false ) . '>' . esc_html__( 'hours', 'logicweft-bakery' ) . '</option>';
		echo '<option value="' . esc_attr( ProductRuleInput::DAYS ) . '"' . selected( $unit, ProductRuleInput::DAYS, false ) . '>' . esc_html__( 'days', 'logicweft-bakery' ) . '</option>';
		echo '</select> <span class="description">';
		echo esc_html(
			sprintf(
				/* translators: %s: the store's usual notice, e.g. "48 hours" or "2 days". */
				__( 'Up to 60 days. 0 uses the bakery’s usual notice (%s).', 'logicweft-bakery' ),
				self::notice_words( $usual, $usual_unit )
			)
		);
		echo '</span></p>';
		woocommerce_wp_text_input(
			array(
				'id'                => 'lwbakery_daily_limit',
				'label'             => __( 'Daily limit', 'logicweft-bakery' ),
				'type'              => 'number',
				'value'             => (string) $rule->daily_limit,
				'custom_attributes' => array(
					'min'  => '0',
					'max'  => (string) ProductRule::MAX_DAILY_LIMIT,
					'step' => '1',
				),
				'desc_tip'          => true,
				'description'       => __( 'The most units of this product the bakery makes for one day. 0 means no limit of its own. Variations count together.', 'logicweft-bakery' ),
			)
		);
		echo '</div>';

		echo '<div class="options_group">';
		echo '<p class="form-field lwbakery_option_groups_field"><label for="lwbakery_option_groups">' . esc_html__( 'Option groups', 'logicweft-bakery' ) . '</label>';
		echo '<select id="lwbakery_option_groups" name="lwbakery_option_groups[]" class="wc-enhanced-select" multiple="multiple" style="width:100%" data-placeholder="' . esc_attr__( 'Choose option groups', 'logicweft-bakery' ) . '">';
		foreach ( self::choices( $rule->option_group_ids ) as $choice ) {
			echo '<option value="' . esc_attr( (string) $choice['id'] ) . '"' . selected( $choice['selected'], true, false ) . '>' . esc_html( $choice['label'] ) . '</option>';
		}
		echo '</select> <span class="description" style="display:block;clear:both;margin:6px 0 0">';
		echo esc_html__( 'The product page asks for these, in this order. Drag to change the order.', 'logicweft-bakery' );
		if ( current_user_can( Screens::screens()['option-groups'][2] ) ) {
			echo ' <a href="' . esc_url( Screens::url( 'option-groups' ) ) . '">' . esc_html__( 'Manage option groups', 'logicweft-bakery' ) . '</a>';
		}
		echo '</span></p>';
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Saves the rule onto the product WooCommerce is about to save.
	 *
	 * @param WC_Product|mixed $product The product being saved.
	 */
	public static function save( $product ): void {
		if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || false === wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		if ( ! current_user_can( Roles::CAP_MANAGE_OPTIONS ) ) {
			return;
		}
		$rule = ProductRuleInput::rule(
			(int) $product->get_id(),
			array(
				'made_to_order' => isset( $_POST['lwbakery_made_to_order'] ) ? sanitize_key( wp_unslash( $_POST['lwbakery_made_to_order'] ) ) : '',
				'notice_value'  => isset( $_POST['lwbakery_notice_value'] ) ? sanitize_text_field( wp_unslash( $_POST['lwbakery_notice_value'] ) ) : '0',
				'notice_unit'   => isset( $_POST['lwbakery_notice_unit'] ) ? sanitize_key( wp_unslash( $_POST['lwbakery_notice_unit'] ) ) : ProductRuleInput::HOURS,
				'daily_limit'   => isset( $_POST['lwbakery_daily_limit'] ) ? sanitize_text_field( wp_unslash( $_POST['lwbakery_daily_limit'] ) ) : '0',
				'option_groups' => isset( $_POST['lwbakery_option_groups'] ) && is_array( $_POST['lwbakery_option_groups'] ) ? array_map( 'absint', wp_unslash( $_POST['lwbakery_option_groups'] ) ) : array(),
			)
		);
		foreach ( $rule->to_meta() as $key => $value ) {
			$product->update_meta_data( $key, $value );
		}
	}

	/**
	 * The groups the select offers: the product's own first, in its order, then the others by their sort order.
	 * An inactive group says so; the product page leaves it out until it is active again.
	 *
	 * @param int[] $selected The product's group ids, in order.
	 * @return array<int, array{id: int, label: string, selected: bool}>
	 */
	public static function choices( array $selected ): array {
		$groups = array();
		foreach ( ( new OptionGroupRepository() )->all() as $group ) {
			$groups[ $group->id ] = $group;
		}
		$choices = array();
		foreach ( array_merge( $selected, array_keys( $groups ) ) as $id ) {
			if ( isset( $groups[ $id ] ) && ! isset( $choices[ $id ] ) ) {
				$choices[ $id ] = array(
					'id'       => $id,
					'label'    => self::group_label( $groups[ $id ] ),
					'selected' => in_array( $id, $selected, true ),
				);
			}
		}
		return array_values( $choices );
	}

	/**
	 * A group's name for staff, with a note when it is switched off.
	 *
	 * @param OptionGroup $group Group.
	 */
	private static function group_label( OptionGroup $group ): string {
		/* translators: %s: option group name. */
		return $group->active ? $group->name : sprintf( __( '%s (inactive)', 'logicweft-bakery' ), $group->name );
	}

	/**
	 * A notice in words: "48 hours", "2 days".
	 *
	 * @param int    $value Number.
	 * @param string $unit  `hours` or `days`.
	 */
	private static function notice_words( int $value, string $unit ): string {
		if ( ProductRuleInput::DAYS === $unit ) {
			/* translators: %d: number of days. */
			return sprintf( _n( '%d day', '%d days', $value, 'logicweft-bakery' ), $value );
		}
		/* translators: %d: number of hours. */
		return sprintf( _n( '%d hour', '%d hours', $value, 'logicweft-bakery' ), $value );
	}
}
