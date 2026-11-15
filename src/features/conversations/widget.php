<?php
/**
 * Public conversation widget: placement, suppression, and enqueue.
 *
 * Isolation: the launcher attaches a closed Shadow DOM host to `document.body`
 * (never to the theme footer node). Host `z-index` is 2147483000 — above
 * typical sticky headers (100–9999) and below the 32-bit max used by some
 * cookie banners (2147483647). Offset logic lives in the launcher.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stacking context the host owns. Documented; do not raise blindly. */
if ( ! defined( 'MANKAI_CONV_WIDGET_Z_INDEX' ) ) {
	define( 'MANKAI_CONV_WIDGET_Z_INDEX', 2147483000 );
}

/**
 * WordPress admin request (not a public theme page).
 *
 * @return bool
 */
function mankai_conv_widget_is_wp_admin() {
	// The `mankai_conv_pre_is_admin` filter may answer in place of the checks (test suite only: MANKAI_PHPUNIT_SEAMS).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_is_admin', null ) : null;
	if ( null !== $pre ) {
		return (bool) $pre;
	}
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax();
	}
	return false;
}

/**
 * Whether the widget may render on this request.
 *
 * @return bool
 */
function mankai_conv_widget_should_render() {
	if ( ! empty( $GLOBALS['mankai_conv_widget_placed'] ) ) {
		return false;
	}

	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	if ( array_key_exists( 'widget_enabled', $settings ) && empty( $settings['widget_enabled'] ) ) {
		return false;
	}

	if ( mankai_conv_widget_is_wp_admin() ) {
		return false;
	}

	/*
	 * Audit A2-12. This was `defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' )`, used as a
	 * "we are on the staff shell" test. That constant is NOT request-scoped:
	 * bootstrap.php requires src/shell/loader.php unconditionally on every
	 * request - public page views included - and loader.php defines it as true
	 * with no gate. The test was therefore always true, so this function always
	 * returned false and the public chat widget rendered on no page anywhere.
	 * mankai_admin_portal_is_staff_screen() is the real predicate: true only in
	 * wp-admin on page=mankai, or on the front end when the mankai_admin_portal
	 * query var is set (the MkPortal front-end staff shell), and false on cron,
	 * REST, ajax and every public page.
	 */
	if ( function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen() ) {
		return false;
	}

	if ( function_exists( 'mankai_portal_is_template_takeover_request' ) && mankai_portal_is_template_takeover_request() ) {
		return false;
	}

	if ( mankai_conv_widget_is_portal_request() ) {
		return false;
	}

	if ( mankai_conv_widget_is_checkout_request() ) {
		return false;
	}

	if ( function_exists( 'apply_filters' ) ) {
		return (bool) apply_filters( 'mankai_conv_widget_should_render', true );
	}
	return true;
}

/**
 * Client portal path (not the marketing site).
 *
 * @return bool
 */
function mankai_conv_widget_is_portal_request() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = wp_parse_url( $uri, PHP_URL_PATH );
	$path = (string) ( $path ? $path : $uri );
	$path = '/' . ltrim( strtolower( $path ), '/' );
	$slug = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : 'account';
	$slug = trim( (string) $slug, '/' );
	if ( '' === $slug ) {
		$slug = 'account';
	}
	$prefix = '/' . strtolower( $slug );
	if ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
		return true;
	}
	return false;
}

/**
 * Checkout or booking-confirmation request.
 *
 * @return bool
 */
