<?php
/**
 * The option groups of a product, inside its add-to-cart form.
 *
 * Every name, label and typed text is plain text and is escaped here. Prices come from wc_price().
 *
 * @package LogicWeft\Bakery
 *
 * @var array<string, mixed> $args View data from Options\ProductPage::view().
 */

defined( 'ABSPATH' ) || exit;

$lwbakery_field  = (string) $args['field'];
$lwbakery_groups = is_array( $args['groups'] ?? null ) ? $args['groups'] : array();
$lwbakery_money  = is_array( $args['money'] ?? null ) ? $args['money'] : array();
?>
<div
	class="lwbakery-options"
	data-lwbakery-options
	data-base="<?php echo esc_attr( (string) ( $lwbakery_money['base'] ?? '' ) ); ?>"
	data-decimals="<?php echo esc_attr( (string) ( $lwbakery_money['decimals'] ?? 2 ) ); ?>"
	data-decimal="<?php echo esc_attr( (string) ( $lwbakery_money['decimal'] ?? '.' ) ); ?>"
	data-thousand="<?php echo esc_attr( (string) ( $lwbakery_money['thousand'] ?? ',' ) ); ?>"
	data-format="<?php echo esc_attr( (string) ( $lwbakery_money['format'] ?? '%1$s%2$s' ) ); ?>"
	data-symbol="<?php echo esc_attr( (string) ( $lwbakery_money['symbol'] ?? '' ) ); ?>"
	data-nonce-url="<?php echo esc_url( (string) $args['nonce_url'] ); ?>"
