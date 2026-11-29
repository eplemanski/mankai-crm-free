<?php
/**
 * The custom login page's shell: the form column (logo, heading and the line under it) that
 * wp-login.php prints its form into, then Powered by, then the photo side.
 *
 * It opens at the top of the page (login_header, mankai_portal_login_render_shell()) with the column left
 * open, and closes at the foot of the page (login_footer, mankai_portal_login_close_shell()), after the
 * "Cannot sign in?" link. wp-login.php always prints the two together, so the form sits in the column
 * without a script moving it there.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The login screen this request shows: '' (sign in), lostpassword, rp (a new password) or register.
 *
 * @return string
 */
function mankai_portal_login_screen_action() {
	$action = '';
	if ( ! empty( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the heading to show.
		$action = sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	} elseif ( ! empty( $GLOBALS['action'] ) ) {
		$action = sanitize_key( (string) $GLOBALS['action'] );
	}
	return 'resetpass' === $action ? 'rp' : $action;
}

/**
 * The heading and the line under it on this screen, from Settings > Login page > Screen text.
 *
 * @param array $cfg Login page settings.
 * @return array{0:string,1:string} Heading, line.
 */
function mankai_portal_login_screen_heading( $cfg ) {
	if ( 'mankai-code' === mankai_portal_login_screen_action() && function_exists( 'mankai_portal_login_code_heading' ) ) {
		return mankai_portal_login_code_heading();
	}
	$screens = array(
		'lostpassword' => 'lost_password',
		'rp'           => 'reset_password',
		'register'     => 'register',
	);
	$screen  = $screens[ mankai_portal_login_screen_action() ] ?? 'login';
	return array(
		mankai_portal_login_screen_text( $cfg, $screen . '_title' ),
		mankai_portal_login_screen_text( $cfg, $screen . '_subtitle' ),
	);
}

/**
 * The shell's classes: the layout, the colour fill when there are no photos, the button shape and the
 * spacing.
 *
 * @param array $cfg Login page settings.
 * @return string
 */
function mankai_portal_login_shell_classes( $cfg ) {
	$layout = mankai_portal_login_layout( $cfg );
	$photos = mankai_portal_login_page_script_data( $cfg, $layout )['slides'];
	return 'epl-shell epl-layout--' . $layout . ( $photos ? '' : ' epl-no-slides' ) . ' ' . mankai_portal_login_shell_setting_classes( $cfg );
}

/**
 * The saved layout, or classic.
 *
 * @param array $cfg Login page settings.
 * @return string
 */
function mankai_portal_login_layout( $cfg ) {
	$layout = sanitize_key( (string) ( $cfg['layout_style'] ?? '' ) );
	return in_array( $layout, array( 'classic', 'reversed', 'centered', 'stacked', 'minimal' ), true ) ? $layout : 'classic';
}

add_action( 'login_header', 'mankai_portal_login_render_shell', 0 );
/**
 * Open the shell: the form column with the logo, the heading and the line under it. It stays open for
 * wp-login.php's form; mankai_portal_login_close_shell() closes it.
 *
 * @return void
 */
function mankai_portal_login_render_shell() {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return;
	}
	$GLOBALS['mankai_portal_login_shell_open'] = true;

	// The login page's own logo, else the studio's; never Mankai's.
	$logo = '' !== (string) $cfg['logo_url'] ? (string) $cfg['logo_url'] : mankai_portal_get_client_logo_url( 'light' );

	list( $title, $sub ) = mankai_portal_login_screen_heading( $cfg );

	echo '<div class="' . esc_attr( mankai_portal_login_shell_classes( $cfg ) ) . '" data-layout="' . esc_attr( mankai_portal_login_layout( $cfg ) ) . '" style="' . esc_attr( mankai_portal_login_shell_style( $cfg ) ) . '">';
	echo '<main class="epl-left"><div class="epl-panel">';
	if ( $logo ) {
		echo '<div class="epl-brand"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '"></div>';
	} else {
		echo '<div class="epl-brand"><strong>' . esc_html( mankai_portal_get_studio_name() ) . '</strong></div>';
	}
	echo '<h2 class="epl-title">' . esc_html( $title ) . '</h2>';
	echo '<p class="epl-sub">' . esc_html( $sub ) . '</p>';
}

add_action( 'login_footer', 'mankai_portal_login_close_shell', 6 );
/**
 * Close the shell mankai_portal_login_render_shell() opened: the form column, Powered by (only while the
 * studio's own "Powered by" credit choice is on), and the photo side (login-page.js adds the photos and shows a
 * photo's credit). Runs after the "Cannot sign in?" link (priority 5), which stays in the column.
 *
 * @return void
 */
function mankai_portal_login_close_shell() {
	if ( empty( $GLOBALS['mankai_portal_login_shell_open'] ) ) {
		return;
	}
	$GLOBALS['mankai_portal_login_shell_open'] = false;

	echo '</div>';
	// The credit has its own choice (Settings > General), off on every site: off, the login page carries no Mankai line.
	if ( mankai_portal_login_credit_enabled() ) {
		$mankai = '<a href="https://mankaicrm.com/" target="_blank" rel="noopener noreferrer"><img src="' . esc_url( trailingslashit( MANKAI_PORTAL_URL ) . 'assets/branding/mankai-logo-black.svg' ) . '" alt="" width="14" height="14">Mankai CRM</a>';
		$allowed = array(
			'a'   => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'img' => array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
				'class'  => true,
			),
		);
		/* translators: %s: "Mankai CRM", linked to mankaicrm.com. */
		echo '<p class="epl-powered">' . wp_kses( sprintf( esc_html__( 'Powered by %s', 'mankai-crm' ), $mankai ), $allowed ) . '</p>';
	}
	echo '</main>';
	echo '<div class="epl-right"><div class="epl-credit" hidden>' . esc_html__( 'Photo by', 'mankai-crm' ) . ' <a href="#" target="_blank" rel="noopener noreferrer"></a></div></div>';
	echo '</div>';
}
