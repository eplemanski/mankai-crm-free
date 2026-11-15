<?php
/**
 * Addresses for the plugin's CSS and JS that change whenever a file changes.
 *
 * WordPress tells browsers about a new copy of a stylesheet or script only through `?ver=` on its address. Some hosts
 * put a cache in front of static files that ignores the query string, so after an update every file that kept its
 * path was still served from the old release: new pages rendered half styled. So each CSS and JS file the plugin
 * loads is served from a copy whose path carries a short hash of the file:
 *
 *     wp-content/uploads/mankai-crm-static/<plugin version>/<path in the plugin, with .<hash> before the extension>
 *
 * The Mankai Photography theme (and a child theme of it) has the same problem, so its CSS and JS get copies too,
 * under <plugin version>/themes/<theme folder>/. No other theme is touched.
 *
 * - A copy is made one file at a time, written under a temporary name and renamed into place, so a half-written
 *   file is never served. A stylesheet's relative url() and @import addresses are made absolute first: fonts and
 *   images still load from their own folder, an imported stylesheet from its copy.
 * - After an update or an activation the whole set is made in the background (src/core/static-mirror-build.php:
 *   a WP-Cron job in time-limited batches, started by the first request of the new version without waiting for
 *   it). Until the set is complete and a request to one of its files has come back with the right content and type,
 *   pages use this version's copy of each file they print, made when the page asks (the previous set having passed its
 *   check shows the folder is served); with no previous set, or when the check fails (an uploads folder that cannot be
 *   written or served, a host that blocks scripts there) or for any file that cannot be copied, the original addresses
 *   are used, as before.
 * - Off switch: `define( 'MANKAI_STATIC_MIRROR', false );` in wp-config.php, or the `mankai_static_mirror_enabled`
 *   filter.
 * - The check of a new version removes the folders of older versions (the one before stays, for pages a cache still
 *   holds). Uninstall removes the whole folder (src/core/lifecycle.php).
 *
 * Never vendor/ (Freemius and other libraries keep their addresses).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'style_loader_src', 'mankai_static_mirror_src', 20 );
add_filter( 'script_loader_src', 'mankai_static_mirror_src', 20 );
add_action( 'init', 'mankai_static_mirror_schedule' );
add_action( 'mankai_static_mirror_check', 'mankai_static_mirror_build_step' );

/**
 * Whether the copies may be used at all (the wp-config switch and the filter).
 *
 * @return bool
 */
function mankai_static_mirror_enabled() {
	$on = ! defined( 'MANKAI_STATIC_MIRROR' ) || false !== constant( 'MANKAI_STATIC_MIRROR' );
	/**
	 * Whether the plugin serves its CSS and JS from copies in uploads whose paths change with each file.
	 *
	 * @param bool $on True unless MANKAI_STATIC_MIRROR is false.
	 */
	return (bool) apply_filters( 'mankai_static_mirror_enabled', $on );
}

/**
 * The folder name for this plugin version.
 *
 * @return string
 */
function mankai_static_mirror_key() {
	$version = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '0';
	return (string) preg_replace( '/[^A-Za-z0-9._-]+/', '-', $version );
}

/**
 * Where the copies live: the folder and its address, or an empty array when uploads cannot be used.
 *
 * @return array{dir?:string,url?:string}
 */
function mankai_static_mirror_base() {
	static $base = null;
	if ( null !== $base ) {
		return $base;
	}
	$base    = array();
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
		return $base;
	}
	$url  = untrailingslashit( (string) $uploads['baseurl'] );
	$base = array(
		'dir' => untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) ) . '/mankai-crm-static',
		'url' => ( is_ssl() ? set_url_scheme( $url, 'https' ) : $url ) . '/mankai-crm-static',
	);
	return $base;
}

/**
 * Whether this request uses the copies: switched on, and the check passed for this version.
 *
 * @param bool $again Read the state again (after a check in this request).
 * @return bool
 */
function mankai_static_mirror_active( $again = false ) {
	static $active = null;
	if ( null === $active || $again ) {
		$state  = get_option( 'mankai_static_mirror', array() );
		$active = mankai_static_mirror_enabled()
			&& is_array( $state )
			&& ! empty( $state['ok'] )
			&& isset( $state['key'] )
			&& mankai_static_mirror_key() === $state['key'];
	}
	return $active;
}

/**
 * A path inside a folder that may be copied: a .css or .js file, no dot segments, not under vendor/ or node_modules/.
 *
 * @param string $rel Path from the folder's root.
 * @return bool
 */
