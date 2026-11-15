<?php
/**
 * CONTRACTS.md §6 — one component model for all four surfaces.
 *
 * Public widget, portal drawer, portal page, and staff workspace use these
 * names and this CSS file. The widget copies the stylesheet into its Shadow
 * DOM; it does not invent a second visual language.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_person_avatar = dirname( __DIR__, 2 ) . '/shared/person-avatar.php';
if ( ! function_exists( 'mankai_ui_person_avatar_html' ) && is_readable( $mankai_person_avatar ) ) {
	require_once $mankai_person_avatar;
}

/**
 * Path of the shared component stylesheet.
 *
 * @return string
 */
function mankai_conv_ui_css_rel() {
	return 'assets/css/components/conversation.css';
}

/**
 * Absolute path of the shared component stylesheet (or another plugin file).
 *
 * @param string $rel Plugin-relative path; defaults to the shared stylesheet.
 * @return string
 */
function mankai_conv_ui_css_path( $rel = '' ) {
	$rel = '' !== $rel ? (string) $rel : mankai_conv_ui_css_rel();
	if ( defined( 'MANKAI_PORTAL_DIR' ) ) {
		return rtrim( (string) MANKAI_PORTAL_DIR, '/\\' ) . '/' . $rel;
	}
	return dirname( __DIR__, 3 ) . '/' . $rel;
}

/**
 * Path of the task-card and log-line stylesheet (loads right after the shared one).
 *
 * @return string
 */
function mankai_conv_ui_cards_css_rel() {
	return 'assets/css/components/conversation-cards.css';
}

/**
 * File contents for Shadow DOM injection. Same bytes the other surfaces enqueue.
 *
 * @return string
 */
function mankai_conv_ui_css_contents() {
	$out = '';
	foreach ( array( mankai_conv_ui_css_path(), mankai_conv_ui_css_path( mankai_conv_ui_cards_css_rel() ) ) as $path ) {
		$css  = is_readable( $path ) ? file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own stylesheet on disk.
		$out .= is_string( $css ) ? $css . "\n" : '';
	}
	return $out;
}

/**
 * The style handles that exist right now. A stylesheet that depends on a handle nobody registered is not an error
 * to WordPress before 6.9, but 6.9 reports it on the page of a logged-in client: the portal's Messages sheet
 * (cp-portal-messages) is registered only on the portal routes the portal assets know, not on an unknown
 * /account/... address. The sheet does not need it to work, so an unregistered handle is left out.
 *
 * @param mixed $deps Style handles.
 * @return string[]
 */
function mankai_conv_ui_registered_style_deps( $deps ) {
	$out = array();
	foreach ( is_array( $deps ) ? $deps : array() as $handle ) {
		if ( is_string( $handle ) && '' !== $handle && ( ! function_exists( 'wp_style_is' ) || wp_style_is( $handle, 'registered' ) ) ) {
			$out[] = $handle;
		}
	}
	return $out;
}

/**
 * Enqueue the shared component stylesheet.
 *
 * Staff Messages loads this via the conversations route bundle
 * (cp-components-conversation). Other surfaces still call this helper.
 *
 * @param string[] $deps Style handles.
 * @return void
 */
function mankai_conv_ui_enqueue_style( $deps = array() ) {
	if ( ! function_exists( 'wp_enqueue_style' ) || ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	if ( function_exists( 'wp_style_is' ) && wp_style_is( 'mankai-conv-ui', 'enqueued' ) ) {
		return;
	}
	$rel = mankai_conv_ui_css_rel();
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$ver = (string) mankai_portal_get_asset_version( $rel, $ver );
	}
	$url = function_exists( 'plugins_url' ) ? plugins_url( $rel, MANKAI_PORTAL_FILE ) : '/' . $rel;
	wp_enqueue_style( 'mankai-conv-ui', $url, mankai_conv_ui_registered_style_deps( $deps ), $ver );
	$cards = mankai_conv_ui_cards_css_rel();
	$cver  = function_exists( 'mankai_portal_get_asset_version' ) ? (string) mankai_portal_get_asset_version( $cards, $ver ) : $ver;
	wp_enqueue_style( 'mankai-conv-ui-cards', function_exists( 'plugins_url' ) ? plugins_url( $cards, MANKAI_PORTAL_FILE ) : '/' . $cards, array( 'mankai-conv-ui' ), $cver );
}

