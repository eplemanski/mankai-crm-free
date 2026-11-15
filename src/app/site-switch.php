<?php
/**
 * The one off switch for the browser-drawn screens, for the whole site.
 *
 * Every registered screen is drawn by the browser unless the site has switched them off: the stored option
 * `mankai_app_off` (the row on Settings > System Health, whose link is handled here) or the constant `MANKAI_APP_OFF`
 * in wp-config.php for a host that cannot reach that screen. Off, every route opens as its PHP page. The option is
 * covered by the uninstall lists through the `mankai_app_` prefix (src/core/lifecycle-names.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mankai_app_site_switch', 'mankai_app_handle_site_switch' );

/**
 * Whether the whole site has the browser-drawn screens switched off.
 *
 * @return bool
 */
function mankai_app_site_is_off() {
	if ( defined( 'MANKAI_APP_OFF' ) && MANKAI_APP_OFF ) {
		return true;
	}
	return '1' === (string) get_option( 'mankai_app_off', '' );
}

/**
 * The link that turns the screens off or on: admin-post with its nonce, as Force refresh is.
 *
 * @param string $to 'off' or 'on'.
 * @return string
 */
function mankai_app_site_switch_url( $to ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=mankai_app_site_switch&to=' . ( 'on' === $to ? 'on' : 'off' ) ), 'mankai_app_site_switch' );
}

/**
 * Admin-post: turn the browser-drawn screens off or on for the site, then return to System Health.
 *
 * @return void
 */
function mankai_app_handle_site_switch() {
	if ( ! mankai_app_is_staff() ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'mankai_app_site_switch' );
	if ( 'off' === mankai_request_get_key( 'to' ) ) {
		update_option( 'mankai_app_off', '1', false );
	} else {
		delete_option( 'mankai_app_off' );
	}
	$base = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'system-health' ) : admin_url( 'admin.php?page=mankai' );
	wp_safe_redirect( $base );
	exit;
}

/**
 * The System Health row: its value, its note and the link that changes it (none when wp-config.php holds it off).
 *
 * @return array{value:string,detail:string,link:array{label:string,url:string}|null}
 */
function mankai_app_site_switch_row() {
	$row  = mankai_app_site_switch_row_base();
	$kept = function_exists( 'mankai_app_retired_routes' ) ? count( mankai_app_retired_routes() ) : 0;
	if ( $kept > 0 && 'off' === $row['value'] ) {
		/* translators: %d: how many screens have no older page. */
		$row['detail'] .= ' ' . sprintf( _n( '%d screen has no older page and stays drawn in your browser.', '%d screens have no older page and stay drawn in your browser.', $kept, 'mankai-crm' ), $kept );
	} elseif ( $kept > 0 ) {
		/* translators: %d: how many screens have no older page. */
		$row['detail'] .= ' ' . sprintf( _n( 'The %d screen that has no older page stays drawn in your browser.', 'The %d screens that have no older page stay drawn in your browser.', $kept, 'mankai-crm' ), $kept );
	}
	return $row;
}

/**
 * The row's words before the screens whose old page is gone are counted (src/app/retired.php).
 *
 * @return array{value:string,detail:string,link:array{label:string,url:string}|null}
 */
function mankai_app_site_switch_row_base() {
	if ( defined( 'MANKAI_APP_OFF' ) && MANKAI_APP_OFF ) {
		return array(
			'value'  => __( 'off', 'mankai-crm' ),
			'detail' => __( 'Switched off in wp-config.php (MANKAI_APP_OFF). Every screen opens the way it did before.', 'mankai-crm' ),
			'link'   => null,
		);
	}
	if ( mankai_app_site_is_off() ) {
		return array(
			'value'  => __( 'off', 'mankai-crm' ),
			'detail' => __( 'Every screen opens the way it did before. Turn this on to have the staff screens drawn in your browser.', 'mankai-crm' ),
			'link'   => array(
				'label' => __( 'Turn on', 'mankai-crm' ),
				'url'   => mankai_app_site_switch_url( 'on' ),
			),
		);
	}
	return array(
		'value'  => __( 'on', 'mankai-crm' ),
		'detail' => __( 'The staff screens are drawn in your browser. If a screen misbehaves, turn this off: every screen then opens the way it did before.', 'mankai-crm' ),
		'link'   => array(
			'label' => __( 'Turn off', 'mankai-crm' ),
			'url'   => mankai_app_site_switch_url( 'off' ),
		),
	);
}
