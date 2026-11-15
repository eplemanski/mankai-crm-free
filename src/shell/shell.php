<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/sidebar-parts.php';

/**
 * Normalize mkportal route for sidebar / shell comparisons.
 *
 * {@see sanitize_key()} strips slashes, so nested routes like `licensing/settings` become
 * `licensingsettings` and never match nav `peer_routes` or child `route` values.
 *
 * @param string $route Raw route from rewrite (e.g. licensing/settings).
 * @return string Lowercase path segments; empty string for dashboard.
 */
if ( ! function_exists( 'mankai_admin_portal_sanitize_active_route' ) ) {
	/**
	 * Normalizes a portal route for sidebar and shell comparisons.
	 *
	 * @param string $route Raw route from the rewrite.
	 * @return string Lowercase path segments, or an empty string for the dashboard.
	 */
	function mankai_admin_portal_sanitize_active_route( $route ) {
		$route = strtolower( trim( (string) $route, " \t\n\r\0\x0B/" ) );
		if ( '' === $route ) {
			return '';
		}
		$route = preg_replace( '#[^a-z0-9_\-/]#', '', $route );
		$route = preg_replace( '#/+#', '/', $route );
		return trim( (string) $route, '/' );
	}
}

/**
 * Queue HTML for the shell-level context command bar (rendered in mankai_admin_portal_wrap).
 * Pages call this during render; the shell outputs it above .cp-admin-wrap.
 *
 * @param string $html Raw HTML (trusted from same-request PHP output).
 */
function mankai_admin_portal_set_context_command_bar( $html ) {
	$html = (string) $html;
	if ( function_exists( 'mankai_admin_portal_normalize_settings_command_bar_html' ) ) {
		$html = mankai_admin_portal_normalize_settings_command_bar_html( $html );
	}
	$GLOBALS['mankai_ap_context_command_bar'] = $html;
}

/**
 * Returns the queued context command bar HTML and clears the queue.
 *
 * @return string HTML queued for the context bar, then clears the queue.
 */
function mankai_admin_portal_take_context_command_bar() {
	$out = isset( $GLOBALS['mankai_ap_context_command_bar'] ) ? (string) $GLOBALS['mankai_ap_context_command_bar'] : '';
	unset( $GLOBALS['mankai_ap_context_command_bar'] );
	return $out;
}

/**
 * Default unified chrome: centered route title only (pages that never queued a bar).
 *
 * @param string $active_route Sanitized route slug.
 * @param string $title        Optional override title.
 * @return string
 */
function mankai_admin_portal_render_default_unified_chrome( $active_route = '', $title = '' ) {
	$active_route = mankai_admin_portal_sanitize_active_route( $active_route );
	if ( '' === (string) $title ) {
		$title = function_exists( 'mankai_admin_portal_get_route_title' )
			? mankai_admin_portal_get_route_title( $active_route )
			: __( 'Dashboard', 'mankai-crm' );
	}

	ob_start();
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--unified" id="cp-ap-context-command-bar" data-cp-shell-context="unified-default" data-cp-unified-chrome="1">';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_motion_root_open' ) ) {
		mankai_admin_portal_echo_context_command_bar_motion_root_open();
	}
	echo '<div class="cp-ap-context-command-bar__inner">';
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left"></div>';
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( (string) $title ) . '</span>';
	echo '</div>';
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right"></div>';
	echo '</div>';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_motion_root_close' ) ) {
		mankai_admin_portal_echo_context_command_bar_motion_root_close();
	}
	echo '</div>';
	return (string) ob_get_clean();
}

/**
 * Ensure every page has unified chrome HTML; mark queued bars as unified.
 *
 * @param string $queued         Queued command bar HTML (may be empty).
 * @param string $active_route   Sanitized route.
 * @param string $fallback_title Optional title for the default bar.
 * @param string $masthead_tabs  Optional masthead tabs HTML for the default bar left slot.
 * @return string
 */
function mankai_admin_portal_ensure_unified_chrome_html( $queued, $active_route = '', $fallback_title = '', $masthead_tabs = '' ) {
	$queued       = (string) $queued;
	$active_route = function_exists( 'mankai_admin_portal_sanitize_active_route' )
		? mankai_admin_portal_sanitize_active_route( $active_route )
		: (string) $active_route;

	/*
	Today, Messages and pages that draw their own header: no top chrome.
		Thread paths (conversations/{id}) count as the workspace too.
	*/
	if ( '' === $active_route || 'dashboard' === $active_route || 'account-settings' === $active_route || 'conversations' === $active_route || 0 === strpos( $active_route, 'conversations/' ) || in_array( $active_route, array( 'website-analytics', 'money-review' ), true ) ) {
		return '';
	}
	if ( 'sessions' === $active_route
		&& function_exists( 'mankai_workspace_sessions_hides_page_chrome' )
		&& mankai_workspace_sessions_hides_page_chrome() ) {
		return '';
	}
	if ( 'users' === $active_route
		&& function_exists( 'mankai_workspace_clients_hides_page_chrome' )
		&& mankai_workspace_clients_hides_page_chrome() ) {
		return '';
	}
	if ( in_array( $active_route, array( 'quotes', 'invoices', 'print-orders' ), true )
		&& function_exists( 'mankai_workspace_list_rail_hides_page_chrome' )
		&& mankai_workspace_list_rail_hides_page_chrome() ) {
		return '';
	}

	if ( '' === trim( $queued ) ) {
		$html = mankai_admin_portal_render_default_unified_chrome( $active_route, $fallback_title );
		if ( '' !== trim( (string) $masthead_tabs ) ) {
			$html = str_replace(
				'<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left"></div>',
				'<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">' . $masthead_tabs . '</div>',
				$html
			);
		}
		return mankai_admin_portal_maybe_inject_continuity_close( $html );
	}
	if ( false === strpos( $queued, 'data-cp-unified-chrome=' ) ) {
		$replaced = preg_replace(
			'/\b(id="cp-ap-context-command-bar")/',
			'data-cp-unified-chrome="1" $1',
			$queued,
			1
		);
		if ( is_string( $replaced ) && '' !== $replaced ) {
			$queued = $replaced;
		}
		$replaced = preg_replace(
			'/\b(class="cp-ap-context-command-bar)([^"]*)"/',
			'$1$2 cp-ap-context-command-bar--unified"',
			$queued,
			1
		);
		if ( is_string( $replaced ) && '' !== $replaced ) {
			$queued = $replaced;
		}
	}
	return mankai_admin_portal_maybe_inject_continuity_close( $queued );
}

/**
 * Put continuity Close in the header when the bar has no back/close yet.
 *
 * @param string $html Command bar HTML.
 * @return string
 */
function mankai_admin_portal_maybe_inject_continuity_close( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return $html;
	}
	if ( false !== strpos( $html, 'mankai-nav-back' ) || false !== strpos( $html, 'cp-ap-context-command-bar__back' ) ) {
		return $html;
	}
	if ( ! function_exists( 'mankai_admin_portal_get_continuity_context' ) ) {
		return $html;
	}
	$ctx = mankai_admin_portal_get_continuity_context();
	if ( ! is_array( $ctx ) || empty( $ctx['url'] ) ) {
		return $html;
	}
	if ( ! function_exists( 'mankai_admin_portal_echo_context_command_bar_back_link' ) ) {
		return $html;
	}
	ob_start();
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'     => (string) $ctx['url'],
			'variant' => 'close',
		)
	);
	$close = (string) ob_get_clean();
	if ( '' === $close ) {
		return $html;
	}
	$needle = '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left"></div>';
	if ( false === strpos( $html, $needle ) ) {
		return $html;
	}
	return str_replace(
		$needle,
		'<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">' . $close . '</div>',
		$html
	);
}

/**
 * Routes where the shell FAB is suppressed (builders / full-bleed tools).
 *
 * @param string|null $route_slug Raw mkportal route; defaults to current portal route.
 * @return bool
 */
function mankai_admin_portal_is_builder_route( $route_slug = null ) {
	if ( null === $route_slug ) {
		$route_slug = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	}
	$route_slug = trim( (string) $route_slug, '/' );
	$first      = $route_slug;
	$slash_pos  = strpos( $route_slug, '/' );
	if ( false !== $slash_pos ) {
		$first = substr( $route_slug, 0, $slash_pos );
	}
	$builder_routes = array( 'calendar', 'communications', 'filebase' );
	if ( in_array( $route_slug, $builder_routes, true ) || in_array( $first, $builder_routes, true ) ) {
		return true;
	}
	// Sessions / Clients / Quotes / Invoices / Print Shop workspace (master-detail): full-bleed like the inbox.
	// Sub-screens (payments, docs, updates, new-quote editor, …) are not workspace requests and keep the boxed rail.
	if ( in_array( $first, array( 'sessions', 'users', 'quotes', 'invoices', 'print-orders' ), true )
		&& function_exists( 'mankai_workspace_is_workspace_view_request' ) && mankai_workspace_is_workspace_view_request() ) {
		return true;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: only decides whether this screen is drawn full width; this function saves nothing.
	if ( 'forms' === $first && ! empty( $_GET['cp_edit_form'] ) ) {
		return true;
	}
	if ( 'workflows' === $first && ( ! empty( $_GET['cp_wf_edit'] ) || ! empty( $_GET['cp_wf_new'] ) ) ) {
		return true;
	}
	if ( 'email-customizer' === $first && ( ! empty( $_GET['ec_edit'] ) || ! empty( $_GET['ec_new'] ) ) ) {
		return true;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return false;
}

/**
 * Open scroll work-mode FLIP target wrapper (call right after opening #cp-ap-context-command-bar).
 *
 * Keeps `#cp-ap-action-sheet` outside this node so `position: fixed` on the sheet is not trapped by
 * temporary `transform` on the bar chrome (fixes a “floating” sheet fragment under the bar while scrolling).
 *
 * @return void
 */
function mankai_admin_portal_echo_context_command_bar_motion_root_open() {
	echo '<div class="cp-ap-context-command-bar__motion-root">';
}

/**
 * Close the motion root before outputting the mobile action sheet + work-mode scripts.
 *
 * @return void
 */
function mankai_admin_portal_echo_context_command_bar_motion_root_close() {
	echo '</div>';
}

/**
 * Canonical chevron for portal context command bar back controls.
 *
 * @return void
 */
function mankai_admin_portal_echo_context_command_bar_back_chevron() {
	echo '<span class="cp-ap-context-command-bar__back-chevron" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false"><path d="M15 18l-6-6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
}

/**
 * Echo the canonical close/back control for portal context command bars.
 *
 * Default is galleries-style Close (X + history.back via .cp-nav-back).
 * Pass variant `back` for hub “Back to dashboard” (chevron + caller labels).
 *
 * @param array $args { Close or back control arguments.
 *     @type string $url      Destination URL (history fallback).
 *     @type string $full     Full visible label (`back` variant only).
 *     @type string $short    Short/mobile label (`back` variant). Default "Back".
 *     @type string $label    Optional Close-sized label (`close` variant).
 *                            Defaults to Close. Do not pass `full` to change Close.
 *     @type string $aria     aria-label. Defaults to the visible Close label.
 *     @type string $class    Extra link classes (space-separated).
 *     @type string $variant  `close` (default) or `back`.
 * }
 * @return void
 */
function mankai_admin_portal_echo_context_command_bar_back_link( array $args ) {
	$a = wp_parse_args(
		$args,
		array(
			'url'     => '',
			'full'    => '',
			'short'   => __( 'Back', 'mankai-crm' ),
			'label'   => '',
			'aria'    => '',
			'class'   => '',
			'variant' => 'close',
		)
	);

	if ( '' === (string) $a['url'] ) {
		return;
	}

	$variant = ( 'back' === (string) $a['variant'] ) ? 'back' : 'close';
	$extra   = trim( (string) $a['class'] );

	if ( 'close' === $variant ) {
		$label = trim( (string) $a['label'] );
		if ( '' === $label ) {
			$label = __( 'Close', 'mankai-crm' );
		}
		$aria = trim( (string) $a['aria'] );
		if ( '' === $aria ) {
			$aria = $label;
		}
		$class = 'cp-ap-context-command-bar__item cp-nav-back';
		if ( '' !== $extra ) {
			$class .= ' ' . $extra;
		}
		echo '<a href="' . esc_url( $a['url'] ) . '" class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $aria ) . '">';
		echo '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>';
		echo '<span class="cp-ap-context-command-bar__label">' . esc_html( $label ) . '</span>';
		echo '</a>';
		return;
	}

	if ( '' === (string) $a['full'] ) {
		return;
	}

	$class = 'cp-ap-context-command-bar__back';
	if ( '' !== $extra ) {
		$class .= ' ' . $extra;
	}

	$aria = '' !== (string) $a['aria'] ? (string) $a['aria'] : (string) $a['full'];

	echo '<a href="' . esc_url( $a['url'] ) . '" class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $aria ) . '">';
	mankai_admin_portal_echo_context_command_bar_back_chevron();
	echo '<span class="cp-ap-context-command-bar__back-label">';
	echo '<span class="cp-ap-context-command-bar__back-text cp-ap-context-command-bar__back-text--full">' . esc_html( (string) $a['full'] ) . '</span>';
	echo '<span class="cp-ap-context-command-bar__back-text cp-ap-context-command-bar__back-text--short">' . esc_html( (string) $a['short'] ) . '</span>';
	echo '</span></a>';
}

/**
 * Queue a header Close + title bar for staff subpages (no in-page back row).
 *
 * @param string $close_url     Destination for Close.
 * @param string $heading       Center title.
 * @param string $shell_context `data-cp-shell-context` slug.
 * @param array  $args          Optional. replaces_nav (bool): cover the top navigation the
 *                              way editors do. class (string): extra bar classes.
 *                              left_label (string): Close-sized left control label.
 *                              Defaults to Close. right_html (string): trusted,
 *                              caller-built markup for the right column (e.g. a primary action).
 *                              heading_after (string): trusted, caller-built markup beside the
 *                              title (e.g. a pill with a status or a size).
 * @return bool True when the portal command bar was queued.
 */
function mankai_admin_portal_register_close_command_bar( $close_url, $heading = '', $shell_context = 'subpage', array $args = array() ) {
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return false;
	}
	$close_url = (string) $close_url;
	if ( '' === $close_url ) {
		return false;
	}
	$ctx = sanitize_key( (string) $shell_context );
	if ( '' === $ctx ) {
		$ctx = 'subpage';
	}
	$heading = trim( (string) $heading );

	$bar_classes = array( 'cp-ap-context-command-bar', 'cp-ap-context-command-bar--shell-dark', 'cp-ap-context-command-bar--has-mobile-action-sheet' );
	// top-nav.css keys the "cover the navigation" treatment off this class.
	if ( ! empty( $args['replaces_nav'] ) ) {
		$bar_classes[] = 'cp-ap-context-command-bar--replaces-nav';
	}
	if ( ! empty( $args['class'] ) ) {
		foreach ( preg_split( '/\s+/', trim( (string) $args['class'] ) ) as $extra_class ) {
			$extra_class = sanitize_html_class( $extra_class );
			if ( '' !== $extra_class ) {
				$bar_classes[] = $extra_class;
			}
		}
	}
	$right_html = isset( $args['right_html'] ) ? (string) $args['right_html'] : '';
	$left_label = isset( $args['left_label'] ) ? trim( (string) $args['left_label'] ) : '';
	ob_start();
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="' . esc_attr( implode( ' ', $bar_classes ) ) . '" id="cp-ap-context-command-bar" data-cp-shell-context="' . esc_attr( $ctx ) . '">';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_motion_root_open' ) ) {
		mankai_admin_portal_echo_context_command_bar_motion_root_open();
	}
	echo '<div class="cp-ap-context-command-bar__inner">';
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'     => $close_url,
			'variant' => 'close',
			'label'   => $left_label,
			'aria'    => $left_label,
		)
	);
	echo '</div>';
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	if ( '' !== $heading ) {
		echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $heading ) . '</span>';
	}
	echo isset( $args['heading_after'] ) ? (string) $args['heading_after'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-built markup.
	echo '</div>';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-built markup.
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">' . $right_html . '</div>';
	echo '</div>';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_motion_root_close' ) ) {
		mankai_admin_portal_echo_context_command_bar_motion_root_close();
	}
	echo '</div>';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	$command_bar = (string) ob_get_clean();
	mankai_admin_portal_set_context_command_bar( $command_bar );
	return true;
}