function mankai_static_mirror_safe_rel( $rel ) {
	$rel = (string) $rel;
	return 1 === preg_match( '#^(?!vendor/|node_modules/)[A-Za-z0-9_-][A-Za-z0-9_./-]*\.(?:css|js)$#', $rel )
		&& false === strpos( $rel, '/.' )
		&& false === strpos( $rel, '//' );
}

/**
 * The folders whose files get copies, by the prefix their copies' paths start with: the plugin ('') and, when the
 * active theme is the Mankai Photography theme, that theme and the child theme in use ('themes/<folder>/').
 *
 * @return array<string,array{url:string,dir:string}>
 */
function mankai_static_mirror_roots() {
	static $roots = null;
	if ( null !== $roots ) {
		return $roots;
	}
	$roots = array();
	if ( defined( 'MANKAI_PORTAL_URL' ) && defined( 'MANKAI_PORTAL_DIR' ) ) {
		$roots[''] = array(
			'url' => trailingslashit( (string) MANKAI_PORTAL_URL ),
			'dir' => trailingslashit( (string) MANKAI_PORTAL_DIR ),
		);
	}
	if ( ! function_exists( 'get_template' ) || 'mankai-photography-theme' !== get_template() ) {
		return $roots;
	}
	$themes = array( get_template() => array( get_template_directory_uri(), get_template_directory() ) );
	if ( get_stylesheet() !== get_template() ) {
		$themes[ get_stylesheet() ] = array( get_stylesheet_directory_uri(), get_stylesheet_directory() );
	}
	foreach ( $themes as $folder => $where ) {
		if ( 1 === preg_match( '/^[A-Za-z0-9_-]+$/', (string) $folder ) ) {
			$roots[ 'themes/' . $folder . '/' ] = array(
				'url' => trailingslashit( (string) $where[0] ),
				'dir' => trailingslashit( (string) $where[1] ),
			);
		}
	}
	return $roots;
}

/**
 * The file behind a copy's path and its own address, only when the file really is inside its folder.
 *
 * @param string $rel A copy's path: from the plugin root, or 'themes/<folder>/...'.
 * @return array{file?:string,url?:string} Empty when it is not a file that may be copied.
 */
function mankai_static_mirror_source( $rel ) {
	$roots = mankai_static_mirror_roots();
	$root  = $roots[''] ?? null;
	$rest  = (string) $rel;
	foreach ( $roots as $prefix => $folder ) {
		if ( '' !== $prefix && 0 === strpos( $rest, $prefix ) ) {
			$root = $folder;
			$rest = substr( $rest, strlen( $prefix ) );
			break;
		}
	}
	if ( null === $root || ! mankai_static_mirror_safe_rel( $rest ) ) {
		return array();
	}
	$top  = realpath( $root['dir'] );
	$file = realpath( $root['dir'] . $rest );
	if ( false === $top || false === $file || ! is_file( $file ) || 0 !== strpos( wp_normalize_path( $file ), trailingslashit( wp_normalize_path( $top ) ) ) ) {
		return array();
	}
	return array(
		'file' => $file,
		'url'  => $root['url'] . $rest,
	);
}

/**
 * A copy's path for an asset address, when the address points into the plugin or the Mankai theme.
 *
 * @param string $src Asset address, with or without its query.
 * @return string The plugin path ('assets/js/x.js') or 'themes/<folder>/<path>', or '' when it is not one of ours.
 */
function mankai_static_mirror_rel( $src ) {
	$path = (string) preg_replace( '#^https?:#i', '', substr( (string) $src, 0, strcspn( (string) $src, '?#' ) ) );
	foreach ( mankai_static_mirror_roots() as $prefix => $root ) {
		$base = (string) preg_replace( '#^https?:#i', '', $root['url'] );
		if ( '/' !== $base && 0 === strpos( $path, $base ) ) {
			$rest = substr( $path, strlen( $base ) );
			return mankai_static_mirror_safe_rel( $rest ) ? $prefix . $rest : '';
		}
	}
	return '';
}

/**
 * Filter for `style_loader_src` and `script_loader_src`: the copy's address for a plugin file, its query kept.
 *
 * @param string|mixed $src Asset address.
 * @return string|mixed The copy's address, or $src unchanged.
 */
function mankai_static_mirror_src( $src ) {
	if ( ! is_string( $src ) || '' === $src ) {
		return $src;
	}
	$current = mankai_static_mirror_active();
	if ( ! $current && '' === mankai_static_mirror_previous_key() ) {
		return $src;
	}
	$rel = mankai_static_mirror_rel( $src );
	// While the new version's set is being made, stylesheets keep the previous version's copies and scripts get this one's.
	$url = '' === $rel ? '' : ( $current ? mankai_static_mirror_file_url( $rel ) : mankai_static_mirror_waiting_url( $rel ) );
	if ( '' === $url ) {
		return $src;
	}
	$cut = strcspn( $src, '?#' );
	return $url . substr( $src, $cut );
}

