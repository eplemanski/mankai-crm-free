<?php
/**
 * The sign-in code screens (wp-login.php?action=mankai-code) and the "Email me a sign-in code" button under
 * the password form.
 *
 * Two steps: the email address, then the six-digit code. The email's link opens the second step with
 * the code filled in and signs in only when the client presses Sign in, never on the link's own visit:
 * mail scanners open links before people do. Both steps post to wp-login.php (site_url() with
 * 'login_post' adds the custom address's entry token), where the session cookie is set. The codes,
 * limits and email are in login-code.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'login_form_mankai-code', 'mankai_portal_login_code_screen' );
/**
 * The sign-in code screen: act on what was posted, then show the step it leads to.
 *
 * @return void
 */
function mankai_portal_login_code_screen() {
	if ( ! mankai_portal_login_codes_enabled() ) {
		wp_safe_redirect( wp_login_url() );
		exit;
	}
	$view = mankai_portal_login_code_view();

	$GLOBALS['mankai_portal_login_code_step'] = $view['step'];
	login_header( __( 'Sign in with a code', 'mankai-crm' ), '', $view['notices'] );
	mankai_portal_login_code_form( $view );
	login_footer( mankai_portal_login_code_focus( $view ) );
	exit;
}

/**
 * What the screen shows, after acting on the request: a code asked for, a code tried, or a sign-in
 * link opened. A sign-in form has no session to protect yet, so there is no nonce; tries are
 * rate-limited, and on the custom address the entry token rides along.
 *
 * @return array{step:string,email:string,code:string,redirect:string,remember:bool,notices:WP_Error}
 */
