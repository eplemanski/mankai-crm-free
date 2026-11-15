<?php
/**
 * Server-made workspace markup and its scripts (CONTRACT.md section 5e, "Panes that stay server-made"): the one
 * model every server-made pane follows (a record's view, the panel root, a side panel).
 *
 * - The markup comes only from the plugin's own renderers, captured by mankai_app_pane_html(), and is read with
 *   WordPress's own tokenizer (mankai_app_pane_html_refusal()): any script element, event handler attribute,
 *   javascript: address, object, embed, base or meta element, or frame with its own markup outside a sandbox that
 *   runs no scripts is refused. Only kit/pane-host.js inserts it.
 * - The scripts a pane runs are named in the answer's own data (`scripts`), never found in the markup: a plugin file
 *   a renderer prints in place through mankai_portal_print_script_file_inline() (resolved under the plugin's folder
 *   here, run on every arrival, as the PHP workspace ran its copy every time) and a registered plugin script a
 *   renderer queues (loaded once a page). Each entry is { handle, src, globals, every }.
 * - The data a pane hands its scripts sets only the window properties listed by name in
 *   mankai_app_pane_global_names(); anything else refuses the pane, and the browser checks the list again.
 * - mankai_app_capturing() is a depth, so a capture inside a capture works. A renderer whose inline save script the
 *   browser-drawn screen replaces with its own writes (the print order panels) leaves it out while capturing; every
 *   other panel's script comes as data (the session panels).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The window properties a pane's data may set, by name: what the plugin's panel scripts read. Paid modules add
 * theirs through the `mankai_app_pane_globals` filter.
 *
 * @return string[]
 */
function mankai_app_pane_global_names() {
	$names = array(
		'cpSessionQAttach',
		'cpPrintOrderPanels',
		'cpSessionDocSend',
		'cpSessionPanelSave',
		'cpSessionReassign',
		'cpSessionReschedule',
		'cpSessionReminders',
		'cpSeMsCfg',
		'cpDocInstanceDelete',
		'cpExpenseReceipts',
		'cpQview',
		'cpSeI18n',
		'cpSettingsLogin',
		// The reused scripts a screen loads on an in-place arrival (src/app/screen-scripts.php).
		'cpColFilterSearch',
		'cpClientPrivacy',
		'mankaiConversationPoll',
		'cpFilesThumbs',
		'cpCalSiteTz',
		'cpCalSiteTodayYmd',
		'cpShellCommandBar',
		// System Health's Move panel for the private folder (assets/js/private-storage-move.js).
		'mankaiPrivateStorageMove',
		// The gallery editor's scripts (assets/js/gallery-editor*.js and the pieces beside them).
		'cpGalI18n',
		'cpGalleryEditor',
		'cpGalleryEditorCover',
		'cpGalleryLightbox',
		'cpGalleryEditorPublish',
		'cpGalleryUpload',
		'cpGalleryEditorProofs',
		'cpGalleryExpiry',
		'cpGalleryProofsReady',
	);
	return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'mankai_app_pane_globals', $names ) ) ) );
}

/**
 * What the browser checks a pane's scripts against (`mankaiApp.paneScripts`): the folders a file may come from (the
 * plugin's, and its static copies when they are served from this site) and the window properties data may set.
 *
 * @return array{bases:string[],globals:string[]}
 */
function mankai_app_pane_script_rules() {
	return array(
		'bases'   => mankai_app_pane_script_bases(),
		'globals' => mankai_app_pane_global_names(),
	);
}

/**
 * The folders a pane's script file may be served from.
 *
 * @return string[] Absolute addresses ending in a slash.
 */
