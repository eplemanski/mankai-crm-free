<?php
/**
 * The staff shell's asset groups: mankai_admin_portal_enqueue_shell_assets() (router.php) enqueues every staff page's
 * scripts and styles through these, in this order.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The staff stylesheet cascade: dashicons, the design tokens (shared.css), the shell base handles, then on
 * desktop the route-scoped staff CSS (bundles, or the per-file cascade).
 *
 * @param string $route_slug        Route slug (may contain slashes).
 * @param string $version           Plugin version, the cache-buster.
 * @param bool   $is_mobile_surface Whether the phone surface renders.
 * @return void
 */
function mankai_admin_portal_enqueue_shell_styles( $route_slug, $version, $is_mobile_surface ) {
	wp_enqueue_style( 'dashicons' );

	// SLS-02: portal.css is the client-portal sheet (src/portal/assets.php and
	// mankai_fb_enqueue_portal_css_for_public_forms). Do not load it on the staff door.

	$cache_key_bundle = function_exists( 'mankai_portal_get_cache_key' ) ? mankai_portal_get_cache_key() : $version;
	if ( function_exists( 'mankai_portal_enqueue_design_tokens_style' ) ) {
		mankai_portal_enqueue_design_tokens_style( $cache_key_bundle );
	}

	$shared_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/shared.css';
	$admin_css_deps  = file_exists( $shared_css_path ) ? array( 'dashicons', 'mankai-portal-shared' ) : array( 'dashicons' );

	// SLS-03: empty handles when dist bundles will load; real files on rollback /
	// mobile / unknown routes. Ledger (mankai_portal_admin_assets) is unchanged.
	if ( function_exists( 'mankai_portal_enqueue_staff_base_handles' ) ) {
		mankai_portal_enqueue_staff_base_handles( $route_slug, $version, $admin_css_deps, $is_mobile_surface );
	}

	// Desktop V2 layer (.ds-*) - loads after admin + shell on mkportal frontend routes.
	// Matches the wp-admin enqueue chain in includes/admin/assets.php. Each file gets its
	// own handle so filemtime() cache-busting tracks individual file changes (CSS @import
	// would drop the version query string on imported files).
	if ( ! $is_mobile_surface ) {
		// PERF-001: desktop staff CSS is route-scoped. The canonical ordered
		// map + per-route chunk definitions live in assets/css/staff-css-bundles.json
		// (one source of truth shared with wp-admin and the bundler); the enqueue
		// logic lives in mankai_portal_enqueue_staff_desktop_styles() in
		// src/shell/desktop-assets-enqueue.php. When prebuilt bundles exist
		// (assets/css/dist/) the page loads staff-core + route-<slug> + staff-overlays;
		// otherwise it falls back to the legacy full per-file cascade.
		if ( function_exists( 'mankai_portal_enqueue_staff_desktop_styles' ) ) {
			mankai_portal_enqueue_staff_desktop_styles( $route_slug, $version );
		}
	}
}

/**
 * The parts of the phone app's stylesheet, in print order (assets/css/mobile/). They are one stylesheet cut at
 * section boundaries, so the cascade is the single file's.
 *
 * @return string[] File names in assets/css/mobile/.
 */
function mankai_admin_portal_mobile_style_parts() {
	return array(
		'mobile-01-base.css',
		'mobile-02-forms.css',
		'mobile-03-header-inbox.css',
		'mobile-04-calendar-home.css',
		'mobile-05-sessions.css',
		'mobile-06-clients-search.css',
		'mobile-07-entity-profile.css',
		'mobile-08-immersive-account.css',
		'mobile-09-tasks.css',
		'mobile-10-chat-request.css',
	);
}

/**
 * The phone surface's stylesheet (with the person avatar sheet after it) and its AJAX navigation script.
 *
 * @return void
 */
