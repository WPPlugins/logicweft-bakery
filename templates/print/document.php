<?php
/**
 * A print view: a plain document around a bake list or order sheets (Printing\PrintPage).
 *
 * @package LogicWeft\Bakery
 *
 * @var array<string, mixed> $args Page data; `template` names the body template.
 */

defined( 'ABSPATH' ) || exit;

$lwbakery_body = in_array( $args['template'] ?? '', array( 'bake-list.php', 'order-sheets.php' ), true ) ? (string) $args['template'] : 'order-sheets.php';
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( (string) ( $args['title'] ?? '' ) ); ?></title>
<?php wp_print_styles( array( \LogicWeft\Bakery\Printing\PrintPage::HANDLE ) ); ?>
</head>
<body>
<div class="lwbakery-print-bar"><button type="button" data-lwbakery-print><?php esc_html_e( 'Print', 'logicweft-bakery' ); ?></button></div>
<?php load_template( __DIR__ . '/' . $lwbakery_body, false, $args ); ?>
<?php wp_print_scripts( array( \LogicWeft\Bakery\Printing\PrintPage::HANDLE ) ); ?>
</body>
</html>
