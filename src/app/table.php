<?php
/**
 * The table of screens: what is the same on every page of one build for one person, as its own cacheable request.
 *
 * `mankaiApp.screens` used to carry every screen (chunk, stylesheet, body classes, address keys, shell key, frame) and
 * `prepare` the files the getting-ready step fetches, in every page: about 106 KB the browser had been given before.
 * The page now prints its own route's entry and `table`, the address of this answer, and the browser asks for it once the
 * first screen is on its way (assets/js/src/app/shell/table.js).
 *
 * What the address holds, and why a person never gets another's: `action=mankai_app_table`, the door's nonce (made for the
 * signed-in person's session) and `k`, the key of the answer: a hash of the signed-in person's id, the app build, the
 * plugin version and the whole table. A cached answer is therefore found again only by the same person on the same
 * build with the same content; a table that changes (a shell key is worked out, a screen is switched on) has a new key.
 * Every request is answered by working out the table for the person who asks (their kept facts are keyed by their id and
 * roles, mankai_app_shell_fingerprint()): the key is only what lets the browser keep the answer, and the answer is
 * sent `private`, never to a shared cache. Someone who is not staff, or whose nonce is not valid, is refused before
 * anything is worked out. An answer whose key is not the one asked for is sent uncached.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__ ) . '/core/request-input.php';
require_once __DIR__ . '/prepare.php';

/**
 * The table for the signed-in person: every screen that is on, without the page-only title, and the files to prepare.
 * Works out no shell: a screen whose shell key is not kept yet has none (the warm-up step asks for them).
 *
 * @param array<string,array<string,mixed>>|null $screens The screens as mankai_app_browser_screens() gives them, or null to work them out.
 * @return array<string,mixed> `ok`, `build`, `screens`, `prepare`.
 */
function mankai_app_table_data( $screens = null ) {
	$screens = is_array( $screens ) ? $screens : mankai_app_browser_screens( '', 0 );
	foreach ( $screens as $route => $screen ) {
		unset( $screens[ $route ]['title'] );
	}
	return array(
		'ok'      => true,
		'build'   => mankai_app_manifest()['build'],
		'screens' => (object) $screens,
		'prepare' => (object) mankai_app_prepare_data( $screens ),
	);
}

/**
 * The key of a table for the signed-in person (see the file's header).
 *
 * @param array<string,mixed> $table mankai_app_table_data().
 * @return string
 */
function mankai_app_table_key( array $table ) {
	return mankai_app_version_of(
		array(
			'user'    => get_current_user_id(),
			'version' => defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '',
			'table'   => $table,
		)
	);
}

/**
 * The address the page prints for the table.
 *
 * @param array<string,mixed> $table The table (mankai_app_table_data()).
 * @param string              $nonce The door's nonce for this person.
 * @return string
 */
function mankai_app_table_url( array $table, $nonce ) {
	return add_query_arg(
		array(
			'action' => 'mankai_app_table',
			'_nonce' => $nonce,
			'k'      => mankai_app_table_key( $table ),
		),
		admin_url( 'admin-ajax.php' )
	);
}

/**
 * The cache headers of the table's answer: the browser may keep it for a year when its key is the one asked for (the
 * address names the content), and never a shared cache (`private`); otherwise it is not kept at all.
 *
 * @param bool $cacheable Whether the key asked for is the key of what is sent.
 * @return string[] Header lines.
 */
function mankai_app_table_cache_headers( $cacheable ) {
	if ( ! $cacheable ) {
		return array( 'Cache-Control: no-store, private' );
	}
	return array(
		'Cache-Control: private, max-age=31536000, immutable',
		'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + 31536000 ) . ' GMT',
	);
}

/**
 * The admin-ajax answer: the nonce, then staff permission, then the table. Cacheable by the browser only (`private`) and
 * only when the key asked for is the key of what is sent.
 *
 * @return void
 */
function mankai_app_table_ajax() {
	ob_start();
	if ( false === check_ajax_referer( 'mankai_app', '_nonce', false ) ) {
		ob_end_clean();
		mankai_app_send( mankai_app_refusal( 'bad_nonce' ) );
	}
	if ( ! mankai_app_is_staff() ) {
		ob_end_clean();
		mankai_app_send( mankai_app_refusal( 'forbidden' ) );
	}
	$table = mankai_app_with_memo( 'mankai_app_table_data' );
	ob_end_clean();
	nocache_headers();
	$cacheable = mankai_app_table_key( $table ) === mankai_request_get_key( 'k' );
	if ( $cacheable ) {
		header_remove( 'Pragma' );
	}
	foreach ( mankai_app_table_cache_headers( $cacheable ) as $line ) {
		header( $line );
	}
	wp_send_json( $table );
}

add_action( 'wp_ajax_mankai_app_table', 'mankai_app_table_ajax' );
add_action( 'wp_ajax_nopriv_mankai_app_table', 'mankai_app_ajax_signed_out' );