function mankai_app_pane_script_bases() {
	$bases = array();
	if ( defined( 'MANKAI_PORTAL_URL' ) ) {
		$bases[] = trailingslashit( (string) MANKAI_PORTAL_URL );
	}
	if ( function_exists( 'mankai_static_mirror_base' ) && function_exists( 'admin_url' ) ) {
		$mirror = mankai_static_mirror_base();
		$host   = wp_parse_url( admin_url(), PHP_URL_HOST );
		if ( ! empty( $mirror['url'] ) && wp_parse_url( (string) $mirror['url'], PHP_URL_HOST ) === $host ) {
			$bases[] = trailingslashit( (string) $mirror['url'] );
		}
	}
	return $bases;
}

/**
 * Whether markup is being captured for a browser-drawn screen (mankai_app_pane_html()), at any depth.
 *
 * @return bool
 */
function mankai_app_capturing() {
	return ! empty( $GLOBALS['mankai_app_capturing'] );
}

/**
 * Server-made workspace markup, captured: what a renderer prints, and the scripts it named while it ran.
 *
 * @param callable $render  Prints the markup.
 * @param bool     $partial True to keep the scripts the rules allow and leave the others out, instead of refusing the pane
 *                          for one (markup that holds several modules' pieces, where a module that has no browser answer yet
 *                          must not take the others' with it).
 * @return array{html:string,scripts:array<int,array<string,mixed>>}|null Null when it is refused (logged).
 */
function mankai_app_pane_html( $render, $partial = false ) {
	$depth = (int) ( $GLOBALS['mankai_app_capturing'] ?? 0 );
	if ( 0 === $depth ) {
		add_filter( 'mankai_portal_print_script_file_inline_pre', 'mankai_app_pane_script_file', 10, 4 );
		add_filter( 'mankai_portal_print_script_file_pre', 'mankai_app_pane_script_file_once', 10, 4 );
		add_filter( 'mankai_portal_print_script_data_pre', 'mankai_app_pane_data_filter', 10, 3 );
	}
	$GLOBALS['mankai_app_capturing']    = $depth + 1;
	$GLOBALS['mankai_app_pane_files'][] = array();
	$queued                             = function_exists( 'wp_scripts' ) ? (array) wp_scripts()->queue : array();
	ob_start();
	try {
		call_user_func( $render );
	} finally {
		$html                            = (string) ob_get_clean();
		$files                           = (array) array_pop( $GLOBALS['mankai_app_pane_files'] );
		$GLOBALS['mankai_app_capturing'] = $depth;
		if ( 0 === $depth ) {
			remove_filter( 'mankai_portal_print_script_file_inline_pre', 'mankai_app_pane_script_file', 10 );
			remove_filter( 'mankai_portal_print_script_file_pre', 'mankai_app_pane_script_file_once', 10 );
			remove_filter( 'mankai_portal_print_script_data_pre', 'mankai_app_pane_data_filter', 10 );
		}
	}
	$scripts = array_merge( $files, mankai_app_pane_queued_scripts( $queued ) );
	$refusal = mankai_app_pane_html_refusal( $html );
	if ( '' === $refusal && $partial ) {
		$scripts = array_values(
			array_filter(
				$scripts,
				static function ( $script ) {
					return '' === mankai_app_pane_scripts_refusal( array( $script ) );
				}
			)
		);
	} elseif ( '' === $refusal ) {
		$refusal = mankai_app_pane_scripts_refusal( $scripts );
	}
	if ( '' !== $refusal ) {
		if ( function_exists( 'mankai_log' ) ) {
			mankai_log( 'Mankai app: a server-made pane is not hosted: ' . $refusal );
		}
		return null;
	}
	if ( $depth > 0 ) {
		// The markup goes into the outer capture's, so its scripts go with it.
		$GLOBALS['mankai_app_pane_files'][ $depth - 1 ] = array_merge( (array) $GLOBALS['mankai_app_pane_files'][ $depth - 1 ], $scripts );
	}
	return array(
		'html'    => $html,
		'scripts' => $scripts,
	);
}