/**
 * Address of a plugin CSS or JS file for scripts that load it themselves: the copy when the copies are in use,
 * otherwise the plugin's own address. Use it for every such address handed to JavaScript.
 *
 * @param string $rel Path from the plugin root, e.g. 'assets/js/cp-guided-chat.js'.
 * @param string $ver Version for `?ver=`; none when empty.
 * @return string
 */
function mankai_static_url( $rel, $ver = '' ) {
	$url = trailingslashit( defined( 'MANKAI_PORTAL_URL' ) ? (string) MANKAI_PORTAL_URL : '' ) . ltrim( (string) $rel, '/' );
	if ( '' !== (string) $ver ) {
		$url = add_query_arg( 'ver', rawurlencode( (string) $ver ), $url );
	}
	return (string) mankai_static_mirror_src( $url );
}

/**
 * The copy of one file, made now if it is missing.
 *
 * @param string $rel A copy's path (mankai_static_mirror_rel()).
 * @return string The copy's address (no query), or '' when there is none.
 */
function mankai_static_mirror_file_url( $rel ) {
	static $urls = array();
	if ( isset( $urls[ $rel ] ) ) {
		return $urls[ $rel ];
	}
	$urls[ $rel ] = ''; // An @import of itself gets the original address.
	$base         = mankai_static_mirror_base();
	$source       = mankai_static_mirror_source( $rel );
	if ( empty( $base['dir'] ) || empty( $source['file'] ) ) {
		return '';
	}
	$hash   = substr( md5( $rel . '|' . (string) filemtime( $source['file'] ) . '|' . (string) filesize( $source['file'] ) ), 0, 10 );
	$name   = mankai_static_mirror_key() . '/' . preg_replace( '/\.(css|js)$/', '.' . $hash . '.$1', $rel );
	$target = $base['dir'] . '/' . $name;
	if ( is_file( $target ) || mankai_static_mirror_copy( $source, $target ) ) {
		$urls[ $rel ] = $base['url'] . '/' . $name;
	}
	return $urls[ $rel ];
}

/**
 * Writes the copy of one file (a stylesheet with its addresses made absolute) and removes its older copies.
 *
 * @param array{file:string,url:string} $source The file and its own address (mankai_static_mirror_source()).
 * @param string                        $target Where the copy goes.
 * @return bool Whether the copy is in place.
 */
