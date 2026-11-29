<?php
/**
 * What `window.mankaiApp.screens` says about each screen that is on, so the router can make an in-place visit match a
 * page load: its chunk, its stylesheet bundle, its body classes, its document title, its top bar section, the address
 * keys it reads, its shell key, whether it has an early action it has not taken over, and the existing behaviour
 * scripts it reuses (CONTRACT.md section 5c). The reused scripts of every screen that is on are enqueued on every
 * app page load, with the data they are given today, so an in-place visit never fetches one.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__ ) . '/core/request-input.php';

/**
 * Every registered screen that is on for this person and built.
 *
 * What does not change from one page load to the next (stylesheet, body classes, top bar section, address keys,
 * shell key) is worked out once per fingerprint (mankai_app_shell_fingerprint()) and kept a day; a page load reads
 * it from there.
 *
 * @param string   $first A route whose facts are worked out first and alone, for a door call that wants it ('' for the
 *                        route this page load is on, then up to `$fill`).
 * @param int|null $fill  How many shells may be drawn now for screens whose facts are not kept yet when no `$first`
 *                        is asked for (null: mankai_app_facts_per_request()). A page draws only its own route's.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_browser_screens( $first = '', $fill = null ) {
	$on    = mankai_app_screens_on();
	$kept  = mankai_app_screen_facts( $on, $first, $fill );
	$title = mankai_app_document_title();
	$out   = array();
	foreach ( $on as $route => $screen ) {
		$facts         = $kept[ $route ];
		$out[ $route ] = array(
			'chunk'       => mankai_app_chunk_url( $screen ),
			'css'         => array_merge( $facts['css'], mankai_app_screen_style_urls( $screen ) ),
			'bodyClasses' => $facts['bodyClasses'],
			'title'       => $title,
			'nav'         => $facts['nav'],
			'params'      => $facts['params'],
			'shell'       => $facts['shell'],
			'frame'       => $facts['frame'],
			'early'       => (bool) $screen['early'],
			'scripts'     => mankai_app_script_handles( $screen['scripts'] ),
			'slots'       => (object) mankai_app_screen_slots( $route ),
		);
		// A screen whose route carries a record's number (conversations/12) says which query key the number is.
		if ( '' !== $screen['path_param'] ) {
			$out[ $route ]['pathParam'] = (string) $screen['path_param'];
		}
	}
	return $out;
}

/**
 * Most screens whose shell is drawn in one request to work out their facts. The rest wait for a later page load
 * (until then their `shell` is '', which never equals another, so a visit to them is a page load).
 *
 * @return int
 */
function mankai_app_facts_per_request() {
	return 3;
}

/**
 * The kept facts of some screens, worked out for the ones not kept yet (the route this page is on first, then at
 * most mankai_app_facts_per_request() shells drawn in all).
 *
 * @param array<string,array<string,mixed>> $screens Route => screen.
 * @param string                            $first   A route asked for by name (the browser is about to visit it): it
 *                                                   is worked out first and alone, so the answer is quick. '' for the
 *                                                   route this page load is on, then up to `$fill`.
 * @param int|null                          $fill    How many shells to draw at most when no `$first` is asked for
 *                                                   (null: mankai_app_facts_per_request()).
 * @return array<string,array{css:string[],bodyClasses:string[],nav:string,params:string[],shell:string,frame:array<string,mixed>|null}>
 */
function mankai_app_screen_facts( array $screens, $first = '', $fill = null ) {
	$name = 'mankai_app_screens_' . mankai_app_shell_fingerprint();
	$kept = get_transient( $name );
	$kept = is_array( $kept ) ? $kept : array();
	$miss = array_diff_key( $screens, $kept );
	if ( ! $miss ) {
		return $kept;
	}
	$here = '' !== (string) $first ? (string) $first : mankai_app_mounted_route();
	if ( isset( $miss[ $here ] ) ) {
		$miss = array( $here => $miss[ $here ] ) + $miss;
	}
	$count = '' !== (string) $first && isset( $miss[ $here ] ) ? 1 : ( null === $fill ? mankai_app_facts_per_request() : max( 0, (int) $fill ) );
	$todo  = array_slice( $miss, 0, $count, true );
	foreach ( $todo as $route => $screen ) {
		$slug           = mankai_app_route_of_screen( $route ); // The shell's own route ('' for the Overview).
		$shell          = mankai_app_shell_facts( $slug, ! empty( $screen['editor'] ), mankai_app_screen_address_keys( $screen ) );
		$kept[ $route ] = array(
			'css'         => mankai_app_route_css( $screen['css_route'] ),
			'bodyClasses' => mankai_app_body_classes( $slug ),
			'nav'         => function_exists( 'mankai_admin_portal_base_nav_route_from_slug' ) ? (string) mankai_admin_portal_base_nav_route_from_slug( $slug ) : (string) $slug,
			'params'      => mankai_app_screen_params( $screen ),
			'shell'       => $shell['shell'],
			'frame'       => $shell['frame'],
		);
	}
	if ( $todo ) {
		set_transient( $name, $kept, DAY_IN_SECONDS );
	}
	foreach ( array_diff_key( $screens, $kept ) as $route => $screen ) {
		$kept[ $route ] = array(
			'css'         => mankai_app_route_css( $screen['css_route'] ),
			'bodyClasses' => array(),
			'nav'         => (string) $route,
			'params'      => mankai_app_screen_params( $screen ),
			'shell'       => '',
			'frame'       => null,
		);
	}
	return $kept;
}

