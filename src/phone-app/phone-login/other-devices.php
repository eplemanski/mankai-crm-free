<?php
/**
 * "Sign out of other devices" on the account panel.
 *
 * A staff login in the app lasts 90 days and renews itself (bootstrap.php, renew.php), so nothing ends a login
 * that was left on a lost phone or a shared computer. This is the CRM's own way to end it, without a trip to the
 * WordPress profile screen: one button, in the desktop CRM's account panel and on the phone app's More page,
 * that ends every other login of the person who is signed in and stops notifications on those devices, and keeps
 * the login and the notifications of the one they press it on (WordPress's wp_destroy_other_sessions()).
 *
 * On the desktop the button plugs into the account panel through the mankai_mobile_account_settings_sections hook,
 * late, so it is the last section. On the phone it is a row of the More page, directly above Log out
 * (mankai_mobile_more_account_rows): the phone's account page holds settings only (the owner, 2026-11-14).
 * The click asks first in the app's own dialog
 * (mankaiPortalDialog.confirm), then posts a nonce and this browser's push address to
 * wp_ajax_mankai_sign_out_other_devices. The handler checks the nonce, a staff permission and that the request is a POST,
 * and acts on the signed-in person only: it never reads a user from the request.
 *
 * Notifications stop with the logins. The push table (src/phone-app/push/store.php) ties a subscription to a person and
 * an address, never to a login, so a signed-out phone cannot be found by its login and would keep lighting up.
 * No mapping is needed: the page sends this browser's own push address (or none, when notifications are off
 * here) and the handler deletes every other subscription of the signed-in person, keeping only that one
 * (mankai_portal_pro_push_delete_other_subscriptions()). The address is untrusted input: it only decides which of the
 * person's own rows stay, so it can never reach a row of anyone else. A device that was signed out still holds its
 * subscription in its own browser; when someone signs in on it again, its notifications panel asks the server once
 * per login whether it still sends there (mankai_push_known, src/phone-app/push/device.php) and, told no, lets the
 * subscription go and shows notifications as off.
 *
 * Loaded by bootstrap.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Name of the AJAX action, and of the nonce it checks.
 *
 * @return string
 */
function mankai_portal_pro_phone_login_others_action() {
	return 'mankai_sign_out_other_devices';
}

/**
 * Where the button is drawn: the phone app's More page, or the desktop CRM's slide-over. Each gets its own
 * markup; the script and the handler are the same.
 *
 * @return string phone|desktop
 */
function mankai_portal_pro_phone_login_others_surface() {
	return ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) ? 'phone' : 'desktop';
}

/**
 * How many logins of a person are not the one this request is signed in with.
 *
 * @param int    $user_id User id.
 * @param string $token   Session token of this request.
 * @return int
 */
function mankai_portal_pro_phone_login_others_count( $user_id, $token ) {
	$manager = WP_Session_Tokens::get_instance( (int) $user_id );
	$others  = count( $manager->get_all() );
	if ( null !== $manager->get( (string) $token ) ) {
		--$others;
	}

	return max( 0, $others );
}

/**
 * What the button says after it ran: how many other devices were signed out, that notifications stopped on
 * them, or that there was nothing to do. Notifications can outlive a login (a login that ended another way
 * leaves its device subscribed), so they are counted on their own.
 *
 * @param int $count   Logins that were ended.
 * @param int $stopped Push subscriptions that were removed.
 * @return string
 */
function mankai_portal_pro_phone_login_others_message( $count, $stopped = 0 ) {
	$count   = max( 0, (int) $count );
	$stopped = max( 0, (int) $stopped );
	if ( 0 === $count && 0 === $stopped ) {
		return __( 'No other devices were signed in.', 'mankai-crm' );
	}
	if ( 0 === $count ) {
		/* translators: %d: how many other devices had their notifications stopped. */
		return sprintf( _n( 'No other devices were signed in. Notifications stopped on %d other device.', 'No other devices were signed in. Notifications stopped on %d other devices.', $stopped, 'mankai-crm' ), $stopped );
	}
	if ( 0 === $stopped ) {
		/* translators: %d: how many other devices were signed out. */
		return sprintf( _n( 'Signed out of %d other device.', 'Signed out of %d other devices.', $count, 'mankai-crm' ), $count );
	}

	/* translators: %d: how many other devices were signed out. */
	return sprintf( _n( 'Signed out of %d other device and stopped its notifications.', 'Signed out of %d other devices and stopped their notifications.', $count, 'mankai-crm' ), $count );
}

/**
 * Stop notifications on the person's other devices: remove every push subscription of theirs except the one
 * this browser sent. The address is untrusted; the store only compares its hash with the person's own rows.
 *
 * @param int    $user_id User id: the signed-in person.
 * @param string $keep    Push address of the browser the button was pressed on, '' when it has none.
 * @return int|null Subscriptions removed, or null when they could not be (the push store is unusable).
 */