function mankai_admin_portal_enqueue_shell_mobile_assets() {
	// One stylesheet cut into parts: each depends on the one before, and the last one carries the handle that the
	// phone's other sheets (person avatar, add-on phone pages) depend on, so they print after all of it.
	$mobile_parts = mankai_admin_portal_mobile_style_parts();
	$mobile_deps  = array( 'mankai-admin-portal-shell' );
	$mobile_last  = count( $mobile_parts ) - 1;
	foreach ( $mobile_parts as $index => $part ) {
		$part_handle = $index === $mobile_last ? 'mankai-mobile-render' : 'mankai-mobile-render-' . ( $index + 1 );
		$part_path   = dirname( __DIR__, 2 ) . '/assets/css/mobile/' . $part;
		$part_ver    = file_exists( $part_path ) ? filemtime( $part_path ) : '1.0';
		wp_enqueue_style( $part_handle, plugins_url( 'assets/css/mobile/' . $part, MANKAI_PORTAL_FILE ), $mobile_deps, $part_ver );
		$mobile_deps = array( $part_handle );
	}
	if ( function_exists( 'mankai_ui_person_avatar_enqueue_style' ) ) {
		mankai_ui_person_avatar_enqueue_style( array( 'mankai-mobile-render' ) );
	}
	$mobile_js_rel  = 'assets/js/mobile/ajax-nav.js';
	$mobile_js_path = dirname( __DIR__, 2 ) . '/' . $mobile_js_rel;
	if ( file_exists( $mobile_js_path ) ) {
		wp_enqueue_script(
			'mankai-mobile-ajax-nav',
			plugins_url( $mobile_js_rel, MANKAI_PORTAL_FILE ),
			array(),
			filemtime( $mobile_js_path ),
			true
		);
		wp_localize_script(
			'mankai-mobile-ajax-nav',
			'mankaiMobileAjax',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mankai_mobile_ajax' ),
			)
		);
	}
	// A title that would be cut gets the room of the action's words: the action keeps its icon only.
	$fit_js_rel  = 'assets/js/mobile/header-fit.js';
	$fit_js_path = dirname( __DIR__, 2 ) . '/' . $fit_js_rel;
	if ( file_exists( $fit_js_path ) ) {
		wp_enqueue_script( 'mankai-mobile-header-fit', plugins_url( $fit_js_rel, MANKAI_PORTAL_FILE ), array(), (string) filemtime( $fit_js_path ), true );
	}
}

/**
 * The bottom-sheet script.
 *
 * @param string $version Plugin version, the cache-buster.
 * @return void
 */
function mankai_admin_portal_enqueue_shell_panel_scripts( $version ) {
	// Post-P6.16: router.php moved out of includes/admin-portal/, but the sheet JS
	// stayed at includes/admin-portal/. dirname(__FILE__) now points at src/shell/, so the
	// file_exists() check silently failed and the script never loaded. Resolve via the
	// canonical MANKAI_PORTAL_DIR + relative path (matches the URL on the next line).
	$sheet_js_rel  = 'includes/admin-portal/admin-portal-sheet.js';
	$sheet_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . $sheet_js_rel;
	if ( file_exists( $sheet_js_path ) ) {
		wp_enqueue_script(
			'mankai-admin-portal-sheet',
			plugins_url( $sheet_js_rel, MANKAI_PORTAL_FILE ),
			array(),
			$version . '.' . filemtime( $sheet_js_path ),
			true
		);
	}
}

/**
 * The enhanced navigation stylesheet, then the taxonomy category tables that follow it.
 *
 * @param string $version Plugin version, the cache-buster.
 * @return void
 */
function mankai_admin_portal_enqueue_shell_nav_styles( $version ) {
	// enhanced-nav lives at src/shell/enhanced-nav/ - same directory as this file post-P6.16.
	// Pre-P6.16 router.php lived at includes/admin-portal/, so dirname(__DIR__) was
	// includes/, which is wrong now. Use __DIR__ directly.
	$nav_css = __DIR__ . DIRECTORY_SEPARATOR . 'enhanced-nav' . DIRECTORY_SEPARATOR . 'enhanced-nav.css';
	if ( file_exists( $nav_css ) ) {
		wp_enqueue_style(
			'mankai-portal-enhanced-nav',
			trailingslashit( MANKAI_PORTAL_URL ) . 'src/shell/enhanced-nav/enhanced-nav.css',
			array( 'mankai-admin-portal-shell' ),
			$version . '.' . filemtime( $nav_css )
		);
	}

	/* Taxonomy category tables (theme inline loads in body; enqueue after shell/nav for reliable load + cache bust) */
	$mk_tax_bridge_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/mk-tax-portal-bridge.css';
	if ( file_exists( $mk_tax_bridge_path ) ) {
		$mk_tax_bridge_url  = trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/mk-tax-portal-bridge.css';
		$mk_tax_bridge_ver  = $version . '.' . filemtime( $mk_tax_bridge_path );
		$mk_tax_bridge_deps = file_exists( $nav_css ) ? array( 'mankai-portal-enhanced-nav' ) : array( 'mankai-admin-portal-shell' );
		wp_enqueue_style(
			'mankai-mk-tax-portal-bridge',
			$mk_tax_bridge_url,
			$mk_tax_bridge_deps,
			$mk_tax_bridge_ver
		);
	}
}

