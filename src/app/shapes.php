<?php
/**
 * What several resources send the same way: a person's avatar (from the parts the shared helper draws from),
 * server-made markup (the one way HTML travels in data) and the text of such markup.
 *
 * Addresses are sent as esc_url_raw() makes them: the value an `href` holds once the page's esc_url() markup is read.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The plugin's one allowlist for ready-made markup (mankai_app_html() uses its one-sentence list).
require_once dirname( __DIR__ ) . '/shared/ui-markup.php';

/**
 * A person's avatar, from the parts the one helper that draws it draws from (mankai_ui_person_avatar_parts() and
 * mankai_ui_person_avatar_user_parts(), src/shared/person-avatar.php), so the initials and colour never drift from
 * the PHP pages'. The photo is sent only when esc_url() would print it.
 *
 * @param array<string,mixed> $parts initials, palette, size, photo.
 * @return array{initials:string,tone:string,size:string,photo:string} tone: the colour class PHP computes.
 */
function mankai_app_shape_person_avatar( array $parts ) {
	return array(
		'initials' => (string) ( $parts['initials'] ?? '' ),
		'tone'     => 'cp-conv-av--p' . (int) ( $parts['palette'] ?? 0 ),
		'size'     => (string) ( $parts['size'] ?? '' ),
		'photo'    => mankai_app_url( (string) ( $parts['photo'] ?? '' ) ),
	);
}

/**
 * An address as data: the value an `href` holds once the page's markup is read, never its HTML-escaped form. A
 * plugin helper that hands back an escaped address (wp_nonce_url() does) is read back first.
 *
 * @param string $url Address, raw or HTML-escaped.
 * @return string '' when it is not an address esc_url() would print.
 */
function mankai_app_url( $url ) {
	return esc_url_raw( str_replace( array( '&amp;', '&#038;', '&#38;' ), '&', (string) $url ) );
}

/**
 * Server-made markup inside data: the one way HTML travels in an answer. Only the plugin's one-sentence list survives
 * (mankai_portal_ui_markup_sentence_html(), src/shared/ui-markup.php: `strong`, `em`, `a` with `href`, `span` with
 * `class`, `br`), and a link only when it points at this site; the browser puts it in through the kit's one
 * trusted-HTML part.
 *
 * @param string $html Markup a PHP renderer made.
 * @return string
 */
function mankai_app_html( $html ) {
	$kept = wp_kses( (string) $html, mankai_portal_ui_markup_sentence_html() );
	// A link survives only when it points at this site; any other becomes its text.
	$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return (string) preg_replace_callback(
		'#<a\s+href=(["\'])([^"\']*)\1\s*>(.*?)</a>#is',
		static function ( $m ) use ( $site ) {
			$url  = html_entity_decode( (string) $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			$ok   = '' !== esc_url_raw( $url ) && ( '' === $host ? 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) : $host === $site );
			return $ok ? $m[0] : $m[3];
		},
		$kept
	);
}

/**
 * Markup text as the page shows it: tags dropped, entities read, spaces kept.
 *
 * @param string $html Escaped markup.
 * @return string
 */
function mankai_app_html_text( $html ) {
	// Not wp_strip_all_tags(): it trims, and a piece of a sentence keeps the spaces at its ends.
	return html_entity_decode( (string) preg_replace( '#<[^>]*>#', '', (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * A shared choice dialog from its spec (src/shell/choice-dialog.php), for the kit's choiceDialog(): panes with their
 * title and line, and their cards (title, text, the illustration's address, the cover's tone, where it goes, the
 * attributes a script reads). Only what a spec of cards says; a pane drawn by a callable is left out.
 *
 * @param array<string,mixed> $spec The dialog's spec.
 * @return array{id:string,label:string,close:string,panes:array<int,array<string,mixed>>}
 */
function mankai_app_shape_choice_dialog( array $spec ) {
	$panes = array();
	foreach ( (array) ( $spec['panes'] ?? array() ) as $name => $pane ) {
		$cards = array();
		foreach ( (array) ( $pane['cards'] ?? array() ) as $card ) {
			$attrs = array();
			foreach ( (array) ( $card['attrs'] ?? array() ) as $attr => $value ) {
				if ( 1 === preg_match( '/^data-[a-z0-9-]+$/', (string) $attr ) ) {
					$attrs[ (string) $attr ] = (string) $value;
				}
			}
			$cards[] = array(
				'title' => (string) ( $card['title'] ?? '' ),
				'text'  => (string) ( $card['text'] ?? '' ),
				'img'   => ! empty( $card['illust'] ) && function_exists( 'mankai_illust_url' ) ? mankai_app_url( (string) mankai_illust_url( (string) $card['illust'] ) ) : '',
				'tone'  => sanitize_key( (string) ( $card['tone'] ?? '' ) ),
				'href'  => mankai_app_url( (string) ( $card['href'] ?? '' ) ),
				'attrs' => (object) $attrs,
			);
		}
		$panes[] = array(
			'name'  => sanitize_key( (string) $name ),
			'title' => (string) ( $pane['title'] ?? '' ),
			'lede'  => is_string( $pane['lede'] ?? null ) ? (string) $pane['lede'] : '',
			'cards' => $cards,
		);
	}
	return array(
		'id'    => sanitize_key( (string) ( $spec['id'] ?? '' ) ),
		'label' => (string) ( $spec['label'] ?? '' ),
		'close' => __( 'Close', 'mankai-crm' ),
		'panes' => $panes,
	);
}

/**
 * A state pill's modifier names, from the classes the PHP page prints ("cp-admin-status cp-admin-status--paid
 * cp-admin-status--info" gives [ paid, info ]), for kit/status-pill.js. The one helper for every resource's pills.
 *
 * @param string $classes The pill's classes.
 * @return string[]
 */
function mankai_app_pill_tones( $classes ) {
	$tones = array();
	foreach ( preg_split( '/\s+/', trim( (string) $classes ) ) as $class ) {
		if ( 0 === strpos( $class, 'cp-admin-status--' ) ) {
			$tones[] = sanitize_html_class( substr( $class, strlen( 'cp-admin-status--' ) ) );
		}
	}
	return $tones;
}