/**
 * Opening markup for hub shell filter panels (list-hub pattern: scrim + dialog sheet, h2 title, close control).
 * Close the body with {@see mankai_admin_portal_echo_shell_filters_dialog_end()} after inner filter markup.
 *
 * @param string $panel_id   Root element id (must match the filter button’s aria-controls).
 * @param string $title_id   Stable id for the h2 (sheet aria-labelledby).
 * @param string $title_text Translated dialog title.
 */
function mankai_admin_portal_echo_shell_filters_dialog_start( $panel_id, $title_id, $title_text ) {
	echo '<div id="' . esc_attr( $panel_id ) . '" class="cp-ap-shell-filters-dialog" hidden>';
	echo '<div class="cp-ap-shell-filters-dialog__scrim" tabindex="-1" aria-hidden="true"></div>';
	echo '<div class="cp-ap-shell-filters-dialog__sheet" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $title_id ) . '">';
	echo '<div class="cp-ap-shell-filters-dialog__head">';
	echo '<h2 id="' . esc_attr( $title_id ) . '" class="cp-ap-shell-filters-dialog__title">' . esc_html( $title_text ) . '</h2>';
	echo '<button type="button" class="cp-ap-shell-filters-dialog__close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>';
	echo '</div>';
	echo '<div class="cp-ap-shell-filters-dialog__body">';
}

/**
 * Closes {@see mankai_admin_portal_echo_shell_filters_dialog_start()} (body, sheet, root).
 */
function mankai_admin_portal_echo_shell_filters_dialog_end() {
	echo '</div></div></div>';
}

/**
 * Print the shell filter dialogs' script (assets/js/shell-filters-dialog.js), once per page: it binds every
 * .cp-ap-shell-filters-dialog to the button whose aria-controls names it (aria-expanded, scrim, close,
 * Escape, the body scroll lock at 900px and below, focus back to the button).
 *
 * @param string $toggle_button_id DOM id of the filter button (its aria-controls names the panel).
 * @param string $panel_id         DOM id of the .cp-ap-shell-filters-dialog root.
 */
function mankai_admin_portal_print_shell_filters_dialog_script( $toggle_button_id, $panel_id ) {
	unset( $toggle_button_id, $panel_id ); // The script finds each pair through aria-controls.
	mankai_portal_print_script_file( 'mankai-shell-filters-dialog', 'assets/js/shell-filters-dialog.js' );
}

/**
 * Single-line title for session / client archive shells + sr-only page heading.
 *
 * @param string $surface_title Archive screen name (e.g. “Action requests archive”).
 * @param string $entity_title  Session or client title.
 * @return string e.g. “Action requests archive Records for Acme Co”.
 */
function mankai_admin_portal_format_entity_archive_title_line( $surface_title, $entity_title ) {
	$ent  = trim( (string) $entity_title );
	$surf = trim( (string) $surface_title );
	if ( '' === $ent ) {
		$ent = __( '(Untitled)', 'mankai-crm' );
	}
	if ( '' === $surf ) {
		return $ent;
	}
	return sprintf(
		/* translators: 1: Archive screen name, 2: Session or client title */
		__( '%1$s Records for %2$s', 'mankai-crm' ),
		$surf,
		$ent
	);
}

/**
 * Queue shell command bar for session full-page archive tables (payments, updates).
 * Mirrors the session view bar chrome: back to entity view | centered identity | archive section links (existing routes only).
 *
 * @param array $args { Session archive command bar arguments.
 *     @type string $shell_context           `session-archive` (`data-cp-shell-context`).
 *     @type string $view_url                Back target (entity view URL).
 *     @type string $back_aria               aria-label for the back control.
 *     @type string $back_full               Visible back label (wide).
 *     @type string $back_short              Visible back label (narrow).
 *     @type string $entity_title            Session title (used with surface_title for the center line).
 *     @type string $surface_title           Archive screen name (e.g. payment history).
 *     @type string $archive_key             payments|updates.
 *     @type string $arch_payments_url       URL for payments archive.
 *     @type string $arch_updates_url        URL for updates archive.
 * }
 */
function mankai_admin_portal_register_entity_archive_shell_command_bar( array $args ) {
	if ( ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return;
	}

	$a = wp_parse_args(
		$args,
		array(
			'shell_context'     => '',
			'view_url'          => '',
			'back_aria'         => '',
			'back_full'         => '',
			'back_short'        => '',
			'entity_title'      => '',
			'surface_title'     => '',
			'archive_key'       => '',
			'arch_payments_url' => '',
			'arch_updates_url'  => '',
		)
	);

	$ctx = sanitize_key( (string) $a['shell_context'] );
	if ( 'session-archive' !== $ctx ) {
		return;
	}

	$view_url = (string) $a['view_url'];
	if ( '' === $view_url ) {
		return;
	}

	$key = sanitize_key( (string) $a['archive_key'] );

	$seg = array(
		'payments' => array(
			'url'   => (string) $a['arch_payments_url'],
			'label' => __( 'Payments', 'mankai-crm' ),
			'icon'  => 'money-alt',
		),
		'updates'  => array(
			'url'   => (string) $a['arch_updates_url'],
			'label' => __( 'Updates', 'mankai-crm' ),
			'icon'  => 'megaphone',
		),
	);

	ob_start();
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--entity-archive cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="' . esc_attr( $ctx ) . '">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'   => $view_url,
			'aria'  => (string) $a['back_aria'],
			'full'  => (string) $a['back_full'],
			'short' => (string) $a['back_short'],
		)
	);
	echo '</div>';

	$ent        = trim( (string) $a['entity_title'] );
	$surf       = trim( (string) $a['surface_title'] );
	$title_line = mankai_admin_portal_format_entity_archive_title_line( $surf, $ent );

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading cp-ap-context-command-bar__entity-archive-heading cp-ap-context-command-bar__entity-archive-heading--single" role="status">';
	echo '<span class="cp-ap-context-command-bar__entity-archive-title-line">' . esc_html( $title_line ) . '</span>';
	echo '</div>';

	$nav_label = __( 'Archive sections', 'mankai-crm' );
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	echo '<nav class="cp-fb-mode-switch cp-fb-mode-switch--shell cp-entity-archive-switch" role="tablist" aria-label="' . esc_attr( $nav_label ) . '">';
	foreach ( $seg as $sk => $sv ) {
		if ( '' === (string) ( $sv['url'] ?? '' ) ) {
			continue;
		}
		$is_current = ( $key === $sk );
		$lbl        = (string) ( $sv['label'] ?? '' );
		if ( $is_current ) {
			echo '<span class="cp-fb-mode-tab is-active" role="tab" aria-selected="true" aria-current="page">' . esc_html( $lbl ) . '</span>';
		} else {
			echo '<a href="' . esc_url( (string) $sv['url'] ) . '" class="cp-fb-mode-tab" role="tab" aria-selected="false">' . esc_html( $lbl ) . '</a>';
		}
	}
	echo '</nav>';
	echo '</div>';

	echo '</div>';

	mankai_admin_portal_echo_context_command_bar_motion_root_close();

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	echo '</div>';

	$command_bar = (string) ob_get_clean();
	mankai_admin_portal_set_context_command_bar( $command_bar );
}

/**
 * Queue shell command bar for client profile full-page archives (activity log, payment history).
 * Same chrome as the session archive bar: back to profile | title line | Activity / Payments tabs.
 *
 * @param array $args { Client archive command bar arguments.
 *     @type string $shell_context      Fixed `user-archive` (`data-cp-shell-context`).
 *     @type string $view_url           Client profile URL (back target).
 *     @type string $back_aria          aria-label for the back control.
 *     @type string $back_full          Visible back label (wide).
 *     @type string $back_short         Visible back label (narrow).
 *     @type string $entity_title       User display name (center line with surface title).
 *     @type string $surface_title      Archive screen title (e.g. Activity log archive).
 *     @type string $archive_key        activity|payments.
 *     @type string $arch_activity_url  URL for activity archive (same query shape as profile sidebar).
 *     @type string $arch_payments_url  URL for payment history archive.
 * }
 */
