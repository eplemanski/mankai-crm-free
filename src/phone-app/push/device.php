<?php
/**
 * This device's notification controls on the account panel: the phone app's page, and the desktop CRM's
 * slide-over (device-desktop.php holds the desktop's own buttons, switches and styles).
 *
 * Preferences are per person. The browser subscription is per device.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/device-desktop.php';

/**
 * User id from the account hook. A WP_User or an int.
 *
 * @param mixed $user Hook argument.
 * @return int
 */
function mankai_portal_pro_push_device_user_id( $user ) {
	if ( is_object( $user ) && isset( $user->ID ) ) {
		return (int) $user->ID;
	}
	return (int) $user;
}

/**
 * Which account page the section is drawn on: the phone app's, or the desktop CRM's slide-over. The states,
 * the script and the saved choices are the same on both; the words, buttons and check rows differ.
 *
 * @return string phone|desktop
 */
function mankai_portal_pro_push_device_surface() {
	return ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) ? 'phone' : 'desktop';
}

/**
 * The class attribute of one kind of element in the section, for the surface it is drawn on: the phone kit's
 * on the phone, the desktop CRM's on the desktop (empty where the desktop's own field styles reach the bare tag).
 *
 * @param string $role    field, label, input, msg, intro or list.
 * @param string $surface phone|desktop.
 * @param string $extra   Classes to add after the surface's own.
 * @return string ` class="..."`, or an empty string when there is none.
 */
function mankai_portal_pro_push_device_class_attr( $role, $surface, $extra = '' ) {
	$classes = array(
		'phone'   => array(
			'field' => 'cpm-field',
			'label' => 'cpm-label',
			'input' => 'cpm-input',
			'msg'   => 'cpm-form-msg',
			'intro' => 'cpm-form-intro',
			'list'  => 'cpm-check-list',
		),
		'desktop' => array(
			'field' => 'crm-field',
			'label' => '',
			'input' => '',
			'msg'   => 'cpm-push__msg',
			'intro' => 'cpm-push__intro',
			'list'  => 'cpm-push__list',
		),
	);
	$set     = 'desktop' === $surface ? $classes['desktop'] : $classes['phone'];
	$list    = trim( ( $set[ $role ] ?? '' ) . ' ' . $extra );
	return '' === $list ? '' : ' class="' . esc_attr( $list ) . '"';
}

/**
 * An icon of the phone's icon set, or nothing when the set is not loaded.
 *
 * @param string $name Icon name.
 * @param int    $size Pixels.
 * @return string Static SVG.
 */
function mankai_portal_pro_push_device_icon( $name, $size ) {
	return function_exists( 'mankai_mobile_icon' ) ? mankai_mobile_icon( $name, $size ) : '';
}

/**
 * Device names the browser may claim.
 *
 * @return string[]
 */
function mankai_portal_pro_push_device_labels() {
	return array( 'iPhone', 'iPad', 'Android', 'This computer' );
}

/**
 * Device name from the browser's user agent.
 *
 * @return string
 */
function mankai_portal_pro_push_device_agent_label() {
	$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( false !== stripos( $agent, 'iPad' ) ) {
		return 'iPad';
	}
	if ( false !== stripos( $agent, 'iPhone' ) ) {
		return 'iPhone';
	}
	if ( false !== stripos( $agent, 'Android' ) ) {
		return 'Android';
	}
	return 'This computer';
}

/**
 * Keep a posted device name only when it is one of the four, else the user agent.
 *
 * @param mixed $label Posted label.
 * @return string
 */
function mankai_portal_pro_push_device_label( $label ) {
	$label = sanitize_text_field( is_scalar( $label ) ? (string) $label : '' );
	if ( in_array( $label, mankai_portal_pro_push_device_labels(), true ) ) {
		return $label;
	}
	return mankai_portal_pro_push_device_agent_label();
}

/**
 * Marker the browser keeps next to its subscription, so a different person signing in on this phone is noticed.
 *
 * @return string
 */
function mankai_portal_pro_push_device_user_marker() {
	$user_id = get_current_user_id();
	return $user_id ? substr( (string) wp_hash( 'cp-push-user|' . $user_id ), 0, 16 ) : '';
}

/**
 * A short mark of this login, never the token: the panel asks the server whether it still sends to this browser
 * once per login, so a device that signed in again is asked even if it was asked before.
 *
 * @return string
 */