/**
 * The named slots of a screen that have content: slot name => the chunk that fills it. An add-on fills a slot
 * through the `mankai_app_slots` filter (route => slot name => `chunk_url` and `chunk_file`, the file it is served
 * from, which must be on disk); the free screen draws whatever chunk a slot names and nothing for an empty one. A
 * slot mirrors a PHP hook the route's renderer fires (CONTRACT.md section 5a); the free renderers moved so far fire
 * none (tests/AppActivityTest.php lists them).
 *
 * @param string $route Route name.
 * @return array<string,string> Slot => chunk address.
 */
function mankai_app_screen_slots( $route ) {
	/**
	 * The chunks that fill the named slots of the browser-drawn screens.
	 *
	 * @param array<string,array<string,array{chunk_url:string,chunk_file:string}>> $slots Route => slot => chunk.
	 */
	$all = apply_filters( 'mankai_app_slots', array() );
	$out = array();
	foreach ( is_array( $all[ $route ] ?? null ) ? $all[ $route ] : array() as $slot => $chunk ) {
		if ( is_array( $chunk ) && isset( $chunk['chunk_url'], $chunk['chunk_file'] ) && is_file( (string) $chunk['chunk_file'] ) ) {
			$out[ sanitize_key( (string) $slot ) ] = mankai_app_url( (string) $chunk['chunk_url'] );
		}
	}
	return $out;
}

/**
 * The registered screens that are on for this request and built.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screens_on() {
	$out = array();
	foreach ( mankai_app_screens() as $route => $screen ) {
		if ( '' !== mankai_app_chunk_url( $screen ) && mankai_app_route_is_on( $route ) ) {
			$out[ $route ] = $screen;
		}
	}
	return $out;
}

/**
 * The document title a page load of a staff route prints. Every route is the one admin page (page=mankai), so
 * every route has the title this page load printed: WordPress's own `$admin_title`, as text.
 *
 * @return string
 */
function mankai_app_document_title() {
	$title = isset( $GLOBALS['admin_title'] ) && is_string( $GLOBALS['admin_title'] ) ? $GLOBALS['admin_title'] : '';
	return html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' );
}

/**
 * The body classes a page load of a route has: the staff list (mankai_admin_portal_collect_staff_body_classes())
 * plus whatever the `admin_body_class` filters add, worked out as if the request were for that route.
 *
 * @param string $route Route name.
 * @return string[]
 */
function mankai_app_body_classes( $route ) {
	$had = array_key_exists( 'mankai_admin_portal_current_route', $GLOBALS );
	$was = $had ? $GLOBALS['mankai_admin_portal_current_route'] : null;

	$GLOBALS['mankai_admin_portal_current_route'] = (string) $route;

	$classes = function_exists( 'mankai_admin_portal_collect_staff_body_classes' )
		? (array) mankai_admin_portal_collect_staff_body_classes( $route, array( 'in_wp_admin' => true ) )
		: array( 'cp-admin-portal--' . $route );
	// WordPress's own admin_body_class filter, applied as admin-header.php applies it, but only on an admin screen: its
	// callbacks (core's Site Health among them) read get_current_screen(), which a data request has not set up.
	$extra = array();
	if ( function_exists( 'get_current_screen' ) && get_current_screen() ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		$extra = preg_split( '/\s+/', trim( (string) apply_filters( 'admin_body_class', '' ) ) );
	}
	if ( $had ) {
		$GLOBALS['mankai_admin_portal_current_route'] = $was;
	} else {
		unset( $GLOBALS['mankai_admin_portal_current_route'] );
	}
	return array_values( array_unique( array_filter( array_map( 'strval', array_merge( $classes, (array) $extra ) ) ) ) );
}