function mankai_portal_login_code_view() {
	$view = array(
		'step'     => 'email',
		'email'    => isset( $_POST['cp_code_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['cp_code_email'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
		'code'     => '',
		'redirect' => isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		'remember' => ! empty( $_POST['rememberme'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
		'notices'  => new WP_Error(),
	);
	$step = isset( $_POST['cp_code_step'] ) ? sanitize_key( wp_unslash( (string) $_POST['cp_code_step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( 'send' === $step ) {
		return mankai_portal_login_code_view_send( $view, ! empty( $_POST['cp_code_resend'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
	if ( 'verify' === $step ) {
		return mankai_portal_login_code_view_verify( $view, isset( $_POST['cp_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cp_code'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
	if ( ! empty( $_GET['cp_link'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return mankai_portal_login_code_view_link( $view, sanitize_text_field( wp_unslash( (string) $_GET['cp_link'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	return $view;
}

/**
 * A code asked for: send one when the address has a client account, and move on to the code step
 * with the same words either way.
 *
 * @param array $view   The screen so far.
 * @param bool  $resend Asked for from the code step ("Send a new code").
 * @return array
 */
function mankai_portal_login_code_view_send( array $view, $resend ) {
	if ( ! is_email( $view['email'] ) ) {
		$view['notices']->add( 'cp_code_email', __( 'Enter the email address you use with us.', 'mankai-crm' ) );
		return $view;
	}
	if ( ! mankai_portal_login_code_budget( 'send', $view['email'] ) ) {
		$view['step'] = $resend ? 'code' : 'email';
		$view['notices']->add( 'cp_code_busy', __( 'That’s a lot of codes for one hour. Please wait a while before asking for another, or sign in with your password.', 'mankai-crm' ) );
		return $view;
	}
	mankai_portal_login_code_send( $view['email'], $view['redirect'] );
	$view['step'] = 'code';
	$view['notices']->add(
		'cp_code_sent',
		sprintf(
			$resend
				/* translators: %s: the email address the visitor typed. */
				? esc_html__( 'If %s has an account here, a new code is on its way to it. Use the code from the newest email: earlier codes stop working.', 'mankai-crm' )
				/* translators: %s: the email address the visitor typed. */
				: esc_html__( 'If %s has an account here, a 6-digit code is on its way to it. It works for 15 minutes.', 'mankai-crm' ),
			'<strong>' . esc_html( $view['email'] ) . '</strong>'
		),
		'message'
	);
	return $view;
}

/**
 * A code tried: sign in and go on when it checks out, otherwise back to the code step.
 *
 * @param array  $view The screen so far.
 * @param string $code What was typed.
 * @return array
 */
function mankai_portal_login_code_view_verify( array $view, $code ) {
	$view['step'] = 'code';
	if ( ! mankai_portal_login_code_budget( 'try', $view['email'] ) ) {
		$view['notices']->add( 'cp_code_busy', __( 'That’s a lot of tries. Please wait a while, then send yourself a new code, or sign in with your password.', 'mankai-crm' ) );
		return $view;
	}
	$user     = mankai_portal_login_code_user( $view['email'] );
	$selector = $user ? (string) get_user_meta( $user->ID, 'mankai_login_code_selector', true ) : '';
	if ( $user && mankai_portal_login_code_check( $user, $code ) ) {
		/**
		 * Fires when a client's emailed code checked out, before they are signed in.
		 *
		 * @param WP_User $user     The client.
		 * @param string  $selector The code's selector (the one in its sign-in link).
		 */
		do_action( 'mankai_portal_login_code_verified', $user, $selector );
		$signed = mankai_portal_login_code_sign_in( $user, $view['remember'] );
		if ( ! is_wp_error( $signed ) ) {
			mankai_portal_login_code_redirect( $signed, $view['redirect'] );
		}
		$view['notices'] = $signed;
		return $view;
	}
	$view['notices']->add( 'cp_code_wrong', __( 'That code didn’t work. Check it, or send yourself a new one.', 'mankai-crm' ) );
	return $view;
}

/**
 * A sign-in link opened: the code step for its account with the code filled in. Nothing is signed in
 * here; the client presses Sign in.
 *
 * @param array  $view The screen so far.
 * @param string $link The link's "selector-code".
 * @return array
 */
function mankai_portal_login_code_view_link( array $view, $link ) {
	$parts = explode( '-', $link, 2 );
	$user  = mankai_portal_login_code_user_by_selector( $parts[0] );
	if ( ! $user || empty( $parts[1] ) ) {
		$view['notices']->add( 'cp_code_link', __( 'This sign-in link has expired or was already used. Send yourself a new code.', 'mankai-crm' ) );
		return $view;
	}
	$view['step']  = 'code';
	$view['email'] = $user->user_email;
	$view['code']  = substr( preg_replace( '/\D/', '', $parts[1] ), 0, 6 );
	$view['notices']->add( 'cp_code_link', __( 'Your code is filled in. Press Sign in to finish.', 'mankai-crm' ), 'message' );
	return $view;
}

/**
 * Where the cursor starts: the email box, the code box, or Sign in when a link filled the code in.
 *
 * @param array $view The screen.
 * @return string Element id.
 */
function mankai_portal_login_code_focus( array $view ) {
	if ( 'email' === $view['step'] ) {
		return 'cp-code-email';
	}
	return '' !== $view['code'] ? 'wp-submit' : 'cp-code';
}

/**
 * Send the signed-in client on, the way wp-login.php does after a password (login_redirect takes a
 * client to their portal).
 *
 * @param WP_User $user      The client.
 * @param string  $requested Where they were headed, or ''.
 * @return void
 */
function mankai_portal_login_code_redirect( WP_User $user, $requested ) {
	/** This filter is documented in wp-login.php */
	$redirect = apply_filters( 'login_redirect', '' !== $requested ? $requested : admin_url(), $requested, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, applied as wp-login.php applies it after a password.
	wp_safe_redirect( $redirect );
	exit;
}

/**
 * The hidden fields both steps post: where the client was headed and, on the custom address, the
 * entry token.
 *
 * @param string $redirect Where the client was headed.
 * @return void
 */
function mankai_portal_login_code_hidden_fields( $redirect ) {
	if ( '' !== $redirect ) {
		echo '<input type="hidden" name="redirect_to" value="' . esc_attr( $redirect ) . '" />';
	}
	mankai_portal_login_entry_field();
}

/**
 * The step's form, and the links under it.
 *
 * @param array $view The screen.
 * @return void
 */
function mankai_portal_login_code_form( array $view ) {
	$action = site_url( 'wp-login.php?action=mankai-code', 'login_post' );
	echo '<form name="cp-codeform" id="cp-codeform" action="' . esc_url( $action ) . '" method="post">';
	if ( 'email' === $view['step'] ) {
		echo '<p><label for="cp-code-email">' . esc_html__( 'Email address', 'mankai-crm' ) . '</label>';
		echo '<input type="email" name="cp_code_email" id="cp-code-email" class="input" value="' . esc_attr( $view['email'] ) . '" size="20" autocapitalize="off" autocomplete="email" required="required" placeholder="' . esc_attr__( 'name@example.com', 'mankai-crm' ) . '" /></p>';
		echo '<input type="hidden" name="cp_code_step" value="send" />';
		mankai_portal_login_code_hidden_fields( $view['redirect'] );
		echo '<p class="submit"><input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="' . esc_attr__( 'Email me a code', 'mankai-crm' ) . '" /></p>';
		echo '</form>';
		echo '<p id="nav"><a href="' . esc_url( wp_login_url( $view['redirect'] ) ) . '">' . esc_html__( 'Sign in with your password', 'mankai-crm' ) . '</a></p>';
		return;
	}
	// No maxlength or pattern: a pasted " 123 456" or "Your code is 123 456" would lose digits to them.
	// login-page.js keeps the first six digits, and mankai_portal_login_code_check() drops everything else.
	echo '<p><label for="cp-code">' . esc_html__( '6-digit code', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="cp_code" id="cp-code" class="input cp-code-input" value="' . esc_attr( $view['code'] ) . '" size="7" inputmode="numeric" autocomplete="one-time-code" required="required" placeholder="123 456" /></p>';
	echo '<input type="hidden" name="cp_code_email" value="' . esc_attr( $view['email'] ) . '" />';
	echo '<input type="hidden" name="cp_code_step" value="verify" />';
	mankai_portal_login_code_hidden_fields( $view['redirect'] );
	echo '<p class="forgetmenot"><input name="rememberme" type="checkbox" id="rememberme" value="forever"' . checked( $view['remember'], true, false ) . ' /> <label for="rememberme">' . esc_html__( 'Remember me', 'mankai-crm' ) . '</label></p>';
	echo '<p class="submit"><input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="' . esc_attr__( 'Sign in', 'mankai-crm' ) . '" /></p>';
	echo '</form>';
	// "Send a new code" posts this form from the links below (form="cp-code-resend"); it has no fields to show.
	echo '<form id="cp-code-resend" action="' . esc_url( $action ) . '" method="post" hidden>';
	echo '<input type="hidden" name="cp_code_email" value="' . esc_attr( $view['email'] ) . '" />';
	echo '<input type="hidden" name="cp_code_step" value="send" /><input type="hidden" name="cp_code_resend" value="1" />';
	mankai_portal_login_code_hidden_fields( $view['redirect'] );
	echo '</form>';
	echo '<p id="nav"><button type="submit" form="cp-code-resend" class="cp-code-resend">' . esc_html__( 'Send a new code', 'mankai-crm' ) . '</button>';
	echo esc_html( (string) ( $GLOBALS['login_link_separator'] ?? ' | ' ) );
	echo '<a href="' . esc_url( add_query_arg( 'action', 'mankai-code', wp_login_url( $view['redirect'] ) ) ) . '">' . esc_html__( 'Use a different email', 'mankai-crm' ) . '</a></p>';
}

/**
 * The heading and the line under it on the code screens (page-shell.php shows them).
 *
 * @return array{0:string,1:string}
 */
function mankai_portal_login_code_heading() {
	if ( 'code' === ( $GLOBALS['mankai_portal_login_code_step'] ?? '' ) ) {
		return array( __( 'Check your email', 'mankai-crm' ), __( 'Enter the 6-digit code from the email to sign in.', 'mankai-crm' ) );
	}
	return array( __( 'Sign in with a code', 'mankai-crm' ), __( 'No password needed: we’ll email you a 6-digit code.', 'mankai-crm' ) );
}

add_action( 'login_enqueue_scripts', 'mankai_portal_login_code_enqueue', 11 );
/**
 * With the login design on, the code button's and screens' styles (assets/css/portal-login-code.css),
 * after the page's own stylesheet.
 *
 * @return void
 */
function mankai_portal_login_code_enqueue() {
	$cfg = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) || ! mankai_portal_login_codes_enabled() ) {
		return;
	}
	$rel = 'assets/css/portal-login-code.css';
	wp_enqueue_style(
		'mankai-login-code',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		array( 'mankai-login' ),
		function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION
	);
}

add_filter( 'shake_error_codes', 'mankai_portal_login_code_shake' );
/**
 * Shake the form for a wrong code or a missing email, as WordPress does for a wrong password.
 *
 * @param string[] $codes Error codes that shake the form.
 * @return string[]
 */
function mankai_portal_login_code_shake( $codes ) {
	return array_merge( (array) $codes, array( 'cp_code_wrong', 'cp_code_email' ) );
}

add_filter( 'lost_password_html_link', 'mankai_portal_login_code_offer' );
/**
 * Offer a sign-in code under the password form: "Password not working?" and a second button after Log
 * In with the login design on, a link beside "Lost your password?" without it.
 *
 * @param string $html The "Lost your password?" link.
 * @return string
 */
function mankai_portal_login_code_offer( $html ) {
	if ( 'login' !== ( $GLOBALS['action'] ?? '' ) || ! mankai_portal_login_codes_enabled() ) {
		return $html;
	}
	$redirect = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$url      = add_query_arg( 'action', 'mankai-code', wp_login_url( $redirect ) );
	$cfg      = mankai_portal_login_get_settings();
	if ( empty( $cfg['enabled'] ) ) {
		return '<a class="cp-code-offer" href="' . esc_url( $url ) . '">' . esc_html__( 'Email me a sign-in code', 'mankai-crm' ) . '</a>' . esc_html( (string) ( $GLOBALS['login_link_separator'] ?? ' | ' ) ) . $html;
	}
	return '<span class="cp-code-or">' . esc_html__( 'Password not working?', 'mankai-crm' ) . '</span><a class="cp-code-offer" href="' . esc_url( $url ) . '">' . esc_html__( 'Email me a sign-in code', 'mankai-crm' ) . '</a>' . $html;
}