function mankai_portal_pro_push_device_login_marker() {
	$token = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
	return '' === $token ? '' : substr( (string) wp_hash( 'cp-push-login|' . $token ), 0, 16 );
}

/**
 * Whether the posted keys are a P-256 public key and a 16-byte auth secret.
 *
 * @param string $p256dh Base64url public key.
 * @param string $auth   Base64url auth secret.
 * @return bool
 */
function mankai_portal_pro_push_device_keys_valid( $p256dh, $auth ) {
	if ( ! function_exists( 'mankai_portal_pro_push_b64url_decode' ) ) {
		return false;
	}
	$public = mankai_portal_pro_push_b64url_decode( (string) $p256dh );
	$secret = mankai_portal_pro_push_b64url_decode( (string) $auth );
	return is_string( $public ) && 65 === strlen( $public ) && "\x04" === $public[0]
		&& is_string( $secret ) && 16 === strlen( $secret );
}

/**
 * Whether session wording is on.
 *
 * @return bool
 */
function mankai_portal_pro_push_device_sessions_on() {
	return function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
}

/**
 * The title of each kind of notification. Three of them follow the sessions module; the last says "lock
 * screen" only where there is one.
 *
 * @param string $surface phone|desktop.
 * @return array<string,string>
 */
function mankai_portal_pro_push_device_pref_labels( $surface = 'phone' ) {
	$sessions = mankai_portal_pro_push_device_sessions_on();
	return array(
		'messages'          => __( 'Messages from clients', 'mankai-crm' ),
		'chat_requests'     => __( 'Chat requests', 'mankai-crm' ),
		'bookings'          => $sessions ? __( 'New bookings and changes', 'mankai-crm' ) : __( 'New appointments and changes', 'mankai-crm' ),
		'payments'          => __( 'Payments', 'mankai-crm' ),
		'paperwork'         => __( 'Questionnaires, contracts and quotes', 'mankai-crm' ),
		'galleries'         => __( 'Galleries', 'mankai-crm' ),
		'leads'             => __( 'New inquiries', 'mankai-crm' ),
		'reminders_evening' => __( 'Evening-before reminder', 'mankai-crm' ),
		'reminders_before'  => $sessions ? __( 'Reminder before each session', 'mankai-crm' ) : __( 'Reminder before each appointment', 'mankai-crm' ),
		'show_names'        => 'desktop' === $surface ? __( 'Show client names in notifications', 'mankai-crm' ) : __( 'Show client names on the lock screen', 'mankai-crm' ),
	);
}

/**
 * The line under each title: what sets that notification off (events: prefs.php, mankai_portal_pro_push_event_map()).
 *
 * @return array<string,string>
 */
function mankai_portal_pro_push_device_pref_hints() {
	$sessions = mankai_portal_pro_push_device_sessions_on();
	return array(
		'messages'          => __( 'A client writes or finishes a request.', 'mankai-crm' ),
		'chat_requests'     => __( 'A visitor on your website asks to chat with a person.', 'mankai-crm' ),
		'bookings'          => $sessions ? __( 'A session is booked, moved or cancelled.', 'mankai-crm' ) : __( 'An appointment is booked, moved or cancelled.', 'mankai-crm' ),
		'payments'          => __( 'A payment, a print order or an overdue invoice.', 'mankai-crm' ),
		'paperwork'         => __( 'A client completes, signs or replies.', 'mankai-crm' ),
		'galleries'         => __( 'Picks come in, or a gallery is about to close.', 'mankai-crm' ),
		'leads'             => __( 'Someone sends your contact form.', 'mankai-crm' ),
		'reminders_evening' => $sessions ? __( 'At 6 PM, if you have a session tomorrow.', 'mankai-crm' ) : __( 'At 6 PM, if you have an appointment tomorrow.', 'mankai-crm' ),
		'reminders_before'  => __( 'A heads-up shortly before it starts.', 'mankai-crm' ),
		'show_names'        => __( 'Off: notifications say what happened, not who.', 'mankai-crm' ),
	);
}

/**
 * How the kinds of notification are grouped on the page: a title and the preference keys under it.
 *
 * @return array<int,array{title:string,keys:string[]}>
 */
function mankai_portal_pro_push_device_pref_groups() {
	return array(
		array(
			'title' => __( 'Activity', 'mankai-crm' ),
			'keys'  => array( 'messages', 'chat_requests', 'bookings', 'payments', 'paperwork', 'galleries', 'leads' ),
		),
		array(
			'title' => __( 'Reminders', 'mankai-crm' ),
			'keys'  => array( 'reminders_evening', 'reminders_before' ),
		),
		array(
			'title' => __( 'Privacy', 'mankai-crm' ),
			'keys'  => array( 'show_names' ),
		),
	);
}