/**
 * While markup is captured: a plugin file the renderer prints in place (mankai_portal_print_script_file_inline())
 * is named in the answer's data instead of printed, when it resolves to a .js file inside the plugin's folder.
 *
 * @param bool                $done    Already handled by another filter.
 * @param string              $handle  Script name.
 * @param string              $rel     Path from the plugin root.
 * @param array<string,mixed> $globals Window property => data.
 * @return bool True: handled here (nothing is printed).
 */
function mankai_app_pane_script_file( $done, $handle, $rel, $globals ) {
	return mankai_app_pane_name_file( $done, $handle, $rel, $globals, true );
}

/**
 * While markup is captured: a plugin file the renderer prints once a page (mankai_portal_print_script_file(), the
 * workflow picker) is named in the answer's data, to load once a page.
 *
 * @param bool                $done    Already handled by another filter.
 * @param string              $handle  Script name.
 * @param string              $rel     Path from the plugin root.
 * @param array<string,mixed> $globals Window property => data.
 * @return bool True: handled here (nothing is printed).
 */
function mankai_app_pane_script_file_once( $done, $handle, $rel, $globals ) {
	return mankai_app_pane_name_file( $done, $handle, $rel, $globals, false );
}

/**
 * Adds a plugin file to the innermost capture's scripts, when it resolves inside the plugin's folder.
 *
 * @param bool                $done    Already handled by another filter.
 * @param string              $handle  Script name.
 * @param string              $rel     Path from the plugin root.
 * @param array<string,mixed> $globals Window property => data.
 * @param bool                $every   Run on every arrival (printed in place) or once a page.
 * @return bool True: handled here.
 */
function mankai_app_pane_name_file( $done, $handle, $rel, $globals, $every ) {
	$depth = count( (array) ( $GLOBALS['mankai_app_pane_files'] ?? array() ) );
	if ( $done || ! mankai_app_capturing() || $depth < 1 ) {
		return (bool) $done;
	}
	$path = mankai_app_pane_plugin_file( (string) $rel );
	if ( '' === $path ) {
		return false; // Printed as code, so the capture refuses it.
	}
	$GLOBALS['mankai_app_pane_files'][ $depth - 1 ][] = array(
		'handle'  => (string) $handle,
		'src'     => mankai_app_pane_script_url( $path, (string) filemtime( $path ) ),
		'globals' => (object) $globals,
		'every'   => (bool) $every,
	);
	return true;
}

/**
 * Filter for `mankai_portal_print_script_data_pre` while markup is captured (mankai_portal_print_script_data()).
 *
 * @param bool                $done    Already handled by another filter.
 * @param string              $handle  Script name.
 * @param array<string,mixed> $globals Window property => data.
 * @return bool True: taken as data.
 */
function mankai_app_pane_data_filter( $done, $handle, $globals ) {
	return $done ? true : mankai_app_pane_data( (string) $handle, (array) $globals );
}

/**
 * While markup is captured: data a renderer would print as a data-only script (a script handle with no file and
 * `window.<name> = <JSON>;` added to it, mankai_portal_print_script_data()) is named in the answer's data instead,
 * with no file. The script is printed as before when nothing is capturing.
 *
 * @param string              $handle  Script name.
 * @param array<string,mixed> $globals Window property => data.
 * @return bool True when it was taken (a capture is running).
 */
function mankai_app_pane_data( $handle, array $globals ) {
	$depth = count( (array) ( $GLOBALS['mankai_app_pane_files'] ?? array() ) );
	if ( ! mankai_app_capturing() || $depth < 1 ) {
		return false;
	}
	$GLOBALS['mankai_app_pane_files'][ $depth - 1 ][] = array(
		'handle'  => (string) $handle,
		'src'     => '',
		'globals' => (object) $globals,
		'every'   => true,
	);
	return true;
}

/**
 * A path from the plugin root as a file on disk: a .js file whose real path is inside the plugin's folder.
 *
 * @param string $rel Path from the plugin root.
 * @return string The file, or '' when it is not one.
 */
