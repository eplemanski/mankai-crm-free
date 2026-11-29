<?php
/**
 * Onboarding engine: task registry, auto-detection, progress state, AJAX.
 *
 * Post-wizard onboarding. Teaches the CRM through real tasks that complete
 * automatically when the underlying data appears (no tours, no popups).
 *
 * Extending from another module:
 *   add_filter( 'mankai_portal_onboarding_tasks', function ( $tasks ) {
 *       $tasks[] = array(
 *           'id'     => 'my_module_first_thing',
 *           'group'  => 'money',
 *           'title'  => __( 'Do the thing', 'mankai-crm' ),
 *           'why'    => __( 'Because it unlocks X.', 'mankai-crm' ),
 *           'time'   => 2,
 *           'url'    => mankai_admin_portal_url( 'my-route' ),
 *           'detect' => static function () { return my_module_has_thing(); },
 *       );
 *       return $tasks;
 *   } );
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/modules.php';
require_once __DIR__ . '/task-definitions.php';

const MANKAI_PORTAL_ONBOARDING_OPT         = 'mankai_portal_onboarding_state';
const MANKAI_PORTAL_ONBOARDING_SCAN_TTL    = 60; // seconds between passive re-scans.
const MANKAI_PORTAL_ONBOARDING_FLAG_IMPORT = 'mankai_portal_onboarding_flag_import_used';

// ─────────────────────────────────────────────────────────────────────────────
// Environment helpers (conditionality: modules, theme, features).
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Whether the companion website theme is active.
 *
 * Gates theme-only Website tasks (Engine / homepage layout), not plugin catalog tasks.
 *
 * @return bool
 */
function mankai_portal_onboarding_theme_active() {
	if ( function_exists( 'current_theme_supports' ) && current_theme_supports( 'mankai-crm-website' ) ) {
		return true;
	}
	return defined( 'MANKAI_VERSION' )
		|| function_exists( 'mankai_opt' );
}

/**
 * Whether a portal feature key is enabled (galleries, print_shop, …).
 *
 * @param string $key Feature key.
 * @return bool
 */
function mankai_portal_onboarding_feature_on( $key ) {
	if ( '' === $key ) {
		return true;
	}
	return function_exists( 'mankai_portal_is_portal_feature_enabled' )
		? (bool) mankai_portal_is_portal_feature_enabled( $key )
		: true;
}

/**
 * Foundation settings array (cached by core).
 *
 * @return array<string,mixed>
 */
function mankai_portal_onboarding_foundation() {
	return function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? (array) mankai_portal_get_portal_foundation_settings()
		: array();
}

// ─────────────────────────────────────────────────────────────────────────────
// Detection primitives (each is a cheap query).
// ─────────────────────────────────────────────────────────────────────────────

/**
 * True when at least one published post of the CPT exists.
 *
 * @param string $cpt      Post type slug.
 * @param bool   $or_draft Also count drafts.
 * @return bool
 */
function mankai_portal_onboarding_has_posts( $cpt, $or_draft = false ) {
	if ( '' === $cpt || ! post_type_exists( $cpt ) ) {
		return false;
	}
	$counts = wp_count_posts( $cpt );
	$n      = (int) ( $counts->publish ?? 0 );
	if ( $or_draft ) {
		$n += (int) ( $counts->draft ?? 0 );
	}
	return $n > 0;
}

/**
 * Count client-directory users (capped for cheapness).
 *
 * @param int $need How many we need to confirm.
 * @return bool True when at least $need clients exist.
 */
function mankai_portal_onboarding_has_clients( $need = 1 ) {
	$roles = function_exists( 'mankai_admin_portal_get_client_directory_roles' )
		? (array) mankai_admin_portal_get_client_directory_roles()
		: array( 'subscriber', 'customer', 'client' );
	$ids   = get_users(
		array(
			'role__in' => $roles,
			'number'   => max( 1, (int) $need ),
			'fields'   => 'ID',
		)
	);
	return count( $ids ) >= max( 1, (int) $need );
}