/**
 * The query keys a screen is drawn in place for: every argument its first operations declare, or the list the screen
 * names itself (params), for a route that also has pages of another shape, which are page loads (Workflows: the
 * builder and the system view are editors).
 *
 * @param array<string,mixed> $screen A screen (mankai_app_screens()).
 * @return string[]
 */
function mankai_app_screen_params( array $screen ) {
	if ( isset( $screen['params'] ) && is_array( $screen['params'] ) ) {
		return array_values( array_unique( array_map( 'strval', $screen['params'] ) ) );
	}
	$resources = mankai_app_resources();
	$keys      = array();
	foreach ( (array) $screen['first'] as $op ) {
		$entry = mankai_app_op_entry( $op, $resources );
		$keys  = array_merge( $keys, array_keys( (array) ( $entry['args'] ?? array() ) ) );
	}
	return array_values( array_diff( array_unique( array_map( 'strval', $keys ) ), array( 'from_list' ) ) );
}

/**
 * The modification times of the app's manifest and of the shell's and the app's own PHP files, by file name.
 *
 * @return array<string,int>
 */
function mankai_app_fingerprint_files() {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) ) {
		return array();
	}
	$files = array_merge(
		array( MANKAI_PORTAL_DIR . 'assets/js/dist/app/manifest.json' ),
		(array) glob( MANKAI_PORTAL_DIR . 'src/shell/*.php' ),
		(array) glob( MANKAI_PORTAL_DIR . 'src/app/*.php' )
	);
	$times = array();
	foreach ( $files as $file ) {
		$times[ basename( (string) $file ) ] = is_readable( (string) $file ) ? (int) filemtime( (string) $file ) : 0;
	}
	return $times;
}

/**
 * A stamp of the shell's and the app's own PHP files, looked at once a minute (about 150 files' modification times are
 * not read on every page load). A release changes the version and the build id; this is for a site that is given new
 * code without either, which sees its new shell keys within a minute.
 *
 * @return string
 */
function mankai_app_code_stamp() {
	$kept = get_transient( 'mankai_app_code_stamp' );
	if ( is_string( $kept ) && '' !== $kept ) {
		return $kept;
	}
	$stamp = mankai_app_version_of( mankai_app_fingerprint_files() );
	set_transient( 'mankai_app_code_stamp', $stamp, MINUTE_IN_SECONDS );
	return $stamp;
}

/**
 * The fingerprint of what the screen facts are worked out from (see mankai_app_screen_facts()): the plugin version, the
 * person (their id, their roles and chrome mode), the shell's own settings (its brand, logo and colours, not the rest of
 * the studio's settings, so saving a category or an invoice setting keeps them), the modules that change the menu, the
 * registered screens and the stylesheet bundles' build, the app's build and the code stamp.
 *
 * @return string
 */
function mankai_app_shell_fingerprint() {
	$user     = wp_get_current_user();
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? (array) mankai_portal_get_portal_foundation_settings() : array();
	$modules  = array();
	foreach ( array( 'sessions', 'galleries', 'print' ) as $module ) {
		$modules[ $module ] = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( $module );
	}
	$parts = array(
		defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '',
		// A shell key comes from a shell drawn for one person (their name and menu are in it): never kept for another.
		(int) get_current_user_id(),
		array_values( (array) ( $user->roles ?? array() ) ),
		(string) get_user_meta( get_current_user_id(), 'mankai_chrome', true ),
		$settings['shell'] ?? array(),
		$modules,
		// Everything each screen declares, not only which screens there are: a screen added, or one whose
		// stylesheet route, scripts, first operations or early action change, is new facts.
		mankai_app_screens(),
		// The stylesheet bundles' addresses carry their build: a rebuilt bundle is new facts. Read through the shell's own
		// reader of the prebuilt manifest, which no zip ships (a zip's staff pages load their files one by one).
		function_exists( 'mankai_portal_get_staff_css_dist_manifest' ) ? array_diff_key( (array) mankai_portal_get_staff_css_dist_manifest(), array( 'generated' => 0 ) ) : array(),
		// So do a new app build, and new shell code without a version change (a test site): the build id, and the stamp of
		// the shell's and the app's own files, looked at once a minute and not on every request.
		mankai_app_manifest()['build'],
		mankai_app_code_stamp(),
		// The language the shell's words are in: a shell kept in one language is never shown after a switch to another.
		function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : ( function_exists( 'get_locale' ) ? (string) get_locale() : '' ),
	);
	/**
	 * Anything else that changes the shell outside `<main>` from one route to another, for the screen facts' cache.
	 *
	 * @param array<int,mixed> $parts What the fingerprint is made of.
	 */
	return mankai_app_version_of( apply_filters( 'mankai_app_shell_fingerprint', $parts ) );
}