function mankai_app_pane_plugin_file( $rel ) {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! preg_match( '#^[A-Za-z0-9_./-]+\.js$#', (string) $rel ) ) {
		return '';
	}
	$root = realpath( (string) MANKAI_PORTAL_DIR );
	$file = realpath( trailingslashit( (string) MANKAI_PORTAL_DIR ) . ltrim( (string) $rel, '/' ) );
	if ( false === $root || false === $file || ! is_file( $file ) ) {
		return '';
	}
	$root = wp_normalize_path( $root ) . '/';
	$file = wp_normalize_path( $file );
	return 0 === strpos( $file, $root ) ? $file : '';
}

/**
 * The address a pane loads a plugin file from: its static copy when that is served from this site, otherwise the
 * plugin's own address.
 *
 * @param string $file The file (mankai_app_pane_plugin_file()).
 * @param string $ver  Its version.
 * @return string
 */
function mankai_app_pane_script_url( $file, $ver ) {
	$root = wp_normalize_path( (string) realpath( (string) MANKAI_PORTAL_DIR ) ) . '/';
	$rel  = substr( wp_normalize_path( (string) $file ), strlen( $root ) );
	$own  = add_query_arg( 'ver', rawurlencode( (string) $ver ), trailingslashit( (string) MANKAI_PORTAL_URL ) . $rel );
	$url  = function_exists( 'mankai_static_url' ) ? (string) mankai_static_url( $rel, (string) $ver ) : $own;
	foreach ( mankai_app_pane_script_bases() as $base ) {
		if ( 0 === strpos( $url, $base ) ) {
			return $url;
		}
	}
	return $own;
}

/**
 * The plugin scripts a renderer queued while it ran (its page would print them in the footer), as entries the
 * browser loads once a page, with their data: wp_localize_script() and wp_add_inline_script() data that only sets
 * window properties. They are taken off the queue. A queued script that is not one of the plugin's files, or
 * whose inline code does more than set data, comes back as an entry without a file (refused).
 *
 * @param string[] $before The queue before the renderer ran.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_pane_queued_scripts( array $before ) {
	if ( ! function_exists( 'wp_scripts' ) ) {
		return array();
	}
	$scripts = wp_scripts();
	$new     = array_values( array_diff( (array) $scripts->queue, $before ) );
	$out     = array();
	foreach ( mankai_app_pane_script_order( $scripts, $new, $before ) as $handle ) {
		$out[] = mankai_app_pane_queued_entry( $scripts, (string) $handle );
	}
	$scripts->queue = array_values( array_diff( (array) $scripts->queue, $new ) );
	return $out;
}

/**
 * The queued handles in the order a page would load them: each script after the plugin scripts it depends on, as
 * WordPress prints a script's dependencies first. A dependency that is WordPress's own script (mankai_app_pane_core_script())
 * is left to the page; any other dependency that is not the plugin's own file is named, and so refuses the pane (an
 * in-place arrival is then a page load). One the page held before the renderer ran is not named again.
 *
 * @param WP_Scripts $scripts The registry.
 * @param string[]   $queued  The handles the renderer queued.
 * @param string[]   $before  The queue before the renderer ran.
 * @return string[] Handles, dependencies first, each once.
 */
function mankai_app_pane_script_order( $scripts, array $queued, array $before ) {
	$own   = defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( (string) MANKAI_PORTAL_URL ) : '';
	$seen  = array();
	$order = array();
	$walk  = static function ( $handle, $top ) use ( &$walk, &$seen, &$order, $scripts, $before, $own ) {
		$reg = $scripts->registered[ $handle ] ?? null;
		if ( isset( $seen[ $handle ] ) || in_array( $handle, $before, true ) ) {
			return;
		}
		if ( ! $top && ( ! is_object( $reg ) || '' === $own || 0 !== strpos( (string) $reg->src, $own ) ) ) {
			if ( ! mankai_app_pane_core_script( $reg ) ) {
				$seen[ $handle ] = true;
				$order[]         = $handle; // Named, so mankai_app_pane_queued_entry() answers it refused.
			}
			return;
		}
		$seen[ $handle ] = true;
		foreach ( is_object( $reg ) ? (array) $reg->deps : array() as $dep ) {
			$walk( (string) $dep, false );
		}
		$order[] = $handle;
	};
	foreach ( $queued as $handle ) {
		$walk( (string) $handle, true );
	}
	return $order;
}