/**
 * Initials avatar. Deterministic palette from the seed so the same person
 * keeps the same colour across list, thread, and details panel.
 *
 * @param string $name      Display name ('' renders a neutral mark).
 * @param string $seed      Stable seed (defaults to the name).
 * @param string $size      '' (default 36px) | 'sm' | 'lg' | 'xl'.
 * @param string $extra     Extra class names.
 * @param string $photo_url Optional photo URL; initials stay as the fallback.
 * @return string
 */
function mankai_conv_ui_avatar_html( $name, $seed = '', $size = '', $extra = '', $photo_url = '' ) {
	if ( function_exists( 'mankai_ui_person_avatar_html' ) ) {
		return mankai_ui_person_avatar_html( $name, $seed, $size, $extra, $photo_url );
	}
	return '';
}

/**
 * Small thread avatar from a message author. Uses their photo when WordPress
 * has one; otherwise the initials circle.
 *
 * @param string                           $name         Display name.
 * @param array<string, mixed>             $row          Message row.
 * @param array<int, array<string, mixed>> $participants Participants (staff thread).
 * @return string
 */
function mankai_conv_ui_message_avatar_html( $name, array $row, array $participants = array() ) {
	$uid = absint( $row['author_user_id'] ?? 0 );
	if ( ! $uid ) {
		$pid = absint( $row['author_participant_id'] ?? 0 );
		foreach ( $participants as $part ) {
			if ( ! is_array( $part ) || absint( $part['id'] ?? 0 ) !== $pid ) {
				continue;
			}
			$uid = absint( $part['user_id'] ?? 0 );
			break;
		}
	}
	$url  = ( $uid && function_exists( 'mankai_ui_person_photo_url' ) ) ? mankai_ui_person_photo_url( $uid ) : '';
	$seed = trim( (string) $name ) . '#' . ( $uid ? $uid : absint( $row['author_participant_id'] ?? 0 ) );
	return mankai_conv_ui_avatar_html( $name, $seed, 'sm', 'cp-conv-msg__av', $url );
}

/**
 * Day divider label in the site timezone: Today, Yesterday, or a date.
 *
 * @param string $utc UTC datetime string.
 * @return string
 */
function mankai_conv_ui_day_label( $utc ) {
	$utc = trim( (string) $utc );
	if ( '' === $utc ) {
		return '';
	}
	$ts = strtotime( $utc . ' UTC' );
	if ( ! $ts ) {
		return '';
	}
	$offset = function_exists( 'get_option' ) ? (float) get_option( 'gmt_offset', 0 ) : 0.0;
	$local  = $ts + (int) round( $offset * 3600 );
	$now    = time() + (int) round( $offset * 3600 );
	$day    = gmdate( 'Y-m-d', $local );
	if ( gmdate( 'Y-m-d', $now ) === $day ) {
		return function_exists( '__' ) ? __( 'Today', 'mankai-crm' ) : 'Today';
	}
	if ( gmdate( 'Y-m-d', $now - 86400 ) === $day ) {
		return function_exists( '__' ) ? __( 'Yesterday', 'mankai-crm' ) : 'Yesterday';
	}
	$format = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'M j, Y' ) : 'M j, Y';
	if ( function_exists( 'date_i18n' ) ) {
		return date_i18n( $format, $local );
	}
	return gmdate( 'M j, Y', $local );
}

/**
 * Day divider markup for thread logs.
 *
 * @param string $label Label from {@see mankai_conv_ui_day_label()}.
 * @return string
 */
function mankai_conv_ui_day_divider_markup( $label ) {
	$label = trim( (string) $label );
	if ( '' === $label ) {
		return '';
	}
	$esc = function_exists( 'esc_html' ) ? esc_html( $label ) : htmlspecialchars( $label, ENT_QUOTES, 'UTF-8' );
	return '<div class="cp-conv-day" role="presentation"><span class="cp-conv-day__label">' . $esc . '</span></div>';
}

/**
 * Persistent internal-note label. Colour is not enough.
 *
 * @return string
 */
function mankai_conv_ui_note_label() {
	return function_exists( '__' ) ? __( 'Internal note, not visible to the client', 'mankai-crm' ) : 'Internal note, not visible to the client';
}

/**
 * Named state banners. Contract class name is on the node.
 *
 * @param string $state   One of the §6 state components.
 * @param string $message Optional override.
 * @return string
 */
