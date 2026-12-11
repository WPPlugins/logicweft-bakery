<?php
/**
 * Bakery → Set up: the setup wizard screen.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Setup;

use LogicWeft\Bakery\Catalog\ProductRuleInput;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Options\Admin\Screens;
use LogicWeft\Bakery\Setup\Steps\StaffStep;
use Throwable;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupProgress;
use LogicWeft\Bakery\Vendor\WcOpsCore\Setup\SetupRefusal;

/**
 * Server-rendered wizard, as in LogicWeft Dispatch: the step list, one nonced form per step posting to admin-post
 * `lwbakery_setup` (save, skip, load the demo), and the readiness checks on the last step. Saving goes through the
 * shared library's Wizard; this class words its refusals.
 */
final class SetupPage {

	public const SLUG = 'lwbakery-setup';

	public const ACTION = 'lwbakery_setup';

	public const DONE = 'finished';

	private const STEP_NONCE = 'lwbakery_setup_step';

	private const NOTICE = 'lwbakery_setup_notice_';

	/**
	 * Hooks the page and its handler.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 15 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	/**
	 * Bakery → Set up.
	 */
	public static function menu(): void {
		add_submenu_page( Api::MENU_SLUG, __( 'Set up your bakery', 'logicweft-bakery' ), __( 'Set up', 'logicweft-bakery' ), Setup::CAPABILITY, self::SLUG, array( self::class, 'render' ), 1 );
	}

	/**
	 * The wizard's link, optionally at a step: a plain URL, so save() can redirect to it; escape it for HTML (D-419).
	 *
	 * @param string $step Step id, or empty for the first one still to do.
	 */
	public static function url( string $step = '' ): string {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return '' === $step ? $url : add_query_arg( '_wpnonce', wp_create_nonce( self::STEP_NONCE ), add_query_arg( 'step', $step, $url ) );
	}

	/**
	 * Compact rows on this screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function enqueue( $hook ): void {
		if ( ! is_string( $hook ) || ! str_ends_with( $hook, '_page_' . self::SLUG ) ) {
			return;
		}
		wp_register_style( 'lwbakery-setup', false, array(), LWBAKERY_VERSION );
		wp_enqueue_style( 'lwbakery-setup' );
		wp_add_inline_style( 'lwbakery-setup', '.lwbakery-setup .lwbakery-steps{display:flex;flex-wrap:wrap;gap:8px;margin:16px 0;padding:0;list-style:none}.lwbakery-setup .lwbakery-steps li{margin:0}.lwbakery-setup .lwbakery-steps a{display:inline-flex;align-items:center;min-height:32px;padding:0 12px;border:1px solid currentColor;border-radius:16px;text-decoration:none}.lwbakery-setup .lwbakery-steps a[aria-current=step]{font-weight:600;border-width:2px}.lwbakery-setup .widefat td,.lwbakery-setup .widefat th{vertical-align:middle}.lwbakery-setup .lwbakery-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:16px}.lwbakery-setup .lwbakery-card{max-width:900px}.lwbakery-setup fieldset label{display:inline-block;margin-block:4px;margin-inline-end:16px}' );
	}

	/**
	 * The step to show: the nonced `step` query, else the first one still to do.
	 */
	public static function current(): string {
		$ids  = array_keys( Setup::wizard()->steps()->all() );
		$step = '';
		if ( isset( $_GET['_wpnonce'], $_GET['step'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::STEP_NONCE ) ) {
			$step = sanitize_key( wp_unslash( $_GET['step'] ) );
		}
		if ( self::DONE === $step || in_array( $step, $ids, true ) ) {
			return $step;
		}
		if ( Setup::complete() ) {
			return self::DONE;
		}
		$progress = Setup::progress();
		foreach ( $ids as $id ) {
			if ( SetupProgress::TODO === $progress->state( $id ) ) {
				return $id;
			}
		}
		return Setup::FINAL_STEP;
	}

	/**
	 * Step labels; a step registered by other code shows its id until that code adds a label.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = array(
			'selling' => __( 'How you sell', 'logicweft-bakery' ),
			'methods' => __( 'Pickup and delivery', 'logicweft-bakery' ),
			'product' => __( 'First product', 'logicweft-bakery' ),
			'staff'   => __( 'Staff', 'logicweft-bakery' ),
			'demo'    => __( 'Demo bakery', 'logicweft-bakery' ),
			'finish'  => __( 'Finish', 'logicweft-bakery' ),
		);
		/**
		 * Labels of the setup steps in the wizard's step list.
		 *
		 * @since 1.0.0
		 * @param array<string, string> $labels Step id => label.
		 */
		$labels = (array) apply_filters( 'lwbakery_setup_labels', $labels ); // Hooks::SETUP_LABELS.
		$out    = array();
		foreach ( array_keys( Setup::wizard()->steps()->all() ) as $id ) {
			$out[ $id ] = is_string( $labels[ $id ] ?? null ) ? $labels[ $id ] : $id;
		}
		return $out;
	}