/**
 * The address key that makes a screen what it is on its route's page (`page.query`: the Blog's editor is route
 * website-blog with mk_post), with a stand-in value: the shell is drawn as that page load draws it, whichever request
 * draws it. Without it a page load of the editor (its address has mk_post) and the door's warm-up (no mk_post) drew
 * two shells, and the screen's kept key was whichever came first.
 *
 * @param array<string,mixed> $screen A screen (mankai_app_screens()).
 * @return array<string,string> Key => '1', or nothing for a screen that is its route's own page.
 */
function mankai_app_screen_address_keys( array $screen ) {
	$keys = isset( $screen['page']['query'] ) ? array_values( (array) $screen['page']['query'] ) : array();
	return $keys ? array( sanitize_key( (string) $keys[0] ) => '1' ) : array();
}

/**
 * A route's shell key and frame, from the shell drawn for it now. Whatever drawing the shell queues (scripts,
 * styles) is put back as it was, and nothing it prints reaches the page: it is drawn only to be read.
 *
 * @param string               $route  Route name.
 * @param bool                 $editor Whether the screen is an editor, a shell of its own whatever the address says.
 * @param array<string,string> $keys   The address keys that make the screen (mankai_app_screen_address_keys()).
 * @return array{shell:string,frame:array<string,mixed>|null}
 */
function mankai_app_shell_facts( $route, $editor = false, array $keys = array() ) {
	if ( ! function_exists( 'mankai_admin_portal_wrap' ) ) {
		return array(
			'shell' => mankai_app_shell_key_of( '' ),
			'frame' => null,
		);
	}
	$scripts = wp_scripts()->queue;
	$styles  = wp_styles()->queue;
	$nav     = function_exists( 'mankai_admin_portal_base_nav_route_from_slug' ) ? (string) mankai_admin_portal_base_nav_route_from_slug( $route ) : (string) $route;
	// Drawn in full, as a page load draws it, with the route's own arguments: markup the shell prints once per
	// request (the account panel, the quick-create dialogs) is in this copy too, whichever route this request drew
	// first (shared/print-once.php).
	// A page load of the CRM's own admin page, too: the shell prints its chrome toggle and the WordPress-rail bar only for
	// a request for that page, never for a door call, so the same route's shell drawn by the browser's warm-up call (admin-ajax)
	// had another key than the one drawn by a page load, and routes of one shell got different keys.
	// Exactly the route's own arguments, as its page load has them, while its shell is drawn: never the arguments of the
	// request that happens to draw it (a page load of the Blog's editor has mk_post, and the lists it drew after itself
	// were drawn as editors).
	$query = array( 'page' => 'mankai' ) + mankai_app_route_query( $route ) + $keys;
	$was   = mankai_request_get_replace( $query );
	add_filter( 'wp_doing_ajax', '__return_false' );
	$reading = function_exists( 'mankai_portal_reading_shell' );
	if ( $reading ) {
		mankai_portal_reading_shell( true );
	}
	// As the route's own page load: the shell's rules that ask for the current route (the list rails' no-page-chrome
	// shell for invoices and print orders) read it, so a fact is never the route this request happens to be on.
	$had       = array_key_exists( 'mankai_admin_portal_current_route', $GLOBALS );
	$route_was = $had ? $GLOBALS['mankai_admin_portal_current_route'] : null;
	$GLOBALS['mankai_admin_portal_current_route'] = (string) $route;
	// The route's own files, as its page load has them: the shell asks whether they are loaded (the clients hub's rule
	// for the page chrome is a function of list-hub.php), and without them it answered for another page.
	if ( function_exists( 'mankai_portal_lazy_require_for_route' ) ) {
		mankai_portal_lazy_require_for_route( (string) $route );
	}
	ob_start();
	try {
		$html = (string) mankai_admin_portal_wrap( '', $nav );
	} finally {
		ob_end_clean();
		remove_filter( 'wp_doing_ajax', '__return_false' );
		if ( $reading ) {
			mankai_portal_reading_shell( false );
		}
		mankai_request_get_restore( $was );
		if ( $had ) {
			$GLOBALS['mankai_admin_portal_current_route'] = $route_was;
		} else {
			unset( $GLOBALS['mankai_admin_portal_current_route'] );
		}
	}
	wp_scripts()->queue = $scripts;
	wp_styles()->queue  = $styles;
	$frame              = mankai_app_frame_of( $html, $nav );
	return array(
		'shell' => mankai_app_shell_key_of( $html, array_merge( $frame['modals'], mankai_app_frame_owned_by( $nav ) ), mankai_app_frame_chrome( $route, $editor ) ),
		'frame' => $frame,
	);
}

