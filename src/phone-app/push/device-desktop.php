<?php
/**
 * The desktop CRM's version of the Notifications section in the account slide-over.
 *
 * One section serves the phone app and the desktop CRM (device.php): the same states, the same script, the
 * same saved choices. What differs is the furniture, kept here: the desktop CRM's own buttons
 * (components/button.css), switches (components/switch.css) and fields (components/form-shell.css) in place
 * of the phone kit's, the words for a computer's browser, and push-desktop.css for the status row and the
 * rows of switches.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One desktop button for a state block. The script finds it by its action (on, off or test) and swaps the
 * words inside .cpm-push__label while it is busy.
 *
 * @param string $action  What it does.
 * @param string $label   Visible words.
 * @param bool   $primary True for the filled button (the one thing this state asks for).
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_desktop_button( $action, $label, $primary = false ) {
	$class = $primary ? 'crm-btn crm-btn--primary' : 'crm-btn';
	return '<button type="button" class="' . esc_attr( $class ) . '" data-cp-push-action="' . esc_attr( $action ) . '"><span class="cpm-push__label">' . esc_html( $label ) . '</span></button>';
}

/**
 * One kind of notification as a row: its title and the line under it on the left, the CRM's switch on the
 * right. The words are a label for the switch, so a click on them turns it too.
 *
 * @param string $key   Preference key.
 * @param string $title Visible title.
 * @param string $hint  What sets it off.
 * @param bool   $on    Whether it is on.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_pro_push_device_desktop_check_html( $key, $title, $hint, $on ) {
	$id = 'cp-push-pref-' . str_replace( '_', '-', (string) $key );
	return '<div class="cpm-push__row">'
		. '<label class="cpm-push__row-text" for="' . esc_attr( $id ) . '"><span class="cpm-push__row-title">' . esc_html( $title ) . '</span><span class="cpm-push__row-hint">' . esc_html( $hint ) . '</span></label>'
		. '<label class="crm-switch"><input class="crm-switch__input" type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-cp-push-pref="' . esc_attr( $key ) . '"' . checked( $on, true, false ) . ' /><span class="crm-switch__track" aria-hidden="true"></span></label>'
		. '</div>';
}

/**
 * The states of a computer that cannot get notifications right now. The blocked state's steps depend on the
 * browser (or on being the installed app), so it carries one line for each; the script shows the one that fits.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_pro_push_device_desktop_states_stuck() {
	return array(
		'denied'      => array(
			'tone'  => 'blocked',
			'icon'  => 'bell-off',
			'title' => __( 'Notifications are blocked', 'mankai-crm' ),
			'hints' => array(
				'chrome'  => __( 'Click the icon at the left of the address bar, open the site\'s settings and set Notifications to Allow. Then reload this page.', 'mankai-crm' ),
				'firefox' => __( 'Click the permissions icon at the left of the address bar, clear the blocked Notifications setting, then reload this page.', 'mankai-crm' ),
				'safari'  => __( 'In the menu bar choose Safari, then Settings, then Websites, then Notifications, and set this site to Allow. Then reload this page.', 'mankai-crm' ),
				'app'     => __( 'Open the menu at the top right of this window, choose App info (or App settings) and allow Notifications. Then reload this page.', 'mankai-crm' ),
				'other'   => __( 'Allow notifications for this site in your browser\'s settings, then reload this page.', 'mankai-crm' ),
			),
		),
		'unsupported' => array(
			'tone'  => 'warn',
			'icon'  => 'info',
			'title' => __( 'This browser can\'t show notifications', 'mankai-crm' ),
			'hint'  => __( 'Use a current Chrome, Edge, Firefox or Safari (version 16 or newer), and not a private window.', 'mankai-crm' ),
		),
	);
}

/**
 * The desktop section's styles, on the desktop CRM's staff screens only (the phone queues push-phone.css).
 * Printed after the staff stylesheets, so its few rules are the last word on the section.
 *
 * @return void
 */
function mankai_portal_pro_push_device_desktop_enqueue_styles() {
	if ( ! function_exists( 'mankai_admin_portal_is_staff_screen' ) || ! mankai_admin_portal_is_staff_screen() ) {
		return;
	}
	if ( wp_style_is( 'mankai-mobile-render', 'enqueued' ) || ! current_user_can( 'manage_options' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$path = __DIR__ . '/push-desktop.css';
	$ver  = is_readable( $path ) ? (string) filemtime( $path ) : '1';
	wp_enqueue_style( 'mankai-phone-push-desktop', trailingslashit( (string) MANKAI_PORTAL_URL ) . 'src/phone-app/push/push-desktop.css', array(), $ver );
}

add_action( 'admin_enqueue_scripts', 'mankai_portal_pro_push_device_desktop_enqueue_styles', 30 );