/**
 * Lead hours the select may store. Anything else is 2.
 *
 * @param mixed $value Stored or posted hours.
 * @return int
 */
function mankai_portal_pro_push_device_hours( $value ) {
	$hours = (int) $value;
	return in_array( $hours, array( 1, 2, 3, 6 ), true ) ? $hours : 2;
}

/**
 * Preference values handed to the settings script.
 *
 * @param array<string,mixed> $prefs Stored preferences.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_device_public_prefs( array $prefs ) {
	$out = array();
	foreach ( array_keys( mankai_portal_pro_push_device_pref_labels() ) as $key ) {
		$out[ $key ] = ! empty( $prefs[ $key ] );
	}
	$out['reminder_lead_hours'] = mankai_portal_pro_push_device_hours( $prefs['reminder_lead_hours'] ?? 2 );
	return $out;
}

/**
 * What the settings script says after a tap: the words on a busy button and the lines for the two
 * message lines. The sentences for each state of this device are printed with the section instead.
 *
 * @param string $surface phone|desktop.
 * @return array<string,string>
 */
function mankai_portal_pro_push_device_strings( $surface = 'phone' ) {
	$strings = array(
		'turningOn'    => __( 'Turning on…', 'mankai-crm' ),
		'turningOff'   => __( 'Turning off…', 'mankai-crm' ),
		'sending'      => __( 'Sending…', 'mankai-crm' ),
		'turnOnFailed' => __( 'Couldn\'t turn on notifications. Check your connection and try again.', 'mankai-crm' ),
		'turnOnLater'  => __( 'Notifications weren\'t turned on. Tap the button to try again.', 'mankai-crm' ),
		'testSent'     => __( 'Test sent. It should arrive in a few seconds.', 'mankai-crm' ),
		'testFailed'   => __( 'The test didn\'t go through. Check your connection and try again.', 'mankai-crm' ),
		'testNone'     => __( 'Nothing was sent. Turn notifications off and on again, then try once more.', 'mankai-crm' ),
		'testWait'     => __( 'A test was just sent. Wait a few seconds, then try again.', 'mankai-crm' ),
		'saved'        => __( 'Saved.', 'mankai-crm' ),
		'saveFailed'   => __( 'Couldn\'t save. Check your connection and try again.', 'mankai-crm' ),
	);
	if ( 'desktop' === $surface ) {
		// A computer's button is clicked, not tapped, and Do Not Disturb or Focus can hide its test.
		$strings['turnOnLater'] = __( 'Notifications weren\'t turned on. Click the button to try again.', 'mankai-crm' );
		$strings['testSent']    = __( 'Test sent. It should appear in a few seconds. If it doesn\'t, check that Do Not Disturb or Focus is off on this computer.', 'mankai-crm' );
	}
	return $strings;
}

