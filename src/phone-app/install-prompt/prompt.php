<?php
/**
 * The install prompt's markup, data and styles (see bootstrap.php).
 *
 * One prompt, two looks: on the phone app a bottom sheet (the shared sheet partial, src/mobile/partials/
 * shared/sheet.php), on the desktop CRM a small solid card in the corner. Both carry the app icon, one line on
 * why, an Install button and Not now. iPhone and iPad get the two-step guide as well: Apple gives websites no
 * install API, so there the person adds the app from the Share menu themselves. install-prompt.js decides
 * which of these a device is shown, when, and how often.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_enqueue_scripts', 'mankai_portal_pro_install_prompt_enqueue_styles', 30 );
add_action( 'admin_footer', 'mankai_portal_pro_install_prompt_print', 25 );

/**
 * Whether this request is a staff CRM page the app can be installed from: the screen links the staff manifest
 * (paid shell on), for a signed-in staff member, and not the installed app itself.
 *
 * @return bool
 */
function mankai_portal_pro_install_prompt_active() {
	if ( ! function_exists( 'mankai_admin_portal_pwa_should_print_on_admin_host' ) || ! mankai_admin_portal_pwa_should_print_on_admin_host() ) {
		return false;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_is_pwa_locked_request' ) && mankai_admin_portal_is_pwa_locked_request() ) {
		return false;
	}
	// The same switch the service worker's registration obeys (src/shell/pwa-registration.php).
	return (bool) apply_filters( 'mankai_admin_portal_pwa_enabled', true );
}

/**
 * Whether this page is the phone app, which gets the bottom sheet.
 *
 * @return bool
 */
function mankai_portal_pro_install_prompt_is_phone() {
	return function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() && function_exists( 'mankai_mobile_sheet' );
}

/**
 * The sentences on the prompt. The script shows and hides what is printed here; it has no text of its own.
 *
 * @param bool $phone Whether the prompt is the phone sheet.
 * @return array<string,string>
 */
function mankai_portal_pro_install_prompt_strings( $phone ) {
	$home_screen = __( 'Open Mankai from your home screen, full screen like any other app.', 'mankai-crm' );
	return array(
		'title'    => __( 'Install Mankai as an app', 'mankai-crm' ),
		'lead'     => $phone ? $home_screen : __( 'Open Mankai from your desktop or taskbar, in its own window.', 'mankai-crm' ),
		// An iPad asking for desktop websites gets the desktop card with the Home Screen guide, so it needs this line too.
		'lead_ios' => $home_screen,
		'install'  => __( 'Install', 'mankai-crm' ),
		'later'    => __( 'Not now', 'mankai-crm' ),
	);
}

/**
 * What the script is told: which element is the prompt, where a device's answers are kept, and how often to ask.
 *
 * Asked at most 3 times per device, 7 days apart, each time 2.5 seconds after the page has settled: every
 * showing counts as one of the 3, whether it was answered or ignored.
 *
 * @param bool $phone Whether the prompt is the phone sheet.
 * @return array<string,mixed>
 */
function mankai_portal_pro_install_prompt_data( $phone ) {
	return array(
		'rootId'     => $phone ? 'cpm-install-sheet' : 'cp-install-prompt',
		'storageKey' => 'mankaiInstallPrompt',
		'settleMs'   => 2500,
		'retryDays'  => 7,
		'maxAsks'    => 3,
	);
}

/**
 * The app icon, as the browser installs it. Empty when no icon file is bundled.
 *
 * @param int $size Width and height in pixels.
 * @return string
 */
function mankai_portal_pro_install_prompt_icon_html( $size ) {
	$url = function_exists( 'mankai_admin_portal_pwa_bundled_icon_url' ) ? mankai_admin_portal_pwa_bundled_icon_url( 'icon-192.png' ) : '';
	if ( '' === $url ) {
		return '';
	}
	return '<img class="cp-install__icon" src="' . esc_url( $url ) . '" width="' . absint( $size ) . '" height="' . absint( $size ) . '" alt="" />';
}

/**
 * A phone-app line icon, or nothing where the phone icons are not loaded.
 *
 * @param string $name Icon name, a key of mankai_mobile_icon_shapes().
 * @param int    $size Width and height in pixels.
 * @return string Static SVG.
 */
function mankai_portal_pro_install_prompt_glyph( $name, $size ) {
	return function_exists( 'mankai_mobile_icon' ) ? mankai_mobile_icon( $name, $size ) : '';
}

/**
 * The guide for iPhone and iPad: Share, then Add to Home Screen. Hidden until the script finds an iOS device.
 *
 * @return string HTML: escaped text around static icon SVG.
 */
function mankai_portal_pro_install_prompt_guide_html() {
	$share = '<span class="cp-install__glyph">' . mankai_portal_pro_install_prompt_glyph( 'share', 20 ) . '</span>';
	$add   = '<span class="cp-install__glyph">' . mankai_portal_pro_install_prompt_glyph( 'plus-square', 20 ) . '</span>';
	$html  = '<ol class="cp-install__steps" data-cp-install-guide hidden>';
	/* translators: %s: the Share icon. */
	$html .= '<li><span class="cp-install__n" aria-hidden="true">1</span><span>' . sprintf( esc_html__( 'Tap %s Share', 'mankai-crm' ), $share ) . '</span></li>';
	/* translators: %s: the Add to Home Screen icon. */
	$html .= '<li><span class="cp-install__n" aria-hidden="true">2</span><span>' . sprintf( esc_html__( 'Tap %s Add to Home Screen', 'mankai-crm' ), $add ) . '</span></li>';
	return $html . '</ol>';
}

