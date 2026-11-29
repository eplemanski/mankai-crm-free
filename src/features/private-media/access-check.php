<?php
/**
 * A real test of whether this server hands out files from the plugin's private folder.
 *
 * Apache reads the .htaccess the plugin writes; nginx and some other servers ignore it, and there the long random
 * name of the folder is the only protection. A guess from the server's name gets hosts wrong (nginx in front of
 * Apache), so the plugin asks: it writes a small file with random contents and a random name in a folder of its own
 * (guarded like the rest), requests it over HTTP from the site's own address the way a visitor would (no cookies, a
 * short timeout, redirects not followed), deletes it, and reads the answer. The contents coming back means direct
 * access is open; a 403 or 404 means blocked; anything else (a timeout, a loopback the host refuses, a login wall, a
 * CDN page) means unknown. A blocked answer is kept for a day. An open or unknown answer is shown on the plugin's
 * screens for an hour, but System Health tests again on its next view once it is a minute old (and always after Force
 * refresh), so a rule just added is noticed at once. The test runs only when System Health opens and when a Move is
 * pressed, never on an ordinary page load.
 *
 * A folder outside the web root is not tested: nothing there can be fetched. When a studio in that position presses
 * Move, the folder it would move into (the plugin's folder in uploads) is tested instead.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_ACCESS_OPTION = 'mankai_private_media_access_check';
const MANKAI_PRIVATE_MEDIA_ACCESS_FOLDER = 'mankai-access-check';
const MANKAI_PRIVATE_MEDIA_ACCESS_RETEST = 60; // Seconds an open or unknown answer is trusted when the test is asked for.

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_notices', 'mankai_private_media_access_notice' );
	add_action( 'admin_post_mankai_portal_force_refresh', 'mankai_private_media_access_forget_on_refresh', 5 ); // Before the refresh handler redirects.
}

/**
 * The address a visitor would use for a file inside the uploads folder (wp_upload_dir()), the only place the plugin
 * writes the test file.
 *
 * @param string $path Absolute path.
 * @return string '' when the path is not below it.
 */
function mankai_private_media_access_url_for( $path ) {
	$path = wp_normalize_path( (string) $path );
	$up   = function_exists( 'wp_upload_dir' ) ? wp_upload_dir( null, false ) : array();
	if ( empty( $up['basedir'] ) || empty( $up['baseurl'] ) ) {
		return '';
	}
	$dir = rtrim( wp_normalize_path( (string) $up['basedir'] ), '/' );
	if ( '' === $dir || 0 !== strpos( $path . '/', $dir . '/' ) ) {
		return '';
	}
	$rel = ltrim( substr( $path, strlen( $dir ) ), '/' );
	return rtrim( (string) $up['baseurl'], '/' ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) );
}

/**
 * Whether an address is on this site's own host (the only host the test ever asks).
 *
 * @param string $url Address.
 * @return bool
 */
function mankai_private_media_access_is_own_host( $url ) {
	$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	if ( '' === $host ) {
		return false;
	}
	foreach ( array( home_url(), site_url() ) as $own ) {
		if ( strtolower( (string) wp_parse_url( (string) $own, PHP_URL_HOST ) ) === $host ) {
			return true;
		}
	}
	return false;
}

/**
 * Where the test file goes: inside the store when the store has an address, else (for a Move out of a folder with no
 * address) the plugin's folder in uploads, which is where the files would go.
 *
 * @param bool $destination True to test the folder a Move would write into.
 * @return string Absolute folder, '' when there is nowhere to test.
 */
function mankai_private_media_access_base( $destination = false ) {
	$root = (string) mankai_private_media_storage_root();
	if ( '' !== $root && ! $destination && '' !== mankai_private_media_access_url_for( $root . '/x' ) ) {
		return $root;
	}
	return $destination ? mankai_private_media_uploads_home() : '';
}

/**
 * Whether the folder the older files are in (the old folder outside uploads while there is one, else the folder in use)
 * can be fetched from the web at all.
 *
 * @return string 'uploads' (in the plugin's uploads folder), 'web' (elsewhere, inside the web root) or 'outside'.
 */
function mankai_private_media_access_reach() {
	$root = function_exists( 'mankai_private_media_legacy_root' ) ? mankai_private_media_legacy_root() : '';
	if ( '' !== $root && mankai_private_media_root_is_fallback( $root ) ) {
		return 'web'; // The random-named folder older versions made in wp-content, which has an address by design.
	}
	$root = '' !== $root ? $root : (string) mankai_private_media_storage_root();
	if ( '' !== $root && mankai_private_media_root_in_uploads( $root ) ) {
		return 'uploads';
	}
	$exposed = function_exists( 'mankai_private_media_root_is_web_exposed' ) && mankai_private_media_root_is_web_exposed();
	return ( '' !== $root && ( '' !== mankai_private_media_access_url_for( $root . '/x' ) || $exposed ) ) ? 'web' : 'outside';
}