/**
 * Data for the settings script.
 *
 * @param array<string,mixed> $prefs   Stored preferences.
 * @param string              $surface phone|desktop.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_device_script_data( array $prefs, $surface = 'phone' ) {
	return array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'mankai_push_device' ),
		'vapid'   => function_exists( 'mankai_portal_pro_push_vapid_public_b64' ) ? mankai_portal_pro_push_vapid_public_b64() : '',
		'label'   => mankai_portal_pro_push_device_label( '' ),
		'surface' => 'desktop' === $surface ? 'desktop' : 'phone',
		'user'    => mankai_portal_pro_push_device_user_marker(),
		'login'   => mankai_portal_pro_push_device_login_marker(),
		'prefs'   => mankai_portal_pro_push_device_public_prefs( $prefs ),
		'strings' => mankai_portal_pro_push_device_strings( $surface ),
	);
}

/**
 * One button for a state block, drawn with the phone kit or the desktop CRM's buttons. The script finds it
 * by its action: on, off or test.
 *
 * @param string $action  What it does.
 * @param string $label   Visible words.
 * @param string $icon    A mankai_mobile_icon() name (the desktop's buttons carry words only).
 * @param bool   $primary True for the filled button (the one thing this state asks for).
 * @param string $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_button( $action, $label, $icon, $primary = false, $surface = 'phone' ) {
	if ( 'desktop' === $surface ) {
		return mankai_portal_pro_push_device_desktop_button( $action, $label, $primary );
	}
	$class = $primary ? 'cpm-action-primary' : 'cpm-action-secondary';
	return '<button type="button" class="' . esc_attr( $class ) . '" data-cp-push-action="' . esc_attr( $action ) . '">' . mankai_mobile_button_inner( $label, $icon ) . '</button>';
}

/**
 * The states of a device that can do notifications: on, or off. Each block is a coloured icon, a title,
 * a line under it and the buttons that fit (tone: the icon circle's colour).
 *
 * @param string $surface phone|desktop.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_pro_push_device_states_ready( $surface = 'phone' ) {
	$desktop = 'desktop' === $surface;
	$test    = mankai_portal_pro_push_device_button( 'test', __( 'Send a test notification', 'mankai-crm' ), 'send', false, $surface );
	$off     = mankai_portal_pro_push_device_button( 'off', __( 'Turn off notifications', 'mankai-crm' ), 'bell-off', false, $surface );
	return array(
		'on'  => array(
			'tone'    => 'on',
			'icon'    => 'bell',
			'title'   => __( 'Notifications are on', 'mankai-crm' ),
			'hint'    => $desktop
				? __( 'You\'ll get them on this computer while your browser is running, even when the CRM isn\'t open.', 'mankai-crm' )
				: __( 'You\'ll get them on this phone, even when the app is closed.', 'mankai-crm' ),
			'buttons' => $desktop ? array( $test, $off ) : array( $off, $test ),
		),
		'off' => array(
			'tone'    => 'off',
			'icon'    => 'bell-off',
			'title'   => __( 'Notifications are off', 'mankai-crm' ),
			'hint'    => $desktop
				? __( 'Turn them on to hear about new messages, bookings and payments on this computer.', 'mankai-crm' )
				: __( 'Turn them on to hear about new messages, bookings and payments on this phone.', 'mankai-crm' ),
			'buttons' => array(
				mankai_portal_pro_push_device_button( 'on', __( 'Turn on notifications', 'mankai-crm' ), 'bell', true, $surface ),
			),
		),
	);
}

/**
 * The states of a phone that cannot get notifications right now, and what to do about each. The blocked
 * state's steps depend on the phone, so it carries one line per platform (the script shows the one that fits).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_pro_push_device_states_stuck_phone() {
	return array(
		'denied'      => array(
			'tone'  => 'blocked',
			'icon'  => 'bell-off',
			'title' => __( 'Notifications are blocked', 'mankai-crm' ),
			'hints' => array(
				'ios'     => __( 'Open the Settings app, tap Notifications, choose this app and turn on Allow Notifications. Then come back here.', 'mankai-crm' ),
				'android' => __( 'Open this app\'s info in your phone\'s Settings (or tap the lock icon next to the address in Chrome), choose Notifications and allow them. Then reload this page.', 'mankai-crm' ),
				'other'   => __( 'Allow notifications for this site in your browser\'s settings, then reload this page.', 'mankai-crm' ),
			),
		),
		'ios'         => array(
			'tone'  => 'info',
			'icon'  => 'share',
			'title' => __( 'Add the app to your Home Screen first', 'mankai-crm' ),
			'hint'  => __( 'On iPhone and iPad, notifications only work in the app. Tap Share, then Add to Home Screen, open the app from your Home Screen and turn them on here.', 'mankai-crm' ),
		),
		'ios-old'     => array(
			'tone'  => 'warn',
			'icon'  => 'info',
			'title' => __( 'This iPhone can\'t show notifications yet', 'mankai-crm' ),
			'hint'  => __( 'Notifications need iOS or iPadOS 16.4 or newer. Update, then come back here.', 'mankai-crm' ),
		),
		'unsupported' => array(
			'tone'  => 'warn',
			'icon'  => 'info',
			'title' => __( 'This browser can\'t show notifications', 'mankai-crm' ),
			'hint'  => __( 'Try Chrome on Android, or Safari on iPhone with the app on your Home Screen.', 'mankai-crm' ),
		),
	);
}

/**
 * The states of a device that cannot get notifications right now: the ones that depend on the device
 * (blocked, or no support) and the one that is the same for both, a page that is not on https.
 *
 * @param string $surface phone|desktop.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_pro_push_device_states_stuck( $surface = 'phone' ) {
	$states             = 'desktop' === $surface ? mankai_portal_pro_push_device_desktop_states_stuck() : mankai_portal_pro_push_device_states_stuck_phone();
	$states['insecure'] = array(
		'tone'  => 'warn',
		'icon'  => 'info',
		'title' => __( 'Notifications need a secure connection', 'mankai-crm' ),
		'hint'  => __( 'Browsers only allow notifications on pages opened with https. Open the secure address of this site, then come back here.', 'mankai-crm' ),
	);
	return $states;
}

/**
 * One state block. Printed hidden: the settings script shows the one that is true.
 *
 * @param string              $key   State name (data-cp-push-state).
 * @param array<string,mixed> $state Block from the two lists above.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_state_html( $key, array $state ) {
	$hints = isset( $state['hints'] ) ? (array) $state['hints'] : array( '' => (string) ( $state['hint'] ?? '' ) );
	$html  = '<div class="cpm-push__state" data-cp-push-state="' . esc_attr( $key ) . '" hidden>';
	$html .= '<div class="cpm-push__status">';
	$html .= '<span class="cpm-push__tile cpm-push__tile--' . esc_attr( $state['tone'] ) . '" aria-hidden="true">' . mankai_portal_pro_push_device_icon( $state['icon'], 20 ) . '</span>';
	$html .= '<div class="cpm-push__status-text"><p class="cpm-push__title">' . esc_html( $state['title'] ) . '</p>';
	foreach ( $hints as $platform => $text ) {
		$only  = '' === (string) $platform ? '' : ' data-cp-push-for="' . esc_attr( $platform ) . '" hidden';
		$html .= '<p class="cpm-push__hint"' . $only . '>' . esc_html( $text ) . '</p>';
	}
	$html .= '</div></div>';
	if ( ! empty( $state['buttons'] ) ) {
		$html .= '<div class="cpm-push__actions">' . implode( '', (array) $state['buttons'] ) . '</div>';
	}
	return $html . '</div>';
}

/**
 * Every state block, in one live region so a change of state is read out.
 *
 * @param string $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_states_html( $surface = 'phone' ) {
	$html = '<div class="cpm-push__states" aria-live="polite">';
	foreach ( array_merge( mankai_portal_pro_push_device_states_ready( $surface ), mankai_portal_pro_push_device_states_stuck( $surface ) ) as $key => $state ) {
		$html .= mankai_portal_pro_push_device_state_html( $key, $state );
	}
	return $html . '</div>';
}

/**
 * One kind of notification as a check row: the title, and a line under it. The phone kit's check on the
 * phone, a switch on the desktop.
 *
 * @param string $key     Preference key.
 * @param string $title   Visible title.
 * @param string $hint    What sets it off.
 * @param bool   $on      Whether it is checked.
 * @param string $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_check_html( $key, $title, $hint, $on, $surface = 'phone' ) {
	if ( 'desktop' === $surface ) {
		return mankai_portal_pro_push_device_desktop_check_html( $key, $title, $hint, $on );
	}
	$id = 'cp-push-pref-' . str_replace( '_', '-', (string) $key );
	return '<label class="cpm-check" for="' . esc_attr( $id ) . '">'
		. '<input class="cpm-check__input" type="checkbox" id="' . esc_attr( $id ) . '" data-cp-push-pref="' . esc_attr( $key ) . '"' . checked( $on, true, false ) . ' />'
		. '<span class="cpm-check__mark" aria-hidden="true"></span>'
		. '<span class="cpm-check__body"><span class="cpm-check__title">' . esc_html( $title ) . '</span><span class="cpm-check__hint">' . esc_html( $hint ) . '</span></span>'
		. '</label>';
}

/**
 * How many hours before a session the reminder comes. It shows only while that reminder is on.
 *
 * @param array<string,mixed> $prefs   Stored preferences.
 * @param string              $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_hours_html( array $prefs, $surface = 'phone' ) {
	$hours   = mankai_portal_pro_push_device_hours( $prefs['reminder_lead_hours'] ?? 2 );
	$options = array(
		1 => __( '1 hour', 'mankai-crm' ),
		2 => __( '2 hours', 'mankai-crm' ),
		3 => __( '3 hours', 'mankai-crm' ),
		6 => __( '6 hours', 'mankai-crm' ),
	);
	$hidden  = empty( $prefs['reminders_before'] ) ? ' hidden' : '';
	$html    = '<div' . mankai_portal_pro_push_device_class_attr( 'field', $surface, 'cpm-push__hours' ) . ' data-cp-push-hours' . $hidden . '>';
	$html   .= '<label' . mankai_portal_pro_push_device_class_attr( 'label', $surface ) . ' for="cp-push-pref-reminder-lead-hours">' . esc_html__( 'How long before', 'mankai-crm' ) . '</label>';
	$html   .= '<select' . mankai_portal_pro_push_device_class_attr( 'input', $surface ) . ' id="cp-push-pref-reminder-lead-hours" data-cp-push-pref="reminder_lead_hours">';
	foreach ( $options as $value => $label ) {
		$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $hours, (int) $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $html . '</select></div>';
}

/**
 * One titled group of kinds of notification.
 *
 * @param array{title:string,keys:string[]} $group   Group from mankai_portal_pro_push_device_pref_groups().
 * @param array<string,mixed>               $prefs   Stored preferences.
 * @param string                            $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_group_html( array $group, array $prefs, $surface = 'phone' ) {
	$titles = mankai_portal_pro_push_device_pref_labels( $surface );
	$hints  = mankai_portal_pro_push_device_pref_hints();
	$html   = '<h3 class="cpm-push__group-title">' . esc_html( $group['title'] ) . '</h3><div' . mankai_portal_pro_push_device_class_attr( 'list', $surface ) . '>';
	foreach ( $group['keys'] as $key ) {
		$html .= mankai_portal_pro_push_device_check_html( $key, $titles[ $key ], $hints[ $key ], ! empty( $prefs[ $key ] ), $surface );
	}
	$html .= '</div>';
	if ( in_array( 'reminders_before', $group['keys'], true ) ) {
		$html .= mankai_portal_pro_push_device_hours_html( $prefs, $surface );
	}
	return $html;
}

/**
 * The kinds of notification, and the message line that says whether a change was saved. Shown only
 * while this device is on or off: one that cannot get notifications has nothing to choose yet.
 *
 * @param array<string,mixed> $prefs   Stored preferences.
 * @param string              $surface phone|desktop.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_kinds_html( array $prefs, $surface = 'phone' ) {
	$html  = '<div class="cpm-push__kinds" data-cp-push-kinds hidden>';
	$html .= '<p' . mankai_portal_pro_push_device_class_attr( 'intro', $surface ) . '>' . esc_html__( 'Choose what you hear about. Your choices apply to every device you\'ve turned notifications on for.', 'mankai-crm' ) . '</p>';
	foreach ( mankai_portal_pro_push_device_pref_groups() as $group ) {
		$html .= mankai_portal_pro_push_device_group_html( $group, $prefs, $surface );
	}
	return $html . '<p' . mankai_portal_pro_push_device_class_attr( 'msg', $surface, 'cpm-push__saved' ) . ' role="status" data-cp-push-saved hidden></p></div>';
}

/**
 * The Notifications section of the account panel, on the phone app's page and the desktop CRM's slide-over.
 *
 * @param mixed $user WP_User or user id.
 * @return void
 */