	/**
	 * Verifies the request and runs it; returns the step to go to and the notice. Separate from save() for tests.
	 *
	 * @return array{step: string, type: string, message: string}
	 */
	public static function handle(): array {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to set up the bakery.', 'logicweft-bakery' ), 403 );
		}
		$id     = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$intent = isset( $_POST['intent'] ) ? sanitize_key( wp_unslash( $_POST['intent'] ) ) : 'save';
		// Each leaf is sanitized here, then the wizard validates and types it by the step's own fields (Input).
		$raw    = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? map_deep( wp_unslash( $_POST['data'] ), 'sanitize_textarea_field' ) : array();
		$wizard = Setup::wizard();
		$step   = $wizard->steps()->get( $id );
		if ( null === $step ) {
			return self::notice( '', 'error', __( 'That step does not exist.', 'logicweft-bakery' ) );
		}
		$context = Setup::context( get_current_user_id() );
		try {
			$result = 'skip' === $intent ? $wizard->skip( $context->scope_id, $id ) : $wizard->save( $context, $id, $raw );
		} catch ( SetupRefusal $refusal ) {
			return self::notice( $id, 'error', self::refusal( $refusal ) );
		} catch ( Throwable ) {
			return self::notice( $id, 'error', 'demo' === $id ? __( 'The demo bakery could not be loaded, and nothing of it was kept. Try again.', 'logicweft-bakery' ) : __( 'That could not be saved. Try again.', 'logicweft-bakery' ) );
		}
		if ( $result['complete'] && Setup::FINAL_STEP === $id ) {
			return self::notice( self::DONE, 'success', __( 'Your bakery is set up.', 'logicweft-bakery' ) );
		}
		$yes     = array( '1', 'yes', 'on', 'true' );
		$remove  = in_array( $raw['remove'] ?? '', $yes, true );
		$load    = in_array( $raw['load'] ?? '', $yes, true );
		$message = match ( true ) {
			'skip' === $intent        => __( 'Step skipped. You can come back to it any time.', 'logicweft-bakery' ),
			'demo' === $id && $remove => __( 'Demo bakery removed.', 'logicweft-bakery' ),
			'demo' === $id && $load   => __( 'Demo bakery loaded: products, option groups, a closed day and orders for the next two weeks at every stage. Open the Operator App to try it.', 'logicweft-bakery' ),
			default                   => __( 'Saved.', 'logicweft-bakery' ),
		};
		return self::notice( 'demo' === $id && $remove ? 'demo' : self::next( $id ), 'success', $message );
	}

	/**
	 * Handles the admin-post request and goes to the next step.
	 */
	public static function save(): void {
		$result = self::handle();
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'type'    => $result['type'],
				'message' => $result['message'],
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::url( $result['step'] ) );
		exit;
	}

	/**
	 * Prints the wizard.
	 */
	public static function render(): void {
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			return;
		}
		$current = self::current();
		$state   = Setup::wizard()->get( Setup::context( get_current_user_id() )->scope_id );
		$labels  = self::labels();
		$values  = array();
		echo '<div class="wrap lwbakery-admin lwbakery-setup"><div class="lwbakery-card">';
		echo '<h1>' . esc_html__( 'Set up your bakery', 'logicweft-bakery' ) . '</h1>';
		echo '<p>' . esc_html__( 'A few minutes. You can change everything later under Bakery and in its settings.', 'logicweft-bakery' ) . '</p>';
		self::print_notice();
		echo '<nav aria-label="' . esc_attr__( 'Setup steps', 'logicweft-bakery' ) . '"><ol class="lwbakery-steps">';
		$number = 1;
		foreach ( $state['steps'] as $row ) {
			$values[ $row['id'] ] = $row['values'];
			$mark                 = match ( $row['state'] ) {
				SetupProgress::DONE    => ' ✓',
				SetupProgress::SKIPPED => ' –',
				default                => '',
			};
			printf(
				'<li><a href="%1$s"%2$s>%3$s</a></li>',
				esc_url( self::url( $row['id'] ) ),
				$current === $row['id'] ? ' aria-current="step"' : '',
				esc_html( $number . ' ' . ( $labels[ $row['id'] ] ?? $row['id'] ) . $mark )
			);
			++$number;
		}
		echo '</ol></nav>';

		if ( self::DONE === $current ) {
			self::render_done( $values[ Setup::FINAL_STEP ] ?? array() );
			echo '</div></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="step" value="' . esc_attr( $current ) . '">';
		$step_values = $values[ $current ] ?? array();
		switch ( $current ) {
			case 'selling':
				self::render_selling( $step_values );
				break;
			case 'methods':
				self::render_methods( $step_values );
				break;
			case 'product':
				self::render_product( $step_values );
				break;
			case 'staff':
				self::render_staff( $step_values );
				break;
			case 'demo':
				self::render_demo( $step_values );
				break;
			case Setup::FINAL_STEP:
				self::render_finish();
				break;
			default:
				/**
				 * Prints the fields of a step registered through `lwbakery_setup_steps`, named `data[...]`, inside the
				 * wizard's form.
				 *
				 * @since 1.0.0
				 * @param string               $step   Step id.
				 * @param array<string, mixed> $values The step's current values.
				 */
				do_action( 'lwbakery_setup_render_step', $current, $step_values ); // Hooks::SETUP_RENDER_STEP.
		}
		self::render_actions( $current, $state );
		echo '</form></div></div>';
	}

	/**
	 * How many of the wizard's steps are done or skipped, and how many there are.
	 *
	 * @return array{0: int, 1: int}
	 */
	public static function progress(): array {
		$progress = Setup::progress();
		$ids      = array_keys( Setup::wizard()->steps()->all() );
		$done     = count( array_filter( $ids, static fn( string $id ): bool => SetupProgress::TODO !== $progress->state( $id ) ) );
		return array( $done, count( $ids ) );
	}

	/**
	 * The readiness checks, worded.
	 *
	 * @param bool $own_only Only the bakery's checks and the permalinks (the Overview panel).
	 */
	public static function render_readiness( bool $own_only ): void {
		$words = array(
			'woocommerce'   => __( 'WooCommerce version', 'logicweft-bakery' ),
			'wordpress'     => __( 'WordPress version', 'logicweft-bakery' ),
			'php'           => __( 'PHP version', 'logicweft-bakery' ),
			'hpos'          => __( 'Order storage', 'logicweft-bakery' ),
			'checkout'      => __( 'Checkout type', 'logicweft-bakery' ),
			'theme'         => __( 'Theme', 'logicweft-bakery' ),
			'permalinks'    => __( 'Pretty permalinks (the Operator App needs them)', 'logicweft-bakery' ),
			'coming_soon'   => __( 'Shop visible to visitors', 'logicweft-bakery' ),
			'checkout_page' => __( 'WooCommerce checkout page', 'logicweft-bakery' ),
			'products'      => __( 'A made-to-order product', 'logicweft-bakery' ),
			'shipping'      => __( 'Shipping methods', 'logicweft-bakery' ),
		);
		$info  = array(
			'posts'    => __( 'WordPress posts (supported)', 'logicweft-bakery' ),
			'hpos'     => __( 'High-performance order storage (supported)', 'logicweft-bakery' ),
			'block'    => __( 'Block', 'logicweft-bakery' ),
			'classic'  => __( 'Classic', 'logicweft-bakery' ),
			'both'     => __( 'Pickup and delivery', 'logicweft-bakery' ),
			'pickup'   => __( 'Pickup only', 'logicweft-bakery' ),
			'delivery' => __( 'Delivery only', 'logicweft-bakery' ),
			'none'     => __( 'None: every order is collected at the bakery', 'logicweft-bakery' ),
		);
		$shown = array( 'permalinks', 'checkout_page', 'products', 'shipping', 'hpos' );
		$own   = array( 'checkout_page', 'products' );
		echo '<table class="widefat striped" style="max-width:640px;margin-bottom:16px"><caption class="screen-reader-text">' . esc_html__( 'Site checks', 'logicweft-bakery' ) . '</caption><tbody>';
		foreach ( Setup::readiness()->checks() as $check ) {
			if ( $own_only && ! in_array( $check['id'], $shown, true ) ) {
				continue;
			}
			if ( true === $check['ok'] ) {
				$result = __( 'Ready', 'logicweft-bakery' );
			} elseif ( false === $check['ok'] ) {
				$result = in_array( $check['id'], $own, true ) ? __( 'Not yet', 'logicweft-bakery' ) : __( 'Needs attention', 'logicweft-bakery' );
			} else {
				$value  = (string) ( array_values( $check['data'] )[0] ?? '' );
				$result = $info[ $value ] ?? $value;
			}
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $words[ $check['id'] ] ?? $check['id'] ), esc_html( $result ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * Notice, day start, open weekdays, days ahead and the bakery's daily limit.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_selling( array $values ): void {
		global $wp_locale;
		echo '<h2>' . esc_html__( 'How you sell', 'logicweft-bakery' ) . '</h2>';
		echo '<p>' . esc_html__( 'These decide which dates a customer can choose at checkout for a made-to-order product. Each product can have its own notice and its own daily limit later.', 'logicweft-bakery' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="lwbakery-notice">' . esc_html__( 'Usual notice', 'logicweft-bakery' ) . '</label></th><td>';
		self::notice_inputs( 'lwbakery-notice', (int) ( $values['notice_value'] ?? 48 ), (string) ( $values['notice_unit'] ?? ProductRuleInput::HOURS ) );
		echo '<p class="description">' . esc_html__( 'How long before the day an order must be placed. Up to 60 days.', 'logicweft-bakery' ) . '</p></td></tr>';
		printf(
			'<tr><th scope="row"><label for="lwbakery-day-start">%1$s</label></th><td><input type="time" id="lwbakery-day-start" name="data[day_starts_at]" value="%2$s" required><p class="description">%3$s</p></td></tr>',
			esc_html__( 'The bakery\'s day starts at', 'logicweft-bakery' ),
			esc_attr( (string) ( $values['day_starts_at'] ?? '09:00' ) ),
			esc_html(
				sprintf(
					/* translators: %s: the site's time zone, e.g. Europe/London. */
					__( 'The notice is counted back from this time on the day the order is due. Times follow your site\'s time zone (%s).', 'logicweft-bakery' ),
					(string) ( $values['timezone'] ?? '' )
				)
			)
		);
		$open = array_map( 'intval', (array) ( $values['open_weekdays'] ?? array() ) );
		echo '<tr><th scope="row">' . esc_html__( 'Open on', 'logicweft-bakery' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Days the bakery takes orders for', 'logicweft-bakery' ) . '</legend>';
		$first = max( 0, min( 6, (int) get_option( 'start_of_week', 1 ) ) );
		for ( $i = 0; $i < 7; $i++ ) {
			$day = ( $first + $i ) % 7;
			printf(
				'<label><input type="checkbox" name="data[open_weekdays][]" value="%1$d"%2$s> %3$s</label>',
				(int) $day,
				checked( in_array( $day, $open, true ), true, false ),
				esc_html( $wp_locale instanceof \WP_Locale ? (string) $wp_locale->get_weekday( $day ) : (string) $day )
			);
		}
		echo '<p class="description">' . esc_html__( 'Customers cannot choose a day you leave out. Holidays go under Bakery → Closed days.', 'logicweft-bakery' ) . '</p></fieldset></td></tr>';
		self::number_row( 'lwbakery-days-ahead', __( 'Days ahead customers can order', 'logicweft-bakery' ), 'days_ahead', (int) ( $values['days_ahead'] ?? 90 ), 1, 365 );
		self::number_row( 'lwbakery-daily-limit', __( 'Most units the bakery makes in a day', 'logicweft-bakery' ), 'daily_limit', (int) ( $values['daily_limit'] ?? 0 ), 0, 100000, __( 'Counts every made-to-order unit. 0 means no limit for the whole bakery.', 'logicweft-bakery' ) );
		echo '</tbody></table>';
	}

	/**
	 * The shop's shipping methods and the optional time windows.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_methods( array $values ): void {
		echo '<h2>' . esc_html__( 'Pickup and delivery', 'logicweft-bakery' ) . '</h2>';
		echo '<p>' . esc_html__( 'The customer chooses pickup or delivery as a WooCommerce shipping method, and the date picker then asks for a pickup date or a delivery date. Delivery areas and fees are your WooCommerce shipping zones. A shop with no shipping method at all treats every order as a pickup.', 'logicweft-bakery' ) . '</p>';
		if ( true === ( $values['dispatch'] ?? false ) ) {
			wp_admin_notice(
				esc_html__( 'LogicWeft Dispatch is active on this site too. Both plugins ask for a date at checkout, so customers are asked twice. Use one of them for the checkout date.', 'logicweft-bakery' ),
				array(
					'type'               => 'warning',
					'additional_classes' => array( 'inline' ),
				)
			);
		}
		$none = __( 'none yet', 'logicweft-bakery' );
		foreach (
			array(
				'pickup_methods'   => __( 'Pickup methods:', 'logicweft-bakery' ),
				'delivery_methods' => __( 'Delivery methods:', 'logicweft-bakery' ),
			) as $key => $label
		) {
			$names = array_map( 'strval', (array) ( $values[ $key ] ?? array() ) );
			echo '<p><strong>' . esc_html( $label ) . '</strong> ' . esc_html( array() === $names ? $none : implode( ', ', $names ) ) . '</p>';
		}
		printf(
			'<p><a href="%1$s">%2$s</a></p>',
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ),
			esc_html__( 'Open WooCommerce\'s shipping settings', 'logicweft-bakery' )
		);
		echo '<h3>' . esc_html__( 'Time windows (optional)', 'logicweft-bakery' ) . '</h3>';
		echo '<p>' . esc_html__( 'When a method has time windows, the customer also chooses one. One per line, like 10:00-12:00. Leave a box empty to ask for the date only.', 'logicweft-bakery' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach (
			array(
				'pickup_windows'   => __( 'Pickup times', 'logicweft-bakery' ),
				'delivery_windows' => __( 'Delivery times', 'logicweft-bakery' ),
			) as $key => $label
		) {
			printf(
				'<tr><th scope="row"><label for="lwbakery-%1$s">%2$s</label></th><td><textarea id="lwbakery-%1$s" class="code" rows="4" cols="24" name="data[%1$s]" placeholder="10:00-12:00">%3$s</textarea></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_textarea( implode( "\n", array_map( 'strval', (array) ( $values[ $key ] ?? array() ) ) ) )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * The first made-to-order product and the starter option groups.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_product( array $values ): void {
		echo '<h2>' . esc_html__( 'Your first made-to-order product', 'logicweft-bakery' ) . '</h2>';
		echo '<p>' . esc_html__( 'Customers choose a date at checkout only when their cart holds a made-to-order product. Choose one of your products to start with; the others are set up on the Bakery tab of each product.', 'logicweft-bakery' ) . '</p>';
		$count = (int) ( $values['made_to_order'] ?? 0 );
		if ( $count > 0 ) {
			/* translators: %d: number of products. */
			echo '<p><strong>' . esc_html( sprintf( _n( '%d product is made to order already.', '%d products are made to order already.', $count, 'logicweft-bakery' ), $count ) ) . '</strong></p>';
		}
		$products = (array) ( $values['products'] ?? array() );
		if ( ! current_user_can( Roles::CAP_MANAGE_OPTIONS ) ) {
			echo '<p>' . esc_html__( 'You are not allowed to change products\' bakery rules. Skip this step.', 'logicweft-bakery' ) . '</p>';
			return;
		}
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="lwbakery-product">' . esc_html__( 'Product', 'logicweft-bakery' ) . '</label></th><td>';
		if ( array() === $products ) {
			printf(
				'<input type="hidden" name="data[product_id]" value="0">%1$s <a href="%2$s">%3$s</a>',
				esc_html__( 'You have no products yet.', 'logicweft-bakery' ),
				esc_url( admin_url( 'post-new.php?post_type=product' ) ),
				esc_html__( 'Add a product', 'logicweft-bakery' )
			);
		} else {
			echo '<select id="lwbakery-product" name="data[product_id]"><option value="0">' . esc_html__( 'None for now', 'logicweft-bakery' ) . '</option>';
			foreach ( $products as $id => $name ) {
				echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( (string) $name ) . '</option>';
			}
			echo '</select>';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="lwbakery-product-notice">' . esc_html__( 'Notice it needs', 'logicweft-bakery' ) . '</label></th><td>';
		self::notice_inputs( 'lwbakery-product-notice', 0, ProductRuleInput::DAYS );
		$usual = ProductRuleInput::DAYS === ( $values['usual_unit'] ?? '' )
			/* translators: %d: number of days. */
			? sprintf( _n( '%d day', '%d days', (int) ( $values['usual_value'] ?? 0 ), 'logicweft-bakery' ), (int) ( $values['usual_value'] ?? 0 ) )
			/* translators: %d: number of hours. */
			: sprintf( _n( '%d hour', '%d hours', (int) ( $values['usual_value'] ?? 0 ), 'logicweft-bakery' ), (int) ( $values['usual_value'] ?? 0 ) );
		/* translators: %s: the bakery's usual notice, e.g. "48 hours" or "2 days". */
		echo '<p class="description">' . esc_html( sprintf( __( '0 uses the bakery\'s usual notice (%s).', 'logicweft-bakery' ), $usual ) ) . '</p></td></tr>';
		self::number_row( 'lwbakery-product-limit', __( 'Most of it you make in a day', 'logicweft-bakery' ), 'daily_limit', 0, 0, 100000, __( '0 means no limit of its own. Variations count together.', 'logicweft-bakery' ) );
		echo '</tbody></table>';
		echo '<h3>' . esc_html__( 'Cake options', 'logicweft-bakery' ) . '</h3>';
		$groups = (int) ( $values['groups'] ?? 0 );
		if ( $groups > 0 ) {
			/* translators: %d: number of option groups. */
			echo '<p>' . esc_html( sprintf( _n( 'You have %d option group.', 'You have %d option groups.', $groups, 'logicweft-bakery' ), $groups ) ) . '</p>';
		}
		printf(
			'<p><label><input type="checkbox" name="data[starter]" value="1"> %1$s</label></p><p class="description">%2$s</p>',
			esc_html__( 'Create three option groups to start from (Flavour, Filling, Message on the cake) and put them on the product chosen above', 'logicweft-bakery' ),
			esc_html__( 'None of them adds to the price. Rename them, change their choices and set prices under Bakery → Option groups.', 'logicweft-bakery' )
		);
	}

	/**
	 * Staff roles and the Operator App.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_staff( array $values ): void {
		echo '<h2>' . esc_html__( 'Your staff', 'logicweft-bakery' ) . '</h2>';
		printf(
			'<p>%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'Staff work from the Operator App on a tablet or phone: the bake list for each day, each order with its options and message, and the order\'s status. Its address:', 'logicweft-bakery' ),
			esc_url( (string) ( $values['app_url'] ?? '' ) ),
			esc_html( (string) ( $values['app_url'] ?? '' ) )
		);
		echo '<ul class="ul-disc">';
		echo '<li>' . esc_html__( 'Baker: sees the bake list and the orders, prints them and changes an order\'s status.', 'logicweft-bakery' ) . '</li>';
		echo '<li>' . esc_html__( 'Bakery manager: also moves orders to another date, manages option groups, product rules and closed days.', 'logicweft-bakery' ) . '</li>';
		echo '<li>' . esc_html__( 'Bakery owner: everything, including the settings. Administrators and shop managers can do everything too.', 'logicweft-bakery' ) . '</li>';
		echo '</ul>';
		echo '<p>' . esc_html__( 'Give existing users a role here; the role is added beside the ones they have. To add someone new, create their user first under Users → Add New, then come back.', 'logicweft-bakery' ) . '</p>';
		$staff = array_map( 'strval', array_values( (array) ( $values['staff'] ?? array() ) ) );
		if ( array() !== $staff ) {
			$shown = array_slice( $staff, 0, 12 );
			$more  = count( $staff ) - count( $shown );
			/* translators: %d: how many more. */
			$tail = $more > 0 ? ' ' . sprintf( _n( 'and %d more', 'and %d more', $more, 'logicweft-bakery' ), $more ) : '';
			echo '<p><strong>' . esc_html__( 'Staff already set up:', 'logicweft-bakery' ) . '</strong> ' . esc_html( implode( ', ', $shown ) . $tail ) . '</p>';
		}
		if ( ! current_user_can( 'promote_users' ) ) {
			echo '<p>' . esc_html__( 'Only an administrator can give users a role. Skip this step, or ask your administrator.', 'logicweft-bakery' ) . '</p>';
			return;
		}
		$labels = Roles::labels();
		$roles  = array();
		foreach ( StaffStep::ROLES as $role ) {
			$roles[ $role ] = $labels[ $role ] ?? $role;
		}
		$users = (array) ( $values['users'] ?? array() );
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'User', 'logicweft-bakery' ) . '</th><th scope="col">' . esc_html__( 'Role', 'logicweft-bakery' ) . '</th></tr></thead><tbody>';
		for ( $i = 0; $i < StaffStep::ROWS; $i++ ) {
			/* translators: %d: row number. */
			$row = sprintf( __( 'Person %d', 'logicweft-bakery' ), $i + 1 );
			echo '<tr><td>';
			self::select( sprintf( 'data[people][%d][user_id]', $i ), $users, 0, __( 'Choose a user', 'logicweft-bakery' ), $row . ' – ' . __( 'user', 'logicweft-bakery' ) );
			echo '</td><td>';
			self::select( sprintf( 'data[people][%d][role]', $i ), $roles, Roles::BAKER, null, $row . ' – ' . __( 'role', 'logicweft-bakery' ) );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The demo bakery.
	 *
	 * @param array<string, mixed> $values Demo status.
	 */
	private static function render_demo( array $values ): void {
		echo '<h2>' . esc_html__( 'Try it with a demo bakery', 'logicweft-bakery' ) . '</h2>';
		if ( true === ( $values['loaded'] ?? false ) ) {
			echo '<p>' . esc_html__( 'The demo bakery is loaded: its products, option groups, closed day and orders are on your site. Remove it before you take real orders; your own products, settings and orders stay.', 'logicweft-bakery' ) . '</p>';
			printf( '<p><label><input type="checkbox" name="data[remove]" value="1"> %s</label></p>', esc_html__( 'Remove the demo bakery, permanently', 'logicweft-bakery' ) );
			return;
		}
		echo '<p>' . esc_html__( 'Load a small demo bakery: a celebration cake in three sizes, a cupcake box and a loaf cake that are made to order, a sourdough loaf that is not, three option groups, one closed day, and about a dozen orders over the next two weeks at every stage, one with a message on the cake. It sends no email, and you can remove it in one step later; your own data stays.', 'logicweft-bakery' ) . '</p>';
		echo '<p>' . esc_html__( 'Loading takes up to a minute: keep this page open until the next step appears.', 'logicweft-bakery' ) . '</p>';
		printf( '<p><label><input type="checkbox" name="data[load]" value="1"> %s</label></p>', esc_html__( 'Load the demo bakery', 'logicweft-bakery' ) );
	}

	/**
	 * The last step: the checks.
	 */
	private static function render_finish(): void {
		echo '<h2>' . esc_html__( 'Check and finish', 'logicweft-bakery' ) . '</h2>';
		self::render_readiness( false );
		echo '<p>' . esc_html__( 'When the checkout page and a made-to-order product are ready, customers choose a date at checkout. Finish now and fix the rest later if you like.', 'logicweft-bakery' ) . '</p>';
	}

	/**
	 * The finished view.
	 *
	 * @param array<string, mixed> $values Finish values.
	 */
	private static function render_done( array $values ): void {
		echo '<h2>' . esc_html__( 'You are ready to take orders for a date', 'logicweft-bakery' ) . '</h2>';
		self::render_readiness( true );
		echo '<ul class="ul-disc">';
		if ( '' !== (string) ( $values['shop_url'] ?? '' ) ) {
			printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( (string) $values['shop_url'] ), esc_html__( 'Place a test order from your shop', 'logicweft-bakery' ) );
		}
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( (string) ( $values['app_url'] ?? '' ) ), esc_html__( 'Open the Operator App', 'logicweft-bakery' ) );
		foreach ( Screens::screens() as $id => $screen ) {
			if ( current_user_can( $screen[2] ) ) {
				printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( Screens::url( $id ) ), esc_html( $screen[1] ) );
			}
		}
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( admin_url( 'admin.php?page=' . Api::MENU_SLUG ) ), esc_html__( 'Go to the Bakery overview', 'logicweft-bakery' ) );
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( self::url( 'selling' ) ), esc_html__( 'Run the setup again', 'logicweft-bakery' ) );
		echo '</ul>';
	}

	/**
	 * A notice as a number and a unit (hours or days).
	 *
	 * @param string $id    Element id of the number.
	 * @param int    $value Number.
	 * @param string $unit  `hours` or `days`.
	 */
	private static function notice_inputs( string $id, int $value, string $unit ): void {
		printf( '<input type="number" class="small-text" id="%1$s" name="data[notice_value]" min="0" max="1440" step="1" value="%2$d" required> ', esc_attr( $id ), (int) $value );
		echo '<label for="' . esc_attr( $id ) . '-unit" class="screen-reader-text">' . esc_html__( 'Unit of the notice', 'logicweft-bakery' ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '-unit" name="data[notice_unit]">';
		echo '<option value="' . esc_attr( ProductRuleInput::HOURS ) . '"' . selected( $unit, ProductRuleInput::HOURS, false ) . '>' . esc_html__( 'hours', 'logicweft-bakery' ) . '</option>';
		echo '<option value="' . esc_attr( ProductRuleInput::DAYS ) . '"' . selected( $unit, ProductRuleInput::DAYS, false ) . '>' . esc_html__( 'days', 'logicweft-bakery' ) . '</option>';
		echo '</select>';
	}

	/**
	 * A number form-table row.
	 *
	 * @param string $id    Element id.
	 * @param string $label Label.
	 * @param string $key   Field name.
	 * @param int    $value Value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 * @param string $help  Help text.
	 */
	private static function number_row( string $id, string $label, string $key, int $value, int $min, int $max, string $help = '' ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="number" class="small-text" id="%1$s" name="data[%3$s]" min="%4$d" max="%5$d" value="%6$d">%7$s</td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $key ),
			(int) $min,
			(int) $max,
			(int) $value,
			'' === $help ? '' : '<p class="description">' . esc_html( $help ) . '</p>'
		);
	}

	/**
	 * A select.
	 *
	 * @param string                    $name     Field name.
	 * @param array<int|string, string> $options  Value => label.
	 * @param int|string                $selected Selected value.
	 * @param string|null               $none     Label of a "none" (0) option.
	 * @param string                    $label    Accessible label.
	 */
	private static function select( string $name, array $options, int|string $selected, ?string $none, string $label ): void {
		echo '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '">';
		if ( null !== $none ) {
			echo '<option value="0">' . esc_html( $none ) . '</option>';
		}
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( (string) $text ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Back, Skip, Save and continue.
	 *
	 * @param string               $current Step id.
	 * @param array<string, mixed> $state   Wizard state (Wizard::get()).
	 */
	private static function render_actions( string $current, array $state ): void {
		$steps    = is_array( $state['steps'] ?? null ) ? $state['steps'] : array();
		$ids      = array_column( $steps, 'id' );
		$required = array_column( $steps, 'required', 'id' );
		$index    = (int) array_search( $current, $ids, true );
		echo '<div class="lwbakery-actions">';
		if ( $index > 0 ) {
			printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( self::url( $ids[ $index - 1 ] ) ), esc_html__( 'Back', 'logicweft-bakery' ) );
		}
		if ( empty( $required[ $current ] ) ) {
			echo '<button type="submit" class="button" name="intent" value="skip" formnovalidate>' . esc_html__( 'Skip for now', 'logicweft-bakery' ) . '</button>';
		}
		$label = Setup::FINAL_STEP === $current ? __( 'Finish setup', 'logicweft-bakery' ) : __( 'Save and continue', 'logicweft-bakery' );
		echo '<button type="submit" class="button button-primary" name="intent" value="save">' . esc_html( $label ) . '</button>';
		echo '</div>';
	}

	/**
	 * A refusal in words.
	 *
	 * @param SetupRefusal $refusal Refusal.
	 */
	public static function refusal( SetupRefusal $refusal ): string {
		$labels = self::labels();
		switch ( $refusal->reason ) {
			case SetupRefusal::INCOMPLETE:
				$todo = array_map( static fn( mixed $id ): string => $labels[ (string) $id ] ?? (string) $id, (array) ( $refusal->data['todo'] ?? array() ) );
				/* translators: %s: list of step names. */
				return sprintf( __( 'Finish these steps first: %s.', 'logicweft-bakery' ), implode( ', ', $todo ) );
			case SetupRefusal::FORBIDDEN:
				return __( 'You are not allowed to change this step.', 'logicweft-bakery' );
			case SetupRefusal::REQUIRED:
				return __( 'This step cannot be skipped.', 'logicweft-bakery' );
			case SetupRefusal::UNKNOWN_STEP:
				return __( 'That step does not exist.', 'logicweft-bakery' );
		}
		$errors = (array) ( $refusal->data['errors'] ?? array() );
		$field  = (string) array_key_first( $errors );
		return match ( true ) {
			'notice_value' === $field              => __( 'Enter the notice as a whole number, up to 60 days (1440 hours).', 'logicweft-bakery' ),
			'day_starts_at' === $field             => __( 'Enter the time the bakery\'s day starts, like 09:00.', 'logicweft-bakery' ),
			'open_weekdays' === $field             => __( 'Choose at least one day the bakery is open.', 'logicweft-bakery' ),
			'days_ahead' === $field                => __( 'Enter how many days ahead customers can order, from 1 to 365.', 'logicweft-bakery' ),
			'daily_limit' === $field               => __( 'Enter the daily limit as a whole number, 0 for none.', 'logicweft-bakery' ),
			str_ends_with( $field, '_windows' )    => __( 'Write each time as a range on its own line, like 10:00-12:00, at most 24 of them.', 'logicweft-bakery' ),
			'product_id' === $field                => __( 'Choose a simple or variable product you are allowed to edit.', 'logicweft-bakery' ),
			'starter' === $field                   => __( 'The option groups could not be created. Try again.', 'logicweft-bakery' ),
			str_starts_with( $field, 'people.' )   => __( 'Choose a user and a role on each row you fill in.', 'logicweft-bakery' ),
			default                                => __( 'Some fields were not valid. Check them and save again.', 'logicweft-bakery' ),
		};
	}

	/**
	 * The step after $id, or the final step.
	 *
	 * @param string $id Step id.
	 */
	private static function next( string $id ): string {
		$ids   = array_keys( Setup::wizard()->steps()->all() );
		$index = array_search( $id, $ids, true );
		return false === $index ? Setup::FINAL_STEP : ( $ids[ $index + 1 ] ?? Setup::FINAL_STEP );
	}

	/**
	 * A handler result.
	 *
	 * @param string $step    Step to go to.
	 * @param string $type    `success` or `error`.
	 * @param string $message Message.
	 * @return array{step: string, type: string, message: string}
	 */
	private static function notice( string $step, string $type, string $message ): array {
		return array(
			'step'    => $step,
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Prints and forgets the stored notice.
	 */
	private static function print_notice(): void {
		$key    = self::NOTICE . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || ! is_string( $notice['message'] ?? null ) ) {
			return;
		}
		delete_transient( $key );
		wp_admin_notice(
			esc_html( $notice['message'] ),
			array(
				'type'        => 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success',
				'dismissible' => true,
			)
		);
	}
}
