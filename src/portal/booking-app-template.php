<?php
/**
 * Document for the plugin-owned booking route.
 *
 * Deliberately bare: no theme header or footer, and none of the account-portal
 * chrome managed-route-template.php wraps around its routes. `wp_head()` and
 * `wp_footer()` still run, so plugins, the wizard's own config script and the
 * studio's chat widget all reach the page.
 *
 * $mankai_fb_booking_mode / $mankai_fb_booking_args are set by mankai_fb_handle_booking_route().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_fb_booking_mode = isset( $mankai_fb_booking_mode ) ? sanitize_key( (string) $mankai_fb_booking_mode ) : 'wizard';
$mankai_fb_booking_args = ( isset( $mankai_fb_booking_args ) && is_array( $mankai_fb_booking_args ) ) ? $mankai_fb_booking_args : array();

// Rendered before wp_head() so anything the wizard enqueues still makes the head.
if ( 'picker' === $mankai_fb_booking_mode ) {
	// Unreachable on a normal install: mankai_fb_handle_booking_route() sends every
	// picker request to the services page inside the theme's chrome. It only
	// lands here on a host with no website module, where there is no chrome to
	// open - so print the same rows, chrome-free, rather than nothing.
	$mankai_fb_booking_content = function_exists( 'mankai_fb_render_booking_services' ) ? mankai_fb_render_booking_services() : '';
} elseif ( 'empty' === $mankai_fb_booking_mode ) {
	$mankai_fb_booking_content = function_exists( 'mankai_fb_render_booking_picker_empty' ) ? mankai_fb_render_booking_picker_empty() : '';
} else {
	$mankai_fb_booking_content = function_exists( 'mankai_fb_render_booking_app_shell' ) ? mankai_fb_render_booking_app_shell( $mankai_fb_booking_args ) : '';
}

$mankai_fb_booking_body_classes = array( 'cp-booking-app', 'cp-booking-app--' . $mankai_fb_booking_mode );

// No theme is loaded, so title-tag support is not a given: print the title here
// and stop wp_head() from adding a second one on themes that do support it.
remove_action( 'wp_head', '_wp_render_title_tag', 1 );
$mankai_fb_booking_title = __( 'Book a session', 'mankai-crm' );
$mankai_fb_booking_site  = (string) get_bloginfo( 'name', 'display' );
if ( '' !== $mankai_fb_booking_site ) {
	$mankai_fb_booking_title .= ' - ' . $mankai_fb_booking_site;
}

// Critical CSS, printed first in the head. The active theme's stylesheet still loads through wp_head() and
// would otherwise paint its own body colour behind the app; it wins on order, so this is the one place
// !important is the right answer. The page is the portal's white surface - the only dark surface is the
// app's own rail.
$mankai_fb_booking_reset_css = 'html,body{margin:0!important;padding:0!important;background:var(--cp-bk-page,#ffffff)!important}'
	. 'body.cp-booking-app{min-height:100vh;min-height:100dvh}';
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo esc_html( $mankai_fb_booking_title ); ?></title>
	<?php mankai_portal_print_inline_style( 'mankai-booking-app-reset', $mankai_fb_booking_reset_css ); ?>
	<?php wp_head(); ?>
</head>
<body <?php body_class( $mankai_fb_booking_body_classes ); ?>>
<?php wp_body_open(); ?>
<?php echo $mankai_fb_booking_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by the booking-app renderers. ?>
<?php wp_footer(); ?>
</body>
</html>
