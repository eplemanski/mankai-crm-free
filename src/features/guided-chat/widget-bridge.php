<?php
/**
 * Guided chat: how the chat bubble learns to open on the guided topics.
 *
 * The bubble's launcher script (features/conversations/widget.php) is localized with `mankaiConvWidget`. When the guided
 * chat is on, this adds `mankaiConvGuided`: where its script, style and routes are, and the words of its buttons. The
 * launcher loads the guided script in place of the plain message panel, and the guided script hands over to that
 * panel when a visitor reaches a person.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL of one of the guided chat's assets, with the file's version on it: its copy under a path that changes with
 * the file when those copies are in use (src/core/static-mirror.php).
 *
 * @param string $rel Path inside the plugin.
 * @return string
 */
function mankai_gchat_asset_url( $rel ) {
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$ver = mankai_portal_get_asset_version( $rel, $ver );
	}
	$url = add_query_arg( 'ver', rawurlencode( (string) $ver ), plugins_url( $rel, MANKAI_PORTAL_FILE ) );
	return function_exists( 'mankai_static_mirror_src' ) ? mankai_static_mirror_src( $url ) : $url;
}

/**
 * The guided chat's parts, which its script loads when a topic needs them, by name: each part's address is given,
 * since a copy's path cannot be worked out from the main script's.
 *
 * @return array<string,string>
 */
function mankai_gchat_part_urls() {
	$urls = array();
	foreach ( array( 'topics', 'blocks', 'dates', 'forms' ) as $part ) {
		$urls[ $part ] = mankai_gchat_asset_url( 'assets/js/cp-guided-chat-' . $part . '.js' );
	}
	return $urls;
}

/**
 * The words on the guided chat's buttons and fields. The assistant's own sentences are not here: they come from the
 * server with each answer (wording.php).
 *
 * @return array<string,string>
 */
function mankai_gchat_chrome_strings() {
	return array(
		'assistant'     => __( 'Assistant', 'mankai-crm' ),
		'back'          => __( 'Back to topics', 'mankai-crm' ),
		'topics'        => __( 'Topics', 'mankai-crm' ),
		'close'         => __( 'Close chat', 'mankai-crm' ),
		'loading'       => __( 'Loading', 'mankai-crm' ),
		'error'         => __( 'Something went wrong. Please try again.', 'mankai-crm' ),
		'retry'         => __( 'Try again', 'mankai-crm' ),
		'rate'          => __( 'Please wait a moment, then try again.', 'mankai-crm' ),
		'prevMonth'     => __( 'Previous month', 'mankai-crm' ),
		'nextMonth'     => __( 'Next month', 'mankai-crm' ),
		'dayOpen'       => __( 'open', 'mankai-crm' ),
		'dayClosed'     => __( 'not available', 'mankai-crm' ),
		'anotherDate'   => __( 'Pick another date', 'mankai-crm' ),
		'moreTimes'     => __( 'More times', 'mankai-crm' ),
		'changeSession' => __( 'Change session', 'mankai-crm' ),
		'otherSessions' => __( 'See other sessions', 'mankai-crm' ),
		'sessions'      => __( 'Sessions', 'mankai-crm' ),
		'stepBack'      => __( 'Back', 'mankai-crm' ),
		'waiting'       => __( 'Waiting for someone to answer', 'mankai-crm' ),
		'name'          => __( 'Your name', 'mankai-crm' ),
		'email'         => __( 'Your email', 'mankai-crm' ),
		'question'      => __( 'Your question', 'mankai-crm' ),
		'namePh'        => __( 'Jane Smith', 'mankai-crm' ),
		'emailPh'       => __( 'you@example.com', 'mankai-crm' ),
		'questionPh'    => __( 'What would you like to know?', 'mankai-crm' ),
		'send'          => __( 'Send message', 'mankai-crm' ),
		'sending'       => __( 'Sending', 'mankai-crm' ),
		'cancel'        => __( 'Cancel', 'mankai-crm' ),
		'bookNow'       => __( 'Book now', 'mankai-crm' ),
		'held'          => __( 'Held for', 'mankai-crm' ),
		/* translators: %s: the held time as a day and a time, e.g. "Thu, Nov 13 at 12:00 pm"; the countdown follows it, e.g. "Thu, Nov 13 at 12:00 pm, held for 9:50". */
		'heldWhen'      => __( '%s, held for', 'mankai-crm' ),
		/* translators: %s: minutes and seconds left on the time held for the visitor, e.g. 9:25. */
		'heldPill'      => __( 'Held %s', 'mankai-crm' ),
		/* translators: %s: minutes and seconds left on the time held for the visitor, e.g. 9:25. */
		'heldPillLabel' => __( 'Your time is held for %s more. Open the chat to book it.', 'mankai-crm' ),
		'openChat'      => __( 'Continue your conversation', 'mankai-crm' ),
		'hp'            => __( 'Leave this field empty', 'mankai-crm' ),
		'code'          => __( '6-digit code', 'mankai-crm' ),
		'codePh'        => __( '123456', 'mankai-crm' ),
		'codeShort'     => __( 'Type the 6 digits from the email.', 'mankai-crm' ),
		'confirm'       => __( 'Confirm', 'mankai-crm' ),
		'resend'        => __( 'Send a new code', 'mankai-crm' ),
	);
}

/**
 * Adds the guided chat's data to the chat bubble's launcher script, once that script is enqueued.
 *
 * It is a second object (`mankaiConvGuided`) beside `mankaiConvWidget`, which the launcher folds in when it starts.
 *
 * @return void
 */
function mankai_gchat_widget_data() {
	if ( ! mankai_gchat_enabled() || ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'wp_localize_script' ) ) {
		return;
	}
	wp_localize_script(
		'mankai-conv-widget-launcher',
		'mankaiConvGuided',
		array(
			'scriptUrl' => mankai_gchat_asset_url( 'assets/js/cp-guided-chat.js' ),
			'partUrls'  => mankai_gchat_part_urls(),
			'cssUrl'    => mankai_gchat_asset_url( 'assets/css/guided-chat.css' ),
			// The "Held 9:25" pill on the closed bubble, loaded by the launcher only while a time is held.
			'holdUrl'   => mankai_gchat_asset_url( 'assets/js/cp-guided-chat-hold.js' ),
			'restRoot'  => esc_url_raw( rest_url( 'mankai-crm/v1/public/guided/' ) ),
			'lang'      => str_replace( '_', '-', get_locale() ),
			'strings'   => mankai_gchat_chrome_strings(),
			// True when a person could take a live chat as this page was made (the green dot on the closed bubble).
			'liveNow'   => mankai_gchat_live_available(),
		)
	);
}
add_action( 'mankai_conv_widget_enqueued', 'mankai_gchat_widget_data' );