/**
 * The staff admin script (assets/js/admin.js), after the calendar's quick-add scripts it needs.
 *
 * @param string $version Plugin version, the cache-buster.
 * @return void
 */
function mankai_admin_portal_enqueue_shell_admin_script( $version ) {
	$admin_js_rel  = 'assets/js/admin.js';
	$admin_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . $admin_js_rel;
	$admin_js_url  = trailingslashit( MANKAI_PORTAL_URL ) . $admin_js_rel;
	if ( file_exists( $admin_js_path ) ) {
		// Mini calendar + slots and the contact switcher for the appointment panels and quick-add modals.
		$admin_js_deps = function_exists( 'mankai_cal_register_quick_scripts' ) ? mankai_cal_register_quick_scripts() : array();
		wp_enqueue_script( 'mankai-portal-admin', $admin_js_url, $admin_js_deps, $version, true );
	}
}

/**
 * The toast, the dialog and the unsaved-changes guard.
 *
 * @param string $version Plugin version, the cache-buster.
 * @return void
 */
function mankai_admin_portal_enqueue_shell_popup_assets( $version ) {
	$toast_js = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-toast.js';
	if ( file_exists( $toast_js ) ) {
		// P4.40: cp-portal-toast.css MOVED to assets/css/popups/toast.css; CSS handle renamed cp-portal-toast -> cp-popups-toast.
		$toast_css = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/popups/toast.css';
		if ( file_exists( $toast_css ) ) {
			$toast_ver = function_exists( 'mankai_portal_get_cache_key' ) ? mankai_portal_get_cache_key() : $version;
			wp_enqueue_style(
				'mankai-popups-toast',
				trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/popups/toast.css',
				array( 'mankai-portal-admin' ),
				$toast_ver . '.' . filemtime( $toast_css )
			);
		}
		wp_enqueue_script( 'mankai-portal-toast', trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-toast.js', array(), $version, true );
	}

	// P4.40: cp-portal-dialog.css MOVED to assets/css/popups/dialog.css; CSS handle renamed cp-portal-dialog -> cp-popups-dialog. JS handle cp-portal-dialog UNCHANGED (JS file not moved).
	$dialog_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/popups/dialog.css';
	if ( file_exists( $dialog_css_path ) ) {
		wp_enqueue_style(
			'mankai-popups-dialog',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/popups/dialog.css',
			array( 'mankai-portal-admin' ),
			$version . '.' . filemtime( $dialog_css_path )
		);
	}
	$dialog_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-dialog.js';
	if ( file_exists( $dialog_js_path ) ) {
		wp_enqueue_script(
			'mankai-portal-dialog',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-dialog.js',
			array(),
			$version . '.' . filemtime( $dialog_js_path ),
			false
		);
	}

	$guard_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-unsaved-guard.js';
	if ( file_exists( $guard_js_path ) ) {
		wp_enqueue_script(
			'mankai-portal-unsaved-guard',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-unsaved-guard.js',
			array( 'mankai-portal-dialog' ),
			$version . '.' . filemtime( $guard_js_path ),
			false
		);
	}
}

/**
 * Today's Tasks: its stylesheet (unless the staff-overlays bundle already carries it) and the deck's scripts.
 *
 * The main script (handle mankai-minibrain) starts the deck. The kit (words, icons, the request) loads before it; the cards,
 * the hands (drag and keys), the sheets over them (flows, with the Later picker) and the rewards (fx) join it through window.mankaiTasksDeck and load
 * after it. The request address, the nonce and every word on screen reach them as window.mankaiTasksDeckConfig and
 * window.mankaiTasksDeckText, printed with the kit.
 *
 * @param string $version           Plugin version, the cache-buster.
 * @param bool   $is_mobile_surface Whether the phone surface renders.
 * @return void
 */
function mankai_admin_portal_enqueue_shell_minibrain_assets( $version, $is_mobile_surface ) {
	// PERF-001: skip the stylesheets when the staff-overlays bundle (which contains them) loads.
	foreach ( array(
		'mankai-popups-minibrain-overlay' => 'minibrain-overlay.css',
		'mankai-popups-minibrain-sheets'  => 'minibrain-sheets.css',
	) as $css_handle => $css_file ) {
		$css_path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/popups/' . $css_file;
		if ( file_exists( $css_path )
			&& ! ( function_exists( 'mankai_portal_staff_css_bundles_active' ) && mankai_portal_staff_css_bundles_active() && ! $is_mobile_surface )
			&& ! wp_style_is( $css_handle, 'enqueued' )
		) {
			wp_enqueue_style(
				$css_handle,
				trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/popups/' . $css_file,
				array( 'mankai-admin-portal-shell' ),
				$version . '.' . filemtime( $css_path )
			);
		}
	}

	// The kit (words, icons, the request) loads first and carries the page's data; the deck follows it; the cards, the
	// hands, the sheets over them (and the Later picker) and the rewards join the deck.
	$scripts = array(
		'mankai-minibrain-kit'   => array( 'assets/js/todays-tasks-deck-kit.js', array() ),
		'mankai-minibrain'       => array( 'assets/js/todays-tasks-deck.js', array( 'mankai-minibrain-kit' ) ),
		'mankai-minibrain-cards' => array( 'assets/js/todays-tasks-deck-cards.js', array( 'mankai-minibrain' ) ),
		'mankai-minibrain-input' => array( 'assets/js/todays-tasks-deck-input.js', array( 'mankai-minibrain' ) ),
		'mankai-minibrain-flows' => array( 'assets/js/todays-tasks-deck-flows.js', array( 'mankai-minibrain' ) ),
		'mankai-minibrain-later' => array( 'assets/js/todays-tasks-deck-later.js', array( 'mankai-minibrain-flows' ) ),
		'mankai-minibrain-fx'    => array( 'assets/js/todays-tasks-deck-fx.js', array( 'mankai-minibrain' ) ),
		'mankai-minibrain-pref'  => array( 'assets/js/todays-tasks-pref.js', array( 'mankai-minibrain-kit' ) ),
	);
	foreach ( $scripts as $handle => $script ) {
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $script[0];
		if ( ! file_exists( $path ) ) {
			return;
		}
		wp_enqueue_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $script[0], $script[1], $version . '.' . filemtime( $path ), true );
	}
	$deck_config = array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'mankai_minibrain' ),
		'surface' => $is_mobile_surface ? 'phone' : 'desk',
		'sheetId' => 'cpm-sheet-tasks-deck',
	);
	// The badge's first answer rides with the page, so the deck's script does not ask for it at load.
	$initial_count = function_exists( 'mankai_minibrain_initial_badge_count' ) ? mankai_minibrain_initial_badge_count() : null;
	if ( null !== $initial_count ) {
		$deck_config['initialCount'] = $initial_count;
	}
	wp_localize_script( 'mankai-minibrain-kit', 'mankaiTasksDeckConfig', $deck_config );
	if ( function_exists( 'mankai_minibrain_script_text' ) ) {
		wp_localize_script( 'mankai-minibrain-kit', 'mankaiTasksDeckText', mankai_minibrain_script_text() );
	}
	// "Deliver now" on a gallery card shows the shared choice dialog, which arrives by AJAX.
	if ( ! $is_mobile_surface && function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}
}