function mankai_portal_pro_push_device_render( $user ) {
	$surface = mankai_portal_pro_push_device_surface();
	if ( 'phone' === $surface && ( ! function_exists( 'mankai_mobile_button_inner' ) || ! function_exists( 'mankai_mobile_account_section_open' ) ) ) {
		return;
	}
	$prefs = array();
	if ( function_exists( 'mankai_portal_pro_push_get_prefs' ) ) {
		$loaded = mankai_portal_pro_push_get_prefs( mankai_portal_pro_push_device_user_id( $user ) );
		if ( is_array( $loaded ) ) {
			$prefs = $loaded;
		}
	}

	// Every state's markup is printed hidden and the script shows the one that is true; it adds no text of its own.
	// On the desktop the section is an accordion of the panel's edit view, and its switches save themselves: the panel's unsaved-changes guard ignores them.
	// On the phone it is one of the account page's sections, closed until it is tapped.
	if ( 'desktop' === $surface ) {
		echo wp_kses( mankai_portal_account_panel_accordion_open( 'notifications', __( 'Notifications', 'mankai-crm' ), __( 'On this computer, and what to tell you about', 'mankai-crm' ) ), mankai_phone_app_allowed_html() );
		echo '<section class="cpm-push cpm-push--desktop" data-cp-guard-ignore="1" data-cp-push-device="1">';
	} else {
		echo wp_kses( mankai_mobile_account_section_open( 'notifications', __( 'Notifications', 'mankai-crm' ) ), mankai_phone_app_allowed_html() );
		echo '<section class="cpm-push" data-cp-push-device="1">';
	}
	echo wp_kses( mankai_portal_pro_push_device_states_html( $surface ), mankai_phone_app_allowed_html() );
	echo wp_kses( '<p' . mankai_portal_pro_push_device_class_attr( 'msg', $surface ) . ' role="status" data-cp-push-msg hidden></p>', mankai_phone_app_allowed_html() );
	echo wp_kses( mankai_portal_pro_push_device_kinds_html( $prefs, $surface ), mankai_phone_app_allowed_html() );
	echo '</section>';
	echo wp_kses( 'desktop' === $surface ? mankai_portal_account_panel_accordion_close() : mankai_mobile_account_section_close(), mankai_phone_app_allowed_html() );

	mankai_portal_print_script_file(
		'mankai-phone-push-settings',
		'src/phone-app/push/push-settings.js',
		array(
			'mankaiPushDevice' => mankai_portal_pro_push_device_script_data( $prefs, $surface ),
		)
	);
}