/**
 * The existing behaviour scripts a screen may reuse (CONTRACT.md section 5c), by name: the function the PHP markup
 * helpers call to load each (with the data it is given today, the people search's nonce and endpoint included) and
 * the handles it loads. `live-list.js` is never one of them. A module adds its own unchanged scripts through the
 * `mankai_app_reused_scripts` filter (CONTRACT.md section 5f).
 *
 * @return array<string,array{enqueue:callable-string,args:array<int,mixed>,handles:string[]}>
 */
function mankai_app_reused_scripts() {
	/**
	 * The behaviour scripts screens may reuse, name => { enqueue, args, handles }.
	 *
	 * @param array<string,array<string,mixed>> $scripts The free plugin's.
	 */
	$scripts = apply_filters( 'mankai_app_reused_scripts', mankai_app_free_reused_scripts() );
	return is_array( $scripts ) ? $scripts : array();
}

/**
 * The free plugin's reused scripts (mankai_app_reused_scripts()).
 *
 * @return array<string,array{enqueue:callable-string,args:array<int,mixed>,handles:string[]}>
 */
function mankai_app_free_reused_scripts() {
	return mankai_app_screen_reused_scripts() + array(
		'column-filter'        => array(
			'enqueue' => 'mankai_admin_portal_column_filter_enqueue',
			'args'    => array( 'list' ),
			'handles' => array( 'mankai-column-filter' ),
		),
		'column-filter-search' => array(
			'enqueue' => 'mankai_admin_portal_column_filter_search_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-column-filter', 'mankai-client-picker', 'mankai-column-filter-search' ),
		),
		'date-range'           => array(
			'enqueue' => 'mankai_admin_portal_date_range_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-column-filter', 'mankai-date-range' ),
		),
		'client-picker'        => array(
			'enqueue' => 'mankai_admin_portal_client_picker_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-client-picker' ),
		),
		'filter-menu'          => array(
			'enqueue' => 'mankai_admin_portal_filter_menu_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-filter-menu' ),
		),
		// Fits a quote's (or an invoice's) sheet to its pane, for every sheet frame that loads (CONTRACT.md 5e).
		'invoice-sheet-frame'  => array(
			'enqueue' => 'mankai_quote_workspace_enqueue_sheet_frame',
			'args'    => array(),
			'handles' => array( 'mankai-invoice-sheet-frame' ),
		),
		'more-menu'            => array(
			'enqueue' => 'mankai_admin_portal_more_menu_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-more-menu' ),
		),
		'website-card-media'   => array(
			'enqueue' => 'mankai_website_card_media_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-website-card-media' ),
		),
		// WordPress's media library chooser, for kit/media-picker.js (its templates print in the footer).
		'media'                => array(
			'enqueue' => 'wp_enqueue_media',
			'args'    => array(),
			'handles' => array( 'media-editor' ),
		),
		// The Actions menu in an editor's close bar (src/features/workspace/actions-menu.php): closes on a click elsewhere
		// and on Escape, and never stays open beside another one.
		'actions-menu'         => array(
			'enqueue' => 'mankai_workspace_enqueue_actions_menu_script',
			'args'    => array(),
			'handles' => array( 'mankai-actions-menu' ),
		),
		'choice-dialog'        => array(
			'enqueue' => 'mankai_admin_portal_choice_dialog_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-choice-dialog' ),
		),

	);
}

/**
 * The reused scripts one screen names (its own page's behaviour, its dialog's form), beside the shared ones in
 * mankai_app_free_reused_scripts().
 *
 * @return array<string,array{enqueue:callable-string,args:array<int,mixed>,handles:string[]}>
 */