>
	<input type="hidden" name="<?php echo esc_attr( (string) $args['nonce_field'] ); ?>" value="<?php echo esc_attr( (string) $args['nonce'] ); ?>" data-lwbakery-nonce />
	<?php foreach ( $lwbakery_groups as $lwbakery_group ) : ?>
		<?php
		$lwbakery_id       = 'lwbakery-option-' . (int) $lwbakery_group['id'];
		$lwbakery_name     = $lwbakery_field . '[' . (int) $lwbakery_group['id'] . ']';
		$lwbakery_error    = (string) $lwbakery_group['error'];
		$lwbakery_hint     = (string) $lwbakery_group['hint'];
		$lwbakery_required = ! empty( $lwbakery_group['required'] );
		$lwbakery_options  = is_array( $lwbakery_group['options'] ?? null ) ? $lwbakery_group['options'] : array();
		$lwbakery_chosen   = array() !== array_filter( $lwbakery_options, static fn( array $lwbakery_option ): bool => ! empty( $lwbakery_option['checked'] ) );
		$lwbakery_describe = trim( ( '' !== $lwbakery_hint ? $lwbakery_id . '-hint ' : '' ) . ( 'text' === $lwbakery_group['control'] ? $lwbakery_id . '-count ' : '' ) . ( '' !== $lwbakery_error ? $lwbakery_id . '-error' : '' ) );
		?>
		<?php if ( 'radio' === $lwbakery_group['control'] || 'checkbox' === $lwbakery_group['control'] ) : ?>
			<fieldset
				class="lwbakery-options__group<?php echo '' !== $lwbakery_error ? ' lwbakery-options__group--error' : ''; ?>"
				data-kind="<?php echo esc_attr( (string) $lwbakery_group['kind'] ); ?>"
				<?php if ( 'checkbox' === $lwbakery_group['control'] ) : ?>
					data-max="<?php echo esc_attr( (string) (int) $lwbakery_group['max'] ); ?>"
				<?php endif; ?>
				<?php if ( '' !== $lwbakery_describe ) : ?>
					aria-describedby="<?php echo esc_attr( $lwbakery_describe ); ?>"
				<?php endif; ?>
			>
				<legend class="lwbakery-options__label">
					<?php echo esc_html( (string) $lwbakery_group['label'] ); ?>
					<?php if ( $lwbakery_required ) : ?>
						<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"> <?php esc_html_e( '(required)', 'logicweft-bakery' ); ?></span>
					<?php endif; ?>
				</legend>
				<?php if ( '' !== $lwbakery_hint ) : ?>
					<p class="lwbakery-options__hint" id="<?php echo esc_attr( $lwbakery_id . '-hint' ); ?>"><?php echo esc_html( $lwbakery_hint ); ?></p>
				<?php endif; ?>
				<?php if ( 'radio' === $lwbakery_group['control'] && ! $lwbakery_required ) : ?>
					<label class="lwbakery-options__choice">
						<input type="radio" name="<?php echo esc_attr( $lwbakery_name ); ?>" value="" data-amount="0" <?php checked( ! $lwbakery_chosen ); ?> />
						<span class="lwbakery-options__name"><?php esc_html_e( 'None', 'logicweft-bakery' ); ?></span>
					</label>
				<?php endif; ?>
				<?php foreach ( $lwbakery_options as $lwbakery_option ) : ?>
					<label class="lwbakery-options__choice">
						<?php if ( 'radio' === $lwbakery_group['control'] ) : ?>
							<input type="radio" name="<?php echo esc_attr( $lwbakery_name ); ?>" value="<?php echo esc_attr( (string) (int) $lwbakery_option['id'] ); ?>" data-amount="<?php echo esc_attr( (string) $lwbakery_option['amount'] ); ?>" <?php checked( ! empty( $lwbakery_option['checked'] ) ); ?> <?php echo $lwbakery_required ? 'required' : ''; ?> />
						<?php else : ?>
							<input type="checkbox" name="<?php echo esc_attr( $lwbakery_name . '[]' ); ?>" value="<?php echo esc_attr( (string) (int) $lwbakery_option['id'] ); ?>" data-amount="<?php echo esc_attr( (string) $lwbakery_option['amount'] ); ?>" <?php checked( ! empty( $lwbakery_option['checked'] ) ); ?> />
						<?php endif; ?>
						<span class="lwbakery-options__name"><?php echo esc_html( (string) $lwbakery_option['name'] ); ?></span>
						<?php if ( '' !== $lwbakery_option['price_html'] ) : ?>
							<span class="lwbakery-options__price"><?php echo wp_kses_post( (string) $lwbakery_option['price_html'] ); ?></span>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
				<?php if ( '' !== $lwbakery_error ) : ?>
					<p class="lwbakery-options__error" id="<?php echo esc_attr( $lwbakery_id . '-error' ); ?>" role="alert"><?php echo esc_html( $lwbakery_error ); ?></p>
				<?php endif; ?>
			</fieldset>
		<?php else : ?>
			<div
				class="lwbakery-options__group<?php echo '' !== $lwbakery_error ? ' lwbakery-options__group--error' : ''; ?>"
				data-kind="<?php echo esc_attr( (string) $lwbakery_group['kind'] ); ?>"
			>
				<label class="lwbakery-options__label" for="<?php echo esc_attr( $lwbakery_id ); ?>">
					<?php echo esc_html( (string) $lwbakery_group['label'] ); ?>
					<?php if ( $lwbakery_required ) : ?>
						<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"> <?php esc_html_e( '(required)', 'logicweft-bakery' ); ?></span>
					<?php endif; ?>
					<?php if ( 'text' === $lwbakery_group['control'] && '' !== $lwbakery_group['price_html'] ) : ?>
						<span class="lwbakery-options__price"><?php echo wp_kses_post( (string) $lwbakery_group['price_html'] ); ?></span>
					<?php endif; ?>
				</label>
				<?php if ( 'select' === $lwbakery_group['control'] ) : ?>
					<select
						class="lwbakery-options__select"
						id="<?php echo esc_attr( $lwbakery_id ); ?>"
						name="<?php echo esc_attr( $lwbakery_name ); ?>"
						<?php echo $lwbakery_required ? 'required' : ''; ?>
						<?php if ( '' !== $lwbakery_error ) : ?>
							aria-invalid="true"
						<?php endif; ?>
						<?php if ( '' !== $lwbakery_describe ) : ?>
							aria-describedby="<?php echo esc_attr( $lwbakery_describe ); ?>"
						<?php endif; ?>
					>
						<option value="" data-amount="0"><?php echo esc_html( $lwbakery_required ? __( 'Choose an option', 'logicweft-bakery' ) : __( 'None', 'logicweft-bakery' ) ); ?></option>
						<?php foreach ( $lwbakery_options as $lwbakery_option ) : ?>
							<option value="<?php echo esc_attr( (string) (int) $lwbakery_option['id'] ); ?>" data-amount="<?php echo esc_attr( (string) $lwbakery_option['amount'] ); ?>" <?php selected( ! empty( $lwbakery_option['checked'] ) ); ?>>
								<?php echo esc_html( trim( (string) $lwbakery_option['name'] . ' ' . (string) $lwbakery_option['price_text'] ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php else : ?>
					<input
						type="text"
						class="lwbakery-options__text input-text"
						id="<?php echo esc_attr( $lwbakery_id ); ?>"
						name="<?php echo esc_attr( $lwbakery_name ); ?>"
						value="<?php echo esc_attr( (string) $lwbakery_group['value'] ); ?>"
						maxlength="<?php echo esc_attr( (string) (int) $lwbakery_group['max_length'] ); ?>"
						data-max="<?php echo esc_attr( (string) (int) $lwbakery_group['max_length'] ); ?>"
						data-amount="<?php echo esc_attr( (string) $lwbakery_group['amount'] ); ?>"
						autocomplete="off"
						<?php echo $lwbakery_required ? 'required' : ''; ?>
						<?php if ( '' !== $lwbakery_error ) : ?>
							aria-invalid="true"
						<?php endif; ?>
						<?php if ( '' !== $lwbakery_describe ) : ?>
							aria-describedby="<?php echo esc_attr( $lwbakery_describe ); ?>"
						<?php endif; ?>
					/>
					<p class="lwbakery-options__hint" id="<?php echo esc_attr( $lwbakery_id . '-count' ); ?>">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: characters typed so far, 2: most characters allowed. */
								__( '%1$s of %2$s characters', 'logicweft-bakery' ),
								'<span data-lwbakery-count>' . esc_html( (string) mb_strlen( (string) $lwbakery_group['value'] ) ) . '</span>',
								esc_html( (string) (int) $lwbakery_group['max_length'] )
							),
							array( 'span' => array( 'data-lwbakery-count' => true ) )
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( '' !== $lwbakery_error ) : ?>
					<p class="lwbakery-options__error" id="<?php echo esc_attr( $lwbakery_id . '-error' ); ?>" role="alert"><?php echo esc_html( $lwbakery_error ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	<?php endforeach; ?>
	<p class="lwbakery-options__total" data-lwbakery-total hidden aria-live="polite">
		<?php esc_html_e( 'Price with options:', 'logicweft-bakery' ); ?>
		<strong data-lwbakery-total-value><?php echo wp_kses_post( (string) ( $lwbakery_money['base_html'] ?? '' ) ); ?></strong>
	</p>
</div>