/**
 * The prompt's two buttons. The phone sheet's use the shared action classes, the desktop card's the CRM's.
 *
 * @param array<string,string> $strings Sentences from mankai_portal_pro_install_prompt_strings().
 * @param bool                 $phone   Whether this is the phone sheet.
 * @return string HTML.
 */
function mankai_portal_pro_install_prompt_buttons_html( array $strings, $phone ) {
	$later   = $phone ? 'cpm-action-secondary' : 'crm-btn crm-btn--soft';
	$install = $phone ? 'cpm-action-primary' : 'crm-btn crm-btn--primary';
	$label   = $phone ? '<span class="cpm-action__label">' . esc_html( $strings['install'] ) . '</span>' : esc_html( $strings['install'] );
	$html    = '<button type="button" class="' . esc_attr( $later ) . '" data-cp-install-later>' . esc_html( $strings['later'] ) . '</button>';
	$html   .= '<button type="button" class="' . esc_attr( $install ) . '" data-cp-install-go>' . mankai_portal_pro_install_prompt_glyph( 'download', 18 ) . $label . '</button>';
	return $html;
}

/**
 * The phone sheet's body (shared/sheet.php prints the frame, the title and the close button).
 *
 * @param array<string,mixed> $data Holds 'strings'.
 * @return void
 */
function mankai_portal_pro_install_prompt_sheet_body( $data ) {
	$strings = (array) ( $data['strings'] ?? array() );
	echo '<div class="cp-install__hero">';
	echo wp_kses( mankai_portal_pro_install_prompt_icon_html( 56 ), mankai_phone_app_allowed_html() );
	echo '<p class="cp-install__lead">' . esc_html( (string) ( $strings['lead'] ?? '' ) ) . '</p>';
	echo '</div>';
	echo wp_kses( mankai_portal_pro_install_prompt_guide_html(), mankai_phone_app_allowed_html() );
	echo '<div class="cpm-sheet-form__actions">';
	echo wp_kses( mankai_portal_pro_install_prompt_buttons_html( $strings, true ), mankai_phone_app_allowed_html() );
	echo '</div>';
}

/**
 * The desktop card: icon, title, one line, the guide for iPadOS, and the two buttons.
 *
 * @param array<string,string> $strings Sentences from mankai_portal_pro_install_prompt_strings().
 * @return void
 */
function mankai_portal_pro_install_prompt_print_card( array $strings ) {
	echo '<div id="cp-install-prompt" class="cp-install-card" role="region" aria-labelledby="cp-install-title" hidden>';
	echo wp_kses( mankai_portal_pro_install_prompt_icon_html( 44 ), mankai_phone_app_allowed_html() );
	echo '<div class="cp-install__text">';
	echo '<h2 id="cp-install-title" class="cp-install__title">' . esc_html( $strings['title'] ) . '</h2>';
	echo '<p class="cp-install__lead" data-cp-install-lead>' . esc_html( $strings['lead'] ) . '</p>';
	echo '<p class="cp-install__lead" data-cp-install-lead-ios hidden>' . esc_html( $strings['lead_ios'] ) . '</p>';
	echo wp_kses( mankai_portal_pro_install_prompt_guide_html(), mankai_phone_app_allowed_html() );
	echo '</div>';
	echo '<div class="cp-install__actions">';
	echo wp_kses( mankai_portal_pro_install_prompt_buttons_html( $strings, false ), mankai_phone_app_allowed_html() );
	echo '</div></div>';
}

/**
 * Print the prompt and its script at the end of a staff page.
 *
 * @return void
 */
function mankai_portal_pro_install_prompt_print() {
	if ( ! mankai_portal_pro_install_prompt_active() ) {
		return;
	}
	$phone   = mankai_portal_pro_install_prompt_is_phone();
	$strings = mankai_portal_pro_install_prompt_strings( $phone );
	if ( $phone ) {
		mankai_mobile_sheet( 'cpm-install-sheet', $strings['title'], 'mankai_portal_pro_install_prompt_sheet_body', array( 'strings' => $strings ) );
	} else {
		mankai_portal_pro_install_prompt_print_card( $strings );
	}
	mankai_portal_print_script_file(
		'mankai-phone-install-prompt',
		'src/phone-app/install-prompt/install-prompt.js',
		array( 'mankaiInstallPrompt' => mankai_portal_pro_install_prompt_data( $phone ) )
	);
}

/**
 * The prompt's stylesheet. The phone sheet's frame is the shared one; this file styles only what is inside it.
 *
 * @return void
 */
function mankai_portal_pro_install_prompt_enqueue_styles() {
	if ( ! mankai_portal_pro_install_prompt_active() || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$path = __DIR__ . '/install-prompt.css';
	if ( ! is_readable( $path ) ) {
		return;
	}
	wp_enqueue_style(
		'mankai-phone-install-prompt',
		trailingslashit( (string) MANKAI_PORTAL_URL ) . 'src/phone-app/install-prompt/install-prompt.css',
		mankai_portal_pro_install_prompt_is_phone() ? array( 'mankai-mobile-render' ) : array(),
		(string) filemtime( $path )
	);
}