function mankai_app_screen_reused_scripts() {
	return array(
		// The Settings pages' Copy, Send a test, logo pickers, switches that show more and slide-in panels.
		'settings'       => array(
			'enqueue' => 'mankai_admin_portal_settings_enqueue_scripts',
			'args'    => array(),
			'handles' => array( 'media-editor', 'mankai-settings-drawers', 'mankai-settings', 'mankai-settings-watermark', 'mankai-testimonial-incentive-settings', 'mankai-gallery-expiry' ),
		),
		// The Calendar's own scripts, hosted as they are (src/app/screens/calendar.php), and the command bar's.
		'calendar'       => array(
			'enqueue' => 'mankai_app_calendar_enqueue_scripts',
			'args'    => array(),
			'handles' => array( 'mankai-cal-page', 'mankai-shell-command-bar' ),
		),
		// The Session type editor's value rules and the length words they use (src/app/screens/session-types.php).
		'type-rules'     => array(
			'enqueue' => 'mankai_app_session_types_enqueue_rules',
			'args'    => array(),
			'handles' => array( 'mankai-session-type-editor-rules', 'mankai-session-type-length-words' ),
		),
		// What the session view needs on the page that its markup does not load itself (src/app/screens/sessions.php).
		'session-view'   => array(
			'enqueue' => 'mankai_app_sessions_enqueue_view_scripts',
			'args'    => array(),
			'handles' => array(),
		),
		// The Clients drawer's personal-data tools (src/app/screens/users.php).
		'client-privacy' => array(
			'enqueue' => 'mankai_app_clients_privacy_enqueue',
			'args'    => array(),
			'handles' => array( 'mankai-more-menu', 'mankai-client-privacy' ),
		),
		// Messages' own scripts, hosted as they are (src/app/screens/conversations.php).
		'conversations'  => array(
			'enqueue' => 'mankai_app_conversations_enqueue_scripts',
			'args'    => array(),
			'handles' => array( 'mankai-conversation-poll', 'mankai-conv-page-host', 'mankai-conv-staff-workspace', 'mankai-conv-draft' ),
		),
		// The form builder's scripts and the ones add-ons add to it (src/app/screens/forms-edit.php).
		'form-builder'   => array(
			'enqueue' => 'mankai_app_forms_edit_enqueue_scripts',
			'args'    => array(),
			'handles' => array( 'mankai-forms-builder' ),
		),
		// The Files rows' small pictures: one request for a screenful (src/app/screens/files.php).
		'files-thumbs'   => array(
			'enqueue' => 'mankai_app_files_enqueue_thumbs',
			'args'    => array(),
			'handles' => array( 'mankai-files-thumbs' ),
		),
		'account-picker' => array(
			'enqueue' => 'mankai_app_expenses_enqueue_account_picker',
			'args'    => array(),
			'handles' => array( 'mankai-client-picker', 'mankai-finance-account-picker' ),
		),
		// The New gallery dialog's form: it sends once, and a name typed but not picked is not a choice.
		'gallery-new'    => array(
			'enqueue' => 'mankai_app_galleries_enqueue_new_script',
			'args'    => array(),
			'handles' => array( 'mankai-gallery-new' ),
		),
	);
}

/**
 * The query arguments a page load of a route has that its route name alone does not show to the shell: what the
 * router (src/shell/router.php) sets from the address's path, such as `cps_tab` for `settings/<page>`. The shell
 * of a route is drawn with them (mankai_app_shell_facts()), as its page load draws it.
 *
 * @param string $route Route name.
 * @return array<string,string> Query key => value.
 */
function mankai_app_route_query( $route ) {
	/**
	 * The query arguments a page load of this route has from its address's path.
	 *
	 * @param array<string,string> $query Query key => value.
	 * @param string               $route Route name.
	 */
	$query = apply_filters( 'mankai_app_route_query', array(), (string) $route );
	$out   = array();
	foreach ( is_array( $query ) ? $query : array() as $key => $value ) {
		if ( is_scalar( $value ) && '' !== sanitize_key( (string) $key ) ) {
			$out[ sanitize_key( (string) $key ) ] = sanitize_key( (string) $value );
		}
	}
	return $out;
}

/**
 * The script handles a list of reused script names loads.
 *
 * @param string[] $names Names (mankai_app_reused_scripts()).
 * @return string[]
 */
function mankai_app_script_handles( array $names ) {
	$known   = mankai_app_reused_scripts();
	$handles = array();
	foreach ( $names as $name ) {
		$handles = array_merge( $handles, $known[ $name ]['handles'] ?? array() );
	}
	return array_values( array_unique( $handles ) );
}