/**
 * The command palette's script and its data: the items, labels, search endpoint and nonce, and (on a desktop
 * page) the go-to keys and the shortcuts script beside it.
 *
 * @param string $version           Plugin version, the cache-buster.
 * @param bool   $is_mobile_surface Whether the phone surface renders (it gets no keyboard shortcuts).
 * @return void
 */
function mankai_admin_portal_enqueue_shell_command_palette( $version, $is_mobile_surface = false ) {
	$cmd_palette = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-command-palette.js';
	if ( file_exists( $cmd_palette ) && function_exists( 'mankai_crm_ux_command_palette_items' ) ) {
		wp_enqueue_script(
			'mankai-command-palette',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-command-palette.js',
			array(),
			$version . '.' . filemtime( $cmd_palette ),
			true
		);
		$go_to = function_exists( 'mankai_shortcuts_go_to_keys' ) ? mankai_shortcuts_go_to_keys( $is_mobile_surface ) : array();
		wp_localize_script(
			'mankai-command-palette',
			'mankaiCommandPalette',
			array(
				'items'       => mankai_crm_ux_command_palette_items(),
				'goTo'        => $go_to,
				'placeholder' => __( 'Search clients, sessions, invoices, payments…', 'mankai-crm' ),
				'noMatches'   => __( 'No matches', 'mankai-crm' ),
				'searchError' => __( 'Search failed. Check your connection and try again.', 'mankai-crm' ),
				'words'       => array(
					'search'       => __( 'Search', 'mankai-crm' ),
					'esc'          => __( 'Esc', 'mankai-crm' ),
					'hintNavigate' => __( 'to navigate', 'mankai-crm' ),
					'hintOpen'     => __( 'to open', 'mankai-crm' ),
					'hintClose'    => __( 'to close', 'mankai-crm' ),
				),
				'suggestOrder' => array(
					__( 'Dashboard', 'mankai-crm' ),
					__( 'Clients', 'mankai-crm' ),
					__( 'Calendar', 'mankai-crm' ),
					__( 'Sessions', 'mankai-crm' ),
					__( 'Galleries', 'mankai-crm' ),
					__( 'Invoices', 'mankai-crm' ),
					__( 'Messages', 'mankai-crm' ),
					__( 'Inbox', 'mankai-crm' ),
					__( 'Leads', 'mankai-crm' ),
					__( 'Settings', 'mankai-crm' ),
				),
				'illustUrl'   => function_exists( 'mankai_illust_url' ) ? mankai_illust_url( 'no-search-results' ) : '',
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'searchNonce' => wp_create_nonce( 'mankai_portal_global_search' ),
				'groupLabels' => array(
					'actions'    => __( 'Actions', 'mankai-crm' ),
					'nav'        => __( 'Navigation', 'mankai-crm' ),
					'jump'       => __( 'Jump to', 'mankai-crm' ),
					'clients'    => __( 'Clients', 'mankai-crm' ),
					'financials' => __( 'Financials', 'mankai-crm' ),
					'sessions'   => __( 'Sessions', 'mankai-crm' ),
					'documents'  => __( 'Documents', 'mankai-crm' ),
				),
			)
		);
		if ( ! $is_mobile_surface && function_exists( 'mankai_shortcuts_enqueue' ) ) {
			mankai_shortcuts_enqueue( $version, $go_to );
		}
	}
}