function mankai_conv_widget_is_checkout_request() {
	$get = static function ( $key ) {
		return mankai_request_get_text( $key );
	};
	if ( '' !== $get( 'cp_stripe_booking_success' ) || '' !== $get( 'cp_stripe_token' ) ) {
		return true;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = wp_parse_url( $uri, PHP_URL_PATH );
	$path = strtolower( (string) ( $path ? $path : $uri ) );
	if ( false !== strpos( $path, 'checkout' ) || false !== strpos( $path, 'order-received' ) ) {
		return true;
	}
	return false;
}

/**
 * Mark the widget as already placed so footer injection cannot double it.
 *
 * @return void
 */
function mankai_conv_widget_mark_placed() {
	$GLOBALS['mankai_conv_widget_placed'] = true;
	if ( function_exists( 'do_action' ) ) {
		/**
		 * Fires once the launcher script is enqueued and its data is set, so a feature can add data of its own.
		 */
		do_action( 'mankai_conv_widget_enqueued' );
	}
}

/**
 * Whether automatic `wp_footer` injection is on.
 *
 * @return bool
 */
function mankai_conv_widget_auto_inject_enabled() {
	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	if ( array_key_exists( 'widget_auto_inject', $settings ) ) {
		return ! empty( $settings['widget_auto_inject'] );
	}
	return true;
}

/**
 * A site that already had the plugin keeps the chat bubble setting it has been living with.
 *
 * The bubble used to be on until someone turned it off, and its settings were only stored once the Live chat
 * page was saved. A new site starts with it off (mankai_conv_get_settings()), so on a site that had the plugin this
 * stores what it has today, on, for each of the two switches it never saved. A value the site saved is left
 * alone, and a second run finds nothing missing.
 *
 * @param bool $existing True when the plugin was installed on this site before.
 * @return void
 */
function mankai_conv_widget_on_install_defaults( $existing ) {
	if ( ! $existing ) {
		return;
	}
	$stored = get_option( 'mankai_conv_settings', array() );
	$stored = is_array( $stored ) ? $stored : array();
	$kept   = array_diff_key(
		array(
			'widget_enabled'     => true,
			'widget_auto_inject' => true,
		),
		$stored
	);
	if ( $kept ) {
		update_option( 'mankai_conv_settings', array_merge( $stored, $kept ), false );
	}
}

/**
 * Enqueue the launcher only. Panel JS is fetched on first open.
 *
 * @return bool True when enqueued.
 */
function mankai_conv_enqueue_widget() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return false;
	}
	if ( function_exists( 'wp_script_is' ) && wp_script_is( 'mankai-conv-widget-launcher', 'enqueued' ) ) {
		mankai_conv_widget_mark_placed();
		return true;
	}

	$rel = 'assets/js/cp-conv-widget-launcher.js';
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$ver = mankai_portal_get_asset_version( $rel, $ver );
	}

	$asset_url    = static function ( $path ) {
		if ( function_exists( 'plugins_url' ) ) {
			return function_exists( 'mankai_static_url' ) ? mankai_static_url( $path ) : plugins_url( $path, MANKAI_PORTAL_FILE );
		}
		return '/' . ltrim( (string) $path, '/' );
	};
	$launcher_src = $asset_url( $rel );
	$panel        = 'assets/js/cp-conv-widget-panel.js';

	/*
	 * Printed in the HEAD, not the footer, and deferred so it still does not
	 * block rendering. A footer-printed script only reaches the page if the
	 * active theme calls wp_footer(); themes that omit it (the Mankai
	 * photography theme did) swallowed the widget entirely with no error. Every
	 * theme calls wp_head() — without it stylesheets never load — so this is the
	 * placement that does not depend on theme authorship.
	 */
	wp_enqueue_script(
		'mankai-conv-widget-launcher',
		$launcher_src,
		array(),
		$ver,
		false
	);
	if ( function_exists( 'wp_script_add_data' ) ) {
		wp_script_add_data( 'mankai-conv-widget-launcher', 'strategy', 'defer' );
	}
	$GLOBALS['mankai_conv_widget_enqueued'] = array(
		'handle' => 'mankai-conv-widget-launcher',
		'src'    => $launcher_src,
		'panel'  => $asset_url( $panel ),
	);

	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	$greeting = isset( $settings['widget_greeting'] ) ? sanitize_text_field( (string) $settings['widget_greeting'] ) : '';
	if ( '' === $greeting ) {
		$greeting = __( 'Hi. Send a message and we will get back to you.', 'mankai-crm' );
	}

	if ( ! function_exists( 'mankai_conv_ui_css_contents' ) && is_readable( __DIR__ . '/ui-components.php' ) ) {
		require_once __DIR__ . '/ui-components.php';
	}

	/*
	 * Nudge config travels with the page, not over REST: the launcher must not
	 * make a network call before there is a conversation (ConvWidgetTest asserts
	 * exactly that), so it cannot fetch this from /bootstrap.
	 */
	$nudge_enabled = array_key_exists( 'nudge_enabled', $settings ) ? ! empty( $settings['nudge_enabled'] ) : true;
	$nudge_message = isset( $settings['nudge_message'] ) ? sanitize_text_field( (string) $settings['nudge_message'] ) : '';
	if ( '' === $nudge_message ) {
		$nudge_message = __( 'Hi there! Have any questions?', 'mankai-crm' );
	}
	$nudge_delay = isset( $settings['nudge_delay'] ) ? absint( $settings['nudge_delay'] ) : 12;
	$nudge_delay = max( 3, min( 600, $nudge_delay ) );

	// Set by the emailed rating link's landing redirect (route.php) so the panel
	// opens straight onto the rating prompt instead of asking for another click.
	$auto_open = ! in_array( mankai_request_get_text( 'cp_conv_rate' ), array( '', '0' ), true );

	if ( function_exists( 'wp_localize_script' ) ) {
		wp_localize_script(
			'mankai-conv-widget-launcher',
			'mankaiConvWidget',
			array(
				'restRoot'     => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'mankai-crm/v1/' ) ) : '',
				'panelUrl'     => $asset_url( $panel ),
				'greeting'     => $greeting,
				'zIndex'       => (int) MANKAI_CONV_WIDGET_Z_INDEX,
				'componentCss' => function_exists( 'mankai_conv_ui_css_contents' ) ? mankai_conv_ui_css_contents() : '',
				'autoOpen'     => (bool) $auto_open,
				// Panel header identity: the studio's own name, not a generic label.
				'siteName'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'nudge'        => array(
					'enabled' => (bool) $nudge_enabled,
					'message' => $nudge_message,
					'delay'   => $nudge_delay,
				),
				'strings'      => mankai_conv_widget_strings(),
			)
		);
	}

	mankai_conv_widget_mark_placed();
	return true;
}

