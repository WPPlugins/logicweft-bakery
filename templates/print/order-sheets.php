<?php
/**
 * Print view body: order sheets, one page per cake (docs/decisions.md D-300).
 *
 * @package LogicWeft\Bakery
 *
 * @var array<string, mixed> $args Page data from Printing\PrintPage::order_sheets().
 */

defined( 'ABSPATH' ) || exit;

$lwbakery_sheets = is_array( $args['sheets'] ?? null ) ? $args['sheets'] : array();
?>
<?php if ( array() === $lwbakery_sheets ) : ?>
	<p><?php esc_html_e( 'No orders to print.', 'logicweft-bakery' ); ?></p>
<?php endif; ?>
<?php foreach ( $lwbakery_sheets as $lwbakery_sheet ) : ?>
	<?php
	$lwbakery_order = $lwbakery_sheet['order'];
	$lwbakery_line  = $lwbakery_sheet['line'];
	?>
<section class="lwbakery-print-sheet">
	<p class="lwbakery-print-muted">
		<?php echo esc_html( (string) ( $args['store'] ?? '' ) ); ?>
		<?php if ( (int) $lwbakery_sheet['sheets'] > 1 ) : ?>
			·
			<?php
			/* translators: 1: number of this sheet, 2: number of sheets for the order. */
			echo esc_html( sprintf( __( 'Sheet %1$d of %2$d', 'logicweft-bakery' ), (int) $lwbakery_sheet['sheet'], (int) $lwbakery_sheet['sheets'] ) );
			?>
		<?php endif; ?>
	</p>
	<h1>
		<?php
		/* translators: %s: order number. */
		echo esc_html( sprintf( __( 'Order #%s', 'logicweft-bakery' ), (string) $lwbakery_order['number'] ) );
		?>
	</h1>
	<?php if ( null !== $lwbakery_line ) : ?>
		<h2><span class="lwbakery-print-qty"><?php echo esc_html( $lwbakery_line['qty'] . ' ×' ); ?></span> <?php echo esc_html( $lwbakery_line['name'] ); ?></h2>
		<?php if ( '' !== $lwbakery_line['sku'] ) : ?>
			<p class="lwbakery-print-muted"><?php echo esc_html( $lwbakery_line['sku'] ); ?></p>
		<?php endif; ?>
		<?php if ( array() !== $lwbakery_line['options'] ) : ?>
		<dl class="lwbakery-print-facts">
			<?php foreach ( $lwbakery_line['options'] as $lwbakery_option ) : ?>
				<dt><?php echo esc_html( $lwbakery_option['label'] ); ?></dt>
				<dd><?php echo esc_html( $lwbakery_option['value'] ); ?></dd>
			<?php endforeach; ?>
		</dl>
		<?php endif; ?>
		<?php foreach ( $lwbakery_line['messages'] as $lwbakery_message ) : ?>
			<p class="lwbakery-print-message-label"><?php echo esc_html( $lwbakery_message['label'] ); ?></p>
			<p class="lwbakery-print-message"><?php echo esc_html( $lwbakery_message['text'] ); ?></p>
		<?php endforeach; ?>
	<?php endif; ?>
	<dl class="lwbakery-print-facts">
		<dt><?php esc_html_e( 'Due', 'logicweft-bakery' ); ?></dt>
		<dd><?php echo esc_html( implode( ' · ', array_filter( array( (string) $lwbakery_order['due'], (string) $lwbakery_order['window'] ) ) ) ); ?></dd>
		<dt><?php esc_html_e( 'Method', 'logicweft-bakery' ); ?></dt>
		<dd><?php echo esc_html( (string) $lwbakery_order['method'] ); ?></dd>
		<dt><?php esc_html_e( 'Customer', 'logicweft-bakery' ); ?></dt>
		<dd><?php echo esc_html( implode( ' · ', array_filter( array( (string) $lwbakery_order['name'], (string) $lwbakery_order['phone'] ) ) ) ); ?></dd>
		<?php if ( array() !== $lwbakery_order['address'] ) : ?>
			<dt><?php esc_html_e( 'Address', 'logicweft-bakery' ); ?></dt>
			<dd><?php echo esc_html( implode( ', ', array_map( 'strval', (array) $lwbakery_order['address'] ) ) ); ?></dd>
		<?php endif; ?>
		<?php if ( '' !== trim( (string) $lwbakery_order['note'] ) ) : ?>
			<dt><?php esc_html_e( 'Customer note', 'logicweft-bakery' ); ?></dt>
			<dd class="lwbakery-print-text"><?php echo esc_html( (string) $lwbakery_order['note'] ); ?></dd>
		<?php endif; ?>
	</dl>
	<?php if ( array() !== $lwbakery_sheet['others'] ) : ?>
		<h3><?php echo esc_html( null === $lwbakery_line ? __( 'In this order', 'logicweft-bakery' ) : __( 'Also in this order', 'logicweft-bakery' ) ); ?></h3>
		<ul class="lwbakery-print-sub">
			<?php foreach ( $lwbakery_sheet['others'] as $lwbakery_other ) : ?>
				<li>☐ <?php echo esc_html( $lwbakery_other['qty'] . ' × ' . $lwbakery_other['name'] ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
<?php endforeach; ?>