/**
 * Phone styles, only after the phone sheet is already queued. (The desktop's are queued by device-desktop.php.)
 *
 * @return void
 */
function mankai_portal_pro_push_device_enqueue_styles() {
	if ( ! function_exists( 'wp_style_is' ) || ! wp_style_is( 'mankai-mobile-render', 'enqueued' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$path = __DIR__ . '/push-phone.css';
	$ver  = is_readable( $path ) ? (string) filemtime( $path ) : '1';
	wp_enqueue_style(
		'mankai-phone-push-phone',
		trailingslashit( (string) MANKAI_PORTAL_URL ) . 'src/phone-app/push/push-phone.css',
		array( 'mankai-mobile-render' ),
		$ver
	);
}

/**
 * Add the push nonce to the service worker registration data for staff only.
 *
 * @param mixed $data Registration script data.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_device_registration( $data ) {
	if ( ! is_array( $data ) ) {
		$data = array();
	}
	$staff = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	$staff = $staff && current_user_can( 'manage_options' );
	if ( ! $staff ) {
		return $data;
	}
	$data['pushNonce'] = wp_create_nonce( 'mankai_push_device' );
	$data['ajaxUrl']   = admin_url( 'admin-ajax.php' );
	$data['pushUser']  = mankai_portal_pro_push_device_user_marker();
	// The app icon's number, corrected by every page the app opens: the bottom bar's Messages badge.
	if ( function_exists( 'mankai_portal_pro_push_events_messages_badge' ) ) {
		$data['messagesBadge'] = mankai_portal_pro_push_events_messages_badge( get_current_user_id() );
	}
	return $data;
}

/**
 * Stop an AJAX change the current user may not make.
 *
 * @return void
 */
function mankai_portal_pro_push_ajax_denied() {
	wp_send_json_error(
		array(
			'message' => __( 'You are not allowed to change notifications.', 'mankai-crm' ),
		),
		403
	);
}

/**
 * One posted subscription key. An array sanitizes to an empty string.
 *
 * @param array<string,mixed> $keys Key bag.
 * @param string              $name p256dh or auth.
 * @return string
 */
function mankai_portal_pro_push_device_key_part( array $keys, $name ) {
	if ( ! isset( $keys[ $name ] ) ) {
		return '';
	}
	return sanitize_text_field( $keys[ $name ] );
}

/**
 * Save this browser's push subscription for the current user.
 *
 * @return void
 */
function mankai_portal_pro_push_ajax_subscribe() {
	check_ajax_referer( 'mankai_push_device', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_portal_pro_push_ajax_denied();
	}

	$endpoint = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( (string) $_POST['endpoint'] ) ) : '';
	$keys     = isset( $_POST['keys'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['keys'] ) ) : array();
	$p256dh   = mankai_portal_pro_push_device_key_part( $keys, 'p256dh' );
	$auth     = mankai_portal_pro_push_device_key_part( $keys, 'auth' );
	$label    = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
	if ( ! mankai_portal_pro_push_device_keys_valid( $p256dh, $auth ) ) {
		wp_send_json_error( array( 'message' => __( 'This device sent keys the server cannot use. Turn notifications off and on again.', 'mankai-crm' ) ) );
	}
	$saved = mankai_portal_pro_push_save_subscription( get_current_user_id(), $endpoint, $p256dh, $auth, mankai_portal_pro_push_device_label( $label ) );
	if ( is_wp_error( $saved ) ) {
		wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
	}
	wp_send_json_success();
}

/**
 * Say whether the server still has this browser's subscription for the current user.
 *
 * The panel asks once per login before it keeps saying "on": a device the person signed out from another one
 * (src/phone-app/phone-login/other-devices.php) still holds its subscription in the browser, but its row is gone and
 * nothing is sent to it. Only a plain "no" is false. The address is compared with this person's own rows and
 * nothing else; a table that cannot be read answers "yes", so a failed lookup never silences a device.
 *
 * @return void
 */
function mankai_portal_pro_push_ajax_known() {
	check_ajax_referer( 'mankai_push_device', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_portal_pro_push_ajax_denied();
	}

	$endpoint = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( (string) $_POST['endpoint'] ) ) : '';
	$has      = mankai_portal_pro_push_has_subscription( get_current_user_id(), $endpoint );
	wp_send_json_success( array( 'known' => false !== $has ) );
}