/**
 * The closed bubble's own stylesheet (assets/css/chat-launcher.css) as text, comments and extra whitespace taken out,
 * for the launcher to put in its shadow root: the bubble is styled on first paint and asks for nothing.
 *
 * @return string
 */
function mankai_conv_widget_launcher_css() {
	$path = dirname( __DIR__, 3 ) . '/assets/css/chat-launcher.css';
	$css  = is_readable( $path ) ? file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own stylesheet on disk.
	if ( ! is_string( $css ) || '' === $css ) {
		return '';
	}
	$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	$css = (string) preg_replace( '/\s+/', ' ', $css );
	return trim( (string) preg_replace( '/\s*([{};,>])\s*/', '$1', $css ) );
}

/**
 * The chat bubble's words, handed to its scripts.
 *
 * @return array<string,string>
 */
function mankai_conv_widget_strings() {
	return array(
		'launcher'            => __( 'Messages', 'mankai-crm' ),
		'launcherWords'       => __( 'Chat with us', 'mankai-crm' ),
		'launcherLive'        => __( 'Messages, someone is online now', 'mankai-crm' ),
		/* translators: %d: number of unread messages. */
		'launcherUnread'      => __( 'Messages, %d unread', 'mankai-crm' ),
		'open'                => __( 'Open messages', 'mankai-crm' ),
		'close'               => __( 'Close messages', 'mankai-crm' ),
		'composer'            => __( 'Write a message', 'mankai-crm' ),
		'send'                => __( 'Send', 'mankai-crm' ),
		'sending'             => __( 'Sending', 'mankai-crm' ),
		'retry'               => __( 'Retry', 'mankai-crm' ),
		'empty'               => __( 'Send a message to start the conversation.', 'mankai-crm' ),
		'identifyTitle'       => __( 'Want a reply if you leave?', 'mankai-crm' ),
		'identifyBody'        => __( 'Add your name and email so we can reply if you leave this page.', 'mankai-crm' ),
		'identifySkip'        => __( 'Not now', 'mankai-crm' ),
		'identifySubmit'      => __( 'Send a code', 'mankai-crm' ),
		'identifyThanks'      => __( 'If that email is valid, a 6-digit code is on its way.', 'mankai-crm' ),
		'offline'             => __( 'You are offline. Your draft is saved.', 'mankai-crm' ),
		'reconnecting'        => __( 'Reconnecting…', 'mankai-crm' ),
		'connecting'          => __( 'Connecting…', 'mankai-crm' ),
		'rateLimited'         => __( 'Please wait a moment, then try again.', 'mankai-crm' ),
		'chatLimit'           => __( "You've started a lot of new chats today, so we can't open another one right now. Please try again later.", 'mankai-crm' ),
		'fileUnavailable'     => __( 'This file is no longer available.', 'mankai-crm' ),
		'closed'              => __( 'This conversation is closed.', 'mankai-crm' ),
		'expired'             => __( 'This link has expired. Send a new message to continue.', 'mankai-crm' ),
		'failed'              => __( 'Message did not send.', 'mankai-crm' ),
		'verified'            => __( 'You are verified.', 'mankai-crm' ),
		'pending'             => __( 'Thanks. We will be in touch soon.', 'mankai-crm' ),
		/* translators: %s: the email address the visitor typed into the chat. */
		'pendingTo'           => __( 'We sent a 6-digit code to %s. Type it here so we can reply to you by email.', 'mankai-crm' ),
		'codeLabel'           => __( '6-digit code', 'mankai-crm' ),
		'codePh'              => __( '123456', 'mankai-crm' ),
		'codeSubmit'          => __( 'Confirm', 'mankai-crm' ),
		'codeResend'          => __( 'Send a new code', 'mankai-crm' ),
		'codeSent'            => __( 'If that email is valid, a new code is on its way.', 'mankai-crm' ),
		'codeFailed'          => __( 'That code did not work. Please try again.', 'mankai-crm' ),
		'staffTyping'         => __( 'They are typing…', 'mankai-crm' ),
		'name'                => __( 'Name', 'mankai-crm' ),
		'email'               => __( 'Email', 'mankai-crm' ),
		'away'                => __( 'We are away right now.', 'mankai-crm' ),
		'nudgeClose'          => __( 'Dismiss', 'mankai-crm' ),
		'csatTitle'           => __( 'How did we do?', 'mankai-crm' ),
		'csatHint'            => __( '1 is bad, 5 is great.', 'mankai-crm' ),
		/* translators: %d: rating from 1 to 5. */
		'csatScore'           => __( 'Rate %d out of 5', 'mankai-crm' ),
		'csatComment'         => __( 'Anything else? (optional)', 'mankai-crm' ),
		'csatSubmit'          => __( 'Send rating', 'mankai-crm' ),
		'csatThanks'          => __( 'Thanks for the feedback.', 'mankai-crm' ),
		'csatFailed'          => __( 'That rating did not save.', 'mankai-crm' ),
		'menu'                => __( 'More actions', 'mankai-crm' ),
		'cancel'              => __( 'Cancel', 'mankai-crm' ),
		'endChat'             => __( 'End this chat', 'mankai-crm' ),
		'statusOnline'        => __( 'We usually reply within a day', 'mankai-crm' ),
		'statusAway'          => __( 'Away right now. Leave a message.', 'mankai-crm' ),
		'composerPlaceholder' => __( 'Write a message...', 'mankai-crm' ),
		'chatEnded'           => __( 'This chat has ended.', 'mankai-crm' ),
		'startNewChat'        => __( 'Start a new chat', 'mankai-crm' ),
		'firstName'           => __( 'First name', 'mankai-crm' ),
		'lastName'            => __( 'Last name', 'mankai-crm' ),
		'firstNamePh'         => __( 'Jane', 'mankai-crm' ),
		'lastNamePh'          => __( 'Smith', 'mankai-crm' ),
		'emailPh'             => __( 'you@example.com', 'mankai-crm' ),
		'downloadTranscript'  => __( 'Download transcript', 'mankai-crm' ),
		'transcriptReady'     => __( 'Transcript downloaded.', 'mankai-crm' ),
		'transcriptEmpty'     => __( 'There is nothing to download yet.', 'mankai-crm' ),
		'transcriptFailed'    => __( 'That transcript could not be downloaded.', 'mankai-crm' ),
	);
}

