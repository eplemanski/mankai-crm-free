<?php
/**
 * Product module dimmers (sessions, galleries, print).
 *
 * Entitlement reads existing foundation `features.*` keys and ignores
 * portal_mode. One-shot migrate writes those feature flags from portal_mode
 * without resetting shell.menu_items or calling apply_defaults.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a product module dimmer is on.
 *
 * Allowed keys: `sessions`, `galleries`, `print`.
 * Print reads `features.print_shop`. Galleries requires sessions at read
 * time: galleries feature on and sessions off → galleries false (does not
 * coerce sessions on). Unknown keys → false.
 *
 * Unlike {@see mankai_portal_is_portal_feature_enabled()}, a missing features
 * key is treated as off.
 *
 * @param string $key Module key.
 * @return bool
 */
function mankai_portal_module_enabled( $key ) {
	$key = sanitize_key( (string) $key );

	$feature_map = array(
		'sessions'  => 'sessions',
		'galleries' => 'galleries',
		'print'     => 'print_shop',
	);
	if ( ! isset( $feature_map[ $key ] ) ) {
		return false;
	}

	$features = array();
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$settings = mankai_portal_get_portal_foundation_settings();
		if ( is_array( $settings ) && isset( $settings['features'] ) && is_array( $settings['features'] ) ) {
			$features = $settings['features'];
		}
	}

	if ( empty( $features[ $feature_map[ $key ] ] ) ) {
		return false;
	}

	if ( 'galleries' === $key && empty( $features['sessions'] ) ) {
		return false;
	}

	return true;
}

/**
 * Whether Session workspace should show the quick Upload files control.
 *
 * Sessions-only by design. SPW-11 had already decoupled this from the Files
 * feature key, which is the only reason PRM-12 could retire that key without
 * silently taking the Session upload control with it.
 *
 * @return bool
 */
function mankai_portal_session_show_quick_upload_files() {
	return function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
}

if ( ! defined( 'MANKAI_PORTAL_OPT_MODULES_MIGRATED' ) ) {
	define( 'MANKAI_PORTAL_OPT_MODULES_MIGRATED', 'mankai_portal_modules_migrated' );
}

/**
 * Derive module feature flags from a stored portal_mode.
 *
 * Does not mutate portal_mode or menu items. Unlisted feature keys are kept.
 * One-shot migrate only — never called on ordinary front-end or settings
 * reads. Does not write features.appointments.
 *
 * Sessions is the only work entity, so developer mode migrates to sessions=1
 * unconditionally; without it a developer site would come out of the migrate
 * with nothing to work on.
 *
 * @param string              $mode            photographer|developer (anything else maps as developer).
 * @param array<string,mixed> $features       Existing features array.
 * @param bool                $has_dated_lead  Retained for call compatibility; no longer gates sessions.
 * @return array<string,mixed>
 */
function mankai_portal_modules_features_from_portal_mode( $mode, array $features, $has_dated_lead = false ) {
	$mode = sanitize_key( (string) $mode );
	$out  = $features;

	if ( 'photographer' === $mode ) {
		$out['sessions']   = 1;
		$out['galleries']  = 1;
		$out['print_shop'] = 1;
		return $out;
	}

	$out['galleries']  = 0;
	$out['print_shop'] = 0;
	$out['sessions']   = 1;
	return $out;
}

/**
 * Cheap existence check: any published lead with appointment_date meta.
 *
 * Capped at one row. Skipped when features.appointments is already on.
 * Tests may force a bool via filter `mankai_portal_modules_has_dated_lead_appointment`.
 *
 * @return bool
 */
function mankai_portal_modules_studio_has_dated_lead_appointment() {
	$forced = apply_filters( 'mankai_portal_modules_has_dated_lead_appointment', null );
	if ( is_bool( $forced ) ) {
		return $forced;
	}
	if ( ! function_exists( 'get_posts' ) ) {
		return false;
	}

	$lead_cpt = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
	$ids      = get_posts(
		array(
			'post_type'              => $lead_cpt,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_appointment_date',
					'compare' => 'EXISTS',
				),
			),
		)
	);

	return ! empty( $ids );
}

