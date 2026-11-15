<?php
/**
 * What a staff page prints when the browser draws its route.
 *
 * The page stays the ordinary staff page: same top bar, body classes, route stylesheet bundle and address. Only the
 * route's own output is left out (src/shell/staff-admin-door.php asks mankai_app_route_draws()), and so is its
 * command bar (src/shell/shell.php): the screen draws both. The element the shell wraps a route's output in,
 * `.cp-admin-wrap` inside `<main>`, becomes the mount (`data-mankai-app`, `data-mankai-app-state="loading"`); it holds
 * the shell's banners as before and a `<noscript>` link to the PHP page.
 *
 * Before the boot module, the page prints `window.mankaiApp` (mankai_app_boot_data()) with the results of the
 * screen's first operations, run through the dispatcher while the page is drawn, so a page load costs one PHP request.
 *
 * The boot module and the screen chunks come from assets/js/dist/app/, found through its manifest.json, and are served
 * from that folder, not from the static mirror's copies (src/core/static-mirror.php): a copy's name gets a hash before
 * its extension, and the chunks import each other by relative address, which the renamed copies would break. Their
 * names already carry a hash of their content. With no manifest, or a file it names missing, the route stays on PHP.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__ ) . '/core/request-input.php';
require_once __DIR__ . '/table.php';

/**
 * The built app's folder on disk.
 *
 * @return string
 */
function mankai_app_dist_dir() {
	return trailingslashit( defined( 'MANKAI_PORTAL_DIR' ) ? (string) MANKAI_PORTAL_DIR : dirname( __DIR__, 2 ) ) . 'assets/js/dist/app/';
}

/**
 * The built app's folder address.
 *
 * @return string
 */
function mankai_app_dist_url() {
	return trailingslashit( defined( 'MANKAI_PORTAL_URL' ) ? (string) MANKAI_PORTAL_URL : '' ) . 'assets/js/dist/app/';
}

/**
 * A file name the manifest may give: a .js path inside the folder, no dot segments.
 *
 * @param mixed $rel Path from the folder.
 * @return bool
 */
function mankai_app_safe_rel( $rel ) {
	return is_string( $rel )
		&& 1 === preg_match( '#^[A-Za-z0-9_-][A-Za-z0-9_./-]*\.js$#', $rel )
		&& false === strpos( $rel, '..' )
		&& false === strpos( $rel, '//' );
}

/**
 * What the build's manifest names, keeping only files that are on disk.
 *
 * @param bool $again Read the file again.
 * @return array{boot:string,screens:array<string,string>,build:string,ready:string,chunks:string[]} Boot and screen chunk
 *         paths from the folder (boot '' when there is no usable manifest), the id of the build that made them, the
 *         file the getting-ready step ends with, and the chunks screens share.
 */
