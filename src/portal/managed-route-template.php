<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_route_key = function_exists( 'mankai_portal_get_takeover_route_key' ) ? mankai_portal_get_takeover_route_key() : '';
$mankai_route_key = sanitize_key( (string) $mankai_route_key );

if ( '' === $mankai_route_key ) {
	$mankai_context   = function_exists( 'mankai_portal_get_current_managed_route_context' ) ? mankai_portal_get_current_managed_route_context() : array();
	$mankai_route_key = sanitize_key( (string) ( $mankai_context['route_key'] ?? '' ) );
}

$mankai_route_content     = '';
$mankai_route_project_id  = 0;
$mankai_use_wrap_bypass   = function_exists( 'mankai_portal_set_shell_wrap_bypass' );
$mankai_has_project_state = function_exists( 'mankai_portal_set_shell_wrap_project_id' ) && function_exists( 'mankai_portal_get_shell_wrap_project_id' );

if ( $mankai_has_project_state ) {
	mankai_portal_set_shell_wrap_project_id( 0 );
}

if ( $mankai_use_wrap_bypass ) {
	mankai_portal_set_shell_wrap_bypass( true );
}

try {
	$mankai_route_content = function_exists( 'mankai_portal_render_managed_route_content' ) ? mankai_portal_render_managed_route_content( $mankai_route_key ) : '';
} finally {
	if ( $mankai_use_wrap_bypass ) {
		mankai_portal_set_shell_wrap_bypass( false );
	}
}

if ( $mankai_has_project_state ) {
	$mankai_route_project_id = mankai_portal_get_shell_wrap_project_id();
	mankai_portal_set_shell_wrap_project_id( 0 );
}

if ( '' === trim( (string) $mankai_route_content ) ) {
	$mankai_route_content = '<div class="cp-card"><div class="cp-muted">' . esc_html__( 'This portal route is unavailable.', 'mankai-crm' ) . '</div></div>';
}

$mankai_portal_skip_client_chrome = function_exists( 'mankai_portal_pwa_should_skip_client_chrome' )
	? mankai_portal_pwa_should_skip_client_chrome( $mankai_route_key )
	: ( 'gallery_view' === $mankai_route_key && mankai_request_get_filled( 'cp_gallery_token' ) && ! is_user_logged_in() );

if ( function_exists( 'mankai_portal_wrap_portal' ) && ! $mankai_portal_skip_client_chrome ) {
	$mankai_route_content = mankai_portal_wrap_portal( $mankai_route_content, $mankai_route_project_id, $mankai_route_key );
} elseif ( $mankai_portal_skip_client_chrome && 'messages' === $mankai_route_key ) {
	// Guest magic-link threads skip the dock/header, but composer CSS is
	// scoped to .cp-portal. Without this wrapper the attach SVG fills the page
	// and the native file input shows as "Choose File".
	$mankai_route_content = '<div class="cp-portal cp-portal--guest-thread" data-route-key="messages">' . $mankai_route_content . '</div>';
}

$mankai_body_classes = array( 'cp-portal-managed-route' );
if ( '' !== $mankai_route_key ) {
	$mankai_body_classes[] = 'cp-portal-managed-route--' . sanitize_html_class( $mankai_route_key );
}

$mankai_fingerprint   = function_exists( 'mankai_portal_get_build_fingerprint' ) ? mankai_portal_get_build_fingerprint() : array();
$mankai_build_release = sanitize_text_field( (string) ( $mankai_fingerprint['release'] ?? ( defined( 'MANKAI_PORTAL_RELEASE_LABEL' ) ? MANKAI_PORTAL_RELEASE_LABEL : '' ) ) );
$mankai_build_version = sanitize_text_field( (string) ( $mankai_fingerprint['version'] ?? ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' ) ) );
$mankai_build_css     = sanitize_text_field( (string) ( $mankai_fingerprint['css'] ?? '' ) );
$mankai_build_pack    = sanitize_text_field( (string) ( $mankai_fingerprint['pack'] ?? '' ) );
$mankai_build_js      = sanitize_text_field( (string) ( $mankai_fingerprint['js'] ?? '' ) );
$mankai_build_marker  = trim( 'release=' . $mankai_build_release . ' version=' . $mankai_build_version . ' css=' . $mankai_build_css . ' pack=' . $mankai_build_pack . ' js=' . $mankai_build_js );
// Every portal page's tab: "Galleries - <studio>", the name its emails sign with (document-title.php). It is
// printed first, ahead of any title a theme prints from wp_head.
$mankai_portal_document_title = function_exists( 'mankai_portal_document_title' ) ? (string) mankai_portal_document_title( '' ) : '';
if ( '' !== $mankai_portal_document_title && function_exists( 'remove_action' ) ) {
	remove_action( 'wp_head', '_wp_render_title_tag', 1 );
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php if ( '' !== $mankai_portal_document_title ) : ?>
	<title><?php echo esc_html( $mankai_portal_document_title ); ?></title>
	<?php endif; ?>
	<?php wp_head(); ?>
</head>
<body <?php body_class( $mankai_body_classes ); ?>>
<?php wp_body_open(); ?>
<!-- cp-portal-render-owner plugin-shell -->
<!-- cp-portal-build <?php echo esc_html( $mankai_build_marker ); ?> -->
<?php echo $mankai_route_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the route renderer (mankai_portal_render_managed_route_content()) escapes every value where it builds the page. ?>
<?php wp_footer(); ?>
</body>
</html>