/**
 * Whether this request may write the one-shot module flag migrate.
 *
 * Bounded to wp-admin (admin_init). Never runs on the public front-end.
 *
 * @return bool
 */
function mankai_portal_modules_migration_context_allowed() {
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return false;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return false;
	}
	if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
		return false;
	}
	if ( function_exists( 'is_admin' ) && ! is_admin() ) {
		return false;
	}
	if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	return true;
}

/**
 * One-shot: copy portal_mode into features.* flags.
 *
 * Never calls cp_portal_apply_portal_mode. Never resets shell.menu_items.
 * Never changes portal_mode. Never rewrites session/gallery/print posts.
 *
 * @return bool True when flags were written this request.
 */
function mankai_portal_maybe_migrate_module_flags() {
	$stamp = defined( 'MANKAI_PORTAL_OPT_MODULES_MIGRATED' ) ? MANKAI_PORTAL_OPT_MODULES_MIGRATED : 'mankai_portal_modules_migrated';
	if ( ! empty( get_option( $stamp ) ) ) {
		return false;
	}
	if ( ! mankai_portal_modules_migration_context_allowed() ) {
		return false;
	}

	$opt = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$raw = get_option( $opt, false );
	if ( ! is_array( $raw ) ) {
		return false;
	}

	$stored_mode = sanitize_key( (string) ( $raw['portal_mode'] ?? '' ) );
	$mode        = ( 'photographer' === $stored_mode ) ? 'photographer' : 'developer';
	$features    = is_array( $raw['features'] ?? null ) ? $raw['features'] : array();

	$has_dated_lead = false;
	if ( 'photographer' !== $mode && empty( $features['appointments'] ) ) {
		$has_dated_lead = mankai_portal_modules_studio_has_dated_lead_appointment();
	}

	$raw['features'] = mankai_portal_modules_features_from_portal_mode( $mode, $features, $has_dated_lead );

	update_option( $opt, $raw );
	update_option( $stamp, '1' );

	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	} elseif ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $opt, 'options' );
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}

	return true;
}

/**
 * Whether a posted module toggle is on (hidden 0 + checkbox 1).
 *
 * @param array<string,mixed> $posted Posted flags.
 * @param string              $key    sessions|galleries|print.
 * @return bool
 */
function mankai_portal_modules_posted_flag_on( array $posted, $key ) {
	$key = sanitize_key( (string) $key );
	if ( ! array_key_exists( $key, $posted ) ) {
		return false;
	}
	$v = $posted[ $key ];
	if ( is_array( $v ) ) {
		return false;
	}
	return '0' !== (string) $v && '' !== (string) $v && 0 !== $v && false !== $v;
}

/**
 * Merge posted module toggles into an existing features array.
 *
 * Galleries on forces sessions on. Sessions off is rejected: it is the only
 * work entity, so turning it off would leave the site with none. Writes
 * print_shop from posted `print`. Other feature keys are kept (a stored
 * `deliverables` flag too: that page is gone, Galleries took its place).
 *
 * @param array<string,mixed> $existing_features Stored features.
 * @param array<string,mixed> $posted            Posted module flags.
 * @return array{ok:bool,code:string,features:array<string,mixed>}
 */
function mankai_portal_modules_prepare_feature_update( array $existing_features, array $posted ) {
	$sessions  = mankai_portal_modules_posted_flag_on( $posted, 'sessions' );
	$galleries = mankai_portal_modules_posted_flag_on( $posted, 'galleries' );
	$print     = mankai_portal_modules_posted_flag_on( $posted, 'print' );

	if ( $galleries ) {
		$sessions = true;
	}

	if ( ! $sessions ) {
		return array(
			'ok'       => false,
			'code'     => 'sessions_required',
			'features' => $existing_features,
		);
	}

	$out               = $existing_features;
	$out['sessions']   = $sessions ? 1 : 0;
	$out['galleries']  = $galleries ? 1 : 0;
	$out['print_shop'] = $print ? 1 : 0;

	return array(
		'ok'       => true,
		'code'     => '',
		'features' => $out,
	);
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_portal_maybe_migrate_module_flags', 11 );
}

require_once __DIR__ . '/appt-type-migrate.php';
require_once __DIR__ . '/lead-appt-migrate.php';