function mankai_conv_ui_state_markup( $state, $message = '' ) {
	$state = sanitize_key( (string) $state );
	$map   = array(
		'empty-state'         => function_exists( '__' ) ? __( 'No messages yet. Write below to start the conversation.', 'mankai-crm' ) : '',
		'loading-state'       => function_exists( '__' ) ? __( 'Loading messages…', 'mankai-crm' ) : '',
		'offline-state'       => function_exists( '__' ) ? __( 'You are offline. Your draft is saved.', 'mankai-crm' ) : '',
		'failed-send-retry'   => function_exists( '__' ) ? __( 'Message did not send.', 'mankai-crm' ) : '',
		'muted-state'         => function_exists( '__' ) ? __( 'Notifications are muted for this conversation.', 'mankai-crm' ) : '',
		'closed-conversation' => function_exists( '__' ) ? __( 'This conversation is closed.', 'mankai-crm' ) : '',
		'permission-denied'   => function_exists( '__' ) ? __( 'You do not have access to this conversation.', 'mankai-crm' ) : '',
		'expired-link'        => function_exists( '__' ) ? __( 'This link has expired. Send a new message to continue.', 'mankai-crm' ) : '',
		'delivery-warning'    => function_exists( '__' ) ? __( 'Delivery failed.', 'mankai-crm' ) : '',
		'identity-prompt'     => function_exists( '__' ) ? __( 'Add your name and email so we can reply if you leave.', 'mankai-crm' ) : '',
		'ambiguous-identity'  => function_exists( '__' ) ? __( 'More than one contact matches this address.', 'mankai-crm' ) : '',
	);
	if ( ! isset( $map[ $state ] ) ) {
		return '';
	}
	$text       = '' !== $message ? $message : $map[ $state ];
	$esc_h      = function_exists( 'mankai_conv_portal_esc_html' ) ? 'mankai_conv_portal_esc_html' : ( function_exists( 'esc_html' ) ? 'esc_html' : null );
	$esc_a      = function_exists( 'mankai_conv_portal_esc_attr' ) ? 'mankai_conv_portal_esc_attr' : ( function_exists( 'esc_attr' ) ? 'esc_attr' : null );
	$h          = static function ( $s ) use ( $esc_h ) {
		return $esc_h ? $esc_h( $s ) : htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
	};
	$a          = static function ( $s ) use ( $esc_a ) {
		return $esc_a ? $esc_a( $s ) : htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
	};
	$html       = '<div class="cp-conv-state cp-conv-state--' . $a( $state ) . ' ' . $a( $state ) . '" data-cp-conv-state="' . $a( $state ) . '" role="status">';
	$illust_key = '';
	if ( 'empty-state' === $state ) {
		$illust_key = 'no-messages';
	} elseif ( 'offline-state' === $state ) {
		$illust_key = 'offline-state';
	} elseif ( 'failed-send-retry' === $state ) {
		$illust_key = 'error-state';
	}
	if ( $illust_key && function_exists( 'mankai_illust_markup' ) ) {
		$html .= mankai_illust_markup( $illust_key, array( 'placement' => 'status' ) );
	}
	$html .= '<p class="cp-conv-state__msg">' . $h( $text ) . '</p>';
	if ( 'failed-send-retry' === $state ) {
		$retry = function_exists( '__' ) ? __( 'Retry', 'mankai-crm' ) : 'Retry';
		$html .= '<button type="button" class="cp-btn cp-btn--primary cp-conv-state__retry" data-cp-conv-retry="1">' . $h( $retry ) . '</button>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Dedicated polite live region. The thread log is not live — re-renders must
 * not re-announce.
 *
 * @return string
 */
function mankai_conv_ui_live_region_markup() {
	return '<div class="cp-conv-live" id="cp-conv-live" data-cp-conv-live="1" aria-live="polite" aria-atomic="true"></div>';
}

/**
 * Portal takeover dequeues unknown styles at priority 9999. Re-enqueue after.
 *
 * @return void
 */
function mankai_conv_ui_reenqueue_after_portal_strip() {
	if ( ! function_exists( 'wp_style_is' ) || ! function_exists( 'wp_enqueue_style' ) ) {
		return;
	}
	if ( wp_style_is( 'mankai-conv-ui', 'registered' ) ) {
		wp_enqueue_style( 'mankai-conv-ui' );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_enqueue_scripts', 'mankai_conv_ui_reenqueue_after_portal_strip', 10000 );
}