/**
 * Remove this browser's subscription for the current user only.
 *
 * @return void
 */
function mankai_portal_pro_push_ajax_unsubscribe() {
	check_ajax_referer( 'mankai_push_device', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_portal_pro_push_ajax_denied();
	}

	$endpoint = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( (string) $_POST['endpoint'] ) ) : '';
	mankai_portal_pro_push_delete_subscription( get_current_user_id(), $endpoint );
	wp_send_json_success();
}

/**
 * Save this person's notification preferences.
 *
 * @return void
 */
function mankai_portal_pro_push_ajax_prefs_save() {
	check_ajax_referer( 'mankai_push_device', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_portal_pro_push_ajax_denied();
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- mankai_portal_pro_push_sanitize_prefs() drops unknown keys and coerces the rest.
	$clean  = mankai_portal_pro_push_sanitize_prefs( wp_unslash( $_POST ) );
	$merged = array_merge( mankai_portal_pro_push_get_prefs( get_current_user_id() ), $clean );
	update_user_meta( get_current_user_id(), mankai_portal_pro_push_prefs_key(), $merged );
	wp_send_json_success();
}

/**
 * Send a test notification to the current user only.
 *
 * @return void
 */
function mankai_portal_pro_push_ajax_test() {
	check_ajax_referer( 'mankai_push_device', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_portal_pro_push_ajax_denied();
	}

	// The page says what happened: queued is 0 when this person has no device the server can send to, and
	// throttled when a test went out in the last 10 seconds.
	$throttle = 'mankai_push_test_' . get_current_user_id();
	if ( get_transient( $throttle ) ) {
		wp_send_json_success(
			array(
				'queued'    => 0,
				'throttled' => true,
			)
		);
	}
	set_transient( $throttle, 1, 10 );
	$sentence = __( 'Notifications are working on this device.', 'mankai-crm' );
	$jobs     = mankai_portal_pro_push_notify(
		'test',
		array(
			'title'         => __( 'Test notification', 'mankai-crm' ),
			'body'          => $sentence,
			'body_private'  => $sentence,
			// Opens the CRM's home on the device it is clicked on: the phone app on a phone, the desktop CRM on a computer.
			'url'           => function_exists( 'mankai_portal_pro_push_app_url' ) ? mankai_portal_pro_push_app_url( '' ) : '',
			'recipients'    => array( get_current_user_id() ),
			'include_actor' => true,
		)
	);
	wp_send_json_success(
		array(
			'queued'    => count( (array) $jobs ),
			'throttled' => false,
		)
	);
}

add_action( 'mankai_mobile_account_settings_sections', 'mankai_portal_pro_push_device_render' );
add_action( 'admin_enqueue_scripts', 'mankai_portal_pro_push_device_enqueue_styles', 30 );
add_action( 'wp_ajax_mankai_push_subscribe', 'mankai_portal_pro_push_ajax_subscribe' );
add_action( 'wp_ajax_mankai_push_unsubscribe', 'mankai_portal_pro_push_ajax_unsubscribe' );
add_action( 'wp_ajax_mankai_push_known', 'mankai_portal_pro_push_ajax_known' );
add_action( 'wp_ajax_mankai_push_prefs_save', 'mankai_portal_pro_push_ajax_prefs_save' );
add_action( 'wp_ajax_mankai_push_test', 'mankai_portal_pro_push_ajax_test' );
add_filter( 'mankai_portal_pwa_registration_script_data', 'mankai_portal_pro_push_device_registration' );