function mankai_static_mirror_copy( array $source, $target ) {
	$content = file_get_contents( $source['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a plugin or theme file on disk.
	if ( false === $content ) {
		return false;
	}
	if ( '.css' === substr( $target, -4 ) ) {
		$content = mankai_static_mirror_css( $content, substr( $source['url'], 0, (int) strrpos( $source['url'], '/' ) + 1 ) );
	}
	if ( ! mankai_static_mirror_put( $target, $content ) ) {
		return false;
	}
	mankai_static_mirror_prune( $target );
	return true;
}

/**
 * Removes the copies of a file under older hashes (it was edited): only the newest copy is kept.
 *
 * @param string $target The copy just written (<name>.<10 hex>.css or .js).
 * @return void
 */
function mankai_static_mirror_prune( $target ) {
	$stem = preg_replace( '/\.[0-9a-f]{10}\.(css|js)$/', '', basename( $target ) );
	$ext  = substr( $target, strrpos( $target, '.' ) );
	$olds = glob( dirname( $target ) . '/' . $stem . '.*' . $ext );
	foreach ( is_array( $olds ) ? $olds : array() as $old ) {
		if ( $old !== $target && 1 === preg_match( '/^' . preg_quote( $stem, '/' ) . '\.[0-9a-f]{10}\.(css|js)$/', basename( $old ) ) ) {
			wp_delete_file( $old );
		}
	}
}

/**
 * Writes a file under a temporary name and renames it into place, so no request ever reads half of it.
 *
 * @param string $target  File path.
 * @param string $content File content.
 * @return bool Whether the file is in place.
 */
function mankai_static_mirror_put( $target, $content ) {
	if ( ! wp_mkdir_p( dirname( $target ) ) ) {
		return false;
	}
	$tmp     = $target . '.' . str_replace( '.', '', uniqid( '', true ) ) . '.tmp';
	$written = file_put_contents( $tmp, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a cache file in uploads, written whole before the rename below.
	// The rename is what makes the write atomic. WP_Filesystem::move() is this same rename, but only after the global
	// filesystem is set up (which may pick FTP and want credentials on a public page), and with overwrite it deletes
	// the file first: the gap in which a cache could store a missing file.
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- see above; a cache file in uploads.
	if ( strlen( $content ) !== $written || ! @rename( $tmp, $target ) ) {
		wp_delete_file( $tmp );
	}
	return is_file( $target );
}

/**
 * A stylesheet's relative url() and @import addresses, made absolute for its copy's new place.
 *
 * @param string $css Stylesheet.
 * @param string $dir The address of the stylesheet's own folder, ending in a slash.
 * @return string
 */
function mankai_static_mirror_css( $css, $dir ) {
	$count = 0;
	$css   = (string) preg_replace_callback(
		'/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\'")]+))\s*\)/i',
		static function ( $m ) use ( $dir ) {
			$quote = null !== $m[1] ? '"' : ( null !== $m[2] ? "'" : '' );
			$abs   = mankai_static_mirror_css_ref( (string) ( $m[1] ?? $m[2] ?? $m[3] ), $dir );
			return '' === $abs ? $m[0] : 'url(' . $quote . $abs . $quote . ')';
		},
		$css,
		-1,
		$count,
		PREG_UNMATCHED_AS_NULL
	);
	return (string) preg_replace_callback(
		'/@import\s+(["\'])([^"\']*)\1/i',
		static function ( $m ) use ( $dir ) {
			$abs = mankai_static_mirror_css_ref( $m[2], $dir );
			return '' === $abs ? $m[0] : '@import ' . $m[1] . $abs . $m[1];
		},
		$css
	);
}

/**
 * The absolute address for one relative address in a stylesheet, worked out from the stylesheet's own address: the
 * copy of a stylesheet it imports, the original address of anything else (a font, an image).
 *
 * @param string $ref The address as written.
 * @param string $dir The address of the stylesheet's own folder, ending in a slash.
 * @return string '' when the address is not relative (data:, http:, /, #) or climbs above the site.
 */
function mankai_static_mirror_css_ref( $ref, $dir ) {
	$ref = trim( (string) $ref );
	if ( '' === $ref || 1 === preg_match( '#^(?:[a-z][a-z0-9+.-]*:|/|\\\\|\#|%23)#i', $ref ) || 1 !== preg_match( '#^((?:https?:)?//[^/]+)(/.*)$#i', (string) $dir, $site ) ) {
		return '';
	}
	$cut   = strcspn( $ref, '?#' );
	$parts = array();
	foreach ( explode( '/', $site[2] . substr( $ref, 0, $cut ) ) as $part ) {
		if ( '..' === $part ) {
			if ( array() === $parts ) {
				return '';
			}
			array_pop( $parts );
		} elseif ( '' !== $part && '.' !== $part ) {
			$parts[] = $part;
		}
	}
	$url  = $site[1] . '/' . implode( '/', $parts );
	$rel  = '.css' === substr( $url, -4 ) ? mankai_static_mirror_rel( $url ) : '';
	$copy = '' !== $rel ? mankai_static_mirror_file_url( $rel ) : '';
	return '' !== $copy ? $copy : $url . substr( $ref, $cut );
}

/**
 * On every request (init): when this version's copies have not been made yet (a new site, an update), or their check
 * failed more than a day ago, queue the background build for WP-Cron and start it at once without waiting for it.
 * The first request of a version also records when it saw the version (the previous copies serve for a while after).
 *
 * @return void
 */
function mankai_static_mirror_schedule() {
	if ( ! mankai_static_mirror_enabled() ) {
		return;
	}
	$state = get_option( 'mankai_static_mirror', array() );
	$state = is_array( $state ) ? $state : array();
	$key   = mankai_static_mirror_key();
	$have  = ( $state['key'] ?? '' ) === $key;
	if ( $have && ( ! empty( $state['ok'] ) || time() - (int) ( $state['at'] ?? 0 ) <= DAY_IN_SECONDS ) ) {
		return;
	}
	if ( ! $have && ( $state['build']['key'] ?? '' ) !== $key ) {
		$state['build'] = array(
			'key'   => $key,
			'since' => time(),
		);
		update_option( 'mankai_static_mirror', $state, true );
	}
	if ( ! wp_next_scheduled( 'mankai_static_mirror_check' ) ) {
		wp_schedule_single_event( time(), 'mankai_static_mirror_check' );
		mankai_static_mirror_spawn();
	}
}

/**
 * Starts WP-Cron in the background (a loopback request that is not waited for), so the build begins now and not at the
 * next page view. When the loopback cannot reach the site the event stays queued, and the next WP-Cron run (the
 * host's own cron, or a later page view) does the build.
 *
 * @return void
 */
function mankai_static_mirror_spawn() {
	// Not from the command line: its process ends before the request leaves, and WordPress then keeps its cron lock
	// for a minute, so the next page view could not start the build either.
	$spawn = ( ! wp_doing_cron() && 'cli' !== PHP_SAPI );
	/**
	 * Whether the first request of a new version starts WP-Cron at once (a loopback request that is not waited for).
	 *
	 * @param bool $spawn True for a web request.
	 */
	if ( apply_filters( 'mankai_static_mirror_spawn', $spawn ) && function_exists( 'spawn_cron' ) ) {
		spawn_cron();
	}
}

/**
 * The check (once per version, at the end of the build): two small files written to the copies' folder must come back
 * over HTTP with their content and a CSS and a JavaScript content type. Records the answer, which is what switches pages
 * to this version's copies, and removes older versions' folders (this one and the one before stay).
 *
 * @param int|string $timeout Seconds each request may take; 10 when not a positive number.
 * @return bool Whether the copies will be used.
 */
function mankai_static_mirror_check( $timeout = 10 ) {
	$key   = mankai_static_mirror_key();
	$base  = mankai_static_mirror_base();
	$state = get_option( 'mankai_static_mirror', array() );
	$prev  = is_array( $state ) && isset( $state['key'] ) ? (string) $state['key'] : '';
	$why   = empty( $base['dir'] ) ? 'folder' : '';
	$ok    = ! empty( $base['dir'] ) && mankai_static_mirror_probe( $base, $key, (int) $timeout > 0 ? (int) $timeout : 10, $why );
	update_option(
		'mankai_static_mirror',
		array(
			'key' => $key,
			'ok'  => $ok,
			'why' => $ok ? '' : $why,
			'at'  => time(),
		),
		true
	);
	// Older versions' folders go; this version's and the one before (pages a cache still holds may point there) stay.
	$names = ! empty( $base['dir'] ) && is_dir( $base['dir'] ) ? scandir( $base['dir'] ) : false;
	foreach ( is_array( $names ) && function_exists( 'mankai_portal_uninstall_remove_tree' ) ? $names : array() as $name ) {
		if ( '' !== $name && ! in_array( $name, array( '.', '..', $key, $prev ), true ) && is_dir( $base['dir'] . '/' . $name ) ) {
			mankai_portal_uninstall_remove_tree( $base['dir'] . '/' . $name );
		}
	}
	return $ok;
}

/**
 * Writes a probe stylesheet and script, requests them, and removes them.
 *
 * @param array{dir:string,url:string} $base    The copies' folder and address.
 * @param string                       $key     This version's folder name.
 * @param int                          $timeout Seconds each request may take.
 * @param string                       $why     Set to what failed: folder (cannot write), request (no answer), status
 *                                              (not a 200), content (not the file written) or type (not CSS or JS).
 * @return bool Whether both came back as they were written.
 */
function mankai_static_mirror_probe( array $base, $key, $timeout = 10, &$why = '' ) {
	$token = md5( uniqid( (string) wp_rand(), true ) );
	$files = array(
		'css' => array( '.mankai-static-probe{--mankai-probe:"' . $token . '"}', 'css' ),
		'js'  => array( 'window.mankaiStaticProbe="' . $token . '";', 'javascript' ),
	);
	foreach ( $files as $ext => $file ) {
		$name = $key . '/probe-' . $token . '.' . $ext;
		$ok   = mankai_static_mirror_put( $base['dir'] . '/' . $name, $file[0] );
		if ( $ok ) {
			$response = wp_remote_get(
				$base['url'] . '/' . $name,
				array(
					'timeout'     => $timeout,
					'redirection' => 2,
					'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's filter for requests to the site itself.
				)
			);
			$type     = is_wp_error( $response ) ? '' : wp_remote_retrieve_header( $response, 'content-type' );
			$why      = is_wp_error( $response ) ? 'request' : '';
			$why      = $why ? $why : ( 200 === (int) wp_remote_retrieve_response_code( $response ) ? '' : 'status' );
			$why      = $why ? $why : ( false !== strpos( (string) wp_remote_retrieve_body( $response ), $token ) ? '' : 'content' );
			$why      = $why ? $why : ( false !== strpos( strtolower( implode( ',', (array) $type ) ), $file[1] ) ? '' : 'type' );
			$ok       = '' === $why;
		} else {
			$why = 'folder';
		}
		wp_delete_file( $base['dir'] . '/' . $name );
		if ( ! $ok ) {
			return false;
		}
	}
	return true;
}