/**
 * The asset safe-mode guard's re-enqueue: each critical stylesheet that is not enqueued at this point
 * goes back on the page under a `-safe` handle that depends on dashicons only.
 *
 * @param string $version Plugin version, the cache-buster.
 * @return bool Whether any critical stylesheet was missing.
 */
function mankai_admin_portal_enqueue_shell_safe_mode_styles( $version ) {
	$mankai_safe_handles = array(
		'mankai-portal-shared' => 'assets/css/shared.css',
		'mankai-portal-admin'  => 'assets/css/admin.css',
	);
	// The shell base sheets stand where the all-in-one stylesheet stood and carry the part of it every staff page and the
	// phone app needed (overlay hide/base, field and button shapes, plain links and cards). Its other rules went into the
	// core and route bundles: safe mode does not restore those, as it never restored the 57 route bundles, the tokens and
	// the components that the all-in-one stylesheet was only a small part of. A page with the bundles missing is a broken
	// install, not a styling fallback.
	if ( function_exists( 'mankai_portal_staff_base_sheets' ) ) {
		$mankai_safe_handles = array_merge( $mankai_safe_handles, mankai_portal_staff_base_sheets() );
	}
	$mankai_asset_safe_mode = false;
	foreach ( $mankai_safe_handles as $mankai_safe_handle => $mankai_safe_rel ) {
		if ( wp_style_is( $mankai_safe_handle, 'enqueued' ) ) {
			continue;
		}
		$mankai_asset_safe_mode = true;
		$mankai_safe_path       = trailingslashit( MANKAI_PORTAL_DIR ) . $mankai_safe_rel;
		if ( ! file_exists( $mankai_safe_path ) ) {
			continue; // File genuinely missing - the inline fallback below covers it.
		}
		$mankai_safe_mtime = filemtime( $mankai_safe_path );
		wp_enqueue_style(
			$mankai_safe_handle . '-safe',
			trailingslashit( MANKAI_PORTAL_URL ) . $mankai_safe_rel,
			array( 'dashicons' ),
			$version . '.' . ( $mankai_safe_mtime ? $mankai_safe_mtime : $version )
		);
	}

	return $mankai_asset_safe_mode;
}