/**
 * Whether a registered script is WordPress's own (served from wp-includes or wp-admin, or a handle with no file of its
 * own): a dependency the page may be left to load.
 *
 * @param object|null $reg The registered script.
 * @return bool
 */
function mankai_app_pane_core_script( $reg ) {
	if ( ! is_object( $reg ) ) {
		return false;
	}
	$src = (string) $reg->src;
	return '' === $src || (bool) preg_match( '#^(/|' . preg_quote( function_exists( 'site_url' ) ? (string) site_url() : '', '#' ) . '/)(wp-includes|wp-admin)/#', $src );
}

/**
 * One queued script as an entry: its file when it is the plugin's own, and its data.
 *
 * @param WP_Scripts $scripts The registry.
 * @param string     $handle  Script name.
 * @return array<string,mixed> { handle, src ('' when not allowed), globals, every: false }.
 */
function mankai_app_pane_queued_entry( $scripts, $handle ) {
	$entry = array(
		'handle'  => $handle,
		'src'     => false, // Refused unless it is one of the plugin's files (mankai_app_pane_scripts_refusal()).
		'globals' => (object) array(),
		'every'   => false,
	);
	$reg   = $scripts->registered[ $handle ] ?? null;
	$src   = is_object( $reg ) ? (string) $reg->src : '';
	$own   = defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( (string) MANKAI_PORTAL_URL ) : '';
	if ( '' === $own || 0 !== strpos( $src, $own ) ) {
		return $entry;
	}
	$path = mankai_app_pane_plugin_file( substr( (string) strtok( $src, '?' ), strlen( $own ) ) );
	$data = array();
	foreach ( array_merge( array( (string) $scripts->get_data( $handle, 'data' ) ), (array) $scripts->get_data( $handle, 'before' ), (array) $scripts->get_data( $handle, 'after' ) ) as $code ) {
		$set = mankai_app_pane_data_only( (string) $code );
		if ( null === $set ) {
			return $entry;
		}
		$data = array_merge( $data, $set );
	}
	if ( '' !== $path ) {
		$entry['src']     = mankai_app_pane_script_url( $path, (string) ( $reg->ver ? $reg->ver : filemtime( $path ) ) );
		$entry['globals'] = (object) $data;
	}
	return $entry;
}

/**
 * The window properties a script sets when that is all it does (`var cpName = <JSON>;` as wp_localize_script()
 * prints it, `window.cpName = <JSON>;`), decoded as objects so the data round-trips exactly. Empty code sets none.
 *
 * @param string $code The script's code.
 * @return array<string,mixed>|null Name => value, or null when the code does anything else.
 */
function mankai_app_pane_data_only( $code ) {
	$globals = array();
	foreach ( preg_split( '/\R/', trim( (string) $code ) ) as $line ) {
		$line = trim( (string) $line );
		if ( '' === $line || 0 === strpos( $line, '//# sourceURL=' ) || in_array( $line, array( '/* <![CDATA[ */', '/* ]]> */' ), true ) ) {
			continue;
		}
		if ( ! preg_match( '/^(?:window\.|var\s+)([A-Za-z_$][A-Za-z0-9_$]*)\s*=\s*(.+);$/s', $line, $m ) ) {
			return null;
		}
		$value = json_decode( $m[2] );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return null;
		}
		$globals[ $m[1] ] = $value;
	}
	return $globals;
}

/**
 * Why a pane's scripts may not run: a queued script that is not one of the plugin's files, or data for a window
 * property that is not on the list. An entry with src '' carries data only (mankai_app_pane_data()).
 *
 * @param array<int,array<string,mixed>> $scripts The entries.
 * @return string '' when they may, otherwise what was found.
 */