function mankai_admin_portal_register_user_archive_shell_command_bar( array $args ) {
	if ( ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return;
	}

	$a = wp_parse_args(
		$args,
		array(
			'shell_context'     => 'user-archive',
			'view_url'          => '',
			'back_aria'         => '',
			'back_full'         => '',
			'back_short'        => '',
			'entity_title'      => '',
			'surface_title'     => '',
			'archive_key'       => '',
			'arch_activity_url' => '',
			'arch_payments_url' => '',
		)
	);

	$ctx = sanitize_key( (string) $a['shell_context'] );
	if ( '' === $ctx || 'user-archive' !== $ctx ) {
		return;
	}

	$view_url = (string) $a['view_url'];
	if ( '' === $view_url ) {
		return;
	}

	$key = sanitize_key( (string) $a['archive_key'] );
	if ( ! in_array( $key, array( 'activity', 'payments' ), true ) ) {
		return;
	}

	$seg = array(
		'activity' => array(
			'url'   => (string) $a['arch_activity_url'],
			'label' => __( 'Activity', 'mankai-crm' ),
		),
		'payments' => array(
			'url'   => (string) $a['arch_payments_url'],
			'label' => __( 'Payments', 'mankai-crm' ),
		),
	);

	ob_start();
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--entity-archive cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="' . esc_attr( $ctx ) . '">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'   => $view_url,
			'aria'  => (string) $a['back_aria'],
			'full'  => (string) $a['back_full'],
			'short' => (string) $a['back_short'],
		)
	);
	echo '</div>';

	$ent        = trim( (string) $a['entity_title'] );
	$surf       = trim( (string) $a['surface_title'] );
	$title_line = mankai_admin_portal_format_entity_archive_title_line( $surf, $ent );

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading cp-ap-context-command-bar__entity-archive-heading cp-ap-context-command-bar__entity-archive-heading--single" role="status">';
	echo '<span class="cp-ap-context-command-bar__entity-archive-title-line">' . esc_html( $title_line ) . '</span>';
	echo '</div>';

	$nav_label = __( 'Archive sections', 'mankai-crm' );
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	echo '<nav class="cp-fb-mode-switch cp-fb-mode-switch--shell cp-entity-archive-switch" role="tablist" aria-label="' . esc_attr( $nav_label ) . '">';
	foreach ( $seg as $sk => $sv ) {
		if ( '' === (string) ( $sv['url'] ?? '' ) ) {
			continue;
		}
		$is_current = ( $key === $sk );
		$lbl        = (string) ( $sv['label'] ?? '' );
		if ( $is_current ) {
			echo '<span class="cp-fb-mode-tab is-active" role="tab" aria-selected="true" aria-current="page">' . esc_html( $lbl ) . '</span>';
		} else {
			echo '<a href="' . esc_url( (string) $sv['url'] ) . '" class="cp-fb-mode-tab" role="tab" aria-selected="false">' . esc_html( $lbl ) . '</a>';
		}
	}
	echo '</nav>';
	echo '</div>';

	echo '</div>';

	mankai_admin_portal_echo_context_command_bar_motion_root_close();

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	echo '</div>';

	$command_bar = (string) ob_get_clean();
	mankai_admin_portal_set_context_command_bar( $command_bar );
}

/**
 * Context slugs (`data-cp-shell-context`) that enable scroll “work mode” for the shell command bar.
 *
 * @return array<string, bool> Context slug => whether work mode is allowed.
 */
function mankai_admin_portal_get_context_command_bar_work_mode_contexts() {
	$defaults = array(
		'session-view'                              => true,
		'session-edit'                              => true,
		'session-add'                               => true,
		'session-type-add'                          => true,
		'session-type-edit'                         => true,
		'doc-template-editor'                       => true,
		'doc-templates-hub'                         => true,
		'user-profile'                              => true,
		'lead-profile'                              => true,
		'quick-emails'                              => true,
		'invoice-account-view'                      => true,
		'payment-records'                           => true,
		'expenses'                                  => true,
		'coupons'                                   => true,
		'gift-cards'                                => true,
		'forms-list'                                => true,
		'clients'                                   => true,
		'clients-list'                              => true,
		'user-archive'                              => true,
		'session-archive'                           => true,
		'session-types-list'                        => true,
		'galleries-list'                            => true,
		'gallery-edit'                              => true,
		'email-customizer-list'                     => true,
		'workflows-list'                            => true,
		'workflow-builder'                          => true,
		'form-builder'                              => true,
		'calendar'                                  => true,
		'portal-settings'                           => true,
		'website'                                   => true,
		'print-products'                            => true,
		'website-testimonials-edit'                 => true,
		'website-testimonials-list'                 => true,
		'website-blog-list'                         => true,
		'website-blog-edit'                         => true,
		'website-public-galleries-categories-edit'  => true,
		'website-session-offerings-categories-edit' => true,
		'website-public-galleries-list'             => true,
		'website-public-galleries-edit'             => true,
		'website-session-offerings-list'            => true,
		'website-session-offerings-edit'            => true,
	);

	/**
	 * Filters which shell contexts run the command-bar scroll work-mode script.
	 *
	 * @param array<string, bool> $defaults Context slug => enabled.
	 */
	return apply_filters( 'mankai_admin_portal_context_command_bar_work_mode_contexts', $defaults );
}

/**
 * Scroll “work mode” for #cp-ap-context-command-bar: past ~48px scroll adds shell + bar classes,
 * FLIP transition, and spacer height so content does not jump (matches session view bars,
 * hub lists such as sessions-list / session-types-list, session-type add/edit, and other allowlisted shell contexts).
 *
 * Call once after the bar markup that includes #cp-ap-context-command-bar-spacer. Safe when the bar
 * has no details dropdowns (empty NodeList).
 */
function mankai_admin_portal_echo_context_command_bar_work_mode_script() {
	mankai_portal_print_script_file( 'mankai-shell-command-bar', 'assets/js/shell-command-bar.js', array( 'cpShellCommandBar' => mankai_admin_portal_command_bar_script_data() ) );
}

/**
 * Detect whether this request should use the mobile render layer.
 *
 * A phone always gets the phone app: no link, remembered choice or URL opens the desktop CRM on
 * one (owner, 2026-09-25); wp_is_mobile() decides what a phone is. Anything else gets the desktop
 * CRM unless it chose the phone app (?cp_surface=mobile, remembered) and its viewport is
 * phone-sized: a tablet or the installed app. This function controls ONLY which PHP partial
 * renders - never business logic.
 *
 * Two signals, deliberately kept apart:
 *
 *  - `mankai_admin_surface` is a *measurement*. The shell script rewrites it from
 *    the viewport on every load, so it is never evidence of intent.
 *  - `mankai_admin_surface_pref` is a *choice*: a link carried ?cp_surface=mobile|desktop.
 *    It lasts for the browser session (?cp_surface=auto forgets it). A phone choice counts
 *    only while the measurement says phone-sized, so a desktop browser that once used the
 *    phone app (devtools device mode) is back on the desktop CRM when its window is wide.
 *
 * The measurement alone never selects the mobile surface, and nothing does without the phone app to draw it.
 * The swap exchanges the route's whole data-prep + render pair, not just the
 * layout, so letting a narrowed desktop window trigger it took entity editing
 * away from desktop users.
 *
 * @return bool
 */
