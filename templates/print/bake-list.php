<?php
/**
 * Print view body: the bake list of one due date (totals by product and option, then each order).
 *
 * @package LogicWeft\Bakery
 *
 * @var array<string, mixed> $args Page data from Printing\PrintPage::bake_list().
 */

defined( 'ABSPATH' ) || exit;

$lwbakery_products = is_array( $args['products'] ?? null ) ? $args['products'] : array();
$lwbakery_orders   = is_array( $args['orders'] ?? null ) ? $args['orders'] : array();
$lwbakery_units    = (int) ( $args['units'] ?? 0 );
$lwbakery_limit    = (int) ( $args['limit'] ?? 0 );
$lwbakery_waiting  = is_array( $args['waiting'] ?? null ) ? $args['waiting'] : array();
?>
<p class="lwbakery-print-muted"><?php echo esc_html( (string) ( $args['store'] ?? '' ) ); ?></p>
<h1><?php esc_html_e( 'Bake list', 'logicweft-bakery' ); ?></h1>
<p class="lwbakery-print-muted"><?php echo esc_html( (string) ( $args['date'] ?? '' ) ); ?> ·
	<?php
	/* translators: %d: number of orders. */
	echo esc_html( sprintf( _n( '%d order', '%d orders', count( $lwbakery_orders ), 'logicweft-bakery' ), count( $lwbakery_orders ) ) );
	?>
	·
	<?php
	if ( $lwbakery_limit > 0 ) {
		/* translators: 1: units to make, 2: the bakery's daily limit. */
		echo esc_html( sprintf( __( '%1$d of %2$d units', 'logicweft-bakery' ), $lwbakery_units, $lwbakery_limit ) );
	} else {
		/* translators: %d: number of units to make. */
		echo esc_html( sprintf( _n( '%d unit', '%d units', $lwbakery_units, 'logicweft-bakery' ), $lwbakery_units ) );
	}
	?>
</p>
<?php if ( array() !== $lwbakery_waiting ) : ?>
	<p><strong>
		<?php
		/* translators: %s: order numbers, e.g. "#1203, #1207". */
		echo esc_html( sprintf( __( 'Not on this list: paid after the day filled up and waiting for a decision: %s', 'logicweft-bakery' ), '#' . implode( ', #', array_map( 'strval', $lwbakery_waiting ) ) ) );
		?>
	</strong></p>
<?php endif; ?>
<?php if ( array() === $lwbakery_orders ) : ?>
	<p><?php esc_html_e( 'Nothing to bake for this day.', 'logicweft-bakery' ); ?></p>
<?php else : ?>
<h2><?php esc_html_e( 'Totals', 'logicweft-bakery' ); ?></h2>
<table>
	<thead><tr><th class="lwbakery-print-box"></th><th class="lwbakery-print-num"><?php esc_html_e( 'Units', 'logicweft-bakery' ); ?></th><th><?php esc_html_e( 'Product', 'logicweft-bakery' ); ?></th><th><?php esc_html_e( 'Options', 'logicweft-bakery' ); ?></th></tr></thead>
	<tbody>
	<?php foreach ( $lwbakery_products as $lwbakery_product ) : ?>
		<tr>
			<td class="lwbakery-print-box">☐</td>
			<td class="lwbakery-print-num">
				<strong><?php echo esc_html( (string) $lwbakery_product['units'] ); ?></strong>
				<?php if ( (int) ( $lwbakery_product['limit'] ?? 0 ) > 0 ) : ?>
					/ <?php echo esc_html( (string) $lwbakery_product['limit'] ); ?>
				<?php endif; ?>
			</td>
			<td>
				<strong><?php echo esc_html( (string) $lwbakery_product['name'] ); ?></strong>
				<?php if ( array() !== $lwbakery_product['variations'] ) : ?>
				<ul class="lwbakery-print-sub">
					<?php foreach ( $lwbakery_product['variations'] as $lwbakery_variation ) : ?>
						<li><?php echo esc_html( $lwbakery_variation['name'] . ' × ' . $lwbakery_variation['units'] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
			</td>
			<td>
				<ul class="lwbakery-print-sub">
				<?php foreach ( $lwbakery_product['options'] as $lwbakery_group ) : ?>
					<li>
						<strong><?php echo esc_html( (string) $lwbakery_group['label'] ); ?>:</strong>
						<?php echo esc_html( implode( ', ', array_map( static fn( array $v ): string => $v['value'] . ' × ' . $v['units'], $lwbakery_group['values'] ) ) ); ?>
					</li>
				<?php endforeach; ?>
				<?php if ( (int) $lwbakery_product['texts'] > 0 ) : ?>
					<li>
						<?php
						/* translators: %d: number of order lines with a message. */
						echo esc_html( sprintf( _n( '%d with a message (see the order)', '%d with a message (see the orders)', (int) $lwbakery_product['texts'], 'logicweft-bakery' ), (int) $lwbakery_product['texts'] ) );
						?>
					</li>
				<?php endif; ?>
				</ul>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<h2><?php esc_html_e( 'Orders', 'logicweft-bakery' ); ?></h2>
<table>
	<thead><tr><th class="lwbakery-print-box"></th><th><?php esc_html_e( 'Order', 'logicweft-bakery' ); ?></th><th><?php esc_html_e( 'To make', 'logicweft-bakery' ); ?></th></tr></thead>
	<tbody>
	<?php foreach ( $lwbakery_orders as $lwbakery_order ) : ?>
		<tr>
			<td class="lwbakery-print-box">☐</td>
			<td>
				<strong>#<?php echo esc_html( (string) $lwbakery_order['number'] ); ?></strong> <?php echo esc_html( (string) $lwbakery_order['name'] ); ?><br>
				<?php echo esc_html( implode( ' · ', array_filter( array( (string) $lwbakery_order['method'], (string) $lwbakery_order['window'], (string) $lwbakery_order['status'] ) ) ) ); ?>
				<?php if ( '' !== trim( (string) $lwbakery_order['note'] ) ) : ?>
					<br><span class="lwbakery-print-text"><strong><?php esc_html_e( 'Customer note:', 'logicweft-bakery' ); ?></strong> <?php echo esc_html( (string) $lwbakery_order['note'] ); ?></span>
				<?php endif; ?>
			</td>
			<td>
				<ul class="lwbakery-print-sub">
				<?php foreach ( $lwbakery_order['lines'] as $lwbakery_line ) : ?>
					<li>
						<strong><?php echo esc_html( $lwbakery_line['qty'] . ' × ' . $lwbakery_line['name'] ); ?></strong>
						<?php foreach ( $lwbakery_line['options'] as $lwbakery_option ) : ?>
							<br><?php echo esc_html( $lwbakery_option['label'] . ': ' . $lwbakery_option['value'] ); ?>
						<?php endforeach; ?>
						<?php foreach ( $lwbakery_line['messages'] as $lwbakery_message ) : ?>
							<br><span class="lwbakery-print-text"><?php echo esc_html( $lwbakery_message['label'] ); ?>: <strong><?php echo esc_html( $lwbakery_message['text'] ); ?></strong></span>
						<?php endforeach; ?>
					</li>
				<?php endforeach; ?>
				</ul>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php endif; ?>