/**
 * Where the chat bubble's own files are: the live panel's stylesheet (loaded into the bubble's shadow root when the
 * panel first opens) and the chat's typeface, the plugin's DM Sans, added to the page under a private name on first open.
 *
 * @return void
 */
function mankai_conv_widget_asset_data() {
	static $done = false;
	if ( $done || ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'wp_localize_script' ) ) {
		return;
	}
	$done = true;
	$url  = static function ( $rel ) {
		$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0';
		if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
			$ver = mankai_portal_get_asset_version( $rel, $ver );
		}
		$src = add_query_arg( 'ver', rawurlencode( (string) $ver ), plugins_url( $rel, MANKAI_PORTAL_FILE ) );
		return function_exists( 'mankai_static_mirror_src' ) ? mankai_static_mirror_src( $src ) : $src;
	};
	wp_localize_script(
		'mankai-conv-widget-launcher',
		'mankaiConvWidgetAssets',
		array(
			'panelCss'    => $url( 'assets/css/conv-widget-panel.css' ),
			// The closed bubble's own rules, as text, so it is styled on first paint (the launcher puts them in its shadow root).
			'launcherCss' => mankai_conv_widget_launcher_css(),
			// The bubble's colours (widget-color.php): the launcher sets them as custom properties on its host.
			'colors'      => mankai_conv_widget_color_parts( mankai_conv_widget_color() ),
			// The email step (the form and the code box), loaded by the panel once it has a chat to show.
			'identityUrl' => $url( 'assets/js/cp-conv-widget-identity.js' ),
			// A signed-in client's sign-in reaches the chat routes only with the REST nonce: it opens their own thread.
			'restNonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'font'        => array(
				array(
					'url'   => $url( 'assets/fonts/dm-sans/dm-sans-latin.woff2' ),
					'range' => 'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD',
				),
				array(
					'url'   => $url( 'assets/fonts/dm-sans/dm-sans-latin-ext.woff2' ),
					'range' => 'U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF',
				),
			),
		)
	);
}
add_action( 'mankai_conv_widget_enqueued', 'mankai_conv_widget_asset_data' );

