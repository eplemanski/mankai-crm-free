<?php
/**
 * Client profile Sessions visibility from the module dimmer.
 *
 * Decides which sections, empty copy, and add actions the profile (and the
 * workspace action sheet) should show.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the client profile should surface Sessions.
 *
 * @return array{sessions:bool}
 */
function mankai_admin_portal_profile_work_modules() {
	$sessions = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );

	return array(
		'sessions' => (bool) $sessions,
	);
}

/**
 * Labels and empty-state copy for the client profile work section.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return array<string, mixed>
 */
function mankai_admin_portal_profile_work_copy( $mods = null ) {
	if ( ! is_array( $mods ) ) {
		$mods = mankai_admin_portal_profile_work_modules();
	}

	$sessions = ! empty( $mods['sessions'] );

	$copy = array(
		'sessions'             => $sessions,
		'show_section'         => $sessions,
		'snap_label'           => '',
		'section_title'        => '',
		'browse_aria'          => '',
		'empty_title'          => __( 'Nothing booked yet', 'mankai-crm' ),
		'empty_path_lede'      => __( 'When work starts for this client, their story will show up here.', 'mankai-crm' ),
		'empty_cta_lede'       => __( 'Nothing booked yet. Create work to track progress here.', 'mankai-crm' ),
		'convert_add_label'    => '',
		'primary_add_label'    => '',
		'empty_add_label_long' => '',
		'add_session_label'    => __( 'Add session', 'mankai-crm' ),
		'all_sessions_label'   => __( 'All sessions', 'mankai-crm' ),
	);

	if ( $sessions ) {
		$copy['snap_label']           = __( 'Sessions', 'mankai-crm' );
		$copy['section_title']        = __( 'Sessions & progress', 'mankai-crm' );
		$copy['browse_aria']          = __( 'Browse sessions', 'mankai-crm' );
		$copy['empty_title']          = __( 'No sessions yet', 'mankai-crm' );
		$copy['empty_path_lede']      = __( 'When this client books online, from a quote, or by you, their story will show up here.', 'mankai-crm' );
		$copy['empty_cta_lede']       = __( 'No sessions yet. Create one to track progress here.', 'mankai-crm' );
		$copy['convert_add_label']    = __( 'Add session', 'mankai-crm' );
		$copy['primary_add_label']    = __( 'Add session', 'mankai-crm' );
		$copy['empty_add_label_long'] = __( 'Add session', 'mankai-crm' );
	}

	return $copy;
}

/**
 * Drop session IDs the profile should not surface (Sessions module off).
 *
 * @param array<int, mixed>          $sessions Session IDs or posts.
 * @param array{sessions?:bool}|null $mods     Optional override.
 * @return array{sessions:array<int, mixed>}
 */
function mankai_admin_portal_profile_filter_work_posts( $sessions, $mods = null ) {
	$copy = mankai_admin_portal_profile_work_copy( $mods );
	if ( empty( $copy['sessions'] ) ) {
		$sessions = array();
	}

	return array(
		'sessions' => is_array( $sessions ) ? $sessions : array(),
	);
}

/**
 * Create-session URL for a client profile.
 *
 * Primary URL is the session create URL when Sessions is on.
 *
 * @param int                        $user_id WP user ID.
 * @param array<string, mixed>       $extra   Extra query args (e.g. cp_surface).
 * @param array{sessions?:bool}|null $mods    Optional override.
 * @return array{session:string,primary:string}
 */
function mankai_admin_portal_profile_create_urls( $user_id, array $extra = array(), $mods = null ) {
	$copy    = mankai_admin_portal_profile_work_copy( $mods );
	$out     = array(
		'session' => '',
		'primary' => '',
	);
	$user_id = absint( $user_id );
	if ( $user_id < 1 || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return $out;
	}

	if ( ! empty( $copy['sessions'] ) ) {
		$out['session'] = mankai_admin_portal_url(
			'sessions',
			array_merge(
				array(
					'cp_add_session' => 1,
					'cp_user_id'     => $user_id,
				),
				$extra
			)
		);
	}
	$out['primary'] = $out['session'];

	return $out;
}

/**
 * Action-sheet / command-bar flags and URLs for profile work CTAs.
 *
 * @param int                        $user_id WP user ID.
 * @param array<string, mixed>       $extra   Extra query args for create URLs.
 * @param array{sessions?:bool}|null $mods    Optional override.
 * @return array<string, mixed>
 */
function mankai_admin_portal_profile_work_action_args( $user_id, array $extra = array(), $mods = null ) {
	$copy = mankai_admin_portal_profile_work_copy( $mods );
	$urls = mankai_admin_portal_profile_create_urls( $user_id, $extra, $mods );

	$all_sessions = '';
	if ( function_exists( 'mankai_admin_portal_url' ) && ! empty( $copy['sessions'] ) ) {
		$all_sessions = mankai_admin_portal_url( 'sessions' );
	}

	return array(
		'show_sessions'      => ! empty( $copy['sessions'] ),
		'create_session_url' => $urls['session'],
		'create_entity_url'  => $urls['primary'],
		'all_sessions_url'   => $all_sessions,
		'all_entities_url'   => $all_sessions,
		'is_photo'           => ! empty( $copy['sessions'] ),
		'work_copy'          => $copy,
	);
}