/**
 * The saved result for a folder, or an empty array when there is none or it is too old.
 *
 * @param string $base Folder the test file went into.
 * @return array{result:string,at:int}|array{}
 */
function mankai_private_media_access_saved( $base ) {
	$saved = function_exists( 'get_option' ) ? get_option( MANKAI_PRIVATE_MEDIA_ACCESS_OPTION, array() ) : array();
	if ( ! is_array( $saved ) || empty( $saved['result'] ) || empty( $saved['key'] ) || md5( (string) $base ) !== $saved['key'] ) {
		return array();
	}
	$age = time() - (int) ( $saved['at'] ?? 0 );
	return $age < ( 'blocked' === $saved['result'] ? DAY_IN_SECONDS : HOUR_IN_SECONDS ) && $age >= 0 ? $saved : array();
}

/**
 * What the test found for a folder: blocked, open, unknown or unchecked (no fresh result and $run is false).
 *
 * @param bool $run         Whether to run the test when there is no fresh result (System Health and Move only).
 * @param bool $destination True to test the folder a Move would write into.
 * @return string
 */
function mankai_private_media_access_status( $run = false, $destination = false ) {
	$base = mankai_private_media_access_base( $destination );
	if ( '' === $base ) {
		return 'unchecked';
	}
	$saved = mankai_private_media_access_saved( $base );
	// An open or unknown answer is never trusted for long when a test is asked for: the studio may have just fixed it.
	if ( $saved && $run && 'blocked' !== $saved['result'] && time() - (int) $saved['at'] >= MANKAI_PRIVATE_MEDIA_ACCESS_RETEST ) {
		$saved = array();
	}
	if ( $saved ) {
		return (string) $saved['result'];
	}
	return $run ? mankai_private_media_access_run( $base ) : 'unchecked';
}

/**
 * Forgets the saved answer, so the next System Health view tests again.
 *
 * @return void
 */
function mankai_private_media_access_forget() {
	if ( function_exists( 'delete_option' ) ) {
		delete_option( MANKAI_PRIVATE_MEDIA_ACCESS_OPTION );
	}
}

/**
 * Force refresh (System Health): an administrator's checked press forgets the saved answer, so the page it returns to
 * tests again.
 *
 * @return void
 */
function mankai_private_media_access_forget_on_refresh() {
	if ( current_user_can( 'manage_options' ) && false !== wp_verify_nonce( isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '', 'mankai_portal_force_refresh' ) ) {
		mankai_private_media_access_forget();
	}
}

/**
 * Writes the test file, asks for it, deletes it, saves and returns what the answer means.
 *
 * @param string $base Folder to test (the store, or the plugin's folder in uploads).
 * @return string blocked|open|unknown
 */
function mankai_private_media_access_run( $base ) {
	$result = mankai_private_media_access_probe( (string) $base );
	if ( function_exists( 'update_option' ) ) {
		update_option(
			MANKAI_PRIVATE_MEDIA_ACCESS_OPTION,
			array(
				'result' => $result,
				'at'     => time(),
				'key'    => md5( (string) $base ),
			),
			false
		);
	}
	return $result;
}

/**
 * The test itself.
 *
 * @param string $base Folder to test.
 * @return string blocked|open|unknown
 */
function mankai_private_media_access_probe( $base ) {
	$home = mankai_private_media_uploads_home();
	if ( '' === $base || '' === $home || ! function_exists( 'wp_remote_get' ) ) {
		return 'unknown';
	}
	if ( $base === $home ) {
		mankai_private_media_mkdir_home( $home );
	}
	$dir = $base . '/' . MANKAI_PRIVATE_MEDIA_ACCESS_FOLDER;
	if ( ! mankai_private_media_mkdir( $dir ) ) {
		return 'unknown';
	}
	mankai_private_media_write_index_guard( $dir ); // Under the plugin's own folder (not a vault) the folder gets its guard here.
	$token = bin2hex( random_bytes( 16 ) );
	$file  = $dir . '/check-' . bin2hex( random_bytes( 16 ) ) . '.txt';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the test file, deleted below.
	if ( false === file_put_contents( $file, $token ) ) {
		return 'unknown';
	}
	$url = mankai_private_media_access_url_for( $file );
	// Only this site's own host is ever asked: an uploads folder on a CDN or another host is not tested.
	$res = ( '' !== $url && mankai_private_media_access_is_own_host( $url ) ) ? mankai_private_media_access_request( $url ) : null;
	wp_delete_file( $file );
	return mankai_private_media_access_classify( $res, $token );
}

