<?php
/**
 * Phone app: a page that isn't part of the phone app ("best on a bigger screen"), or one that doesn't
 * exist at all ("page not found").
 *
 * Shown for whole routes outside the phone app (mankai_mobile_route_support() in src/mobile/bootstrap.php)
 * and for desktop-only screens inside phone pages. "Open the full page" opens the same page on the
 * desktop CRM (?cp_surface=desktop); the button above it goes back to the phone app.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_back    = isset( $mankai_back_url ) ? (string) $mankai_back_url : '';
$mankai_is_home = '' === $mankai_back || ( function_exists( 'mankai_admin_portal_url' ) && mankai_admin_portal_url( '' ) === $mankai_back );
if ( '' === $mankai_back && function_exists( 'mankai_admin_portal_url' ) ) {
	$mankai_back = mankai_admin_portal_url( '' );
}
// The way back stays on the phone app even if this browser remembers a desktop choice.
if ( $mankai_back && false === strpos( $mankai_back, 'cp_surface=' ) ) {
	$mankai_back = add_query_arg( 'cp_surface', 'mobile', $mankai_back );
}

// A whole page outside the phone app gets its name; a desktop-only screen inside a phone page doesn't.
$mankai_not_found  = ! empty( $GLOBALS['mankai_admin_portal_is_404'] );
$mankai_nav_route  = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
$mankai_page_label = '';
$mankai_route_base = explode( '/', trim( $mankai_nav_route, '/' ) )[0];
if ( ! $mankai_not_found && '' !== $mankai_route_base && function_exists( 'mankai_admin_portal_get_mobile_renderer_for' ) && ! mankai_admin_portal_get_mobile_renderer_for( $mankai_route_base ) ) {
	$mankai_page_label = function_exists( 'mankai_admin_portal_get_route_title' ) ? (string) mankai_admin_portal_get_route_title( $mankai_route_base ) : '';
}
$mankai_full_url = function_exists( 'mankai_mobile_desktop_page_url' ) ? mankai_mobile_desktop_page_url() : '';
$mankai_art_url  = defined( 'MANKAI_PORTAL_FILE' ) ? plugins_url( 'assets/img/mobile-desktop-required.svg', MANKAI_PORTAL_FILE ) : '';
?>
<div class="cpm-interstitial">
	<div class="cpm-interstitial__inner">
		<?php if ( '' !== $mankai_art_url && ! $mankai_not_found ) : ?>
			<img class="cpm-interstitial__art" src="<?php echo esc_url( $mankai_art_url ); ?>" width="320" height="220" alt="">
		<?php endif; ?>
		<?php if ( '' !== $mankai_page_label ) : ?>
			<p class="cpm-interstitial__page"><?php echo esc_html( $mankai_page_label ); ?></p>
		<?php endif; ?>
		<?php if ( $mankai_not_found ) : ?>
			<h2 class="cpm-interstitial__title"><?php esc_html_e( 'Page not found', 'mankai-crm' ); ?></h2>
			<p class="cpm-interstitial__message"><?php esc_html_e( 'That link isn’t a page in your staff app.', 'mankai-crm' ); ?></p>
		<?php else : ?>
			<h2 class="cpm-interstitial__title"><?php esc_html_e( 'Best on a bigger screen', 'mankai-crm' ); ?></h2>
			<p class="cpm-interstitial__message"><?php esc_html_e( 'This page is made for a bigger screen. You can open the full page here, or use it from your computer.', 'mankai-crm' ); ?></p>
		<?php endif; ?>
		<?php if ( $mankai_back || '' !== $mankai_full_url ) : ?>
			<div class="cpm-interstitial__actions">
				<?php if ( $mankai_back ) : ?>
					<a href="<?php echo esc_url( $mankai_back ); ?>" class="cpm-action-primary">
						<?php mankai_mobile_print_icon( $mankai_is_home ? 'home' : 'chevron-left', 18 ); ?>
						<span class="cpm-action__label"><?php echo $mankai_is_home ? esc_html__( 'Back to Home', 'mankai-crm' ) : esc_html__( 'Go back', 'mankai-crm' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $mankai_full_url && ! $mankai_not_found ) : ?>
					<a href="<?php echo esc_url( $mankai_full_url ); ?>" class="cpm-action-secondary">
						<span class="cpm-action__label"><?php esc_html_e( 'Open the full page', 'mankai-crm' ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