function mankai_portal_pro_phone_login_others_stop_notifications( $user_id, $keep ) {
	if ( ! function_exists( 'mankai_portal_pro_push_delete_other_subscriptions' ) ) {
		return 0;
	}

	return mankai_portal_pro_push_delete_other_subscriptions( (int) $user_id, (string) $keep );
}

/**
 * Stop a request that is not allowed to end logins, saying why in the page's own words.
 *
 * @param string $message Sentence for the person.
 * @param int    $status  HTTP status.
 * @return void
 */
function mankai_portal_pro_phone_login_others_refuse( $message, $status ) {
	wp_send_json_error( array( 'message' => $message ), (int) $status );
}

/**
 * AJAX: end every other login of the signed-in person and stop notifications on every other device, and keep
 * this one for both.
 *
 * Nonce first, then a staff permission, then a POST. The person is whoever is signed in; nothing in the
 * request names a user. When this request carries no login token (so there is no "this one" to keep), nothing
 * is ended: ending them all would sign the person out of the page they are pressing the button on. The one
 * thing the page does send is this browser's push address (empty when notifications are off here): the
 * person's subscriptions other than that one are removed, and it is used for nothing else.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_others_ajax() {
	check_ajax_referer( mankai_portal_pro_phone_login_others_action(), 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_portal_pro_phone_login_others_refuse( __( 'You are not allowed to sign out other devices.', 'mankai-crm' ), 403 );
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	if ( 'POST' !== $method ) {
		mankai_portal_pro_phone_login_others_refuse( __( 'This needs a POST request.', 'mankai-crm' ), 405 );
	}

	$user_id = (int) get_current_user_id();
	$token   = (string) wp_get_session_token();
	if ( 1 > $user_id || '' === $token ) {
		mankai_portal_pro_phone_login_others_refuse( __( 'Could not tell which login is this one, so nothing was changed. Sign in again, then try once more.', 'mankai-crm' ), 400 );
	}

	$before = mankai_portal_pro_phone_login_others_count( $user_id, $token );
	wp_destroy_other_sessions();
	$ended = max( 0, $before - mankai_portal_pro_phone_login_others_count( $user_id, $token ) );

	$keep    = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( (string) $_POST['endpoint'] ) ) : '';
	$stopped = mankai_portal_pro_phone_login_others_stop_notifications( $user_id, $keep );
	if ( null === $stopped ) {
		wp_send_json_error(
			array(
				'count'   => $ended,
				'message' => mankai_portal_pro_phone_login_others_message( $ended ) . ' ' . __( 'Their notifications could not be stopped. Press the button again.', 'mankai-crm' ),
			),
			500
		);
	}

	wp_send_json_success(
		array(
			'count'   => $ended,
			'stopped' => $stopped,
			'message' => mankai_portal_pro_phone_login_others_message( $ended, $stopped ),
		)
	);
}

/**
 * The sentences the script says: the question before it ends anything, the busy button, and the two things that can go wrong.
 *
 * @return array<string,string>
 */
function mankai_portal_pro_phone_login_others_strings() {
	return array(
		'confirmTitle'   => __( 'Sign out of other devices?', 'mankai-crm' ),
		'confirmMessage' => __( 'This ends your login on every other phone and computer, and stops notifications on them. You stay signed in here.', 'mankai-crm' ),
		'confirmOk'      => __( 'Sign out', 'mankai-crm' ),
		'cancel'         => __( 'Cancel', 'mankai-crm' ),
		'working'        => __( 'Signing out…', 'mankai-crm' ),
		'failed'         => __( 'Couldn\'t sign out of other devices. Check your connection and try again.', 'mankai-crm' ),
		'noDialog'       => __( 'Couldn\'t ask first, so nothing was changed. Reload the page and try again.', 'mankai-crm' ),
		'noAddress'      => __( 'Couldn\'t check notifications on this device, so nothing was changed. Reload the page and try again.', 'mankai-crm' ),
	);
}

/**
 * Data for the script.
 *
 * @return array<string,mixed>
 */
function mankai_portal_pro_phone_login_others_script_data() {
	return array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'action'  => mankai_portal_pro_phone_login_others_action(),
		'nonce'   => wp_create_nonce( mankai_portal_pro_phone_login_others_action() ),
		'strings' => mankai_portal_pro_phone_login_others_strings(),
	);
}

