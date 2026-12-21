<?php
/**
 * Standalone survey page (no theme header/footer).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$dbtg_id = get_queried_object_id();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( get_the_title( $dbtg_id ) ); ?></title>
<?php
DBTG_Survey_Frontend::enqueue();
wp_print_styles( array( 'dbtg-survey' ) );
?>
</head>
<body class="dbtg-body">
<?php
if ( 'publish' === get_post_status( $dbtg_id ) || current_user_can( 'edit_post', $dbtg_id ) ) {
	echo DBTG_Survey_Frontend::render( $dbtg_id, true ); // phpcs:ignore
}
wp_print_scripts( array( 'dbtg-survey' ) );
?>
</body>
</html>