/**
 * PHP placement for theme templates. Attaches to `body`, not the call site.
 *
 * @return void
 */
function mankai_conv_the_widget() {
	if ( ! mankai_conv_widget_should_render() ) {
		return;
	}
	mankai_conv_enqueue_widget();
}

/**
 * Shortcode `[mankai_conversation_widget]`. Empty output — host is on `body`.
 *
 * @return string
 */
function mankai_conv_widget_shortcode() {
	mankai_conv_the_widget();
	return '';
}

/**
 * Footer auto-inject when the setting is on and nothing placed the widget.
 *
 * @return void
 */
function mankai_conv_widget_footer() {
	if ( ! mankai_conv_widget_auto_inject_enabled() ) {
		return;
	}
	if ( ! mankai_conv_widget_should_render() ) {
		return;
	}
	mankai_conv_enqueue_widget();
}

/**
 * Hook placement surfaces.
 *
 * @return void
 */
function mankai_conv_widget_register() {
	if ( ! function_exists( 'add_action' ) ) {
		return;
	}
	add_action( 'wp_enqueue_scripts', 'mankai_conv_widget_footer', 40 );
	add_action( 'wp_footer', 'mankai_conv_widget_footer', 20 );
	add_action( 'mankai_conversation_widget', 'mankai_conv_the_widget' );
	add_action( 'mankai_portal_install_defaults', 'mankai_conv_widget_on_install_defaults' );
	if ( function_exists( 'add_shortcode' ) ) {
		add_shortcode( 'mankai_conversation_widget', 'mankai_conv_widget_shortcode' );
	}
}
if ( function_exists( 'add_action' ) ) {
	mankai_conv_widget_register();
}