/**
 * True when any session type has a booking/questionnaire form attached.
 *
 * @return bool
 */
function mankai_portal_onboarding_has_session_type_form() {
	$f     = mankai_portal_onboarding_foundation();
	$types = isset( $f['session_types'] ) && is_array( $f['session_types'] ) ? $f['session_types'] : array();
	foreach ( $types as $t ) {
		if ( is_array( $t ) && ! empty( $t['questionnaire_form']['form_id'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * True when one post exists matching a meta condition (LIMIT 1).
 *
 * @param string $cpt        Post type.
 * @param array  $meta_query WP meta_query clause list.
 * @return bool
 */
function mankai_portal_onboarding_has_post_with_meta( $cpt, array $meta_query ) {
	if ( '' === $cpt || ! post_type_exists( $cpt ) ) {
		return false;
	}
	$ids = get_posts(
		array(
			'post_type'              => $cpt,
			'post_status'            => 'any',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		)
	);
	return ! empty( $ids );
}

// ─────────────────────────────────────────────────────────────────────────────
// Registry: groups + tasks.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Ordered group registry. Filterable: mankai_portal_onboarding_groups.
 *
 * @return array<string,array{label:string}>
 */
function mankai_portal_onboarding_groups() {
	$groups = array(
		'business'      => array( 'label' => __( 'Business', 'mankai-crm' ) ),
		'clients'       => array( 'label' => __( 'Clients', 'mankai-crm' ) ),
		'work'          => array( 'label' => function_exists( 'mankai_onboarding_work_group_label' ) ? mankai_onboarding_work_group_label() : __( 'Work', 'mankai-crm' ) ),
		'scheduling'    => array( 'label' => __( 'Scheduling', 'mankai-crm' ) ),
		'money'         => array( 'label' => __( 'Money', 'mankai-crm' ) ),
		'website'       => array( 'label' => __( 'Website', 'mankai-crm' ) ),
		'communication' => array( 'label' => __( 'Communication', 'mankai-crm' ) ),
		'automation'    => array( 'label' => __( 'Automation', 'mankai-crm' ) ),
	);
	return (array) apply_filters( 'mankai_portal_onboarding_groups', $groups );
}

/**
 * Task registry. Filterable: mankai_portal_onboarding_tasks.
 *
 * The built-in tasks are defined in task-definitions.php, one function per group.
 *
 * Task shape:
 *  id        string  Unique key (stored in state; never rename).
 *  group     string  Group id from mankai_portal_onboarding_groups().
 *  title     string
 *  why       string  One-sentence purpose ("why it matters").
 *  time      int     Estimated minutes.
 *  url       string  One-click destination.
 *  detect    callable():bool  Auto-completion check (cheap!).
 *  module    string  '' (always) | sessions | galleries | print.
 *  theme     bool    Require companion theme active.
 *  feature   string  Portal feature key that must be enabled ('' = none).
 *  optional  bool    Skippable from the panel; softer visual weight.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks() {
	$url   = static function ( $route, $args = array() ) {
		$tab = '';
		if ( 'settings' === $route && is_array( $args ) && isset( $args['cps_tab'] ) ) {
			$tab = sanitize_key( (string) $args['cps_tab'] );
			unset( $args['cps_tab'] );
			if ( function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ) {
				return mankai_admin_portal_get_settings_tab_url( $tab, $args );
			}
		}
		return function_exists( 'mankai_admin_portal_url' )
			? mankai_admin_portal_url( $route, $args )
			: admin_url( 'admin.php?page=mankai-crm-menu' );
	};
	$tasks = array_merge(
		mankai_portal_onboarding_tasks_business( $url ),
		mankai_portal_onboarding_tasks_clients( $url ),
		mankai_portal_onboarding_tasks_work( $url ),
		mankai_portal_onboarding_tasks_scheduling( $url ),
		mankai_portal_onboarding_tasks_money( $url ),
		mankai_portal_onboarding_tasks_website( $url ),
		mankai_portal_onboarding_tasks_communication( $url ),
		mankai_portal_onboarding_tasks_automation( $url )
	);

	/**
	 * Filter the onboarding task registry. New modules append tasks here.
	 *
	 * @param array $tasks Task definitions.
	 */
	return (array) apply_filters( 'mankai_portal_onboarding_tasks', $tasks );
}

/**
 * Tasks visible for THIS installation (module / theme / feature gates applied).
 *
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods Optional override for tests.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_visible_tasks( $mods = null ) {
	$mods  = function_exists( 'mankai_onboarding_work_modules' ) ? mankai_onboarding_work_modules( $mods ) : array();
	$theme = mankai_portal_onboarding_theme_active();
	$out   = array();

	foreach ( mankai_portal_onboarding_tasks() as $task ) {
		if ( empty( $task['id'] ) || empty( $task['group'] ) ) {
			continue;
		}
		if ( function_exists( 'mankai_onboarding_task_matches_modules' ) && ! mankai_onboarding_task_matches_modules( $task, $mods ) ) {
			continue;
		}
		if ( ! empty( $task['theme'] ) && ! $theme ) {
			continue;
		}
		if ( ! empty( $task['feature'] ) && ! mankai_portal_onboarding_feature_on( (string) $task['feature'] ) ) {
			continue;
		}

		/*
		 * D15 (2026-09-16): "add your first offering / portfolio gallery" would
		 * send a studio off to author content their page builder does not yet
		 * template. The task stays only while the section is 'full' — legacy
		 * theme mode, or a detected/enabled page builder consumer — not based
		 * on whether any offering/portfolio posts already exist.
		 */
		if ( ! empty( $task['legacy_type'] )
			&& function_exists( 'mankai_website_builder_section_state' )
			&& 'full' !== mankai_website_builder_section_state( (string) $task['legacy_type'] ) ) {
			continue;
		}
		$out[] = $task;
	}

	return $out;
}

// ─────────────────────────────────────────────────────────────────────────────
// State (site-wide option; completions are sticky).
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The saved onboarding state: completion and skip times per task, and when the widget was dismissed and the
 * finale shown (0 = not yet).
 *
 * @return array{completed:array<string,int>,skipped:array<string,int>,dismissed:int,celebrated:int}
 */
function mankai_portal_onboarding_get_state() {
	$raw = get_option( MANKAI_PORTAL_ONBOARDING_OPT, array() );
	$raw = is_array( $raw ) ? $raw : array();
	return array(
		'completed'  => isset( $raw['completed'] ) && is_array( $raw['completed'] ) ? $raw['completed'] : array(),
		'skipped'    => isset( $raw['skipped'] ) && is_array( $raw['skipped'] ) ? $raw['skipped'] : array(),
		'dismissed'  => (int) ( $raw['dismissed'] ?? 0 ),
		'celebrated' => (int) ( $raw['celebrated'] ?? 0 ),
	);
}

/**
 * Save the onboarding state (not autoloaded).
 *
 * @param array $state State to persist.
 */
function mankai_portal_onboarding_save_state( array $state ) {
	update_option( MANKAI_PORTAL_ONBOARDING_OPT, $state, false );
}

/**
 * Run detection for visible, not-yet-complete tasks. Completions are sticky.
 *
 * @param bool $force Skip the transient throttle.
 * @return string[] Task ids that JUST flipped to complete on this scan.
 */
function mankai_portal_onboarding_scan( $force = false ) {
	if ( ! $force && get_transient( 'mankai_portal_onboarding_scanned' ) ) {
		return array();
	}
	set_transient( 'mankai_portal_onboarding_scanned', 1, MANKAI_PORTAL_ONBOARDING_SCAN_TTL );

	$state = mankai_portal_onboarding_get_state();
	$newly = array();

	foreach ( mankai_portal_onboarding_visible_tasks() as $task ) {
		$id = (string) $task['id'];
		if ( isset( $state['completed'][ $id ] ) ) {
			continue;
		}
		$detect = $task['detect'] ?? null;
		if ( ! is_callable( $detect ) ) {
			continue;
		}
		if ( (bool) call_user_func( $detect ) ) {
			$state['completed'][ $id ] = time();
			$newly[]                   = $id;
		}
	}

	if ( ! empty( $newly ) ) {
		mankai_portal_onboarding_save_state( $state );
	}

	return $newly;
}

/**
 * Progress rollup for visible tasks (skipped counts as handled).
 *
 * @return array{done:int,total:int,pct:int,all_done:bool}
 */
function mankai_portal_onboarding_progress() {
	$state = mankai_portal_onboarding_get_state();
	$tasks = mankai_portal_onboarding_visible_tasks();
	$total = count( $tasks );
	$done  = 0;
	foreach ( $tasks as $task ) {
		$id = (string) $task['id'];
		if ( isset( $state['completed'][ $id ] ) || isset( $state['skipped'][ $id ] ) ) {
			++$done;
		}
	}
	return array(
		'done'     => $done,
		'total'    => $total,
		'pct'      => $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 100,
		'all_done' => $total > 0 && $done >= $total,
	);
}

/**
 * Full payload for the widget/panel (groups → tasks → status).
 *
 * @param string[] $newly Ids that just completed (for celebration).
 * @return array<string,mixed>
 */
function mankai_portal_onboarding_payload( array $newly = array() ) {
	$state  = mankai_portal_onboarding_get_state();
	$groups = mankai_portal_onboarding_groups();
	$out    = array();

	foreach ( $groups as $gid => $g ) {
		$out[ $gid ] = array(
			'id'    => $gid,
			'label' => (string) ( $g['label'] ?? $gid ),
			'done'  => 0,
			'total' => 0,
			'tasks' => array(),
		);
	}

	foreach ( mankai_portal_onboarding_visible_tasks() as $task ) {
		$gid = (string) $task['group'];
		if ( ! isset( $out[ $gid ] ) ) {
			continue;
		}
		$id      = (string) $task['id'];
		$is_done = isset( $state['completed'][ $id ] );
		$is_skip = isset( $state['skipped'][ $id ] );

		++$out[ $gid ]['total'];
		if ( $is_done || $is_skip ) {
			++$out[ $gid ]['done'];
		}
		$out[ $gid ]['tasks'][] = array(
			'id'       => $id,
			'title'    => (string) ( $task['title'] ?? '' ),
			'why'      => (string) ( $task['why'] ?? '' ),
			'time'     => (int) ( $task['time'] ?? 0 ),
			'url'      => (string) ( $task['url'] ?? '' ),
			'optional' => ! empty( $task['optional'] ),
			'done'     => $is_done,
			'skipped'  => $is_skip,
		);
	}

	// Drop groups with no visible tasks (Website when catalogs and theme tasks are all gated).
	$out = array_values(
		array_filter(
			$out,
			static function ( $g ) {
				return $g['total'] > 0;
			}
		)
	);

	$progress = mankai_portal_onboarding_progress();

	return array(
		'groups'     => $out,
		'progress'   => $progress,
		'dismissed'  => $state['dismissed'] > 0,
		'celebrated' => $state['celebrated'] > 0,
		'newly'      => array_values( $newly ),
	);
}

/**
 * Whether the floating widget should render on this request.
 *
 * @return bool
 */
function mankai_portal_onboarding_should_render() {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( ! get_query_var( 'mankai_admin_portal' ) ) {
		return false;
	}
	$wizard_done = '1' === (string) get_option( defined( 'MANKAI_PORTAL_OPT_WIZARD_DONE' ) ? MANKAI_PORTAL_OPT_WIZARD_DONE : 'mankai_portal_wizard_completed', '' );
	if ( ! $wizard_done ) {
		return false;
	}
	$state = mankai_portal_onboarding_get_state();
	if ( $state['dismissed'] > 0 ) {
		return false;
	}
	return (bool) apply_filters( 'mankai_portal_onboarding_should_render', true );
}

// ─────────────────────────────────────────────────────────────────────────────
// Event flags (one-shot signals detection can't infer from state).
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Flag CSV client import usage. Staff only; the callers check who is asking (the import's AJAX hook below, and the
 * browser-drawn import screen's operation, which has its own checks).
 */
function mankai_portal_onboarding_flag_import() {
	if ( current_user_can( 'manage_options' ) ) {
		update_option( MANKAI_PORTAL_ONBOARDING_FLAG_IMPORT, time(), false );
	}
}

/**
 * The import's admin-ajax request, ahead of its handler (priority 0): flags the usage only for a staff request that
 * carries the import's own security token, which the import screen sends with every chunk
 * (assets/js/clients-import.js). Any other request is left to the import handler, which refuses it.
 */
function mankai_portal_onboarding_ajax_flag_import() {
	if ( current_user_can( 'manage_options' ) && check_ajax_referer( 'mankai_import_clients', 'nonce', false ) ) {
		mankai_portal_onboarding_flag_import();
	}
}
add_action( 'wp_ajax_mankai_import_clients_run', 'mankai_portal_onboarding_ajax_flag_import', 0 );

// ─────────────────────────────────────────────────────────────────────────────
// AJAX.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Shared guard for onboarding AJAX endpoints.
 */
function mankai_portal_onboarding_ajax_guard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_onboarding', 'nonce' );
}

/**
 * Fresh state for the panel (forces a scan so it is always accurate).
 */
function mankai_portal_onboarding_ajax_sync() {
	mankai_portal_onboarding_ajax_guard();
	$newly = mankai_portal_onboarding_scan( true );
	wp_send_json_success( mankai_portal_onboarding_payload( $newly ) );
}
add_action( 'wp_ajax_mankai_portal_onboarding_sync', 'mankai_portal_onboarding_ajax_sync' );

/**
 * Dismiss the widget forever.
 */
function mankai_portal_onboarding_ajax_dismiss() {
	mankai_portal_onboarding_ajax_guard();
	$state              = mankai_portal_onboarding_get_state();
	$state['dismissed'] = time();
	mankai_portal_onboarding_save_state( $state );
	wp_send_json_success();
}
add_action( 'wp_ajax_mankai_portal_onboarding_dismiss', 'mankai_portal_onboarding_ajax_dismiss' );

/**
 * Skip / unskip an optional task.
 */
function mankai_portal_onboarding_ajax_skip() {
	mankai_portal_onboarding_ajax_guard();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_portal_onboarding_ajax_guard() earlier in this function.
	$task_id = sanitize_key( (string) wp_unslash( $_POST['task'] ?? '' ) );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_portal_onboarding_ajax_guard() earlier in this function.
	$undo    = ! empty( $_POST['undo'] );

	$optional = false;
	foreach ( mankai_portal_onboarding_visible_tasks() as $task ) {
		if ( (string) $task['id'] === $task_id ) {
			$optional = ! empty( $task['optional'] );
			break;
		}
	}
	if ( '' === $task_id || ! $optional ) {
		wp_send_json_error( array( 'message' => __( 'This task cannot be skipped.', 'mankai-crm' ) ) );
	}

	$state = mankai_portal_onboarding_get_state();
	if ( $undo ) {
		unset( $state['skipped'][ $task_id ] );
	} else {
		$state['skipped'][ $task_id ] = time();
	}
	mankai_portal_onboarding_save_state( $state );
	wp_send_json_success( mankai_portal_onboarding_payload() );
}
add_action( 'wp_ajax_mankai_portal_onboarding_skip', 'mankai_portal_onboarding_ajax_skip' );

/**
 * Mark the final 🎉 celebration as shown (so it only plays once).
 */
function mankai_portal_onboarding_ajax_celebrated() {
	mankai_portal_onboarding_ajax_guard();
	$state               = mankai_portal_onboarding_get_state();
	$state['celebrated'] = time();
	mankai_portal_onboarding_save_state( $state );
	wp_send_json_success();
}
add_action( 'wp_ajax_mankai_portal_onboarding_celebrated', 'mankai_portal_onboarding_ajax_celebrated' );