function mankai_app_manifest( $again = false ) {
	static $manifest = null;
	if ( null !== $manifest && ! $again ) {
		return $manifest;
	}
	$manifest = array(
		'boot'    => '',
		'screens' => array(),
		'build'   => '',
		'ready'   => '',
		'chunks'  => array(),
	);
	$dir      = mankai_app_dist_dir();
	$data     = is_readable( $dir . 'manifest.json' ) ? json_decode( (string) file_get_contents( $dir . 'manifest.json' ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a plugin file on disk.
	if ( ! is_array( $data ) || ! mankai_app_safe_rel( $data['boot'] ?? null ) || ! is_file( $dir . $data['boot'] ) ) {
		return $manifest;
	}
	$manifest['boot']  = (string) $data['boot'];
	$manifest['build'] = is_string( $data['build'] ?? null ) ? $data['build'] : '';
	$manifest['ready'] = mankai_app_safe_rel( $data['ready'] ?? null ) && is_file( $dir . $data['ready'] ) ? (string) $data['ready'] : '';
	foreach ( is_array( $data['chunks'] ?? null ) ? $data['chunks'] : array() as $rel ) {
		if ( mankai_app_safe_rel( $rel ) && is_file( $dir . $rel ) ) {
			$manifest['chunks'][] = (string) $rel;
		}
	}
	foreach ( is_array( $data['screens'] ?? null ) ? $data['screens'] : array() as $key => $rel ) {
		if ( is_string( $key ) && mankai_app_safe_rel( $rel ) && is_file( $dir . $rel ) ) {
			$manifest['screens'][ $key ] = (string) $rel;
		}
	}
	return $manifest;
}

/**
 * Whether the browser draws this staff page: a registered screen, switched on, for staff on the desktop CRM (the
 * phone app keeps its own renderers), with its boot module and chunk built.
 *
 * @param string $route Route slug.
 * @return bool
 */
function mankai_app_route_draws( $route ) {
	$route = mankai_app_screen_of_route( $route );
	if ( '' === $route || ! mankai_app_is_staff() ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return false;
	}
	$screens = mankai_app_screens();
	if ( ! isset( $screens[ $route ] ) || ! mankai_app_route_is_on( $route ) ) {
		return false;
	}
	return '' !== mankai_app_manifest()['boot'] && '' !== mankai_app_chunk_url( $screens[ $route ] );
}

/**
 * A screen's chunk address: its own absolute one (a screen from outside the free plugin), else the free build's.
 *
 * @param array<string,mixed> $screen A screen (mankai_app_screens()).
 * @return string '' when it is not built.
 */
function mankai_app_chunk_url( array $screen ) {
	if ( '' !== (string) ( $screen['chunk_url'] ?? '' ) ) {
		return (string) $screen['chunk_url'];
	}
	$manifest = mankai_app_manifest();
	$rel      = $manifest['screens'][ (string) ( $screen['chunk'] ?? '' ) ] ?? '';
	return '' !== $rel ? mankai_app_dist_url() . $rel : '';
}

/**
 * The route the browser draws on this page, once the page has given it its mount.
 *
 * @return string '' when PHP draws the page.
 */
function mankai_app_mounted_route() {
	return isset( $GLOBALS['mankai_app_mounted_route'] ) ? (string) $GLOBALS['mankai_app_mounted_route'] : '';
}

/**
 * The mount's attributes, for the shell's `.cp-admin-wrap` (src/shell/shell.php).
 *
 * @return string ' data-mankai-app="<route>" data-mankai-app-state="loading"', or '' when PHP draws the page.
 */
function mankai_app_mount_attrs() {
	$route = mankai_app_mounted_route();
	return '' === $route ? '' : ' data-mankai-app="' . esc_attr( $route ) . '" data-mankai-app-state="loading"';
}

/**
 * The route's content when the browser draws it: nothing to see, a link to the PHP page for a browser without
 * JavaScript. Marks the page as mounted and queues its scripts.
 *
 * @param string $route Route slug.
 * @return string Escaped markup.
 */
function mankai_app_page_content( $route ) {
	$route                               = mankai_app_screen_of_route( $route );
	$GLOBALS['mankai_app_mounted_route'] = $route;
	mankai_app_enqueue( $route );
	if ( function_exists( 'mankai_app_route_retired' ) && mankai_app_route_retired( $route ) ) {
		return mankai_app_retired_noscript(); // No PHP page to link to (src/app/retired.php).
	}
	$plain = add_query_arg( 'mankai_app', '0' );
	return '<noscript><div class="cp-admin-card"><p><a href="' . esc_url( $plain ) . '">' . esc_html__( 'Open this page without JavaScript', 'mankai-crm' ) . '</a></p></div></noscript>';
}

/**
 * Queue `window.mankaiApp` and the boot module, in the footer, and the reused behaviour scripts of this page's screen
 * only (src/app/screen-scripts.php). Nothing a PHP markup helper would enqueue is loaded otherwise: the route's callback
 * does not run, so live-list.js and the rest stay off unless a screen names them.
 *
 * @param string $route Route slug.
 * @return void
 */
function mankai_app_enqueue( $route ) {
	$manifest = mankai_app_manifest();
	wp_register_script( 'mankai-app-data', false, array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- holds only the data printed before the boot module.
	wp_enqueue_script( 'mankai-app-boot', mankai_app_dist_url() . $manifest['boot'], array( 'mankai-app-data' ), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the file's name carries a hash of its content.
	wp_enqueue_style( 'mankai-app-prepare', trailingslashit( defined( 'MANKAI_PORTAL_URL' ) ? (string) MANKAI_PORTAL_URL : '' ) . 'assets/css/shell/app-prepare.css', array(), mankai_portal_get_asset_version( 'assets/css/shell/app-prepare.css' ) );
	mankai_app_enqueue_reused_scripts( $route );
}

/**
 * Add `window.mankaiApp` to the data handle, at the start of the footer: after the page's own shell has been drawn,
 * because a shell key not yet kept is worked out by drawing the shell again for that route (mankai_app_shell_facts()).
 *
 * @return void
 */
function mankai_app_add_boot_data() {
	$route = mankai_app_mounted_route();
	if ( '' === $route || ! wp_script_is( 'mankai-app-data', 'registered' ) ) {
		return;
	}
	$json = wp_json_encode( mankai_app_with_memo( 'mankai_app_boot_data_of_page' ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	// Staff pages can print an inline script twice: the first copy wins.
	wp_add_inline_script( 'mankai-app-data', 'window.mankaiApp = window.mankaiApp || ' . (string) $json . ';', 'before' );
	wp_add_inline_script( 'mankai-app-data', mankai_app_boot_watchdog_js(), 'after' );
}

/**
 * The page's own way out when the boot module never starts (its file blocked or failing to download): after
 * the wait (10 seconds; the filter `mankai_app_boot_wait_ms`) the same address is loaded once with `mankai_app=0`, which the server answers with the PHP page. The
 * boot module sets `window.mankaiApp.started` as soon as it runs, so a slow but working start is left alone, and the PHP
 * page prints no watchdog, so there is no loop. Printed twice by the staff page, run once.
 *
 * @return string The script.
 */
function mankai_app_boot_watchdog_js() {
	$wait = (int) apply_filters( 'mankai_app_boot_wait_ms', 10000 );
	return '(function(w){if(w.mankaiAppWatch){return;}w.mankaiAppWatch=1;w.setTimeout(function(){var a=w.mankaiApp;var u=new URL(w.location.href);if(a&&!a.started&&"0"!==u.searchParams.get("mankai_app")){u.searchParams.set("mankai_app","0");w.location.replace(u.href);}},' . max( 1000, $wait ) . ');})(window);';
}

/**
 * What `window.mankaiApp` holds for the route this page is on.
 *
 * @return array<string,mixed>
 */
function mankai_app_boot_data_of_page() {
	return mankai_app_boot_data( mankai_app_mounted_route() );
}

/**
 * The boot module's tag: a module, from the built folder itself (never the static mirror's renamed copy).
 *
 * @param string $tag    The tag WordPress built.
 * @param string $handle Script handle.
 * @return string
 */
function mankai_app_script_tag( $tag, $handle ) {
	if ( 'mankai-app-boot' !== $handle ) {
		return $tag;
	}
	$manifest = mankai_app_manifest();
	$url      = esc_url( mankai_app_dist_url() . $manifest['boot'] );
	$tag      = (string) preg_replace( '/\stype=(["\'])[^"\']*\1/', '', (string) $tag );
	return (string) preg_replace( '/\ssrc=(["\'])[^"\']*\1/', ' type="module" src="' . $url . '"', $tag, 1 );
}

/**
 * What `window.mankaiApp` holds (docs/implementation/browser-app/CONTRACT.md, section 3).
 *
 * @param string $route The route this page load is on.
 * @return array<string,mixed>
 */
function mankai_app_boot_data( $route ) {
	$title = mankai_app_document_title();
	// Every screen's entry is worked out (the table's key hashes them all), but only this route's shell is drawn when it
	// is not kept yet, and only this route's entry is printed: the rest is the table (src/app/table.php).
	$all   = mankai_app_browser_screens( '', 1 );
	$table = mankai_app_table_data( $all );
	$nonce = wp_create_nonce( 'mankai_app' );
	$fresh = mankai_app_fresh_resources();
	return array(
		'version'       => defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '',
		'build'         => mankai_app_manifest()['build'],
		'route'         => (string) $route,
		'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
		'restUrl'       => rest_url( mankai_app_rest_namespace() . '/app' ),
		'nonce'         => $nonce,
		'restNonce'     => wp_create_nonce( 'wp_rest' ),
		'user'          => get_current_user_id(),
		'base'          => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url() : admin_url( 'admin.php?page=mankai' ),
		'documentTitle' => $title,
		'pluralForms'   => mankai_app_plural_rule(),
		'screens'       => (object) array_intersect_key( $all, array( (string) $route => true ) ),
		// Aliases are read before the table arrives (an address names one), so the page prints them for every screen.
		'aliases'       => (object) mankai_app_route_aliases( $all ),
		'table'         => mankai_app_table_url( $table, $nonce ),
		'writes'        => (object) mankai_app_writes_on(),
		// Money: answers always asked for, and the routes nothing is fetched ahead for (assets/js/src/app/shell/visit.js).
		'fresh'         => $fresh,
		'freshRoutes'   => mankai_app_fresh_routes( $fresh ),
		'paneScripts'   => mankai_app_pane_script_rules(),
		'strings'       => mankai_app_shell_strings(),
		'first'         => (object) mankai_app_first( $route ),
		// Screens with no PHP page to fall back to (src/app/retired.php): one that cannot start shows a card instead.
		'retired'       => function_exists( 'mankai_app_retired_routes' ) ? mankai_app_retired_routes() : array(),
	);
}

/**
 * The routes PHP only redirects to another route, with the route they end at, for the screens that are on: a link to the
 * first (the phone dock's and the phone list's Messages, the record pages' Messages links) is drawn in place as a visit to
 * the second (assets/js/src/app/shell/address.js). Communications is the Messages list under its old name
 * (mankai_conv_staff_communications_redirect(), which carries the same query keys to it).
 *
 * @param array<string,array<string,mixed>> $screens The screens that are on (mankai_app_browser_screens()).
 * @return array<string,string> Route => the route it redirects to.
 */
function mankai_app_route_aliases( array $screens ) {
	$aliases = array(
		'communications' => 'conversations',
	);
	return array_filter(
		$aliases,
		static function ( $to ) use ( $screens ) {
			return isset( $screens[ $to ] );
		}
	);
}

/**
 * The address of a route's stylesheet bundle, as the page prints it (with its `ver`, through the static mirror).
 *
 * @param string $route Route whose bundle it is.
 * @return string[] One address, or none when the route has no bundle (the page then loads its files one by one).
 */
function mankai_app_route_css( $route ) {
	if ( ! function_exists( 'mankai_portal_staff_css_bundle_sources' ) ) {
		return array();
	}
	$version = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0';
	$bundles = mankai_portal_staff_css_bundle_sources( $route, $version );
	if ( ! is_array( $bundles ) || empty( $bundles['mankai-staff-route']['src'] ) ) {
		return array();
	}
	$url = add_query_arg( 'ver', rawurlencode( (string) $bundles['mankai-staff-route']['ver'] ), (string) $bundles['mankai-staff-route']['src'] );
	return array( function_exists( 'mankai_static_mirror_src' ) ? (string) mankai_static_mirror_src( $url ) : $url );
}

/**
 * The results of the screen's first operations for this page load, through the dispatcher. Their arguments are the
 * page address's query, with the route's own arguments from its path on top (mankai_app_route_query(): `cps_tab` for
 * `settings/<page>`); each operation keeps only what it declares. Reads only: a page load is a GET with no nonce,
 * so a write declared here is refused.
 *
 * @param string $route Route slug.
 * @return array<string,array<string,mixed>> Same shape as an answer's `results`.
 */
function mankai_app_first( $route ) {
	$screens = mankai_app_screens();
	if ( empty( $screens[ $route ]['first'] ) ) {
		return array();
	}
	$resources = mankai_app_resources();
	$ops       = array();
	$query     = (string) mankai_request_server_scalar( 'QUERY_STRING' ); // Unslashed (request-input.php); mankai_app_query_args() sanitizes each declared argument.
	$query    .= '&' . http_build_query( mankai_app_route_query( $route ) );
	foreach ( $screens[ $route ]['first'] as $op ) {
		$entry = mankai_app_op_entry( $op, $resources );
		$args  = mankai_app_query_args( $query, (array) ( $entry['args'] ?? array() ) );
		$args += mankai_app_route_number_args( $route, $query );
		// The shell has already decided about a remembered view for this page load (it is in the address or not).
		$ops[] = $op + array( 'args' => array( 'from_list' => true ) + $args );
	}
	$answer = mankai_app_dispatch( $ops, array( 'reads_only' => true ) );
	return ! empty( $answer['ok'] ) && is_array( $answer['results'] ?? null ) ? $answer['results'] : array();
}

/**
 * The key a route's number stands for, from the page address (route=conversations/12 is conversation=12), when the
 * screen says its route carries one and the address does not already give the key.
 *
 * @param string $route Screen name.
 * @param string $query The address's query string.
 * @return array<string,int>
 */
function mankai_app_route_number_args( $route, $query ) {
	$key = mankai_app_screen_path_param( $route );
	parse_str( $query, $all );
	$path = isset( $all['route'] ) && is_string( $all['route'] ) ? trim( $all['route'], '/' ) : '';
	return '' !== $key && 1 === preg_match( '#^' . preg_quote( $route, '#' ) . '/([0-9]+)$#i', $path, $found ) ? array( $key => absint( $found[1] ) ) : array();
}

/**
 * The arguments an operation declares, read from the page address's query (as the shell left it: a remembered view
 * is already in it), each sanitized by its declared type. Nothing else in the address is read. Registered with PHPCS
 * as a sanitizing function (phpcs.xml.dist).
 *
 * @param string              $query The address's query string.
 * @param array<string,mixed> $spec  Name => declaration (args.php).
 * @return array<string,mixed>
 */
function mankai_app_query_args( $query, array $spec ) {
	parse_str( (string) $query, $all );
	$out = array();
	foreach ( $spec as $name => $type ) {
		if ( isset( $all[ $name ] ) && 'rows' !== mankai_app_arg_decl( $type )['type'] ) { // A list of records is never read from an address.
			$value = mankai_app_sanitize_value( $all[ $name ], mankai_app_arg_decl( $type )['type'] );
			if ( null !== $value ) {
				$out[ $name ] = $value;
			}
		}
	}
	return $out;
}

/**
 * The write operations of every resource a screen that is on reads, so the browser never decides what is a write.
 *
 * @return array<string,string[]> Resource => its write operations.
 */
function mankai_app_writes_on() {
	$out = array();
	foreach ( mankai_app_screens_on() as $screen ) {
		foreach ( $screen['first'] as $op ) {
			$out[ $op['resource'] ] = mankai_app_resource_writes( $op['resource'] );
		}
	}
	return $out;
}

/**
 * The resources whose answers the browser never draws from memory (CONTRACT.md section 3, "A move is drawn at once"):
 * they show money (amounts, balances, spent), so each is asked for every time, never kept, warmed or fetched ahead.
 * Sessions show balances, clients their spent and balance, the Overview (`dashboard`) its money card.
 *
 * @return string[] Resource names.
 */
function mankai_app_fresh_resources() {
	$list = array( 'invoices', 'quotes', 'payment-records', 'coupons', 'gift-cards', 'print-orders', 'expenses', 'money-review', 'sessions', 'clients', 'dashboard' );
	/**
	 * The resources whose answers are always asked for. A paid module adds its own money resource here.
	 *
	 * @param string[] $list Resource names.
	 */
	$list = apply_filters( 'mankai_app_fresh_resources', $list );
	return array_values( array_unique( array_map( 'strval', is_array( $list ) ? $list : array() ) ) );
}

/**
 * The routes that are on whose first operations all read such resources: nothing is fetched ahead for them.
 *
 * @param string[] $fresh The resources (mankai_app_fresh_resources()).
 * @return string[] Routes.
 */
function mankai_app_fresh_routes( array $fresh ) {
	$fresh = array_flip( $fresh );
	$out   = array();
	foreach ( mankai_app_screens_on() as $route => $screen ) {
		$reads = array_flip( array_column( (array) $screen['first'], 'resource' ) );
		if ( $reads && ! array_diff_key( $reads, $fresh ) ) {
			$out[] = (string) $route;
		}
	}
	return $out;
}

add_filter( 'script_loader_tag', 'mankai_app_script_tag', 10, 2 );
add_action( 'admin_footer', 'mankai_app_add_boot_data', 1 );