function mankai_app_pane_scripts_refusal( array $scripts ) {
	$names = mankai_app_pane_global_names();
	foreach ( $scripts as $entry ) {
		if ( ! is_string( $entry['src'] ?? false ) ) {
			return 'a queued script that is not one of the plugin\'s files or carries code: ' . (string) ( $entry['handle'] ?? '' );
		}
		foreach ( array_keys( (array) ( $entry['globals'] ?? array() ) ) as $name ) {
			if ( ! in_array( (string) $name, $names, true ) ) {
				return 'data for a window property that is not declared: ' . (string) $name;
			}
		}
	}
	return '';
}

/**
 * Why server-made markup may not be hosted, read with WordPress's own HTML tokenizer (the browser's rules, so an
 * attribute hidden in another's value or written after a slash is seen as the browser sees it): any script element
 * (a pane's scripts come as data), an event handler attribute, a javascript: address, an object, embed, base or meta
 * element, or a frame with its own markup (srcdoc) outside a sandbox that runs no scripts. Markup the tokenizer
 * cannot finish reading is refused too.
 *
 * @param string $html The markup.
 * @return string '' when it may be hosted, otherwise what was found.
 */
function mankai_app_pane_html_refusal( $html ) {
	$tags = new WP_HTML_Tag_Processor( (string) $html );
	while ( $tags->next_tag( array( 'tag_closers' => 'skip' ) ) ) {
		$name = $tags->get_tag();
		if ( (array) $tags->get_attribute_names_with_prefix( 'on' ) ) {
			return 'an event handler attribute on ' . strtolower( $name );
		}
		// Elements that run or load a document of their own, or change where the page's addresses point.
		if ( in_array( $name, array( 'OBJECT', 'EMBED', 'BASE', 'META' ), true ) ) {
			return 'a ' . strtolower( $name ) . ' element';
		}
		// A frame with its own markup (the quote and invoice sheets) only in a sandbox that runs no scripts.
		if ( 'IFRAME' === $name && null !== $tags->get_attribute( 'srcdoc' ) && ! mankai_app_pane_frame_is_inert( $tags->get_attribute( 'sandbox' ) ) ) {
			return 'a frame whose own markup could run scripts';
		}
		foreach ( array( 'href', 'src', 'action', 'formaction', 'data', 'xlink:href' ) as $attr ) {
			$value = $tags->get_attribute( $attr );
			// The browser ignores spaces, tabs and line breaks in a scheme, so they are taken out before it is read.
			if ( is_string( $value ) && 0 === stripos( (string) preg_replace( '/[\x00-\x20]+/', '', $value ), 'javascript:' ) ) {
				return 'a javascript: address on ' . strtolower( $name );
			}
		}
		if ( 'SCRIPT' === $name ) {
			return 'a script element in the markup (a pane\'s scripts come as data)';
		}
	}
	// WordPress 6.5 and later say whether the markup stopped inside a tag the browser would still read.
	return ( method_exists( $tags, 'paused_at_incomplete_token' ) && $tags->paused_at_incomplete_token() ) ? 'markup that does not finish' : '';
}

/**
 * Whether a frame's sandbox keeps the markup inside it from running scripts: a sandbox attribute is there and
 * does not allow scripts (the sheets use `sandbox="allow-same-origin"`).
 *
 * @param string|true|null $sandbox The attribute's value (true when it has none, null when it is missing).
 * @return bool
 */
function mankai_app_pane_frame_is_inert( $sandbox ) {
	if ( null === $sandbox || false === $sandbox ) {
		return false;
	}
	$tokens = preg_split( '/\s+/', strtolower( true === $sandbox ? '' : (string) $sandbox ), -1, PREG_SPLIT_NO_EMPTY );
	return ! in_array( 'allow-scripts', (array) $tokens, true );
}