function mankai_admin_portal_is_mobile_surface() {
	static $result = null;

	if ( mankai_admin_portal_request_is_mobile_ua() ) {
		$result = true;
		return $result;
	}

	if ( isset( $_GET['cp_surface'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the phone or desktop layout for this browser: the value is checked against mobile, desktop and auto below, nothing is saved or changed, and the screens keep their own staff checks.
		$surface = sanitize_key( wp_unslash( (string) $_GET['cp_surface'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same read, see above.
		if ( ( 'mobile' === $surface && mankai_admin_portal_mobile_surface_available() ) || 'desktop' === $surface ) {
			$result = ( 'mobile' === $surface );
			mankai_admin_portal_sync_surface_cookie( $surface );
			mankai_admin_portal_sync_surface_preference_cookie( $surface );
			return $result;
		}
		if ( 'auto' === $surface ) {
			// Explicit reset: forget the choice and fall through to detection.
			mankai_admin_portal_sync_surface_preference_cookie( '' );
		}
	}

	if ( null !== $result ) {
		return $result;
	}

	$pref            = isset( $_COOKIE['mankai_admin_surface_pref'] ) ? sanitize_key( wp_unslash( (string) $_COOKIE['mankai_admin_surface_pref'] ) ) : '';
	$measured_mobile = isset( $_COOKIE['mankai_admin_surface'] ) && 'mobile' === sanitize_key( wp_unslash( (string) $_COOKIE['mankai_admin_surface'] ) );
	$result          = ( 'mobile' === $pref && $measured_mobile && mankai_admin_portal_mobile_surface_available() );
	if ( ! isset( $_COOKIE['mankai_admin_surface'] ) ) {
		mankai_admin_portal_sync_surface_cookie( 'desktop' );
	}
	return $result;
}

/**
 * Whether the HTTP user-agent is a mobile device (WordPress core helper).
 * Used for Scope M gate decisions independently of ?cp_surface / cookie.
 *
 * @return bool
 */
function mankai_admin_portal_request_is_mobile_ua() {
	return function_exists( 'wp_is_mobile' ) && wp_is_mobile();
}

/**
 * Persist the resolved surface value to the cookie so subsequent requests
 * without ?cp_surface stay consistent.
 *
 * @param string $surface 'mobile' or 'desktop'.
 */
function mankai_admin_portal_sync_surface_cookie( $surface ) {
	$surface = sanitize_key( $surface );
	$current = isset( $_COOKIE['mankai_admin_surface'] ) ? sanitize_key( wp_unslash( (string) $_COOKIE['mankai_admin_surface'] ) ) : '';
	if ( $current === $surface ) {
		return;
	}
	if ( ! headers_sent() ) {
		mankai_portal_set_display_cookie( 'mankai_admin_surface', $surface, time() + DAY_IN_SECONDS );
	}
	$_COOKIE['mankai_admin_surface'] = $surface;
}

/**
 * Remember (or forget) a surface the user explicitly asked for.
 *
 * Written only when ?cp_surface names a surface, so ordinary anonymous or
 * cached traffic never triggers a Set-Cookie here. Session-scoped on purpose:
 * a surface chosen by URL lasts for this browser session, never longer.
 * ?cp_surface=auto clears it.
 *
 * @param string $surface 'mobile', 'desktop', or '' to forget the choice.
 * @return void
 */
function mankai_admin_portal_sync_surface_preference_cookie( $surface ) {
	$surface = sanitize_key( (string) $surface );
	if ( 'mobile' !== $surface && 'desktop' !== $surface ) {
		$surface = '';
	}
	$current = isset( $_COOKIE['mankai_admin_surface_pref'] ) ? sanitize_key( wp_unslash( (string) $_COOKIE['mankai_admin_surface_pref'] ) ) : '';
	if ( $current === $surface ) {
		return;
	}
	if ( ! headers_sent() ) {
		if ( '' === $surface ) {
			mankai_portal_set_display_cookie( 'mankai_admin_surface_pref', '', time() - DAY_IN_SECONDS );
		} else {
			mankai_portal_set_display_cookie( 'mankai_admin_surface_pref', $surface, 0 );
		}
	}
	if ( '' === $surface ) {
		unset( $_COOKIE['mankai_admin_surface_pref'] );
	} else {
		$_COOKIE['mankai_admin_surface_pref'] = $surface;
	}
}

/**
 * Renders the staff shell around a page's content HTML.
 *
 * @param string $content_html Page HTML placed in the content column.
 * @param string $active_route Active route slug.
 * @return string Full staff shell markup.
 */
function mankai_admin_portal_wrap( $content_html, $active_route = '' ) {
	$active_route = mankai_admin_portal_sanitize_active_route( $active_route );
	$user         = wp_get_current_user();
	$settings     = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();

	$shell      = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	$brand_text = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? mankai_portal_get_resolved_shell_brand_text( $shell )
		: sanitize_text_field( (string) ( $shell['brand_text'] ?? '' ) );
	$logo_url   = function_exists( 'mankai_portal_get_logo_for_background' )
		? mankai_portal_get_logo_for_background( 'light' )
		: esc_url( (string) ( $shell['logo_url'] ?? '' ) );

	$is_photographer = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );

	$portal_home   = mankai_admin_portal_url();
	$client_portal = function_exists( 'mankai_portal_get_portal_route_url' )
		? mankai_portal_get_portal_route_url( 'dashboard' )
		: home_url( '/' );
	$wp_admin_url  = admin_url( 'admin.php?page=cp-ledger-portal' );
	$logout_url    = wp_logout_url( $portal_home );

	$display_name = sanitize_text_field( (string) ( $user->display_name ?? '' ) );
	$user_email   = sanitize_email( (string) ( $user->user_email ?? '' ) );

	$style_vars = mankai_admin_portal_get_shell_css_vars( $settings );

	// Masthead (navigation redesign): the header grows an adaptive second row
	// of workspace views. Row markup renders as a fixed sibling directly under
	// the header; the shell class drives the --cpa-header-height derivation.
	// One masthead for the shell and the browser-drawn app's frame (workspace-tabs.php).
	$masthead       = function_exists( 'mankai_admin_portal_masthead' ) ? mankai_admin_portal_masthead( $active_route ) : null;
	$masthead_tabs  = function_exists( 'mankai_admin_portal_masthead_tabs_html' ) ? mankai_admin_portal_masthead_tabs_html( $masthead ) : '';
	$masthead_label = is_array( $masthead ) ? (string) $masthead['label'] : '';

	$out            = '';
	$shell_classes  = 'cp-admin-portal-shell cp-admin-portal-shell--unified-chrome' . ( '' !== $masthead_tabs ? ' cp-admin-portal-shell--with-masthead-tabs' : '' );
	$no_page_chrome = (
		'' === (string) $active_route
		|| 'dashboard' === (string) $active_route
		|| 'conversations' === (string) $active_route
		|| 0 === strpos( (string) $active_route, 'conversations/' )
		|| (
			'sessions' === (string) $active_route
			&& function_exists( 'mankai_workspace_sessions_hides_page_chrome' )
			&& mankai_workspace_sessions_hides_page_chrome()
		)
		|| (
			'users' === (string) $active_route
			&& function_exists( 'mankai_workspace_clients_hides_page_chrome' )
			&& mankai_workspace_clients_hides_page_chrome()
		)
		|| (
			in_array( (string) $active_route, array( 'quotes', 'invoices', 'print-orders' ), true )
			&& function_exists( 'mankai_workspace_list_rail_hides_page_chrome' )
			&& mankai_workspace_list_rail_hides_page_chrome()
		)
	);
	if ( $no_page_chrome ) {
		$shell_classes .= ' cp-admin-portal-shell--no-page-chrome';
	}
	if ( function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' ) && mankai_admin_portal_is_workspace_switcher_ui_enabled() ) {
		$shell_classes .= ' cp-admin-portal-shell--workspace-switcher cp-admin-portal-shell--top-nav';
		if ( function_exists( 'mankai_admin_portal_is_settings_layout_route' ) && mankai_admin_portal_is_settings_layout_route( $active_route ) ) {
			$shell_classes .= ' cp-admin-portal-shell--settings-layout';
		}
	}
	$out .= '<div class="' . esc_attr( $shell_classes ) . '" style="' . esc_attr( $style_vars ) . '">';

	if ( function_exists( 'mankai_portal_render_mankai_loader_html' ) ) {
		$out .= mankai_portal_render_mankai_loader_html();
	}

	// A11Y-001: keyboard users can bypass the shell chrome. Target is the
	// <main> landmark below (tabindex="-1" so focus() lands reliably).
	$out .= '<a class="cp-skip-link" href="#cp-admin-main">' . esc_html__( 'Skip to main content', 'mankai-crm' ) . '</a>';

	$out .= mankai_admin_portal_render_header(
		$brand_text,
		$logo_url,
		'',
		'',
		$portal_home,
		$client_portal,
		$wp_admin_url,
		$logout_url,
		$display_name,
		$user_email,
		$user,
		$active_route,
		$is_photographer,
		$masthead_label,
		$masthead_tabs
	);

	if ( function_exists( 'mankai_admin_portal_render_wp_rail_bar_html' ) ) {
		$out .= mankai_admin_portal_render_wp_rail_bar_html();
	}

	$out .= '<div class="cp-admin-portal-breadcrumb-slot" data-cp-shell-breadcrumb-slot aria-hidden="true"></div>';

	$out .= '<div id="cp-portal-toast-host" class="cp-portal-toast-host"></div>';

	$out .= '<div class="cp-admin-portal-body">';

	$out .= mankai_admin_portal_render_sidebar( $active_route, $is_photographer, $brand_text, $logo_url, $portal_home );

	if ( function_exists( 'mankai_admin_portal_render_settings_panel_html' ) ) {
		$out .= mankai_admin_portal_render_settings_panel_html( $active_route );
	}
	if ( function_exists( 'mankai_admin_portal_render_website_settings_panel_html' ) ) {
		$out .= mankai_admin_portal_render_website_settings_panel_html( $active_route );
	}
	if ( function_exists( 'mankai_admin_portal_render_account_panel_html' ) ) {
		$out .= mankai_admin_portal_render_account_panel_html();
	}

	$queued_ctx_bar = mankai_admin_portal_take_context_command_bar();
	$ctx_bar        = apply_filters( 'mankai_admin_portal_context_command_bar_html', $queued_ctx_bar, $active_route );
	$chrome_title   = ( '' !== (string) $masthead_label ) ? (string) $masthead_label : '';
	$ctx_bar        = function_exists( 'mankai_app_mounted_route' ) && '' !== mankai_app_mounted_route() ? '' : mankai_admin_portal_ensure_unified_chrome_html( $ctx_bar, $active_route, $chrome_title, $masthead_tabs ); // A browser-drawn route draws its own bar (src/app/page.php).

	/* A11Y-001: the content column is the page's single <main> landmark. */
	$out .= '<main id="cp-admin-main" class="cp-admin-portal-content" tabindex="-1"' . ( function_exists( 'mankai_app_mount_attrs' ) ? mankai_app_mount_attrs() : '' ) . '>';
	$out .= $ctx_bar;
	if ( function_exists( 'mankai_admin_portal_render_continuity_chip_html' ) ) {
		$out .= mankai_admin_portal_render_continuity_chip_html();
	}
	$out .= '<div class="cp-admin-wrap">';
	$out .= $content_html;
	$out .= '</div>';
	$out .= '</main>';

	$out .= '</div>';

	$out .= mankai_admin_portal_render_bottom_dock( $active_route, $is_photographer, $user, $display_name, $user_email );
	$out .= '<div class="cp-admin-portal-backdrop" id="cp-admin-portal-backdrop"></div>';

	if ( function_exists( 'mankai_admin_portal_render_minibrain_overlay' ) ) {
		$out .= mankai_admin_portal_render_minibrain_overlay();
	}

	// The quick-create dialogs of the header New menu (src/shell/shell-quick-create.php).
	$out .= mankai_admin_portal_shell_quick_create_html( (string) $active_route, $is_photographer );

	$out .= '</div>';

	$out .= mankai_admin_portal_get_shell_script();

	return $out;
}

/**
 * Builds the shell CSS custom properties from portal settings.
 *
 * @param array $settings Portal foundation settings.
 * @return string Semicolon-separated CSS custom property declarations.
 */
function mankai_admin_portal_get_shell_css_vars( $settings ) {
	$colors = is_array( $settings['theme']['colors'] ?? null ) ? $settings['theme']['colors'] : array();
	$theme  = is_array( $settings['theme'] ?? null ) ? $settings['theme'] : array();
	$sizing = is_array( $theme['shell_sizing'] ?? null ) ? $theme['shell_sizing'] : array();
	/* Expanded width only - actual --cpa-sidebar-width is set in CSS so collapse can override (inline would win over .cp-admin-portal-shell--sidebar-collapsed). */
	$sidebar_expanded_px = max( 180, min( 420, absint( $sizing['sidebar_width'] ?? 260 ) ) );

	$vars = array(
		'--cpa-sidebar-expanded-width' => $sidebar_expanded_px . 'px',
		/* Single content-column chrome (header + action bar merged). Top-nav uses 60px. */
		'--cpa-chrome-height'          => ( function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' ) && mankai_admin_portal_is_workspace_switcher_ui_enabled() ) ? '60px' : '56px',
		'--cpa-header-height'          => ( function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' ) && mankai_admin_portal_is_workspace_switcher_ui_enabled() ) ? '60px' : '56px',
		'--cp-ap-cmd-bar-height'       => ( function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' ) && mankai_admin_portal_is_workspace_switcher_ui_enabled() ) ? '60px' : '56px',
		'--cpa-bg'                     => '#ffffff',
		'--cpa-sidebar-bg'             => '#0a0a0a',
		'--cpa-sidebar-text'           => 'rgba(255,255,255,.75)',
		'--cpa-sidebar-active'         => '#ffffff',
		/* Charcoal a step lighter than left-nav `#0a0a0a` — related, but clearly lifted. */
		'--cpa-header-bg'              => '#1a1a1a',
		'--cpa-header-border'          => 'rgba(255,255,255,0.09)',
		'--cpa-header-fg'              => '#ffffff',
		'--cpa-header-muted'           => 'rgba(255,255,255,0.72)',
	);

	$accent               = (string) sanitize_hex_color( $colors['link'] ?? '' );
	$accent               = '' !== $accent ? $accent : (string) sanitize_hex_color( $colors['button_primary_bg'] ?? '' );
	$accent               = '' !== $accent ? $accent : '#2563eb';
	$vars['--cpa-accent'] = $accent;

	$parts = array();
	foreach ( $vars as $k => $v ) {
		$parts[] = $k . ':' . $v;
	}
	return implode( ';', $parts );
}

/**
 * Human-readable title for the current portal route (header left anchor).
 *
 * @param string $active_route Sanitized route slug ('' === dashboard).
 * @return string
 */
function mankai_admin_portal_get_route_title( $active_route ) {
	$active_route = mankai_admin_portal_sanitize_active_route( $active_route );

	$map = array(
		''                               => __( 'Overview', 'mankai-crm' ),
		'dashboard'                      => __( 'Overview', 'mankai-crm' ),
		'sessions'                       => __( 'Sessions', 'mankai-crm' ),
		'session-types'                  => __( 'Session Types', 'mankai-crm' ),
		'session-type-categories'        => __( 'Categories', 'mankai-crm' ),
		'session-type-archive'           => __( 'Archive', 'mankai-crm' ),
		'session-group'                  => __( 'Session group', 'mankai-crm' ),
		'users'                          => __( 'Clients', 'mankai-crm' ),
		'leads'                          => __( 'Leads', 'mankai-crm' ),
		'communications'                 => __( 'Messages', 'mankai-crm' ),
		'quick-emails'                   => __( 'Quick Responses', 'mankai-crm' ),
		'comm-settings'                  => __( 'Communication Settings', 'mankai-crm' ),
		'conversations-archive'          => __( 'Archived chats', 'mankai-crm' ),
		'calendar'                       => __( 'Calendar', 'mankai-crm' ),
		'appointments'                   => __( 'Appointments', 'mankai-crm' ),
		'quotes'                         => __( 'Quotes', 'mankai-crm' ),
		'invoices'                       => __( 'Invoices', 'mankai-crm' ),
		'print-orders'                   => __( 'Print Shop', 'mankai-crm' ),
		'print-products'                 => __( 'Products & Pricing', 'mankai-crm' ),
		'print-products-edit'            => __( 'Edit print shop', 'mankai-crm' ),
		'payment-records'                => __( 'Payment Records', 'mankai-crm' ),
		'expenses'                       => __( 'Expense Records', 'mankai-crm' ),
		'bookkeeping'                    => __( 'Bookkeeping', 'mankai-crm' ),
		'billing-status'                 => __( 'Billing', 'mankai-crm' ),
		'coupons'                        => __( 'Coupons', 'mankai-crm' ),
		'gift-cards'                     => __( 'Gift Cards', 'mankai-crm' ),
		'galleries'                      => __( 'Galleries', 'mankai-crm' ),
		'appointment-types'              => __( 'Appointment Types', 'mankai-crm' ),
		'forms'                          => __( 'Forms', 'mankai-crm' ),
		'workflows'                      => __( 'Workflows', 'mankai-crm' ),
		'email-customizer'               => __( 'Email Customizer', 'mankai-crm' ),
		'studio-storage'                 => __( 'Files', 'mankai-crm' ),
		'doc-templates'                  => __( 'Documents', 'mankai-crm' ),
		'website-testimonials'           => __( 'Testimonials', 'mankai-crm' ),
		'website-testimonial-incentives' => __( 'Testimonial incentives', 'mankai-crm' ),
		'website-blog'                   => __( 'Blog Posts', 'mankai-crm' ),
		'website-public-galleries'       => __( 'Portfolio', 'mankai-crm' ),
		'website'                        => __( 'Website', 'mankai-crm' ),
		'settings'                       => __( 'Settings', 'mankai-crm' ),
		'system-health'                  => __( 'System Health', 'mankai-crm' ),
		'filebase'                       => __( 'Media Library', 'mankai-crm' ),
		'help-center'                    => __( 'Help & Docs', 'mankai-crm' ),
	);
	// Routes added through mankai_admin_portal_route_map name themselves here.
	$map = (array) apply_filters( 'mankai_admin_portal_route_titles', $map );
	if ( isset( $map[ $active_route ] ) ) {
		return $map[ $active_route ];
	}

	// Fallback: derive a readable title from the slug's first segment.
	$first = explode( '/', $active_route );
	$first = isset( $first[0] ) ? $first[0] : '';
	if ( '' === $first ) {
		return __( 'Overview', 'mankai-crm' );
	}
	return ucwords( str_replace( array( '-', '_' ), ' ', $first ) );
}

/**
 * Command-palette search trigger button markup (sidebar dock).
 *
 * @param string $extra_class Optional extra class names.
 * @param string $workspace   Unused. Kept for call-site compatibility.
 * @param bool   $icon_only   Magnifying glass alone — no label, no ⌘K hint.
 * @return string
 */
function mankai_admin_portal_render_search_trigger_html( $extra_class = '', $workspace = '', $icon_only = false ) {
	unset( $workspace );
	$class = 'cp-admin-portal-search-trigger';
	$extra = trim( (string) $extra_class );
	if ( '' !== $extra ) {
		$class .= ' ' . $extra;
	}
	if ( $icon_only ) {
		$class .= ' cp-admin-portal-search-trigger--icon';
	}

	$label = __( 'Search anything', 'mankai-crm' );

	$html  = '<button type="button" class="' . esc_attr( $class ) . '" id="cp-portal-search-trigger" data-cp-open-command-palette="1"';
	$html .= ' aria-haspopup="dialog" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">';
	$html .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></span>';
	if ( $icon_only ) {
		$html .= '<span class="screen-reader-text">' . esc_html( $label ) . '</span>';
	} else {
		$html .= '<span class="cp-admin-portal-search-trigger__text">' . esc_html( $label ) . '</span>';
	}
	$html .= '</button>';

	return $html;
}

/**
 * Renders the staff portal header, including the page title and account menu.
 *
 * @param string  $brand_text          Portal brand label. Unused.
 * @param string  $logo_url            Logo URL. Unused.
 * @param string  $mode_label          Portal mode label. Unused.
 * @param string  $mode_class          Portal mode class. Unused.
 * @param string  $portal_home         Staff portal home URL. Unused.
 * @param string  $client_portal       Client portal URL for the account menu.
 * @param string  $wp_admin_url        WordPress admin URL. Unused.
 * @param string  $logout_url          Logout URL for the account menu.
 * @param string  $display_name        Current user's display name.
 * @param string  $user_email          Current user's email address.
 * @param WP_User $user                Current user, used for the account menu.
 * @param string  $active_route        Active route slug.
 * @param bool    $is_photographer     Whether the Sessions module is on. Unused.
 * @param string  $masthead_label      Workspace title shown instead of the route title.
 * @param string  $masthead_tabs_html  Workspace view tabs HTML for the header lead.
 * @return string Header markup.
 */
function mankai_admin_portal_render_header(
	$brand_text,
	$logo_url,
	$mode_label,
	$mode_class,
	$portal_home,
	$client_portal,
	$wp_admin_url,
	$logout_url,
	$display_name,
	$user_email,
	$user,
	$active_route = '',
	$is_photographer = false,
	$masthead_label = '',
	$masthead_tabs_html = ''
) {
	$active_route      = mankai_admin_portal_sanitize_active_route( $active_route );
	$has_masthead_tabs = ( '' !== (string) $masthead_tabs_html );
	// Masthead: when the route belongs to a workspace with local views, the
	// header title names the workspace (Sessions, Galleries, Finance…) and
	// the view tabs answer "which view". Otherwise the route title, as ever.
	$page_title  = ( '' !== (string) $masthead_label ) ? (string) $masthead_label : mankai_admin_portal_get_route_title( $active_route );
	$switcher_on = function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		&& mankai_admin_portal_is_workspace_switcher_ui_enabled();

	$html = '<header class="cp-admin-portal-header' . ( $has_masthead_tabs ? ' cp-admin-portal-header--with-tabs' : '' ) . ' cp-admin-portal-header--search-in-nav">';

	$html .= '<div class="cp-admin-portal-header__desktop-tray cp-desktop-only">';

	$html .= '<div class="cp-admin-portal-header__lead">';
	$html .= '<span class="cp-admin-portal-header__page-title">' . esc_html( $page_title ) . '</span>';
	// Masthead: workspace view tabs sit inline in the header's left cluster
	// (one row) rather than as a stacked second bar.
	if ( $has_masthead_tabs ) {
		$html .= $masthead_tabs_html;
	}
	$html .= '</div>';

	$html .= '<div class="cp-admin-portal-header__right">';
	$html .= '<div class="cp-admin-portal-header__actions">';
	// Global New removed — page-level New lives in unified chrome (right slot).
	// Mini Brain lives in the sidebar dock when workspace switcher UI is on.
	if ( ! $switcher_on && function_exists( 'mankai_admin_portal_render_minibrain_trigger_button' ) ) {
		$html .= mankai_admin_portal_render_minibrain_trigger_button( 'header' );
	}

	// Account menu lives in the sidebar dock when workspace switcher UI is on.
	if ( ! $switcher_on && $user instanceof WP_User ) {
		$html .= '<div class="cp-admin-portal-profile" data-ap-profile>';
		$html .= '<button type="button" class="cp-admin-portal-profile__trigger" data-ap-profile-toggle aria-expanded="false" aria-label="' . esc_attr__( 'Account menu', 'mankai-crm' ) . '">';
		$html .= '<span class="cp-admin-portal-avatar">' . ( function_exists( 'mankai_ui_person_avatar' ) ? mankai_ui_person_avatar( $user->ID, $user->display_name, 'sm' ) : '' ) . '</span>';
		$html .= '<span class="cp-admin-portal-profile__name">' . esc_html( $display_name ? $display_name : __( 'Admin', 'mankai-crm' ) ) . '</span>';
		$html .= '<span class="cp-admin-portal-profile__caret"><svg viewBox="0 0 24 24" width="14" height="14"><polyline points="6 9 12 15 18 9" fill="none" stroke="currentColor" stroke-width="2"/></svg></span>';
		$html .= '</button>';
		$html .= '<div class="cp-admin-portal-profile__menu" data-ap-profile-menu hidden>';
		$html .= '<div class="cp-admin-portal-profile__identity">';
		$html .= '<span class="cp-admin-portal-avatar cp-admin-portal-avatar--lg">' . ( function_exists( 'mankai_ui_person_avatar' ) ? mankai_ui_person_avatar( $user->ID, $user->display_name, 'lg' ) : '' ) . '</span>';
		$html .= '<div>';
		$html .= '<div class="cp-admin-portal-profile__display">' . esc_html( $display_name ? $display_name : __( 'Admin', 'mankai-crm' ) ) . '</div>';
		if ( $user_email ) {
			$html .= '<div class="cp-admin-portal-profile__email">' . esc_html( $user_email ) . '</div>';
		}
		$html .= '</div>';
		$html .= '</div>';
		$html .= '<a class="cp-admin-portal-profile__link" href="' . esc_url( $client_portal ) . '" target="_blank" rel="noopener noreferrer"><span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></span> ' . esc_html__( 'Client view', 'mankai-crm' ) . ' <span class="screen-reader-text">' . esc_html__( '(opens in a new tab)', 'mankai-crm' ) . '</span></a>';
		$html .= '<a class="cp-admin-portal-profile__link" href="' . esc_url( mankai_admin_portal_url( 'account-settings' ) ) . '" data-cp-side-panel-trigger="account" aria-controls="cp-account-panel" aria-expanded="false"><span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span> ' . esc_html__( 'Account', 'mankai-crm' ) . '</a>';
		$html .= '<a class="cp-admin-portal-profile__link" href="' . esc_url( mankai_admin_portal_url( 'settings' ) ) . '"><span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg></span> ' . esc_html__( 'Settings', 'mankai-crm' ) . '</a>';
		$html .= '<a class="cp-admin-portal-profile__link cp-admin-portal-profile__link--danger" href="' . esc_url( $logout_url ) . '"><span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg></span> ' . esc_html__( 'Log out', 'mankai-crm' ) . '</a>';
		$html .= '</div>';
		$html .= '</div>';
	}

	$html .= '</div>'; /* .cp-admin-portal-header__actions */
	$html .= '</div>';
	$html .= '</div>'; /* .cp-admin-portal-header__desktop-tray */
	$html .= '</header>';

	return $html;
}

/**
 * Map sub-routes to a parent for mobile nav active highlighting.
 *
 * @param string $active_route Raw route slug from mkportal.
 * @return string
 */
function mankai_admin_portal_normalize_mobile_active_route( $active_route ) {
	$active_route = mankai_admin_portal_sanitize_active_route( $active_route );
	$map          = array(
		'quick-emails'                         => 'communications',
		'comm-settings'                        => 'communications',
		// Finance (mobile strip lands on quotes) absorbs all money sub-routes.
		'billing-status'                       => 'quotes',
		'payment-records'                      => 'quotes',
		'expenses'                             => 'quotes',
		'invoices'                             => 'quotes',
		'coupons'                              => 'quotes',
		'gift-cards'                           => 'quotes',
		'leads'                                => 'users',
		'session-type-categories'              => 'session-types',
		'session-type-archive'                 => 'session-types',
		// Website absorbs the old Content group.
		'website-testimonials'                 => 'website',
		'website-testimonial-incentives'       => 'website',
		'website-blog'                         => 'website',
		'website-blog-categories'              => 'website',
		'website-blog-archives'                => 'website',
		'website-public-galleries-categories'  => 'website',
		'website-public-galleries-archives'    => 'website',
		'website-public-galleries'             => 'website',
		'website-session-offerings'            => 'website',
		'website-session-offerings-categories' => 'website',
		'website-session-offerings-archives'   => 'website',
		'theme-wp-admin'                       => 'website',
		// Automations workspace lands on workflows.
		'forms'                                => 'workflows',
		'email-customizer'                     => 'workflows',
		'doc-templates'                        => 'workflows',
		'system-health'                        => 'settings',
	);
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' ) ) {
		$map['print-orders']        = 'galleries';
		$map['print-products']      = 'galleries';
		$map['print-products-edit'] = 'galleries';
	} else {
		$map['print-orders']        = 'quotes';
		$map['print-products']      = 'quotes';
		$map['print-products-edit'] = 'quotes';
	}
	$map['appointment-types'] = 'settings';
	$map                      = (array) apply_filters( 'mankai_admin_portal_mobile_active_routes', $map );
	return isset( $map[ $active_route ] ) ? $map[ $active_route ] : $active_route;
}

/**
 * The number on the Messages badges (the bottom bar, the phone navigation): conversations that need the
 * studio's reply, which is exactly the rows the Messages list's Needs Reply tab shows.
 *
 * It used to count unread client messages, so it kept numbering threads that were already answered
 * (Waiting on Client) or closed. Those never count now. mankai_conv_staff_needs_reply_count() is the tab's
 * own count, so the badge cannot disagree with the list.
 *
 * @return int Never negative. 0 for a signed-out visitor or when the conversations module is absent.
 */
function mankai_admin_portal_messages_badge_count() {
	if ( ! function_exists( 'mankai_conv_staff_needs_reply_count' ) || ! function_exists( 'mankai_conv_user_is_staff' ) || ! mankai_conv_user_is_staff() ) {
		return 0;
	}
	return max( 0, (int) mankai_conv_staff_needs_reply_count() );
}

/**
 * Flat mobile nav: Dashboard, Sessions (+Galleries), Clients, Inbox,
 * Calendar, Finance. Mirrors the sidebar's daily-work group plus Finance.
 *
 * @param bool $is_photographer Whether the Sessions module is on.
 * @return array<int, array{label:string,route:string,icon:string,url:string,raw_label?:bool}>
 */
function mankai_admin_portal_get_mobile_nav_items( $is_photographer ) {
	$route_map = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	$icon      = function_exists( 'mankai_admin_portal_get_nav_icon_set' ) ? mankai_admin_portal_get_nav_icon_set() : array();

	$items   = array();
	$items[] = array(
		'label' => __( 'Dashboard', 'mankai-crm' ),
		'route' => '',
		'icon'  => isset( $icon['home'] ) ? $icon['home'] : 'svg:<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-4 0v-6a1 1 0 011-1h2a1 1 0 011 1v6m-6 0h6"/>',
	);
	if ( $is_photographer ) {
		$items[] = array(
			'label' => __( 'Sessions', 'mankai-crm' ),
			'route' => 'sessions',
			'icon'  => isset( $icon['sessions'] ) ? $icon['sessions'] : 'svg:<path d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="3"/>',
		);
		if ( isset( $route_map['galleries'] ) ) {
			$items[] = array(
				'label' => __( 'Galleries', 'mankai-crm' ),
				'route' => 'galleries',
				'icon'  => isset( $icon['gallery'] ) ? $icon['gallery'] : 'svg:<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
			);
		}
	}
	$items[]     = array(
		'label' => __( 'Clients', 'mankai-crm' ),
		'route' => 'users',
		'icon'  => isset( $icon['clients'] ) ? $icon['clients'] : 'svg:<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>',
	);
	$inbox_label = __( 'Messages', 'mankai-crm' );
	$comm_unread = (int) mankai_admin_portal_messages_badge_count();
	if ( $comm_unread > 0 ) {
		$inbox_label .= ' <span class="cp-admin-portal-mobile-nav__badge">' . absint( $comm_unread ) . '</span>';
	}
	$items[] = array(
		'label'     => $inbox_label,
		'route'     => 'communications',
		'icon'      => isset( $icon['messages'] ) ? $icon['messages'] : 'svg:<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>',
		'raw_label' => true,
	);
	$items[] = array(
		'label' => __( 'Calendar', 'mankai-crm' ),
		'route' => 'calendar',
		'icon'  => isset( $icon['calendar'] ) ? $icon['calendar'] : 'svg:<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
	);
	$items[] = array(
		'label' => __( 'Finance', 'mankai-crm' ),
		'route' => 'quotes',
		'icon'  => isset( $icon['finance'] ) ? $icon['finance'] : 'svg:<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
	);
	foreach ( $items as &$it ) {
		$url_args  = ( ! empty( $it['url_args'] ) && is_array( $it['url_args'] ) ) ? $it['url_args'] : array();
		$it['url'] = mankai_admin_portal_url( $it['route'], $url_args );
	}
	unset( $it );
	return $items;
}

/**
 * Echo “Back to dashboard” for primary MkPortal hub shells (mobile only - paired with `.cp-ap-hub-back-to-dashboard-wrap` in CSS).
 *
 * @return void
 */
function mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link() {
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return;
	}
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE ) {
		return;
	}
	$url  = esc_url( mankai_admin_portal_url() );
	$back = esc_html__( 'Back', 'mankai-crm' );
	$full = esc_html__( 'Back to dashboard', 'mankai-crm' );
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'     => $url,
			'aria'    => __( 'Back to dashboard', 'mankai-crm' ),
			'full'    => $full,
			'short'   => $back,
			'class'   => 'cp-ap-hub-back-to-dashboard',
			'variant' => 'back',
		)
	);
}

/**
 * Bottom dock link targets (tablet/phone): Home, Sessions, Clients, Inbox, Calendar.
 *
 * @param bool $is_photographer Whether the Sessions module is on.
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_get_dock_nav_items( $is_photographer ) {
	$icon    = function_exists( 'mankai_admin_portal_get_nav_icon_set' ) ? mankai_admin_portal_get_nav_icon_set() : array();
	$items   = array();
	$items[] = array(
		'label' => __( 'Home', 'mankai-crm' ),
		'route' => '',
		'icon'  => isset( $icon['home'] ) ? $icon['home'] : 'svg:<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-4 0v-6a1 1 0 011-1h2a1 1 0 011 1v6m-6 0h6"/>',
	);
	if ( $is_photographer ) {
		$items[] = array(
			'label' => __( 'Sessions', 'mankai-crm' ),
			'route' => 'sessions',
			'icon'  => isset( $icon['sessions'] ) ? $icon['sessions'] : 'svg:<path d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="3"/>',
		);
	}
	$comm_unread = (int) mankai_admin_portal_messages_badge_count();
	$items[]     = array(
		'label'      => __( 'Messages', 'mankai-crm' ),
		'route'      => 'communications',
		'icon'       => isset( $icon['messages'] ) ? $icon['messages'] : 'svg:<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>',
		'dock_badge' => $comm_unread,
	);
	$items[]     = array(
		'label' => __( 'Calendar', 'mankai-crm' ),
		'route' => 'calendar',
		'icon'  => isset( $icon['calendar'] ) ? $icon['calendar'] : 'svg:<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
	);

	// In the phone app every tab stays in it, like the Clients tab: a tablet or an installed app isn't a phone to wp_is_mobile().
	$in_app = function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface();
	foreach ( $items as &$it ) {
		$url_args  = ( ! empty( $it['url_args'] ) && is_array( $it['url_args'] ) ) ? $it['url_args'] : array();
		$it['url'] = mankai_admin_portal_url( $it['route'], $in_app ? $url_args + array( 'cp_surface' => 'mobile' ) : $url_args );
	}
	unset( $it );

	return apply_filters( 'mankai_admin_portal_dock_nav_items', $items, $is_photographer );
}

/**
 * Remove link wrappers from avatar HTML so markup stays valid inside <button> (some themes/plugins wrap get_avatar in <a>).
 *
 * @param string $html Avatar HTML from get_avatar().
 * @return string
 */
function mankai_admin_portal_strip_avatar_link_wrappers( $html ) {
	$html = (string) $html;
	$prev = null;
	while ( $html !== $prev ) {
		$prev = $html;
		$html = preg_replace( '/<a\b[^>]*>(.*?)<\/a>/is', '$1', $html );
	}
	return $html;
}

/**
 * Fixed bottom bar for /mkportal on small screens: Home, Sessions, Messages, Calendar. The phone app prints its
 * own (mankai_mobile_render_dock()).
 *
 * @param string  $active_route     Route used to mark the active dock item.
 * @param bool    $is_photographer  Whether the Sessions module is on.
 * @param WP_User $user             Current user. Unused.
 * @param string  $display_name     Display name. Unused.
 * @param string  $user_email       User email. Unused.
 * @return string
 */
function mankai_admin_portal_render_bottom_dock( $active_route, $is_photographer, $user, $display_name, $user_email ) {
	unset( $user, $display_name, $user_email );
	if ( function_exists( 'mankai_mobile_render_dock' ) && function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return mankai_mobile_render_dock( $active_route, $is_photographer ); // The phone app's own bar: Home, Sessions, Messages, Calendar, More (src/mobile/dock.php).
	}
	$nav_active = mankai_admin_portal_normalize_mobile_active_route( $active_route );
	$items      = mankai_admin_portal_get_dock_nav_items( $is_photographer );

	$html  = '<nav class="cp-admin-portal-dock" aria-label="' . esc_attr__( 'Primary navigation', 'mankai-crm' ) . '">';
	$html .= '<div class="cp-admin-portal-dock__inner">';

	foreach ( $items as $it ) {
		$m_route  = (string) ( $it['route'] ?? '' );
		$m_active = ( $nav_active === $m_route );
		$badge    = isset( $it['dock_badge'] ) ? max( 0, (int) $it['dock_badge'] ) : 0;
		$lbl      = wp_strip_all_tags( (string) ( $it['label'] ?? '' ) );
		$aria_lbl = $lbl;
		if ( $badge > 0 ) {
			$aria_lbl .= ' (' . sprintf(
				/* translators: %d: number of conversations that need the studio's reply */
				_n( '%d needs a reply', '%d need a reply', $badge, 'mankai-crm' ),
				$badge
			) . ')';
		}

		$html .= '<a href="' . esc_url( $it['url'] ) . '" class="cp-admin-portal-dock__item' . ( $m_active ? ' is-active' : '' ) . '"' . ( $m_active ? ' aria-current="page"' : '' ) . ' aria-label="' . esc_attr( $aria_lbl ) . '"' . ( function_exists( 'mankai_admin_portal_nav_key_attr' ) ? mankai_admin_portal_nav_key_attr( $m_route, (string) $it['url'] ) : '' ) . '>';
		$html .= '<span class="cp-admin-portal-dock__icon-wrap">';
		if ( strpos( (string) ( $it['icon'] ?? '' ), 'svg:' ) === 0 ) {
			$svg_paths = substr( (string) $it['icon'], 4 );
			$html     .= '<span class="cp-admin-portal-dock__glyph" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">' . $svg_paths . '</svg></span>';
		}
		if ( $badge > 0 ) {
			$show  = $badge > 99 ? '99+' : (string) $badge;
			$html .= '<span class="cp-admin-portal-dock__badge" aria-hidden="true">' . esc_html( $show ) . '</span>';
		}
		$html .= '</span>';
		$html .= '<span class="cp-admin-portal-dock__label" aria-hidden="true">' . esc_html( $lbl ) . '</span>';
		$html .= '</a>';
	}

	$html .= '</div></nav>';

	return $html;
}

/**
 * Whether a nav child (or one of its own children) is the current page.
 *
 * @param array<string, mixed> $child        Child nav item.
 * @param string               $active_route Active route slug.
 * @return bool
 */
function mankai_admin_portal_nav_child_is_active( array $child, $active_route ) {
	$active_route = (string) $active_route;
	$route        = isset( $child['route'] ) ? (string) $child['route'] : '';
	if ( '' !== $route && $active_route === $route ) {
		return true;
	}
	$aliases = ( ! empty( $child['alias_routes'] ) && is_array( $child['alias_routes'] ) ) ? $child['alias_routes'] : array();
	if ( $aliases && in_array( $active_route, $aliases, true ) ) {
		return true;
	}
	if ( empty( $child['children'] ) || ! is_array( $child['children'] ) ) {
		return false;
	}
	foreach ( $child['children'] as $grandchild ) {
		if ( is_array( $grandchild ) && mankai_admin_portal_nav_child_is_active( $grandchild, $active_route ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Dropdown / submenu list for a nav item's children.
 *
 * Depth 1 is the flyout that hangs under a top-bar group (or the expandable
 * block in the left rail). Depth 2 is the sideways submenu — Print → Products &
 * Pricing → Print Sizes — which is the only place the tree goes that deep.
 *
 * @param array<int, array<string, mixed>> $children     Child items (already URL-resolved).
 * @param string                           $active_route Active route slug.
 * @param string                           $parent_key   `data-ap-subnav` key (parent route).
 * @param bool                             $expanded     Render open (left rail only).
 * @param bool                             $top_nav      Top-bar chrome (hover flyouts).
 * @param int                              $depth        1 = first level, 2 = nested submenu.
 * @return string
 */
/**
 * One nav item's badge element. Defined in shell/nav-builder.php, beside the
 * helper that produces the badge text; guarded because a couple of shell tests
 * load this file on its own.
 *
 * @param array<string, mixed> $item Nav item.
 * @return string
 */
function mankai_admin_portal_nav_badge_html_for( $item ) {
	return function_exists( 'mankai_admin_portal_render_nav_badge_html' )
		? mankai_admin_portal_render_nav_badge_html( $item )
		: '';
}

/**
 * Renders the dropdown or submenu list for a navigation item's children.
 *
 * @param array  $children     Child nav items.
 * @param string $active_route Active route slug.
 * @param string $parent_key   Parent key written to data-ap-subnav.
 * @param bool   $expanded     Whether the list renders open.
 * @param bool   $top_nav      Whether this is top-bar chrome.
 * @param int    $depth        Nesting depth, starting at 1.
 * @param bool   $mega         Whether to render the Studio mega panel.
 * @return string Submenu list markup.
 */
function mankai_admin_portal_render_nav_subnav_html( array $children, $active_route, $parent_key, $expanded, $top_nav, $depth = 1, $mega = false ) {
	$depth   = max( 1, (int) $depth );
	$classes = 'cp-admin-portal-subnav';
	if ( $depth > 1 ) {
		$classes .= ' cp-admin-portal-subnav--nested';
	}
	$mega = $mega && 1 === $depth;
	if ( $mega ) {
		$classes .= ' cp-admin-portal-subnav--mega';
	}

	$html = '<ul class="' . esc_attr( $classes ) . '" data-ap-subnav="' . esc_attr( $parent_key ) . '"' . ( $expanded ? '' : ' hidden' ) . '>';

	if ( $mega ) {
		/*
		 * Mega panel (Studio): the SAME flat children array, columnised. Each
		 * heading row opens a column and titles it; rows fall into the column
		 * above them. Everywhere else — the dock sheet, the flag-off left rail —
		 * the identical array renders as one column with the headings inline.
		 */
		$columns = array();
		$current = null;
		foreach ( $children as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			if ( ! empty( $child['nav_heading'] ) ) {
				$columns[] = array(
					'title' => isset( $child['label'] ) ? (string) $child['label'] : '',
					'rows'  => array(),
				);
				$current   = count( $columns ) - 1;
				continue;
			}
			// Resolve here rather than requiring a caller to have done it: this
			// loop decides column membership before mankai_admin_portal_render_nav_subnav_row_html()
			// ever runs, so its own equivalent fallback (below) is too late to
			// rescue a row this loop already dropped for lacking a url.
			if ( empty( $child['url'] ) && ! empty( $child['route'] ) && function_exists( 'mankai_admin_portal_url' ) ) {
				$child['url'] = mankai_admin_portal_url( (string) $child['route'] );
			}
			if ( empty( $child['url'] ) ) {
				continue;
			}
			if ( null === $current ) {
				$columns[] = array(
					'title' => '',
					'rows'  => array(),
				);
				$current   = 0;
			}
			$columns[ $current ]['rows'][] = $child;
		}
		foreach ( $columns as $column ) {
			if ( empty( $column['rows'] ) ) {
				continue;
			}
			$html .= '<li class="cp-admin-portal-nav-megacol" role="presentation">';
			if ( '' !== $column['title'] ) {
				$html .= '<p class="cp-admin-portal-nav-megacol__title">' . esc_html( $column['title'] ) . '</p>';
			}
			$html .= '<ul class="cp-admin-portal-nav-megacol__list">';
			foreach ( $column['rows'] as $row ) {
				$html .= mankai_admin_portal_render_nav_subnav_row_html( $row, $active_route, $top_nav, $depth );
			}
			$html .= '</ul>';
			$html .= '</li>';
		}

		return $html . '</ul>';
	}

	foreach ( $children as $child ) {
		if ( ! is_array( $child ) ) {
			continue;
		}
		// A heading row: a label + rule that groups the rows under it. No route,
		// no url, nothing to click — see mankai_admin_portal_nav_heading_row().
		if ( ! empty( $child['nav_heading'] ) ) {
			$heading = isset( $child['label'] ) ? (string) $child['label'] : '';
			if ( '' === trim( $heading ) ) {
				continue;
			}
			$html .= '<li class="cp-admin-portal-subnav-heading" role="presentation">';
			$html .= '<span class="cp-admin-portal-subnav-heading__label">' . esc_html( $heading ) . '</span>';
			$html .= '</li>';
			continue;
		}
		if ( empty( $child['url'] ) ) {
			continue;
		}
		$html .= mankai_admin_portal_render_nav_subnav_row_html( $child, $active_route, $top_nav, $depth );
	}

	$html .= '</ul>';

	return $html;
}

/**
 * One row of a dropdown / submenu: a plain link, or a nested group with its own
 * sideways submenu. Shared by the single-column list and the mega panel.
 *
 * @param array<string, mixed> $child        Child nav item (url already resolved).
 * @param string               $active_route Active route slug.
 * @param bool                 $top_nav      Top-bar chrome (hover flyouts).
 * @param int                  $depth        Depth of the list this row sits in.
 * @return string
 */
function mankai_admin_portal_render_nav_subnav_row_html( array $child, $active_route, $top_nav, $depth = 1 ) {
	if ( empty( $child['url'] ) && ! empty( $child['route'] ) && function_exists( 'mankai_admin_portal_url' ) ) {
		$child['url'] = mankai_admin_portal_url( (string) $child['route'] );
	}
	if ( empty( $child['url'] ) ) {
		return '';
	}

	$html        = '';
	$c_route     = isset( $child['route'] ) ? (string) $child['route'] : '';
	$c_label     = isset( $child['label'] ) ? (string) $child['label'] : '';
	$c_icon      = isset( $child['icon'] ) ? (string) $child['icon'] : '';
	$c_raw_label = ! empty( $child['raw_label'] );
	$c_title     = $c_raw_label ? wp_strip_all_tags( $c_label ) : $c_label;
	$c_kids      = ( ! empty( $child['children'] ) && is_array( $child['children'] ) ) ? $child['children'] : array();
	$c_self      = mankai_admin_portal_nav_child_is_active(
		array(
			'route'        => $c_route,
			'alias_routes' => isset( $child['alias_routes'] ) ? $child['alias_routes'] : array(),
		),
		$active_route
	);
	$c_nested    = false;
	foreach ( $c_kids as $grandchild ) {
		if ( is_array( $grandchild ) && mankai_admin_portal_nav_child_is_active( $grandchild, $active_route ) ) {
			$c_nested = true;
			break;
		}
	}
	$c_active = ( $c_self && ( ! function_exists( 'mankai_admin_portal_nav_child_query_matches' ) || mankai_admin_portal_nav_child_query_matches( $child ) ) ) || $c_nested;

	if ( empty( $c_kids ) ) {
		$c_class = 'cp-admin-portal-nav-link cp-admin-portal-nav-link--child' . ( $c_active ? ' cp-admin-portal-nav-link--active' : '' );
		$html   .= '<li>';
		$html   .= '<a href="' . esc_url( $child['url'] ) . '" class="' . esc_attr( $c_class ) . '"' . ( '' !== $c_route ? ' data-ap-route="' . esc_attr( $c_route ) . '"' : '' ) . ( $c_active ? ' aria-current="page"' : '' ) . ' title="' . esc_attr( $c_title ) . '"' . ( function_exists( 'mankai_admin_portal_nav_key_attr' ) ? mankai_admin_portal_nav_key_attr( $c_route, (string) $child['url'], 'child' ) : '' ) . '>';
		if ( '' !== $c_icon && function_exists( 'mankai_admin_portal_nav_item_icon_html' ) ) {
			$html .= mankai_admin_portal_nav_item_icon_html( $c_icon, 16 );
		}
		$html .= '<span>' . ( $c_raw_label ? wp_kses_post( $c_label ) : esc_html( $c_label ) ) . '</span>';
		$html .= mankai_admin_portal_nav_badge_html_for( $child );
		$html .= '</a>';
		$html .= '</li>';
		return $html;
	}

	/* Nested group (second level): row + sideways submenu. */
	$li_class = 'cp-admin-portal-nav-subitem cp-admin-portal-nav-item--has-children';
	if ( $c_nested ) {
		$li_class .= ' cp-admin-portal-nav-item--child-active';
	}
	$link_class = 'cp-admin-portal-nav-link cp-admin-portal-nav-link--child cp-admin-portal-nav-link--nav-group';
	if ( $c_active ) {
		$link_class .= ' cp-admin-portal-nav-link--active';
	}
	// A group whose own route is a real destination (Portfolio, Blog, Booking
	// Collections) keeps its label clickable; the chevron button still opens the
	// submenu. Groups with no page of their own keep click-to-expand below.
	if ( ! empty( $child['nav_group_linkable'] ) ) {
		$link_class .= ' cp-admin-portal-nav-link--nav-group-page';
	}

	// $c_title, not $c_label: a raw label (the Messages unread pill) would
	// otherwise print its markup as escaped text inside the aria-label.
	/* translators: %s: navigation item label. */
	$toggle_label = sprintf( __( 'Toggle %s submenu', 'mankai-crm' ), $c_title );
	// Land on a page inside this group (e.g. Categories) and it starts open —
	// same as the sidebar always did. Used to be sidebar-only because the
	// top-nav version was a hover flyout with nothing to "start" expanded;
	// now that it's a click accordion here too, the same rule applies.
	$sub_expanded = $c_nested;

	$html .= '<li class="' . esc_attr( $li_class ) . '">';
	$html .= '<div class="cp-admin-portal-nav-row cp-admin-portal-nav-row--nested">';
	// No aria-current here: a group row points at its own first child, so the
	// child below would announce the same page twice.
	$html .= '<a href="' . esc_url( $child['url'] ) . '" class="' . esc_attr( $link_class ) . '" title="' . esc_attr( $c_title ) . '"' . ( function_exists( 'mankai_admin_portal_nav_key_attr' ) ? mankai_admin_portal_nav_key_attr( $c_route, (string) $child['url'], 'group' ) : '' ) . '>';
	if ( '' !== $c_icon && function_exists( 'mankai_admin_portal_nav_item_icon_html' ) ) {
		$html .= mankai_admin_portal_nav_item_icon_html( $c_icon, 16 );
	}
	$html .= '<span>' . ( $c_raw_label ? wp_kses_post( $c_label ) : esc_html( $c_label ) ) . '</span>';
	$html .= mankai_admin_portal_nav_badge_html_for( $child );
	$html .= '</a>';
	$html .= '<button type="button" class="cp-admin-portal-nav-toggle cp-admin-portal-nav-toggle--nested" data-ap-subnav-toggle="' . esc_attr( $c_route ) . '" aria-expanded="' . ( $sub_expanded ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $toggle_label ) . '">';
	$html .= '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
	$html .= '</button>';
	$html .= '</div>';
	$html .= mankai_admin_portal_render_nav_subnav_html( $c_kids, $active_route, $c_route, $sub_expanded, $top_nav, $depth + 1 );
	$html .= '</li>';

	return $html;
}

/**
 * Brand mark for the top bar: the Mankai nav lockup (icon + wordmark).
 *
 * Source of truth is assets/branding/mankai-nav-logo.svg. Referenced as an
 * <img> (not inlined) — this file carries an embedded raster + vectorised
 * text, tens of KB, so inlining it would repeat that payload in every single
 * admin page's HTML; an external file lets the browser cache it once.
 *
 * @param int $height Pixel height for the mark; width follows its own ratio.
 * @return string
 */
function mankai_admin_portal_render_brand_mark_svg( $height = 28 ) {
	$height = (int) $height;
	if ( $height < 12 ) {
		$height = 28;
	}
	// Intrinsic viewBox is 222.75 x 69.75 — keep the lockup's own aspect ratio.
	$width = (int) round( $height * ( 222.75 / 69.749997 ) );
	$url   = function_exists( 'plugins_url' ) && defined( 'MANKAI_PORTAL_FILE' )
		? plugins_url( 'assets/branding/mankai-nav-logo.svg', MANKAI_PORTAL_FILE )
		: '';

	return '<img class="cp-admin-portal-brand__mark" src="' . esc_url( $url ) . '" width="' . esc_attr( (string) $width ) . '" height="' . esc_attr( (string) $height ) . '" alt="" aria-hidden="true" />';
}

/**
 * Gear link into Settings for the top bar's utility zone.
 *
 * The nav no longer lists Settings sub-sections: the Settings page owns its own
 * rail. This is the single entry point, relocated out of the account dropdown.
 *
 * @param array<string, mixed> $item         Footer Settings item (label / url / side_panel).
 * @param string               $active_route Active route.
 * @return string
 */
function mankai_admin_portal_render_settings_icon_link_html( $item, $active_route ) {
	if ( empty( $item['url'] ) ) {
		return '';
	}
	$item_route  = isset( $item['route'] ) ? (string) $item['route'] : '';
	$peer_routes = ( ! empty( $item['peer_routes'] ) && is_array( $item['peer_routes'] ) ) ? $item['peer_routes'] : array();
	$label       = (string) ( $item['label'] ?? __( 'Settings', 'mankai-crm' ) );
	$is_active   = ( $active_route === $item_route ) || ( $peer_routes && in_array( $active_route, $peer_routes, true ) );
	if ( ! $is_active && function_exists( 'mankai_admin_portal_is_settings_panel_route' ) ) {
		$is_active = mankai_admin_portal_is_settings_panel_route( $active_route );
	}
	if ( ! $is_active && function_exists( 'mankai_admin_portal_is_website_settings_panel_route' ) ) {
		$is_active = mankai_admin_portal_is_website_settings_panel_route( $active_route );
	}

	$class = 'cp-admin-portal-sidebar__dock-tool cp-admin-portal-sidebar__dock-tool--settings';
	if ( $is_active ) {
		$class .= ' cp-admin-portal-sidebar__dock-tool--active';
	}

	$html  = '<a href="' . esc_url( $item['url'] ) . '" class="' . esc_attr( $class ) . '"' . ( $is_active ? ' aria-current="page"' : '' );
	$html .= ' aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">';
	$html .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg></span>';
	$html .= '<span class="screen-reader-text">' . esc_html( $label ) . '</span>';
	$html .= '</a>';

	return $html;
}

/**
 * The staff sidebar: the top bar when the workspace switcher UI is on, the left rail when it is off. Its
 * parts (brand, desktop and phone navigation, utility zone or footer) are in sidebar-parts.php.
 *
 * @param string $active_route    Active route, as mankai_admin_portal_wrap() passes it.
 * @param bool   $is_photographer Whether the Sessions module is on.
 * @param string $brand_text      Portal brand label (sidebar header).
 * @param string $logo_url        Logo URL for sidebar brand.
 * @param string $portal_home     Home URL for brand link.
 * @return string
 */
function mankai_admin_portal_render_sidebar( $active_route, $is_photographer, $brand_text = '', $logo_url = '', $portal_home = '' ) {
	$sections = mankai_admin_portal_get_nav_sections( $is_photographer, $active_route );

	// The `footer` registry group is pinned to the sidebar bottom (above
	// Help & Docs) instead of scrolling with the workspace groups.
	list( $sections, $footer_items ) = mankai_admin_portal_sidebar_split_footer_sections( $sections );

	$child_routes = mankai_admin_portal_sidebar_child_routes( $sections );

	$nav_active    = mankai_admin_portal_normalize_mobile_active_route( $active_route );
	$mobile_nav    = mankai_admin_portal_get_mobile_nav_items( $is_photographer );
	$wp_admin_hint = admin_url( 'admin.php?page=cp-ledger-portal' );
	$docs_url      = function_exists( 'mankai_portal_get_docs_url' ) ? mankai_portal_get_docs_url() : ( defined( 'MANKAI_PORTAL_DOCS_URL' ) ? MANKAI_PORTAL_DOCS_URL : 'https://mankaicrm.com/docs/' );

	$brand_text  = sanitize_text_field( (string) $brand_text );
	$portal_home = $portal_home ? esc_url( $portal_home ) : '';
	if ( ! $portal_home && function_exists( 'mankai_admin_portal_url' ) ) {
		$portal_home = mankai_admin_portal_url();
	}

	$sidebar_logo = function_exists( 'mankai_portal_get_logo_for_background' )
		? mankai_portal_get_logo_for_background( 'dark' )
		: $logo_url;

	$switcher_on = function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		&& mankai_admin_portal_is_workspace_switcher_ui_enabled();

	$collapse_btn_legacy = mankai_admin_portal_render_sidebar_collapse_button_html();

	$html  = '<aside class="cp-admin-portal-sidebar' . ( $switcher_on ? ' cp-admin-portal-sidebar--workspace-switcher cp-admin-portal-sidebar--top-nav' : '' ) . '" id="cp-admin-portal-sidebar">';
	$html .= mankai_admin_portal_render_sidebar_brand_html( $switcher_on, $brand_text, $portal_home, $sidebar_logo, $collapse_btn_legacy );
	$html .= '<div class="cp-admin-portal-sidebar__scroll">';
	/* A11Y-001: the desktop sidebar is a navigation landmark. */
	$html .= '<nav class="cp-admin-portal-sidebar__desktop-nav" aria-label="' . esc_attr__( 'CRM navigation', 'mankai-crm' ) . '">';

	foreach ( $sections as $section ) {
		if ( empty( $section['items'] ) || ! is_array( $section['items'] ) ) {
			continue;
		}
		$html .= mankai_admin_portal_render_sidebar_nav_section_html( $section, $active_route, $child_routes );
	}

	$html .= '</nav>'; // desktop nav

	$html .= mankai_admin_portal_render_sidebar_mobile_nav_html( $mobile_nav, $nav_active, $wp_admin_hint, $docs_url );

	$html .= '</div>'; // scroll

	if ( $switcher_on ) {
		$html .= mankai_admin_portal_render_sidebar_top_bar_dock_html( $footer_items, $active_route );
	} else {
		$html .= mankai_admin_portal_render_sidebar_rail_footer_html( $footer_items, $active_route, $docs_url );
	}

	$html .= '</aside>';

	return $html;
}

/**
 * Returns sidebar navigation sections from the workspace registry.
 *
 * @param bool        $is_photographer Whether the Sessions module is on.
 * @param string|null $active_route    Current route, or null when the caller does not pass one.
 * @return array Navigation sections with keys, labels, and items.
 */
function mankai_admin_portal_get_nav_sections( $is_photographer, $active_route = null ) {
	// Sections come from the workspace registry (navigation design system):
	// one section per registry group; key is passed through for consumers.
	// When $active_route is non-null and the switcher flag is on for Studio,
	// Rev 2.1 Studio tree replaces Daily/Business (footer Settings retained).
	$sections = array();
	$groups   = function_exists( 'mankai_admin_portal_get_shell_workspaces_for_context' )
		? mankai_admin_portal_get_shell_workspaces_for_context( $is_photographer, $active_route )
		: mankai_admin_portal_get_shell_workspaces( $is_photographer );
	foreach ( $groups as $group ) {
		$sections[] = array(
			'key'   => isset( $group['key'] ) ? (string) $group['key'] : '',
			'label' => isset( $group['label'] ) ? (string) $group['label'] : '',
			'items' => ( isset( $group['items'] ) && is_array( $group['items'] ) ) ? $group['items'] : array(),
		);
	}

	foreach ( $sections as &$section ) {
		foreach ( $section['items'] as &$item ) {
			if ( empty( $item['url'] ) ) {
				$url_args = ( ! empty( $item['url_args'] ) && is_array( $item['url_args'] ) ) ? $item['url_args'] : array();
				if ( array_key_exists( 'route', $item ) ) {
					$item['url'] = mankai_admin_portal_url( (string) $item['route'], $url_args );
				}
			}
			if ( ! empty( $item['children'] ) ) {
				foreach ( $item['children'] as &$child ) {
					if ( empty( $child['url'] ) && array_key_exists( 'route', $child ) ) {
						$child['url'] = mankai_admin_portal_url( (string) $child['route'] );
					}
					if ( empty( $child['children'] ) || ! is_array( $child['children'] ) ) {
						continue;
					}
					foreach ( $child['children'] as &$grandchild ) {
						if ( empty( $grandchild['url'] ) && array_key_exists( 'route', $grandchild ) ) {
							$grandchild['url'] = mankai_admin_portal_url( (string) $grandchild['route'] );
						}
					}
					unset( $grandchild );
				}
				unset( $child );
			}
		}
		unset( $item );
	}
	unset( $section );

	/**
	 * Filter CRM portal sidebar navigation sections before URLs are finalized for third-party items.
	 *
	 * Extensions may append sections with the same shape as core entries:
	 * `array( 'label' => string, 'items' => array )` where each item typically includes
	 * `label`, `route` (CRM portal route slug), `icon` (dashicons class or `svg:<path...>`),
	 * optional `url_args`, `peer_routes`, `raw_label`, and optional `children` (each child:
	 * `label`, `route`, optional `url`).
	 *
	 * For links outside the CRM portal (e.g. wp-admin), set `url` to a full URL and omit `route`
	 * or leave `url` empty only when `route` is provided (URLs are resolved automatically).
	 *
	 * Empty sections (no label or no items) and items without a resolvable `url` are
	 * stripped by {@see mankai_admin_portal_nav_sections_finalize()} so the sidebar never
	 * renders blank group headings.
	 *
	 * @param array $sections         List of sections with `label` and `items`.
	 * @param bool  $is_photographer Whether the portal is in photographer mode.
	 */
	$sections = apply_filters( 'mankai_admin_portal_nav_sections', $sections, $is_photographer );

	return mankai_admin_portal_nav_sections_finalize( $sections );
}

/**
 * Drop empty sidebar sections, assign missing item URLs from `route`, strip invalid items,
 * and ensure each item has an `icon` so third-party filters cannot white-screen the shell.
 *
 * @param array $sections Sections returned from the `mankai_admin_portal_nav_sections` filter.
 * @return array
 */
function mankai_admin_portal_nav_sections_finalize( $sections ) {
	if ( ! is_array( $sections ) ) {
		return array();
	}

	$out = array();

	foreach ( $sections as $section ) {
		if ( ! is_array( $section ) ) {
			continue;
		}

		$items = isset( $section['items'] ) && is_array( $section['items'] ) ? $section['items'] : array();

		if ( empty( $items ) ) {
			continue;
		}

		$clean_items = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( empty( $item['url'] ) && array_key_exists( 'route', $item ) ) {
				$url_args    = ( ! empty( $item['url_args'] ) && is_array( $item['url_args'] ) ) ? $item['url_args'] : array();
				$item['url'] = mankai_admin_portal_url( (string) $item['route'], $url_args );
			}

			if ( empty( $item['url'] ) || ! is_string( $item['url'] ) ) {
				continue;
			}

			if ( ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
				$new_children = array();
				foreach ( $item['children'] as $child ) {
					if ( ! is_array( $child ) ) {
						continue;
					}
					// Heading rows carry no route and no url on purpose; the
					// "no url, no row" filter below would otherwise eat them.
					if ( ! empty( $child['nav_heading'] ) ) {
						if ( '' === trim( (string) ( $child['label'] ?? '' ) ) ) {
							continue;
						}
						$new_children[] = array(
							'nav_heading' => true,
							'label'       => (string) $child['label'],
						);
						continue;
					}
					if ( empty( $child['url'] ) && array_key_exists( 'route', $child ) ) {
						$child['url'] = mankai_admin_portal_url( (string) $child['route'] );
					}
					if ( empty( $child['url'] ) || ! is_string( $child['url'] ) ) {
						continue;
					}
					if ( empty( $child['icon'] ) ) {
						$child['icon'] = 'dashicons-admin-generic';
					}
					// Second level (grandchildren): Print → Products & Pricing → Print Sizes.
					// Without this the nested array is silently dropped and the submenu
					// renders as a dead link.
					if ( ! empty( $child['children'] ) && is_array( $child['children'] ) ) {
						$new_grandchildren = array();
						foreach ( $child['children'] as $grandchild ) {
							if ( ! is_array( $grandchild ) ) {
								continue;
							}
							if ( empty( $grandchild['url'] ) && array_key_exists( 'route', $grandchild ) ) {
								$grandchild['url'] = mankai_admin_portal_url( (string) $grandchild['route'] );
							}
							if ( empty( $grandchild['url'] ) || ! is_string( $grandchild['url'] ) ) {
								continue;
							}
							if ( empty( $grandchild['icon'] ) ) {
								$grandchild['icon'] = 'dashicons-admin-generic';
							}
							$new_grandchildren[] = $grandchild;
						}
						$child['children'] = $new_grandchildren;
						if ( empty( $new_grandchildren ) ) {
							unset( $child['children'] );
						}
					}
					$new_children[] = $child;
				}
				$item['children'] = $new_children;
			}

			if ( empty( $item['icon'] ) ) {
				$item['icon'] = 'dashicons-admin-generic';
			}

			$clean_items[] = $item;
		}

		if ( empty( $clean_items ) ) {
			continue;
		}

		$section['items'] = $clean_items;
		$out[]            = $section;
	}

	return $out;
}

/**
 * The shell's script tag (assets/js/admin-portal-shell.js), printed at the end of the shell markup.
 *
 * @return string
 */
function mankai_admin_portal_get_shell_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-shell', 'assets/js/admin-portal-shell.js' );
	return (string) ob_get_clean();
}