/**
 * Makes the plugin's folder in uploads and its guard files, for a test of the folder a Move would write into.
 *
 * @param string $home Absolute folder.
 * @return void
 */
function mankai_private_media_mkdir_home( $home ) {
	if ( ! is_dir( $home ) && function_exists( 'wp_mkdir_p' ) ) {
		wp_mkdir_p( $home );
	}
	mankai_private_media_write_guards( $home );
}

/**
 * The request: as a visitor, no cookies, five seconds, no redirect followed, only the start of the answer read.
 *
 * @param string $url Address of the test file.
 * @return array|WP_Error
 */
function mankai_private_media_access_request( $url ) {
	return wp_remote_get(
		$url,
		array(
			'timeout'             => 5,
			'redirection'         => 0,
			'cookies'             => array(),
			'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for requests the site makes to itself.
			'user-agent'          => 'Mankai CRM access check',
			'headers'             => array( 'Cache-Control' => 'no-cache' ),
			'limit_response_size' => 8192,
		)
	);
}

/**
 * What an answer means.
 *
 * @param array|WP_Error|null $res   The answer (null when no request was made).
 * @param string              $token The contents the test file holds.
 * @return string blocked|open|unknown
 */
function mankai_private_media_access_classify( $res, $token ) {
	if ( ! is_array( $res ) ) {
		return 'unknown';
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 === $code && false !== strpos( (string) wp_remote_retrieve_body( $res ), (string) $token ) ) {
		return 'open';
	}
	return ( 403 === $code || 404 === $code ) ? 'blocked' : 'unknown';
}

/**
 * The server rule that blocks the private folder, by a pattern that has no random part.
 *
 * @return string nginx location block on one line, '' when there is no address to name.
 */
function mankai_private_media_access_rule() {
	$home = mankai_private_media_uploads_home();
	$url  = '' === $home ? '' : mankai_private_media_access_url_for( $home . '/x' );
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( '' === $path ) {
		return '';
	}
	// The path of the plugin's folder: everything up to the last segment (the placeholder file).
	return 'location ^~ ' . rtrim( dirname( $path ), '/' ) . '/ { deny all; }';
}

/**
 * The words for a result, for the System Health row and the notice.
 *
 * @param string $status      open|unknown.
 * @param bool   $inline_rule Whether the rule is part of the text (false when it is shown on its own below it).
 * @return string
 */
function mankai_private_media_access_advice( $status, $inline_rule = true ) {
	$rule = mankai_private_media_access_rule();
	$head = 'open' === $status
		? __( 'This server serves files in the uploads folder directly, so it does not read the plugin\'s .htaccess file. The plugin\'s private folder has a long random name that cannot be guessed, and files are only sent after the plugin checks who is asking, but the folder should also be blocked on the server.', 'mankai-crm' )
		: __( 'The plugin could not check whether this server serves its private folder directly (the site did not answer its own request, or answered with a page the plugin could not read). The folder has a long random name that cannot be guessed, and files are only sent after the plugin checks who is asking.', 'mankai-crm' );
	$tail = __( 'On any other server, ask your host to block direct access to this folder.', 'mankai-crm' );
	if ( '' === $rule ) {
		return $head . ' ' . $tail;
	}
	if ( ! $inline_rule ) {
		return $head . ' ' . __( 'On nginx, add the rule below to the server configuration and reload it.', 'mankai-crm' ) . ' ' . $tail;
	}
	/* translators: %s: an nginx location rule, for the server configuration. */
	$nginx = sprintf( __( 'On nginx, add this rule to the server configuration and reload it: %s', 'mankai-crm' ), $rule );
	return $head . ' ' . $nginx . ' ' . $tail;
}

/**
 * The warning on the plugin's screens while the server serves the private folder directly (administrators only).
 * It reads the saved result; it never runs the test.
 *
 * @return void
 */
function mankai_private_media_access_notice() {
	if ( ! current_user_can( 'manage_options' ) || 'uploads' !== mankai_private_media_access_reach() ) {
		return;
	}
	$page = function_exists( 'mankai_request_get_key' ) ? mankai_request_get_key( 'page' ) : '';
	if ( 0 !== strpos( $page, 'mankai' ) || 'open' !== mankai_private_media_access_status( false ) ) {
		return;
	}
	$rule = mankai_private_media_access_rule();
	echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Mankai CRM: private client files.', 'mankai-crm' ) . '</strong> ';
	echo esc_html( mankai_private_media_access_advice( 'open', false ) ) . '</p>';
	if ( '' !== $rule ) {
		echo '<p><code>' . esc_html( $rule ) . '</code></p>';
	}
	echo '</div>';
}