/**
 * The button: a row of the More page on the phone (icon and words, like the rows beside it), the desktop
 * CRM's own row on the slide-over.
 *
 * @param string $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_phone_login_others_button( $surface ) {
	$label = __( 'Sign out of other devices', 'mankai-crm' );
	if ( 'phone' === $surface ) {
		return '<button type="button" class="cpm-more__item cpm-more__item--button" data-cp-other-devices-action>'
			. '<span class="cpm-more__glyph" aria-hidden="true">' . mankai_mobile_icon( 'monitor', 24 ) . '</span>'
			. '<span class="cpm-more__label cpm-others__label">' . esc_html( $label ) . '</span></button>';
	}

	// The panel's own row: the icon, the words (the script swaps them while it works) and a chevron, like the row above it.
	$icon    = function_exists( 'mankai_mobile_icon' ) ? mankai_mobile_icon( 'monitor', 16 ) : '';
	$chevron = function_exists( 'mankai_mobile_icon' ) ? mankai_mobile_icon( 'chevron-right', 16 ) : '';
	return '<button type="button" class="cp-account-panel__row-link" data-cp-other-devices-action>' . $icon . '<span class="cp-account-panel__row-text"><span class="cp-account-panel__row-title cpm-others__label">' . esc_html( $label ) . '</span></span>' . $chevron . '</button>';
}

/**
 * The line under the button, the one place that says what it does.
 *
 * @param string $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_phone_login_others_hint( $surface ) {
	$class = 'phone' === $surface ? 'cpm-help' : 'cp-account-panel__hint';

	return '<p class="' . esc_attr( $class ) . '">' . esc_html__( 'Ends your login on every other phone and computer, and stops notifications on them. This one stays signed in.', 'mankai-crm' ) . '</p>';
}

/**
 * The answer line the script fills: green when it worked, red when it did not, hidden until there is something to say.
 *
 * @param string $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_phone_login_others_message_line( $surface ) {
	$class = 'phone' === $surface ? 'cpm-form-msg' : 'cp-account-panel__others-msg';

	return '<p class="' . esc_attr( $class ) . '" role="status" data-cp-other-devices-msg hidden></p>';
}

/**
 * The desktop account panel's last section, the Security accordion of its edit view: the button, what it does,
 * and where its answer appears. The phone's account page prints nothing here: its button is a row of the More
 * page (mankai_portal_pro_phone_login_others_more_row()).
 *
 * @param mixed $user WP_User, unused: the button acts on whoever is signed in.
 * @return void
 */
function mankai_portal_pro_phone_login_others_section( $user ) {
	unset( $user );
	$surface = mankai_portal_pro_phone_login_others_surface();
	if ( 'phone' === $surface ) {
		return;
	}

	echo wp_kses( mankai_portal_account_panel_accordion_open( 'security', __( 'Security', 'mankai-crm' ), __( 'Logins on other devices', 'mankai-crm' ) ), mankai_phone_app_allowed_html() );
	echo '<div class="cp-account-panel__others" data-cp-other-devices>';
	echo wp_kses( mankai_portal_pro_phone_login_others_button( $surface ), mankai_phone_app_allowed_html() );
	echo wp_kses( mankai_portal_pro_phone_login_others_hint( $surface ), mankai_phone_app_allowed_html() );
	echo wp_kses( mankai_portal_pro_phone_login_others_message_line( $surface ), mankai_phone_app_allowed_html() );
	echo '</div>';
	echo wp_kses( mankai_portal_account_panel_accordion_close(), mankai_phone_app_allowed_html() );

	mankai_portal_pro_phone_login_others_print_script();
}

/**
 * The phone app's More page: the row above Log out, and the line under it where the answer appears. What the
 * button does is said in the question it asks before it does anything.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_others_more_row() {
	if ( ! function_exists( 'mankai_mobile_icon' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<li class="cpm-more__row" data-cp-other-devices>';
	echo wp_kses( mankai_portal_pro_phone_login_others_button( 'phone' ), mankai_phone_app_allowed_html() );
	echo wp_kses( mankai_portal_pro_phone_login_others_message_line( 'phone' ), mankai_phone_app_allowed_html() );
	echo '</li>';

	mankai_portal_pro_phone_login_others_print_script();
}

/**
 * The button's script with its data, on whichever page drew the button.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_others_print_script() {
	mankai_portal_print_script_file(
		'mankai-phone-other-devices',
		'src/phone-app/phone-login/other-devices.js',
		array(
			'mankaiOtherDevices' => mankai_portal_pro_phone_login_others_script_data(),
		)
	);
}

/**
 * The button's few styles, on staff screens only: the line and the answer under it on both surfaces, the
 * button's width on the desktop panel.
 *
 * @return void
 */
function mankai_portal_pro_phone_login_others_enqueue_styles() {
	if ( ! function_exists( 'mankai_admin_portal_is_staff_screen' ) || ! mankai_admin_portal_is_staff_screen() ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$path = __DIR__ . '/other-devices.css';
	$ver  = is_readable( $path ) ? (string) filemtime( $path ) : '1';
	wp_enqueue_style( 'mankai-phone-other-devices', trailingslashit( (string) MANKAI_PORTAL_URL ) . 'src/phone-app/phone-login/other-devices.css', array(), $ver );
}

add_action( 'mankai_mobile_account_settings_sections', 'mankai_portal_pro_phone_login_others_section', 99 );
add_action( 'mankai_mobile_more_account_rows', 'mankai_portal_pro_phone_login_others_more_row' );
add_action( 'admin_enqueue_scripts', 'mankai_portal_pro_phone_login_others_enqueue_styles', 30 );
add_action( 'wp_ajax_mankai_sign_out_other_devices', 'mankai_portal_pro_phone_login_others_ajax' );
