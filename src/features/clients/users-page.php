<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/runs-site.php'; // rules-allow: file-size main's line, merged as main has it.
require_once __DIR__ . '/profile-modules.php';
require_once __DIR__ . '/new-inquiries.php';
require_once __DIR__ . '/list-filters.php';
require_once __DIR__ . '/list-badges.php';
require_once __DIR__ . '/password-reset.php';
require_once __DIR__ . '/user-profile-data.php';
require_once __DIR__ . '/user-profile-sections.php';
require_once __DIR__ . '/users-list-sections.php';
require_once __DIR__ . '/user-profile-timelines.php';
require_once __DIR__ . '/user-edit-sections.php';

/**
 * Renders the staff clients page, including lead views that share this route.
 *
 * @return void No return value.
 */
function mankai_admin_portal_users_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'You do not have permission to view this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	// Leads admin maps to this route. Lead actions (convert, delete, the status, notes and
	// appointment forms) finish before the page starts: lead-actions.php, from the early actions.

	if ( ! empty( $_GET['mankai_add_client'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only: redirects to the add dialog.
		wp_safe_redirect( mankai_admin_portal_url( 'users', array( 'cp_open_add_client' => '1' ) ) );
		exit;
	}

	$mankai_user_id      = isset( $_GET['cp_user_id'] ) ? absint( $_GET['cp_user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
	$mankai_user_archive = isset( $_GET['cp_user_archive'] ) ? sanitize_key( (string) wp_unslash( $_GET['cp_user_archive'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.

	if ( $mankai_user_id > 0 && $mankai_user_archive ) {
		mankai_admin_portal_render_user_archive_screen( $mankai_user_id, $mankai_user_archive );
		return;
	}

	// Desktop default: Session Types-style list + stacked panes.
	// Escape hatches: ?cp_ws=1 (old workspace), ?cp_ws_classic=1 (old table),
	// mobile surface (existing mobile/workspace path).
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/list-hub.php' );
	}
	if ( function_exists( 'mankai_admin_portal_clients_hub_should_render' )
		&& mankai_admin_portal_clients_hub_should_render()
		&& function_exists( 'mankai_admin_portal_render_clients_hub' ) ) {
		mankai_admin_portal_render_clients_hub();
		return;
	}

	if ( empty( $_GET['cp_ws_classic'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
		&& function_exists( 'mankai_workspace_render_entity_request' )
		&& mankai_workspace_render_entity_request( 'client' ) ) {
		return;
	}

	// Classic / mobile fallback: lead detail full page.
	if ( ! empty( $_GET['cp_view_lead'] ) && absint( $_GET['cp_view_lead'] ) > 0 && function_exists( 'mankai_portal_admin_leads_page' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
		mankai_portal_admin_leads_page();
		return;
	}

	$mankai_edit_user_id = isset( $_GET['cp_edit_user'] ) ? absint( $_GET['cp_edit_user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
	if ( $mankai_edit_user_id > 0 && get_userdata( $mankai_edit_user_id ) ) {
		mankai_admin_portal_render_user_edit_screen( $mankai_edit_user_id );
		return;
	}

	if ( $mankai_user_id > 0 ) {
		mankai_admin_portal_render_user_profile( $mankai_user_id );
	} else {
		mankai_admin_portal_render_users_list();
	}
}

// ---------------------------------------------------------------------------
// Data helpers
// ---------------------------------------------------------------------------

/**
 * WordPress roles that represent client-facing accounts in the CRM directory.
 *
 * @return string[]
 */
function mankai_admin_portal_get_client_directory_roles() {
	/**
	 * Role slugs for client accounts, after the `mankai_portal_client_directory_roles` filter.
	 *
	 * @var string[] $roles
	 */
	$roles = apply_filters(
		'mankai_portal_client_directory_roles',
		array( 'subscriber', 'customer', 'client' )
	);

	return array_values( array_filter( array_map( 'sanitize_key', (array) $roles ) ) );
}

/**
 * CRM staff and non-client WP accounts are excluded from the clients/leads directory.
 *
 * @param \WP_User|int $user User object or ID.
 * @return bool
 */
function mankai_admin_portal_user_excluded_from_clients_list( $user ) {
	if ( is_numeric( $user ) ) {
		$user = get_userdata( (int) $user );
	}
	if ( ! $user instanceof WP_User ) {
		return false;
	}

	$roles = array_map( 'strtolower', (array) $user->roles );

	if ( in_array( 'administrator', $roles, true ) || mankai_portal_user_is_unconfirmed_placeholder( $user ) ) {
		return true;
	}

	if ( user_can( (int) $user->ID, 'manage_options' ) ) {
		return true;
	}

	$client_roles = array_map( 'strtolower', mankai_admin_portal_get_client_directory_roles() );

	return ! (bool) array_intersect( $roles, $client_roles );
}

/**
 * Every user ID that has at least one published session, in one query (no cap, so no client is shown as a lead).
 *
 * @return int[]
 */
function mankai_admin_portal_user_ids_with_sessions() {
	global $wpdb;
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$values      = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key = 'mankai_client_user_id'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table names.
			$session_cpt
		)
	);
	return array_values( array_filter( array_map( 'absint', (array) $values ) ) );
}

/**
 * Classify WP users for the admin clients list and related pickers.
 *
 * A session makes a contact a Client, and so does the studio adding them as a client (mankai_portal_client_type,
 * list-hub.php); everyone else with a WP account is a Lead. CRM staff are omitted. An erased account
 * (privacy/account.php) stays on the list only as a Client, for what it owes, and is never offered to pick.
 *
 * @param bool $to_pick For a picker of people to do new work for: no erased accounts at all.
 * @return array<int, array<string, mixed>> Rows with user, type (Client|Lead).
 */
function mankai_admin_portal_classify_users( $to_pick = false ) {
	$client_roles = mankai_admin_portal_get_client_directory_roles();
	$user_query   = array( 'fields' => 'all' );
	if ( ! empty( $client_roles ) ) {
		$user_query['role__in'] = $client_roles;
	}
	$users = get_users( $user_query );

	$client_uid_map = array_fill_keys( mankai_admin_portal_user_ids_with_sessions(), true );

	$classified = array();
	foreach ( $users as $user ) {
		if ( mankai_admin_portal_user_excluded_from_clients_list( $user ) ) {
			continue;
		}

		$uid    = $user->ID;
		$type   = ! empty( $client_uid_map[ $uid ] ) || 'client' === get_user_meta( $uid, 'mankai_portal_client_type', true ) ? 'Client' : 'Lead';
		$erased = function_exists( 'mankai_privacy_is_placeholder_email' ) && mankai_privacy_is_placeholder_email( $user->user_email );
		if ( $erased && ( $to_pick || 'Lead' === $type ) ) {
			continue;
		}
		$classified[] = array(
			'user' => $user,
			'type' => $type,
		);
	}

	return $classified;
}

/**
 * Append lead records that have no WordPress user (email-only prospects).
 * They are not returned by get_users() so they must be merged for the Users / Leads list.
 *
 * @param array<int, array<string, mixed>> $classified Rows from mankai_admin_portal_classify_users().
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_append_email_only_leads( array $classified ) {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return $classified;
	}

	$lead_ids = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_LEAD_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
		)
	);

	$seen_emails = array();
	$has_account = mankai_admin_portal_lead_emails_with_accounts( $lead_ids );

	foreach ( $lead_ids as $lid ) {
		$uid = absint( get_post_meta( $lid, 'mankai_client_user_id', true ) );
		if ( $uid && get_userdata( $uid ) ) {
			continue;
		}

		$converted = absint( get_post_meta( $lid, 'mankai_converted_to', true ) );
		if ( $converted ) {
			continue;
		}

		$email = strtolower( trim( (string) sanitize_email( get_post_meta( $lid, 'mankai_client_email', true ) ) ) );
		if ( ! is_email( $email ) ) {
			continue;
		}

		// Covered by a WP user row (should already show as Lead when email matches).
		if ( isset( $has_account[ $email ] ) ) {
			continue;
		}

		if ( isset( $seen_emails[ $email ] ) ) {
			continue;
		}
		$seen_emails[ $email ] = true;

		$post = get_post( $lid );
		if ( ! $post ) {
			continue;
		}

		$name = $post->post_title ? $post->post_title : $email;

		$classified[] = array(
			'user'               => null,
			'is_email_only_lead' => true,
			'lead_id'            => (int) $lid,
			'lead_name'          => $name,
			'lead_email'         => $email,
			'type'               => 'Lead',
		);
	}

	return $classified;
}

/**
 * Translate user list / profile type badge (internal values remain Client|Lead).
 *
 * @param string $type Internal type slug.
 * @return string
 */
function mankai_admin_portal_translate_user_type_label( $type ) {
	switch ( (string) $type ) {
		case 'Client':
			return __( 'Client', 'mankai-crm' );
		case 'Lead':
			return __( 'Lead', 'mankai-crm' );
		default:
			return (string) $type;
	}
}

/**
 * Returns the status pill HTML for a Client or Lead type.
 *
 * @param string $type Internal type value, Client or Lead.
 * @return string Escaped pill markup.
 */
function mankai_admin_portal_get_type_badge_html( $type ) {
	$variant = 'Client' === $type ? 'confirmed' : ( 'Lead' === $type ? 'booked' : '' );
	$cls     = 'cp-admin-status' . ( $variant ? ' cp-admin-status--' . $variant : '' );
	return '<span class="' . esc_attr( $cls ) . '">' . esc_html( mankai_admin_portal_translate_user_type_label( $type ) ) . '</span>';
}

/**
 * Clients list: formatted currency (emphasized for scan).
 *
 * @param float $amount Amount.
 * @return string Safe HTML.
 */
function mankai_admin_portal_format_client_list_money_html( $amount ) {
	$amount = (float) $amount;
	if ( function_exists( 'mankai_portal_format_money' ) ) {
		return '<span class="cp-users-money">' . mankai_portal_format_money( $amount ) . '</span>';
	}
	return '<span class="cp-users-money cp-money"><strong>$</strong>' . esc_html( number_format( $amount, 2 ) ) . '</span>';
}

// ---------------------------------------------------------------------------
// Add client / lead - AJAX (two-step modal on users list)
// ---------------------------------------------------------------------------

/**
 * AJAX: create a WordPress client account (same rules as former add-client page POST).
 */
function mankai_portal_ajax_add_client() {
	check_ajax_referer( 'mankai_add_client', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'You do not have permission to do that.', 'mankai-crm' ),
			)
		);
	}

	$first = isset( $_POST['cp_client_first'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_client_first'] ) ) : '';
	$last  = isset( $_POST['cp_client_last'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_client_last'] ) ) : '';
	$email = isset( $_POST['cp_client_email'] ) ? sanitize_email( wp_unslash( $_POST['cp_client_email'] ) ) : '';
	$phone = isset( $_POST['cp_client_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_client_phone'] ) ) : '';

	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'mankai-crm' ) ) );
	}

	if ( ! function_exists( 'mankai_portal_create_new_client_user' ) ) {
		wp_send_json_error( array( 'message' => __( 'Could not create account.', 'mankai-crm' ) ) );
	}

	$uid = mankai_portal_create_new_client_user( $email, $first, $last );
	if ( is_wp_error( $uid ) ) {
		if ( 'exists' === $uid->get_error_code() ) {
			$data     = $uid->get_error_data();
			$exist_id = isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0;
			$prof     = $exist_id && function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'users', array( 'cp_user_id' => $exist_id ) )
				: '';
			if ( $prof ) {
				$msg = sprintf(
					wp_kses(
						/* translators: %s: URL to existing client profile. */
						__( 'An account with this email already exists. <a href="%s">Open their profile</a>.', 'mankai-crm' ),
						array( 'a' => array( 'href' => array() ) )
					),
					esc_url( $prof )
				);
			} else {
				$msg = $uid->get_error_message();
			}
			wp_send_json_error( array( 'message' => $msg ) );
		}
		wp_send_json_error( array( 'message' => $uid->get_error_message() ) );
	}

	if ( $phone ) {
		mankai_portal_set_user_phone( (int) $uid, $phone );
	}

	$redirect = mankai_admin_portal_url(
		'users',
		array(
			'cp_user_id' => (int) $uid,
			'created'    => '1',
		)
	);

	wp_send_json_success(
		array(
			'redirect_url' => $redirect,
			'user_id'      => (int) $uid,
		)
	);
}

/**
 * Set a user's CRM profile photo from a Filebase / media library attachment (AJAX).
 */
function mankai_portal_ajax_set_user_avatar() {
	check_ajax_referer( 'mankai_portal_user_avatar', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ) );
	}

	$user_id       = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
	$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
	$user          = $user_id ? get_userdata( $user_id ) : null;

	if ( ! $user ) {
		wp_send_json_error( array( 'message' => __( 'User not found.', 'mankai-crm' ) ) );
	}

	if ( ! function_exists( 'mankai_portal_assign_user_avatar_attachment' ) ) {
		wp_send_json_error( array( 'message' => __( 'Could not save profile photo.', 'mankai-crm' ) ) );
	}

	$result = mankai_portal_assign_user_avatar_attachment( $user_id, $attachment_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	$url = function_exists( 'mankai_portal_get_user_profile_picture_url' )
		? mankai_portal_get_user_profile_picture_url( $user_id )
		: wp_get_attachment_image_url( $attachment_id, 'thumbnail' );

	wp_send_json_success(
		array(
			'message'       => __( 'Profile photo updated.', 'mankai-crm' ),
			'url'           => $url ? (string) $url : '',
			'attachment_id' => $attachment_id,
		)
	);
}


/**
 * Return editable WordPress roles in a way that also works on the front-end portal.
 * get_editable_roles() lives in wp-admin/includes/user.php and is not loaded on the front end,
 * so we replicate it via wp_roles() + the `editable_roles` filter.
 *
 * @return array<string, array<string, mixed>> Role slug => role data (with 'name').
 */
function mankai_portal_get_editable_roles_safe() {
	if ( function_exists( 'get_editable_roles' ) ) {
		return get_editable_roles();
	}
	$all_roles = array();
	if ( function_exists( 'wp_roles' ) ) {
		$all_roles = wp_roles()->roles;
	}
	$all_roles = is_array( $all_roles ) ? $all_roles : array();
	/** This filter is documented in wp-admin/includes/user.php */
	$editable = apply_filters( 'editable_roles', $all_roles ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter, applied so the role list matches wp-admin's.
	return is_array( $editable ) ? $editable : array();
}

// ---------------------------------------------------------------------------
// Users list
// ---------------------------------------------------------------------------

/**
 * Build a clients hub type-tab URL preserving search + last-activity sort.
 *
 * @param string                $base_url      Users hub base URL.
 * @param string                $type_key      cp_type value or '' for All.
 * @param string                $search_term   cp_search string.
 * @param array<string, string> $sort_preserve Optional cp_users_sort/order.
 * @return string
 */
function mankai_clients_users_list_build_type_url( $base_url, $type_key, $search_term, array $sort_preserve = array() ) {
	$url = $type_key ? add_query_arg( 'cp_type', $type_key, $base_url ) : remove_query_arg( array( 'cp_type', 'filter' ), $base_url );
	if ( '' !== $search_term ) {
		$url = add_query_arg( 'cp_search', $search_term, $url );
	}
	if ( ! empty( $sort_preserve ) ) {
		$url = add_query_arg( $sort_preserve, $url );
	}
	return $url;
}

/**
 * Clients / leads list query and filter state (no HTML). Used by desktop list and mobile renderer.
 *
 * @param array|null $get_args Optional GET-like array; defaults to {@see $_GET}.
 * @return array{legacy_filter: string, type_filter: string, search_term: string, users_sort: string, users_order: string, count_all: int, classified: array<int, array<string, mixed>>, metrics_by_uid: array<int, array<string, mixed>>, base_url: string, search_action: string, open_add_client: bool, add_client_nonce: string, list_profile_args: array<string, string>, type_counts: array<string, int>, sort_preserve: array<string, string>, last_activity_sort_url: string, hub_label: string}
 */
function mankai_clients_get_list_data( $get_args = null ) {
	if ( null === $get_args ) {
		$get_args = mankai_request_get_source(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.
	}

	$legacy_filter = isset( $get_args['filter'] ) ? sanitize_text_field( wp_unslash( $get_args['filter'] ) ) : '';
	$type_filter   = isset( $get_args['cp_type'] ) ? sanitize_key( wp_unslash( $get_args['cp_type'] ) ) : '';
	if ( '' === $type_filter && 'leads' === $legacy_filter ) {
		$type_filter = 'lead';
	}
	// Legacy visitor filter - all WP accounts are now leads or clients.
	if ( 'visitor' === $type_filter ) {
		$type_filter = 'lead';
	}

	$search_term = isset( $get_args['cp_search'] ) ? sanitize_text_field( wp_unslash( $get_args['cp_search'] ) ) : '';

	$users_sort  = isset( $get_args['cp_users_sort'] ) ? sanitize_key( wp_unslash( $get_args['cp_users_sort'] ) ) : '';
	$users_order = isset( $get_args['cp_users_order'] ) ? strtolower( sanitize_key( wp_unslash( $get_args['cp_users_order'] ) ) ) : 'desc';
	if ( ! in_array( $users_order, array( 'asc', 'desc' ), true ) ) {
		$users_order = 'desc';
	}

	$classified_full = mankai_admin_portal_classify_users();
	$classified_full = mankai_admin_portal_append_email_only_leads( $classified_full );

	$count_all  = count( $classified_full );
	$classified = $classified_full;
	if ( '' !== $search_term ) {
		$q          = strtolower( $search_term );
		$classified = array_filter(
			$classified,
			static function ( $entry ) use ( $q ) {
				if ( ! empty( $entry['is_email_only_lead'] ) ) {
					$hay = strtolower( ( $entry['lead_name'] ?? '' ) . ' ' . ( $entry['lead_email'] ?? '' ) );
					return ( strpos( $hay, $q ) !== false );
				}
				$user = $entry['user'];
				$name = mankai_i18n_full_name( $user->first_name, $user->last_name );
				if ( '' === $name ) {
					$name = $user->display_name;
				}
				$hay = strtolower( $name . ' ' . $user->user_email );
				return ( strpos( $hay, $q ) !== false );
			}
		);
	}

	// The tag (list-filters.php), how many of the people left each type holds (the Type filters' counts), the type.
	$classified  = mankai_admin_portal_clients_list_in_tag( $classified, $get_args );
	$type_counts = mankai_admin_portal_clients_list_type_counts( $classified );
	$classified  = mankai_admin_portal_clients_list_in_type( $classified, $type_filter );

	// Legacy sort key from older lists.
	if ( 'last_booked' === $users_sort ) {
		$users_sort = 'last_activity';
	}

	$classified = array_values( $classified );

	$uids_for_metrics = array();
	foreach ( $classified as $row ) {
		if ( empty( $row['is_email_only_lead'] ) && ! empty( $row['user'] ) && $row['user'] instanceof WP_User ) {
			$uids_for_metrics[] = (int) $row['user']->ID;
		}
	}
	$metrics_by_uid = function_exists( 'mankai_admin_portal_client_list_metrics_for_uids' )
		? mankai_admin_portal_client_list_metrics_for_uids( $uids_for_metrics )
		: array();

	if ( 'last_activity' === $users_sort ) {
		usort(
			$classified,
			static function ( $a, $b ) use ( $users_order, $metrics_by_uid ) {
				$get_ts = static function ( $row ) use ( $metrics_by_uid ) {
					if ( ! empty( $row['is_email_only_lead'] ) ) {
						return 0;
					}
					if ( empty( $row['user'] ) || ! ( $row['user'] instanceof WP_User ) ) {
						return 0;
					}
					$uid = (int) $row['user']->ID;
					$m   = $metrics_by_uid[ $uid ] ?? array();
					return (int) ( $m['last_activity_ts'] ?? 0 );
				};
				$ta     = $get_ts( $a );
				$tb     = $get_ts( $b );
				if ( $ta === $tb ) {
					return 0;
				}
				if ( 'asc' === $users_order ) {
					if ( $ta <= 0 ) {
						return 1;
					}
					if ( $tb <= 0 ) {
						return -1;
					}
					return $ta <=> $tb;
				}
				if ( $ta <= 0 ) {
					return 1;
				}
				if ( $tb <= 0 ) {
					return -1;
				}
				return $tb <=> $ta;
			}
		);
	}

	$base_url         = mankai_admin_portal_url( 'users' );
	$search_action    = $base_url;
	$open_add_client  = ! empty( $get_args['cp_open_add_client'] );
	$add_client_nonce = wp_create_nonce( 'mankai_add_client' );

	$list_profile_args = array();
	if ( $type_filter ) {
		$list_profile_args['cp_type'] = $type_filter;
	}
	if ( '' !== $search_term ) {
		$list_profile_args['cp_search'] = $search_term;
	}
	if ( 'last_activity' === $users_sort ) {
		$list_profile_args['cp_users_sort']  = 'last_activity';
		$list_profile_args['cp_users_order'] = $users_order;
	}

	$sort_preserve = array();
	if ( 'last_activity' === $users_sort ) {
		$sort_preserve['cp_users_sort']  = 'last_activity';
		$sort_preserve['cp_users_order'] = $users_order;
	}

	// Last activity orders newest first, then flips; the type and search stay (their values escaped).
	$toggle_la_order        = ( 'last_activity' === $users_sort && 'desc' === $users_order ) ? 'asc' : 'desc';
	$sort_query             = array(
		'cp_type'        => (string) $type_filter,
		'cp_search'      => $search_term,
		'cp_users_sort'  => 'last_activity',
		'cp_users_order' => $toggle_la_order,
	);
	$last_activity_sort_url = add_query_arg( array_map( 'rawurlencode', array_filter( $sort_query, static fn( $value ) => '' !== (string) $value ) ), $base_url );

	$hub_label = 'lead' === $type_filter ? __( 'Leads', 'mankai-crm' ) : __( 'Clients', 'mankai-crm' );

	$list_data = array(
		'legacy_filter'          => $legacy_filter,
		'type_filter'            => $type_filter,
		'search_term'            => $search_term,
		'users_sort'             => $users_sort,
		'users_order'            => $users_order,
		'count_all'              => $count_all,
		'classified'             => $classified,
		'metrics_by_uid'         => $metrics_by_uid,
		'base_url'               => $base_url,
		'search_action'          => $search_action,
		'open_add_client'        => $open_add_client,
		'add_client_nonce'       => $add_client_nonce,
		'list_profile_args'      => $list_profile_args,
		'type_counts'            => $type_counts,
		'sort_preserve'          => $sort_preserve,
		'last_activity_sort_url' => $last_activity_sort_url,
		'hub_label'              => $hub_label,
	);
	return mankai_admin_portal_clients_list_with_tag( $list_data, $get_args );
}

/**
 * The classic clients list (?cp_ws_classic=1): its toolbar and table, loading in place, and the
 * add client or lead dialog.
 * Its pieces are in users-list-sections.php.
 */
function mankai_admin_portal_render_users_list() {
	$list_data = mankai_clients_get_list_data( mankai_request_get_source() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.
	extract( $list_data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

	mankai_admin_portal_users_list_register_command_bar( $hub_label );

	?>
	<div class="wrap admin-page-layout cp-admin-wrap cp-ap-list-page cp-clients-list-page cp-clients-rail-page cp-clients-list-page--portal-shell">
	<div class="crm-page-head cp-ap-list-page-head cp-clients-list-head--portal-shell">
		<div class="cp-ap-list-title-line">
			<div class="cp-ap-list-title-stack">
				<h1 class="crm-page-head__title screen-reader-text"><?php echo esc_html( $hub_label ); ?></h1>
				<p class="crm-page-head__subtitle screen-reader-text"><?php echo esc_html__( 'Search by name or email, filter by type, and open a profile.', 'mankai-crm' ); ?></p>
			</div>
		</div>
	</div>

	<?php
	$clients_list_has_any = $count_all > 0;

	// The type pills, search and Filters (list-filters.php), then the list or its empty state: what they
	// redraw in place. Every link here stays on the classic list (?cp_ws_classic=1).
	echo '<div class="crm-table-wrap cp-ap-card-list-wrap cp-ap-card-list-wrap--with-toolbar">';
	mankai_admin_portal_users_list_echo_table_toolbar( $list_data );
	echo '<div class="cp-users-list-body"' . mankai_admin_portal_live_region_attrs( 'users-classic-list' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an escaped attribute.
	if ( empty( $classified ) ) :
		mankai_admin_portal_users_list_render_empty_state( $clients_list_has_any, $base_url );
	else :
		$classic_list_url = add_query_arg( array_map( 'rawurlencode', array_merge( $list_profile_args, array( 'cp_ws_classic' => '1' ) ) ), $base_url );
		$classic_page     = function_exists( 'mankai_ap_paginate_items' ) ? mankai_ap_paginate_items( $classified, 'cp_users_page', 20 ) : null;
		$classified       = is_array( $classic_page ) ? $classic_page['items'] : $classified;
		mankai_admin_portal_users_list_render_table( $classified, $list_profile_args, $list_data['metrics_by_uid'], $last_activity_sort_url, $users_sort, $users_order );
		if ( is_array( $classic_page ) && (int) $classic_page['total'] > 0 && function_exists( 'mankai_ap_echo_list_pagination' ) ) {
			echo '<div class="cp-users-pages" data-cp-live-links>';
			mankai_ap_echo_list_pagination(
				$classic_page,
				$classic_list_url,
				array(
					'aria_label' => __( 'Client list pagination', 'mankai-crm' ),
					'item_label' => __( 'people', 'mankai-crm' ),
				)
			);
			echo '</div>';
		}
	endif;
	echo '</div></div>'; // The list, then the card.
	?>
	<?php
	if ( isset( $_GET['cp_debug_standing'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only debug view for administrators.
		$m   = function_exists( 'mankai_portal_client_overdue_user_map' ) ? mankai_portal_client_overdue_user_map() : array();
		$ids = array_keys( $m );
		$ids = array_map( 'absint', $ids );
		sort( $ids );
		$ids_s = $ids ? implode( ', ', $ids ) : '';
		echo '<div class="notice notice-info inline"><p><strong>cp_debug_standing</strong> - ';
		echo esc_html__( 'Overdue user IDs:', 'mankai-crm' );
		echo ' ' . esc_html( $ids_s ? $ids_s : __( '(none)', 'mankai-crm' ) );
		echo '</p></div>';
	}
	?>
	<?php
	mankai_admin_portal_print_shell_filters_dialog_script( 'cp-users-shell-filters-toggle', 'cp-users-shell-filters-panel' );
	mankai_admin_portal_users_list_render_add_client_dialog();
	mankai_admin_portal_users_list_print_add_client_script( $add_client_nonce, $open_add_client );
}

// ---------------------------------------------------------------------------
// User profile – helper: relationship story (path-aware guided beats)
// ---------------------------------------------------------------------------

/**
 * Format a meta/post date for story beats.
 *
 * @param string $raw Raw date string.
 * @return string
 */
function mankai_up_story_fmt_date( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	$ts = strtotime( $raw );
	return $ts ? mankai_portal_client_date_wall( 'short_year', $ts ) : '';
}

/**
 * Append a story beat (only relevant steps; skipped paths are omitted entirely).
 *
 * @param array  $beats Beats list (by ref).
 * @param string $key   Stable key.
 * @param string $label Short title.
 * @param string $detail Supporting sentence.
 * @param bool   $done  Whether complete.
 * @param string $date  Formatted date.
 */
function mankai_up_story_push_beat( array &$beats, $key, $label, $detail, $done, $date = '' ) {
	$beats[] = array(
		'key'    => (string) $key,
		'label'  => (string) $label,
		'detail' => (string) $detail,
		'done'   => (bool) $done,
		'active' => false,
		'date'   => (string) $date,
	);
}

/**
 * Mark the first incomplete beat as the "now" chapter.
 *
 * @param array $beats Beats.
 * @return array
 */
function mankai_up_story_mark_active( array $beats ) {
	$found = false;
	foreach ( $beats as $i => $beat ) {
		if ( ! $found && empty( $beat['done'] ) ) {
			$beats[ $i ]['active'] = true;
			$found                 = true;
		} else {
			$beats[ $i ]['active'] = false;
		}
	}
	return $beats;
}

/**
 * Contract status for an entity (booking + docs aware).
 *
 * @param int $eid Entity ID.
 * @return array{signed:bool,has_docs:bool,date:string,unsigned:bool,docs:array<int,array<string,mixed>>}
 */
function mankai_up_story_contract_state( $eid ) {
	$eid = absint( $eid );
	$out = array(
		'signed'   => false,
		'has_docs' => false,
		'unsigned' => false,
		'date'     => '',
		'docs'     => array(),
	);
	if ( ! $eid ) {
		return $out;
	}

	$sd = get_post_meta( $eid, 'mankai_contract_signed_date', true );
	if ( ! $sd ) {
		$sd = get_post_meta( $eid, '_mankai_contract_signed_at', true );
	}
	if ( $sd ) {
		$out['signed'] = true;
		$out['date']   = mankai_up_story_fmt_date( $sd );
	}

	if ( function_exists( 'mankai_portal_doc_get_project_instances' ) ) {
		$docs = mankai_portal_doc_get_project_instances( $eid );
		if ( ! empty( $docs ) ) {
			$out['has_docs'] = true;
			foreach ( $docs as $doc ) {
				if ( ! is_array( $doc ) ) {
					continue;
				}
				$is_signed     = function_exists( 'mankai_portal_doc_is_signed' ) && mankai_portal_doc_is_signed( $doc );
				$title         = ! empty( $doc['title'] ) ? (string) $doc['title'] : __( 'Contract', 'mankai-crm' );
				$cat           = isset( $doc['category'] ) ? sanitize_key( (string) $doc['category'] ) : '';
				$out['docs'][] = array(
					'title'  => $title,
					'cat'    => $cat,
					'signed' => $is_signed,
					'date'   => $is_signed && ! empty( $doc['signed_at'] ) ? mankai_up_story_fmt_date( $doc['signed_at'] ) : '',
				);
				if ( $is_signed ) {
					$out['signed'] = true;
					if ( '' === $out['date'] && ! empty( $doc['signed_at'] ) ) {
						$out['date'] = mankai_up_story_fmt_date( $doc['signed_at'] );
					}
				} else {
					$out['unsigned'] = true;
				}
			}
		}
	}

	return $out;
}

/**
 * Push one story beat per attached document (plus booking-level signed fallback).
 *
 * @param array  $beats Beats (by ref).
 * @param int    $eid   Entity ID.
 * @param string $path  Journey path key.
 */
function mankai_up_story_push_contract_beats( array &$beats, $eid, $path ) {
	$contract = mankai_up_story_contract_state( $eid );
	$docs     = $contract['docs'];

	if ( ! empty( $docs ) ) {
		foreach ( $docs as $i => $doc ) {
			$is_contractish = in_array( $doc['cat'], array( 'contract', 'agreement', '' ), true ) || false !== stripos( $doc['title'], 'contract' );
			$label_done     = $is_contractish
				? sprintf( /* translators: %s: document title */ __( '%s signed', 'mankai-crm' ), $doc['title'] )
				: sprintf( /* translators: %s: document title */ __( '%s complete', 'mankai-crm' ), $doc['title'] );
			$label_todo     = $doc['title'];
			$detail         = $doc['signed']
				? __( 'Signed by the client.', 'mankai-crm' )
				: __( 'Waiting on a signature.', 'mankai-crm' );
			mankai_up_story_push_beat(
				$beats,
				'doc_' . $i,
				$doc['signed'] ? $label_done : $label_todo,
				$detail,
				(bool) $doc['signed'],
				(string) $doc['date']
			);
		}
		return;
	}

	// No document instances — only show a generic contract beat when relevant.
	$expect = $contract['signed'] || in_array( $path, array( 'lead_quote_book', 'quote_book', 'lead_convert', 'staff_manual' ), true );
	if ( ! $expect ) {
		return;
	}
	mankai_up_story_push_beat(
		$beats,
		'contract',
		$contract['signed'] ? __( 'Contract signed', 'mankai-crm' ) : __( 'Contract', 'mankai-crm' ),
		$contract['signed']
			? __( 'Agreement signed.', 'mankai-crm' )
			: __( 'Send a contract when you are ready.', 'mankai-crm' ),
		(bool) $contract['signed'],
		(string) $contract['date']
	);
}

/**
 * Questionnaire beat when a form is attached or answers exist.
 *
 * @param array  $beats  Beats (by ref).
 * @param int    $eid    Entity ID.
 * @param string $etype  session.
 */
function mankai_up_story_push_questionnaire_beat( array &$beats, $eid, $etype ) {
	$eid = absint( $eid );
	if ( ! $eid ) {
		return;
	}

	$form_ref = (string) get_post_meta( $eid, '_mankai_questionnaire_form_id', true );
	$embedded = ( 1 === (int) get_post_meta( $eid, 'mankai_booking_questionnaire_embedded', true ) );
	$answers  = maybe_unserialize( get_post_meta( $eid, '_mankai_questionnaire_answers', true ) );
	$has_ans  = is_array( $answers ) && ! empty( $answers );
	$attached = ( '' !== $form_ref && '0' !== $form_ref ) || $embedded || $has_ans;

	if ( ! $attached ) {
		return;
	}

	$done = false;
	if ( 'session' === $etype && function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' ) ) {
		$done = (bool) mankai_portal_is_session_questionnaire_done_for_ui( $eid );
	} else {
		$done = (bool) get_post_meta( $eid, 'mankai_questionnaire_completed', true ) || $has_ans;
	}

	$title = __( 'Questionnaire', 'mankai-crm' );
	$form  = null;
	if ( $form_ref && function_exists( 'mankai_fb_get_form' ) ) {
		$form = mankai_fb_get_form( $form_ref );
	}
	if ( ( ! $form || empty( $form['title'] ) ) && function_exists( 'mankai_fb_get_form_for_post' ) ) {
		$form = mankai_fb_get_form_for_post( $eid );
	}
	if ( is_array( $form ) && ! empty( $form['title'] ) ) {
		$title = (string) $form['title'];
	}

	mankai_up_story_push_beat(
		$beats,
		'questionnaire',
		$done ? sprintf( /* translators: %s: questionnaire title */ __( '%s completed', 'mankai-crm' ), $title ) : $title,
		$done
			? __( 'Client answers are in.', 'mankai-crm' )
			: __( 'Waiting for the client to finish this form.', 'mankai-crm' ),
		$done,
		''
	);
}

/**
 * Delivery status for a session.
 *
 * @param int    $eid   Entity ID.
 * @param string $etype session.
 * @return array{done:bool,date:string,detail:string}
 */
function mankai_up_story_delivery_state( $eid, $etype ) {
	$eid = absint( $eid );
	$out = array(
		'done'   => false,
		'date'   => '',
		'detail' => '',
	);
	if ( ! $eid || 'session' !== $etype ) {
		return $out;
	}

	$gid = absint( get_post_meta( $eid, 'mankai_gallery_id', true ) );
	if ( $gid ) {
		$gs = (string) get_post_meta( $gid, 'mankai_gallery_status', true );
		if ( 'delivered' === $gs ) {
			$out['done']   = true;
			$out['date']   = mankai_up_story_fmt_date( get_post_meta( $gid, 'mankai_delivered_at', true ) );
			$out['detail'] = __( 'Gallery delivered to the client.', 'mankai-crm' );
		} elseif ( 'published' === $gs ) {
			$out['detail'] = __( 'Gallery is ready. Deliver when you are set.', 'mankai-crm' );
		} else {
			$out['detail'] = __( 'Gallery started; finish and deliver to close this out.', 'mankai-crm' );
		}
	} else {
		$out['detail'] = __( 'Create and deliver a gallery to finish this session.', 'mankai-crm' );
	}
	$ss = (string) get_post_meta( $eid, 'mankai_session_status', true );
	if ( ! $out['done'] && in_array( $ss, array( 'delivered', 'completed' ), true ) ) {
		$out['done']   = true;
		$out['detail'] = __( 'Session marked complete.', 'mankai-crm' );
	}

	return $out;
}

/**
 * Build a guided, path-aware story per session (and open quotes).
 *
 * Only includes beats that belong to this client's actual path — e.g. a direct
 * online booking never shows Lead or Quote steps. Its pieces are in user-profile-timelines.php.
 *
 * @param int       $user_id  WordPress user ID.
 * @param WP_Post[] $leads    Lead posts.
 * @param WP_Post[] $quotes   Quote posts.
 * @param array     $sessions Session IDs.
 * @param WP_Post[] $payments Payment posts.
 * @return array<int, array<string, mixed>>
 */
function mankai_up_build_timelines( $user_id, $leads, $quotes, $sessions, $payments ) {
	$work_copy = function_exists( 'mankai_admin_portal_profile_work_copy' ) ? mankai_admin_portal_profile_work_copy() : array();
	if ( isset( $work_copy['sessions'] ) && empty( $work_copy['sessions'] ) ) {
		$sessions = array();
	}
	$quote_index       = mankai_up_story_index_quotes( $quotes );
	$quotes_by_id      = $quote_index['quotes_by_id'];
	$quote_by_entity   = $quote_index['quote_by_entity'];
	$open_quotes       = $quote_index['open_quotes'];
	$lead_index        = mankai_up_story_index_leads( $leads );
	$lead_by_entity    = $lead_index['lead_by_entity'];
	$leads_by_id       = $lead_index['leads_by_id'];
	$payment_by_entity = mankai_up_story_payments_by_entity( $payments );

	$timelines = array();

	$all_entities = array();
	foreach ( $sessions as $sid ) {
		$all_entities[] = array(
			'id'    => (int) $sid,
			'type'  => 'session',
			'title' => get_the_title( $sid ),
		);
	}

	foreach ( $all_entities as $entity ) {
		$timelines[] = mankai_up_story_entity_timeline( $entity, $quotes_by_id, $quote_by_entity, $lead_by_entity, $leads_by_id, $payment_by_entity );
	}

	// Open quotes that never converted — their own story slides.
	foreach ( $open_quotes as $oq ) {
		$timelines[] = mankai_up_story_open_quote_timeline( $oq, $leads_by_id );
	}

	if ( empty( $timelines ) ) {
		$timelines[] = array(
			'title'      => ! empty( $work_copy['empty_title'] ) ? $work_copy['empty_title'] : __( 'No sessions yet', 'mankai-crm' ),
			'type'       => 'none',
			'path'       => 'empty',
			'path_label' => __( 'Not started', 'mankai-crm' ),
			'path_lede'  => ! empty( $work_copy['empty_path_lede'] ) ? $work_copy['empty_path_lede'] : __( 'When this client books online, from a quote, or by you, their story will show up here.', 'mankai-crm' ),
			'now_label'  => '',
			'milestones' => array(),
		);
	}

	return $timelines;
}

/**
 * Enriched session cards for the client profile.
 *
 * @param int[]     $sessions Session post IDs.
 * @param WP_Post[] $payments Payment posts (unused; kept for the caller's shape).
 * @param string    $mode     Historical entity-card key (unused).
 * @return array<int, array<string, mixed>>
 */
function mankai_up_build_entity_cards( $sessions, $payments, $mode ) {
	$cards = array();

	$status_colors = array(
		'active'      => '#16a34a',
		'confirmed'   => '#16a34a',
		'in_progress' => '#16a34a',
		'booked'      => '#16a34a',
		'completed'   => '#2563eb',
		'delivered'   => '#2563eb',
		'pending'     => '#d97706',
		'on_hold'     => '#d97706',
		'draft'       => '#d97706',
		'cancelled'   => '#dc2626',
		'canceled'    => '#dc2626',
		'no_show'     => '#b45309',
	);

	foreach ( $sessions as $sid ) {
		$title    = get_the_title( $sid );
		$status   = get_post_meta( $sid, 'mankai_session_status', true ) ? get_post_meta( $sid, 'mankai_session_status', true ) : 'active';
		$total    = function_exists( 'mankai_portal_get_billable_total_amount' )
			? (float) mankai_portal_get_billable_total_amount( $sid )
			: (float) get_post_meta( $sid, 'mankai_total_amount', true );
		$paid     = function_exists( 'mankai_portal_calc_paid_to_date' )
			? (float) mankai_portal_calc_paid_to_date( $sid )
			: 0.0;
		$date_raw = get_post_meta( $sid, 'mankai_session_date', true ) ? get_post_meta( $sid, 'mankai_session_date', true ) : get_the_date( 'Y-m-d', $sid );
		$date     = $date_raw ? mankai_portal_client_date_wall( 'short_year', strtotime( $date_raw ) ) : '';

		$next_step = mankai_up_get_next_step_session( $sid, $status, $paid, $total );

		$view_url    = mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $sid ) );
		$edit_url    = mankai_admin_portal_url( 'sessions', array( 'cp_edit_session' => $sid ) );
		$gallery_url = '';
		$gid         = absint( get_post_meta( $sid, 'mankai_gallery_id', true ) );
		if ( $gid > 0 ) {
			$gallery_url = mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gid ) );
		}

		$cards[] = array(
			'id'           => $sid,
			'title'        => $title,
			'type'         => 'session',
			'type_label'   => __( 'Session', 'mankai-crm' ),
			'status'       => $status,
			'status_label' => mankai_get_session_status_label( $status ),
			'status_color' => $status_colors[ strtolower( $status ) ] ?? '#525252',
			'total'        => $total,
			'paid'         => $paid,
			'date'         => $date,
			'next_step'    => $next_step,
			'view_url'     => $view_url,
			'edit_url'     => $edit_url,
			'gallery_url'  => $gallery_url,
		);
	}

	return $cards;
}

/**
 * Returns the next staff action for a session that is still open.
 *
 * @param int    $sid    Session post ID.
 * @param string $status Session status slug.
 * @param float  $paid   Amount paid so far.
 * @param float  $total  Billable total.
 * @return string Next action text, or an empty string when none applies.
 */
function mankai_up_get_next_step_session( $sid, $status, $paid, $total ) {
	if ( in_array( $status, array( 'completed', 'delivered', 'cancelled', 'canceled', 'no_show' ), true ) ) {
		return '';
	}

	$contract_signed = get_post_meta( $sid, 'mankai_contract_signed_date', true );
	if ( ! $contract_signed && function_exists( 'mankai_portal_doc_get_project_instances' ) ) {
		$docs         = mankai_portal_doc_get_project_instances( $sid );
		$has_unsigned = false;
		foreach ( $docs as $doc ) {
			if ( function_exists( 'mankai_portal_doc_is_signed' ) && ! mankai_portal_doc_is_signed( $doc ) ) {
				$has_unsigned = true;
				break;
			}
		}
		// rules-allow: file-size braces for the three one-line ifs in this function (+6 lines), which the text-domain rename touches.
		if ( $has_unsigned ) {
			return __( 'Awaiting contract signature', 'mankai-crm' );
		}
	}

	$retainer = (float) get_post_meta( $sid, 'mankai_retainer_amount', true );
	if ( $retainer > 0 && $paid < $retainer ) {
		/* translators: %s: amount remaining, with currency symbol */
		return sprintf( __( 'Collect retainer (%s remaining)', 'mankai-crm' ), mankai_portal_format_money_plain( $retainer - $paid ) );
	}

	if ( $total > 0 && $paid < $total ) {
		/* translators: %s: amount remaining, with currency symbol */
		return sprintf( __( 'Payment due (%s remaining)', 'mankai-crm' ), mankai_portal_format_money_plain( $total - $paid ) );
	}

	$gallery_id = get_post_meta( $sid, 'mankai_gallery_id', true );
	if ( $gallery_id ) {
		$gs = get_post_meta( $gallery_id, 'mankai_gallery_status', true );
		if ( 'published' === $gs ) {
			return __( 'Gallery ready to deliver', 'mankai-crm' );
		}
		if ( 'draft' === $gs ) {
			return __( 'Gallery in progress', 'mankai-crm' );
		}
	} else {
		return __( 'Create gallery', 'mankai-crm' );
	}

	return '';
}

/**
 * Aggregated activity entries for a client (payments, leads, sessions).
 *
 * @param WP_Post[] $payments Payment posts.
 * @param WP_Post[] $leads    Lead posts.
 * @param int[]     $sessions Session post IDs.
 * @return array<int, array{date:int,label:string,type:string}>
 */
function mankai_up_build_user_activity_log( $payments, $leads, $sessions ) {
	$activities = array();
	foreach ( $payments as $pay ) {
		$paid_at      = get_post_meta( $pay->ID, 'mankai_paid_at', true );
		$ts           = $paid_at ? strtotime( $paid_at ) : strtotime( $pay->post_date );
		$amt          = mankai_portal_payment_get_net_applied_amount( $pay->ID );
		$activities[] = array(
			'date'  => $ts,
			'label' => sprintf(
				/* translators: %s: formatted payment amount */
				__( 'Payment of %s', 'mankai-crm' ),
				mankai_portal_format_money_plain( $amt )
			),
			'type'  => 'payment',
		);
	}
	foreach ( $leads as $lead ) {
		$submitted = get_post_meta( $lead->ID, 'mankai_created_at', true );
		if ( $submitted ) {
			$activities[] = array(
				'date'  => strtotime( $submitted ),
				'label' => sprintf(
					/* translators: %s: lead title */
					__( 'Lead submitted: %s', 'mankai-crm' ),
					$lead->post_title
				),
				'type'  => 'form',
			);
		}
		$signed = get_post_meta( $lead->ID, 'mankai_contract_signed_at', true );
		if ( $signed ) {
			$activities[] = array(
				'date'  => strtotime( $signed ),
				'label' => sprintf(
					/* translators: %s: lead title */
					__( 'Contract signed (Lead: %s)', 'mankai-crm' ),
					$lead->post_title
				),
				'type'  => 'contract',
			);
		}
		$appt_d = (string) get_post_meta( $lead->ID, 'mankai_appointment_date', true );
		if ( $appt_d && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $appt_d ) ) {
			$appt_t = trim( (string) get_post_meta( $lead->ID, 'mankai_appointment_time', true ) );
			if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $appt_t ) ) {
				$appt_t = '09:00';
			}
			$ats = strtotime( $appt_d . ' ' . $appt_t );
			if ( $ats ) {
				$activities[] = array(
					'date'  => $ats,
					'label' => sprintf(
						/* translators: %s: lead / appointment title */
						__( 'Appointment: %s', 'mankai-crm' ),
						$lead->post_title
					),
					'type'  => 'appointment',
				);
			}
		}
	}
	foreach ( $sessions as $sid ) {
		$signed = get_post_meta( $sid, 'mankai_contract_signed_date', true );
		if ( $signed ) {
			$activities[] = array(
				'date'  => strtotime( $signed ),
				'label' => sprintf(
					/* translators: %s: session title */
					__( 'Contract signed (Session: %s)', 'mankai-crm' ),
					get_the_title( $sid )
				),
				'type'  => 'contract',
			);
		}
	}
	usort(
		$activities,
		function ( $a, $b ) {
			return ( $b['date'] ? $b['date'] : 0 ) - ( $a['date'] ? $a['date'] : 0 );
		}
	);
	return $activities;
}

/**
 * Archive lists for a user profile (activity log, payments).
 *
 * @param int    $user_id     WordPress user ID.
 * @param string $archive_key activity|payments.
 */
function mankai_admin_portal_render_user_archive_screen( $user_id, $archive_key ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'You do not have permission to view this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	$user_id     = absint( $user_id );
	$archive_key = sanitize_key( (string) $archive_key );
	$allowed     = array( 'activity', 'payments' );

	if ( ! $user_id || ! in_array( $archive_key, $allowed, true ) ) {
		echo '<div class="wrap"><p>' . esc_html__( 'Nothing to show.', 'mankai-crm' ) . '</p></div>';
		return;
	}

	$user = get_userdata( $user_id );
	if ( ! $user ) {
		echo '<div class="wrap"><p>' . esc_html__( 'User not found.', 'mankai-crm' ) . '</p></div>';
		return;
	}

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$payment_cpt = defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment';
	$lead_cpt    = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
	$email       = $user->user_email;

	$sessions = get_posts(
		array(
			'post_type'      => $session_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	$payments = get_posts(
		array(
			'post_type'      => $payment_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	$leads    = get_posts(
		array(
			'post_type'      => $lead_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
				array(
					'key'   => 'mankai_client_email',
					'value' => $email,
				),
			),
		)
	);

	$profile_type_filter = isset( $_GET['cp_type'] ) ? sanitize_key( wp_unslash( $_GET['cp_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.
	$profile_search      = isset( $_GET['cp_search'] ) ? sanitize_text_field( wp_unslash( $_GET['cp_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.

	$profile_args = array( 'cp_user_id' => $user_id );
	if ( $profile_type_filter ) {
		$profile_args['cp_type'] = $profile_type_filter;
	}
	if ( '' !== $profile_search ) {
		$profile_args['cp_search'] = $profile_search;
	}

	$profile_url = mankai_admin_portal_url( 'users', $profile_args );

	$arch_activity_url = mankai_admin_portal_url( 'users', array_merge( $profile_args, array( 'cp_user_archive' => 'activity' ) ) );
	$arch_payments_url = mankai_admin_portal_url( 'users', array_merge( $profile_args, array( 'cp_user_archive' => 'payments' ) ) );

	$titles     = array(
		'activity' => __( 'Activity log archive', 'mankai-crm' ),
		'payments' => __( 'Payment history', 'mankai-crm' ),
	);
	$page_title = $titles[ $archive_key ] ?? _x( 'Archive', 'name of the archive area, tab or badge', 'mankai-crm' );

	$user_display_for_shell = trim( (string) $user->display_name );
	if ( '' === $user_display_for_shell ) {
		$user_display_for_shell = (string) $user->user_login;
	}

	mankai_admin_portal_register_user_archive_shell_command_bar(
		array(
			'shell_context'     => 'user-archive',
			'view_url'          => $profile_url,
			'back_aria'         => sprintf(
				/* translators: %s: client display name */
				__( 'Return to client profile: %s', 'mankai-crm' ),
				$user_display_for_shell
			),
			'back_full'         => __( 'Go back', 'mankai-crm' ),
			'back_short'        => __( 'Go back', 'mankai-crm' ),
			'entity_title'      => $user_display_for_shell,
			'surface_title'     => $page_title,
			'archive_key'       => $archive_key,
			'arch_activity_url' => $arch_activity_url,
			'arch_payments_url' => $arch_payments_url,
		)
	);

	$wrap_classes = array( 'wrap', 'admin-page-layout', 'cp-admin-wrap', 'cp-sv-wrap', 'cp-ap-list-page', 'cp-user-archive-screen' );
	if ( 'activity' === $archive_key ) {
		$wrap_classes[] = 'cp-user-archive-screen--activity';
	} elseif ( 'payments' === $archive_key ) {
		$wrap_classes[] = 'cp-user-archive-screen--payments';
	}
	$wrap_classes[] = 'cp-user-archive-screen--portal-shell';

	echo '<div class="' . esc_attr( implode( ' ', $wrap_classes ) ) . '">';
	echo '<h1 class="screen-reader-text">' . esc_html( mankai_admin_portal_format_entity_archive_title_line( $page_title, $user_display_for_shell ) ) . '</h1>';

	if ( 'activity' === $archive_key ) {
		$activities = mankai_up_build_user_activity_log( $payments, $leads, $sessions );
		if ( empty( $activities ) ) {
			echo '<div class="crm-empty crm-empty--ap-list" role="status">';
			echo '<span class="dashicons dashicons-list-view crm-empty__icon-dash" aria-hidden="true"></span>';
			echo '<p class="crm-empty__title">' . esc_html__( 'No activity recorded for this person yet.', 'mankai-crm' ) . '</p>';
			echo '<p class="crm-empty__text">' . esc_html__( 'Payments, contracts, forms, and appointments will appear here when available.', 'mankai-crm' ) . '</p>';
			echo '</div>';
		} else {
			$arch_page  = function_exists( 'mankai_ap_paginate_items' ) ? mankai_ap_paginate_items( $activities, 'cp_arch_page', 20 ) : null;
			$activities = is_array( $arch_page ) ? $arch_page['items'] : $activities;
			$dl_date    = esc_attr__( 'Date', 'mankai-crm' );
			$dl_event   = esc_attr__( 'Event', 'mankai-crm' );
			echo '<div class="crm-table-wrap cp-ap-card-list-wrap cp-al-activity-log-table-wrap"><table class="crm-table crm-table--hover crm-table--responsive cp-ap-card-table cp-ap-card-table--project-archive cp-ap-card-table--entity-archive cp-al-activity-log-table"><thead><tr>';
			echo '<th class="cp-admin-col-date" scope="col">' . mankai_portal_admin_table_th_inner( 'date', __( 'Date', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-message" scope="col">' . mankai_portal_admin_table_th_inner( 'event', __( 'Event', 'mankai-crm' ) ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			foreach ( $activities as $act ) {
				$type_key = isset( $act['type'] ) ? sanitize_key( (string) $act['type'] ) : '';
				if ( ! in_array( $type_key, array( 'payment', 'contract', 'form', 'appointment' ), true ) ) {
					$type_key = 'default';
				}
				$dcell = $act['date'] ? mankai_portal_client_date_wall( 'short_year', $act['date'] ) : '-';
				echo '<tr>';
				echo '<td class="cp-admin-col-date cp-al-activity-log-table__date" data-label="' . esc_attr( $dl_date ) . '">' . esc_html( $dcell ) . '</td>';
				echo '<td class="cp-admin-col-message cp-al-activity-log-table__event" data-label="' . esc_attr( $dl_event ) . '"><span class="cp-al-activity-log-table__event-line"><span class="cp-al-activity-log__dot cp-al-activity-log__dot--' . esc_attr( $type_key ) . '" aria-hidden="true"></span><span class="cp-al-activity-log-table__label">' . esc_html( $act['label'] ) . '</span></span></td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
			if ( is_array( $arch_page ) && function_exists( 'mankai_ap_echo_list_pagination' ) ) {
				mankai_ap_echo_list_pagination(
					$arch_page,
					$arch_activity_url,
					array(
						'aria_label' => __( 'Archive pagination', 'mankai-crm' ),
						'item_label' => __( 'events', 'mankai-crm' ),
					)
				);
			}
			echo '</div>';
		}
	} elseif ( 'payments' === $archive_key ) {
		if ( empty( $payments ) ) {
			echo '<div class="crm-empty crm-empty--ap-list" role="status">';
			echo '<span class="dashicons dashicons-money-alt crm-empty__icon-dash" aria-hidden="true"></span>';
			echo '<p class="crm-empty__title">' . esc_html__( 'No payments on file', 'mankai-crm' ) . '</p>';
			echo '<p class="crm-empty__text">' . esc_html__( 'Recorded payments for this person will appear here.', 'mankai-crm' ) . '</p>';
			echo '</div>';
		} else {
			usort(
				$payments,
				function ( $a, $b ) {
					$da = strtotime( get_post_meta( $a->ID, 'mankai_paid_at', true ) ? get_post_meta( $a->ID, 'mankai_paid_at', true ) : $a->post_date );
					$db = strtotime( get_post_meta( $b->ID, 'mankai_paid_at', true ) ? get_post_meta( $b->ID, 'mankai_paid_at', true ) : $b->post_date );
					return $db - $da;
				}
			);
			$arch_page = function_exists( 'mankai_ap_paginate_items' ) ? mankai_ap_paginate_items( $payments, 'cp_arch_page', 20 ) : null;
			$payments  = is_array( $arch_page ) ? $arch_page['items'] : $payments;
			$dl_date   = esc_attr__( 'Date', 'mankai-crm' );
			$dl_amount = esc_attr__( 'Amount', 'mankai-crm' );
			$dl_note   = esc_attr__( 'Note', 'mankai-crm' );
			echo '<div class="crm-table-wrap cp-ap-card-list-wrap"><table class="crm-table crm-table--hover crm-table--responsive cp-ap-card-table cp-ap-card-table--project-archive cp-ap-card-table--entity-archive"><thead><tr>';
			echo '<th class="cp-admin-col-date" scope="col">' . mankai_portal_admin_table_th_inner( 'date', __( 'Date', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-total" scope="col">' . mankai_portal_admin_table_th_inner( 'amount', __( 'Amount', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-message" scope="col">' . mankai_portal_admin_table_th_inner( 'note', __( 'Note', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '</tr></thead><tbody>';
			foreach ( $payments as $pay ) {
				$pid     = (int) $pay->ID;
				$amt     = mankai_portal_payment_get_net_applied_amount( $pid );
				$paid_at = get_post_meta( $pid, 'mankai_paid_at', true );
				$date    = $paid_at ? mankai_portal_client_date_wall( 'short_year', strtotime( $paid_at ) ) : mankai_portal_client_date_wall( 'short_year', strtotime( $pay->post_date ) );
				// Audit B2-09: redact any gift-card code before display.
				$label    = mankai_gc_redact_codes_in_text( (string) ( get_post_meta( $pid, 'mankai_payment_note', true ) ? get_post_meta( $pid, 'mankai_payment_note', true ) : $pay->post_title ) );
				$p_cur    = (string) get_post_meta( $pid, 'mankai_currency', true );
				$p_cur    = $p_cur && function_exists( 'mankai_portal_admin_effective_display_currency' )
					? mankai_portal_admin_effective_display_currency( $p_cur )
					: ( $p_cur ? $p_cur : '$' );
				$amt_html = '<span class="cp-user-archive-screen__amount">' . esc_html( $p_cur . ' ' . number_format( $amt, 2 ) ) . '</span>';
				echo '<tr>';
				echo '<td class="cp-admin-col-date" data-label="' . esc_attr( $dl_date ) . '">' . esc_html( $date ) . '</td>';
				echo '<td class="cp-admin-col-total" data-label="' . esc_attr( $dl_amount ) . '">' . $amt_html . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in mankai_admin_portal_render_user_archive_screen().
				echo '<td class="cp-admin-col-message" data-label="' . esc_attr( $dl_note ) . '">' . esc_html( $label ? (string) $label : '-' ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
			if ( is_array( $arch_page ) && function_exists( 'mankai_ap_echo_list_pagination' ) ) {
				mankai_ap_echo_list_pagination(
					$arch_page,
					$arch_payments_url,
					array(
						'aria_label' => __( 'Archive pagination', 'mankai-crm' ),
						'item_label' => __( 'payments', 'mankai-crm' ),
					)
				);
			}
			echo '</div>';
		}
	}

	echo '</div>';
}

/**
 * Mobile action sheet for portal client profile shell command bar.
 * Markup mirrors project view Actions: icon grid tiles + section titles (PS-06 grid pattern).
 *
 * @param array<string, mixed> $a URLs and flags aligned with sidebar Quick Actions / Elsewhere / Archives.
 */
function mankai_portal_admin_render_user_profile_shell_mobile_action_sheet( array $a ) {
	$a            = wp_parse_args(
		$a,
		array(
			'email_compose_panel_url' => '',
			'comm_base'               => '#',
			'wp_edit_url'             => '',
			'edit_account_url'        => '',
			'user_id'                 => 0,
			'pw_reset_nonce'          => '',
			'quote_url'               => '',
			'create_entity_url'       => '',
			'create_session_url'      => '',
			'is_photo'                => false,
			'show_sessions'           => false,
			'all_entities_url'        => '',
			'all_sessions_url'        => '',
			'bookkeeping_url'         => '',
			'activity_archive_url'    => '',
			'payments_archive_url'    => '',
		)
	);
	$has_archives = ! empty( $a['activity_archive_url'] ) && ! empty( $a['payments_archive_url'] );

	mankai_context_action_sheet_open( array( 'shell_context' => 'user-profile' ) );

	echo '<div class="cp-ap-action-sheet__body-stack">';

	// Quick actions - panel triggers (same classes as project view email / notes tiles).
	echo '<ul class="cp-ap-action-sheet__grid" role="list" aria-label="' . esc_attr__( 'Quick actions', 'mankai-crm' ) . '">';
	if ( ! empty( $a['email_compose_panel_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><button type="button" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--panel cp-sv-panel-trigger" data-cp-panel="email" data-cp-compose-url="' . esc_url( $a['email_compose_panel_url'] ) . '">';
		echo '<span class="dashicons dashicons-email-alt" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Email this person', 'mankai-crm' ) . '</span></button></li>';
	}
	echo '<li class="cp-ap-action-sheet__grid-item"><button type="button" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--panel cp-sv-panel-trigger" data-cp-panel="notes">';
	echo '<span class="dashicons dashicons-edit" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Edit internal notes', 'mankai-crm' ) . '</span></button></li>';
	echo '</ul>';

	// Elsewhere - same order as sidebar (nav tiles).
	echo '<p class="cp-ap-action-sheet__grid-section-title">' . esc_html__( 'Elsewhere', 'mankai-crm' ) . '</p>';
	echo '<ul class="cp-ap-action-sheet__grid" role="list" aria-label="' . esc_attr__( 'Elsewhere', 'mankai-crm' ) . '">';
	echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['comm_base'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav">';
	echo '<span class="dashicons dashicons-format-chat" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'View threads', 'mankai-crm' ) . '</span></a></li>';
	if ( ! empty( $a['edit_account_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['edit_account_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav">';
		echo '<span class="dashicons dashicons-admin-users" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Edit account', 'mankai-crm' ) . '</span></a></li>';
	}
	if ( ! empty( $a['wp_edit_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['wp_edit_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav" target="_blank" rel="noopener noreferrer">';
		echo '<span class="dashicons dashicons-wordpress" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Advanced (WordPress profile)', 'mankai-crm' ) . '</span></a></li>';
	}
	if ( ! empty( $a['user_id'] ) && ! empty( $a['pw_reset_nonce'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><button type="button" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav cp-up-pw-reset-btn" data-cp-user-id="' . esc_attr( (string) (int) $a['user_id'] ) . '" data-cp-nonce="' . esc_attr( $a['pw_reset_nonce'] ) . '">';
		echo '<span class="dashicons dashicons-shield" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Send password reset', 'mankai-crm' ) . '</span></button></li>';
	}
	if ( ! empty( $a['all_sessions_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['all_sessions_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav">';
		echo '<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'All sessions', 'mankai-crm' ) . '</span></a></li>';
	}
	if ( empty( $a['all_sessions_url'] ) && ! empty( $a['all_entities_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['all_entities_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav">';
		echo '<span class="dashicons dashicons-portfolio" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'All sessions', 'mankai-crm' ) . '</span></a></li>';
	}
	if ( ! empty( $a['bookkeeping_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['bookkeeping_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav">';
		echo '<span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Bookkeeping', 'mankai-crm' ) . '</span></a></li>';
	}
	if ( ! empty( $a['quote_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['quote_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav">';
		echo '<span class="dashicons dashicons-media-text" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'New quote', 'mankai-crm' ) . '</span></a></li>';
	}
	if ( ! empty( $a['create_session_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['create_session_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav cp-ap-action-sheet__tile--accent">';
		echo '<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Add session', 'mankai-crm' ) . '</span></a></li>';
	}
	if ( empty( $a['create_session_url'] ) && ! empty( $a['create_entity_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['create_entity_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav cp-ap-action-sheet__tile--accent">';
		echo '<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Add session', 'mankai-crm' ) . '</span></a></li>';
	}
	echo '</ul>';

	if ( $has_archives ) {
		echo '<p class="cp-ap-action-sheet__grid-section-title">' . esc_html__( 'Archives', 'mankai-crm' ) . '</p>';
		echo '<ul class="cp-ap-action-sheet__grid cp-ap-action-sheet__grid--sub" role="list" aria-label="' . esc_attr__( 'Archives', 'mankai-crm' ) . '">';
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['activity_archive_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav cp-ap-action-sheet__tile--muted">';
		echo '<span class="dashicons dashicons-list-view" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Activity log', 'mankai-crm' ) . '</span></a></li>';
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['payments_archive_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav cp-ap-action-sheet__tile--muted">';
		echo '<span class="dashicons dashicons-money-alt" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Payment history', 'mankai-crm' ) . '</span></a></li>';
		echo '</ul>';
	}

	echo '</div>';

	mankai_context_action_sheet_close();
}

/**
 * Queue shell-level context command bar for portal client profile (/mkportal/users/?cp_user_id).
 * Mirrors view session / project: back | centered name + type | single Actions dropdown (+ mobile sheet).
 *
 * @param array<string, mixed> $a Context URLs and flags (same sources as sidebar).
 *     @type string $profile_title     Display name (center of shell bar).
 *     @type string $status_badge_html Safe HTML for type pill (Client / Lead / Visitor).
 */
function mankai_portal_admin_register_user_profile_shell_command_bar( array $a ) {
	$a = wp_parse_args(
		$a,
		array(
			'back_url'                => '',
			'user_id'                 => 0,
			'profile_title'           => '',
			'status_badge_html'       => '',
			'email_compose_panel_url' => '',
			'comm_base'               => '#',
			'wp_edit_url'             => '',
			'edit_account_url'        => '',
			'pw_reset_nonce'          => '',
			'quote_url'               => '',
			'create_entity_url'       => '',
			'create_session_url'      => '',
			'is_photo'                => false,
			'show_sessions'           => false,
			'all_entities_url'        => '',
			'all_sessions_url'        => '',
			'bookkeeping_url'         => '',
			'activity_archive_url'    => '',
			'payments_archive_url'    => '',
		)
	);

	$back = (string) $a['back_url'];
	if ( '' === $back && function_exists( 'mankai_admin_portal_url' ) ) {
		$back = mankai_admin_portal_url( 'users' );
	}
	if ( '' === $back ) {
		return;
	}

	$uid = (string) (int) $a['user_id'];

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="user-profile" data-cp-entity-type="user" data-cp-entity-id="' . esc_attr( $uid ) . '">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	// LEFT: Back to clients list (same destination as mankai_portal_render_back_link).
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'   => $back,
			'aria'  => __( 'Back to clients', 'mankai-crm' ),
			'full'  => __( 'Back to clients', 'mankai-crm' ),
			'short' => __( 'Back', 'mankai-crm' ),
		)
	);
	echo '</div>';

	$profile_title = trim( (string) $a['profile_title'] );
	if ( '' === $profile_title ) {
		$profile_title = __( '(No name)', 'mankai-crm' );
	}
	$status_badge_html = (string) $a['status_badge_html'];

	// CENTER: entity title + status (session / project view parity).
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading cp-ap-context-command-bar__entity-view-title cp-ap-profile-shell-title" role="status">';
	echo '<span class="cp-ap-profile-shell-title__row">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $profile_title ) . '</span>';
	if ( '' !== $status_badge_html ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built via mankai_admin_portal_get_type_badge_html().
		echo '<span class="cp-ap-profile-shell-title__badge">' . $status_badge_html . '</span>';
	}
	echo '</span>';
	echo '</div>';

	// RIGHT: Actions sheet / drawer (View Project parity) + header profile.
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	echo '<div class="cp-project-view-shell-actions-row">';
	echo '<div class="cp-sv-entity-view-shell-actions">';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-ap-action-sheet__open cp-ap-projects-view-actions-trigger" aria-expanded="false" aria-controls="cp-ap-action-sheet-panel" aria-haspopup="dialog" aria-label="' . esc_attr__( 'Actions', 'mankai-crm' ) . '">';
	echo '<span class="cp-ap-projects-view-actions-trigger__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" focusable="false"><circle cx="5" cy="12" r="2" fill="currentColor"/><circle cx="12" cy="12" r="2" fill="currentColor"/><circle cx="19" cy="12" r="2" fill="currentColor"/></svg></span>';
	echo '<span class="cp-ap-context-command-bar__label">' . esc_html__( 'Actions', 'mankai-crm' ) . '</span></button>';
	echo '</div>';
	echo '</div>';
	echo '</div>';

	echo '</div>';

	mankai_admin_portal_echo_context_command_bar_motion_root_close();

	mankai_portal_admin_render_user_profile_shell_mobile_action_sheet( $a );

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	if ( function_exists( 'mankai_portal_admin_print_project_shell_mobile_action_sheet_script' ) ) {
		mankai_portal_admin_print_project_shell_mobile_action_sheet_script();
	}

	echo '</div>';

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

// ---------------------------------------------------------------------------
// Edit user (in-portal account editor - WordPress user-edit parity)
// ---------------------------------------------------------------------------

/**
 * Compact Actions sheet for the in-portal Edit User screen.
 *
 * @param array<string, mixed> $a Must include wp_edit_url / pw reset fields when available.
 */
function mankai_portal_admin_render_user_edit_shell_mobile_action_sheet( array $a ) {
	$a = wp_parse_args(
		$a,
		array(
			'wp_edit_url'    => '',
			'user_id'        => 0,
			'pw_reset_nonce' => '',
		)
	);

	mankai_context_action_sheet_open( array( 'shell_context' => 'user-edit' ) );

	echo '<div class="cp-ap-action-sheet__body-stack">';
	echo '<ul class="cp-ap-action-sheet__grid" role="list" aria-label="' . esc_attr__( 'Actions', 'mankai-crm' ) . '">';
	if ( ! empty( $a['user_id'] ) && ! empty( $a['pw_reset_nonce'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><button type="button" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav cp-up-pw-reset-btn" data-cp-user-id="' . esc_attr( (string) (int) $a['user_id'] ) . '" data-cp-nonce="' . esc_attr( $a['pw_reset_nonce'] ) . '">';
		echo '<span class="dashicons dashicons-shield" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Send password reset', 'mankai-crm' ) . '</span></button></li>';
	}
	if ( ! empty( $a['wp_edit_url'] ) ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><a href="' . esc_url( $a['wp_edit_url'] ) . '" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--nav" target="_blank" rel="noopener noreferrer">';
		echo '<span class="dashicons dashicons-wordpress" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html__( 'Advanced (WordPress profile)', 'mankai-crm' ) . '</span></a></li>';
	}
	echo '</ul>';
	echo '</div>';

	mankai_context_action_sheet_close();
}

/**
 * Shell command bar for the in-portal Edit User screen: Cancel | heading | Actions + Save.
 * Its Save button submits `#cp-ue-portal-edit-form` (src/features/clients/user-edit-sections.php).
 *
 * @param array<string, mixed> $args back_url, view_url, user_id, user_name, wp_edit_url.
 */
function mankai_portal_admin_register_user_edit_shell_command_bar( array $args ) {
	$a = wp_parse_args(
		$args,
		array(
			'back_url'       => '',
			'view_url'       => '',
			'user_id'        => 0,
			'user_name'      => '',
			'wp_edit_url'    => '',
			'pw_reset_nonce' => '',
		)
	);

	$cancel_url  = ! empty( $a['view_url'] ) ? $a['view_url'] : $a['back_url'];
	$has_actions = ! empty( $a['wp_edit_url'] ) || ( ! empty( $a['user_id'] ) && ! empty( $a['pw_reset_nonce'] ) );

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark' . ( $has_actions ? ' cp-ap-context-command-bar--has-mobile-action-sheet' : '' ) . '" id="cp-ap-context-command-bar" data-cp-shell-context="user-edit" data-cp-entity-type="user" data-cp-entity-id="' . esc_attr( (string) (int) $a['user_id'] ) . '">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	echo '</div>';

	$name = trim( (string) $a['user_name'] );
	if ( '' === $name ) {
		$name = __( '(No name)', 'mankai-crm' );
	}
	$heading = sprintf(
		/* translators: %s: user display name. */
		__( 'Editing: %s', 'mankai-crm' ),
		$name
	);
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $heading ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'   => $cancel_url,
			'aria'  => __( 'Cancel and go back', 'mankai-crm' ),
			'full'  => __( 'Cancel and go back', 'mankai-crm' ),
			'short' => __( 'Cancel', 'mankai-crm' ),
		)
	);
	echo '<div class="cp-project-view-shell-actions-row">';
	if ( $has_actions ) {
		echo '<div class="cp-sv-entity-view-shell-actions">';
		echo '<button type="button" class="cp-ap-context-command-bar__item cp-ap-action-sheet__open cp-ap-projects-view-actions-trigger" aria-expanded="false" aria-controls="cp-ap-action-sheet-panel" aria-haspopup="dialog" aria-label="' . esc_attr__( 'Actions', 'mankai-crm' ) . '">';
		echo '<span class="cp-ap-projects-view-actions-trigger__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" focusable="false"><circle cx="5" cy="12" r="2" fill="currentColor"/><circle cx="12" cy="12" r="2" fill="currentColor"/><circle cx="19" cy="12" r="2" fill="currentColor"/></svg></span>';
		echo '<span class="cp-ap-context-command-bar__label">' . esc_html__( 'Actions', 'mankai-crm' ) . '</span></button>';
		echo '</div>';
	}
	echo '<button type="submit" form="cp-ue-portal-edit-form" class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta">';
	echo '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</span></button>';
	echo '</div>';
	echo '</div>';

	echo '</div>';
	mankai_admin_portal_echo_context_command_bar_motion_root_close();

	if ( $has_actions ) {
		mankai_portal_admin_render_user_edit_shell_mobile_action_sheet( $a );
	}

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	if ( $has_actions && function_exists( 'mankai_portal_admin_print_project_shell_mobile_action_sheet_script' ) ) {
		mankai_portal_admin_print_project_shell_mobile_action_sheet_script();
	}

	echo '</div>';

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

/**
 * Render the in-portal Edit User screen (two-column form, WordPress user-edit parity).
 * Posts to admin-post.php action `mankai_portal_save_user_edit`.
 * Its values and sections come from user-edit-sections.php.
 *
 * @param int $user_id WordPress user ID.
 */
function mankai_admin_portal_render_user_edit_screen( $user_id ) {
	$user_id = absint( $user_id );
	$user    = $user_id ? get_userdata( $user_id ) : null;
	if ( ! $user ) {
		echo '<div class="wrap"><p>' . esc_html__( 'User not found.', 'mankai-crm' ) . '</p></div>';
		return;
	}

	$edit               = mankai_admin_portal_user_edit_screen_data( $user_id, $user );
	$mankai_ue_is_embed = $edit['cp_ue_is_embed'];

	if ( ! $mankai_ue_is_embed ) {
		mankai_portal_admin_register_user_edit_shell_command_bar(
			array(
				'back_url'       => $edit['list_url'],
				'view_url'       => $edit['profile_url'],
				'user_id'        => $user_id,
				'user_name'      => $edit['display_name'],
				'wp_edit_url'    => $edit['wp_edit_url'],
				'pw_reset_nonce' => $edit['pw_reset_nonce'],
			)
		);
	}

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-admin-edit-user cp-ue-wrap cp-ue-edit--flat cp-pe-wrap cp-pe-edit cp-pe-edit-app cp-sv-form-shell" data-cp-unsaved-guard="1">';

	mankai_admin_portal_user_edit_render_notices();

	mankai_admin_portal_user_edit_render_form( $user_id, $edit );

	mankai_admin_portal_user_edit_render_avatar_remove_form( $user_id, $edit['avatar_nonce'], $edit['edit_screen_url'] );

	mankai_admin_portal_user_edit_print_script( $mankai_ue_is_embed );
	?>
	<?php
	if ( function_exists( 'mankai_portal_admin_print_edit_accordion_script' ) ) {
		mankai_portal_admin_print_edit_accordion_script();
	}

	echo '</div>'; // /.wrap
}

// ---------------------------------------------------------------------------
// User profile
// ---------------------------------------------------------------------------

/**
 * Client profile data for mobile (and future reuse): contact, linked entities, financials.
 *
 * @param int        $user_id  WordPress user ID.
 * @param array|null $get_args Optional GET-like array for list-back context; defaults to {@see $_GET}.
 * @return array<string, mixed>|null
 */
function mankai_clients_get_detail_data( $user_id, $get_args = null ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return null;
	}
	if ( null === $get_args ) {
		$get_args = mankai_request_get_source(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.
	}

	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return null;
	}

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$lead_cpt    = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';

	$email = $user->user_email;

	$sessions = get_posts(
		array(
			'post_type'      => $session_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	$leads    = get_posts(
		array(
			'post_type'      => $lead_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
				array(
					'key'   => 'mankai_client_email',
					'value' => $email,
				),
			),
		)
	);

	$is_client = ! empty( $sessions ) || 'client' === get_user_meta( $user_id, 'mankai_portal_client_type', true );
	$is_lead   = ! empty( $leads );
	$type      = $is_client ? 'Client' : 'Lead';

	$type_badge_html = function_exists( 'mankai_admin_portal_get_type_badge_html' ) ? mankai_admin_portal_get_type_badge_html( $type ) : '';

	// Each session's own ledger figures, the ones its page shows: tips, pending
	// payments and payments on other invoices never count toward its balance.
	$total_paid = 0.0;
	$total_owed = 0.0;
	$remaining  = 0.0;
	foreach ( $sessions as $sid ) {
		$total_owed += function_exists( 'mankai_portal_get_billable_total_amount' )
			? (float) mankai_portal_get_billable_total_amount( $sid )
			: (float) get_post_meta( $sid, 'mankai_total_amount', true );
		$total_paid += (float) mankai_portal_calc_paid_to_date( $sid );
		$remaining  += (float) mankai_portal_calc_remaining( $sid );
	}

	$phone = mankai_portal_user_phone( $user_id );
	if ( ! $phone ) {
		foreach ( $leads as $lead ) {
			$lead_phone = get_post_meta( $lead->ID, 'mankai_lead_phone', true );
			if ( $lead_phone ) {
				$phone = $lead_phone;
				break;
			}
		}
	}

	$first_name = get_user_meta( $user_id, 'first_name', true );
	$last_name  = get_user_meta( $user_id, 'last_name', true );
	$full_name  = mankai_i18n_full_name( $first_name, $last_name );
	if ( '' === $full_name ) {
		$full_name = $user->display_name;
	}

	$profile_type_filter = isset( $get_args['cp_type'] ) ? sanitize_key( wp_unslash( $get_args['cp_type'] ) ) : '';
	$profile_search      = isset( $get_args['cp_search'] ) ? sanitize_text_field( wp_unslash( $get_args['cp_search'] ) ) : '';

	$list_back_args = array( 'cp_surface' => 'mobile' );
	if ( $profile_type_filter ) {
		$list_back_args['cp_type'] = $profile_type_filter;
	}
	if ( '' !== $profile_search ) {
		$list_back_args['cp_search'] = $profile_search;
	}
	$users_list_back_url = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', $list_back_args )
		: '';

	$session_rows = array();
	$work         = function_exists( 'mankai_admin_portal_profile_work_copy' ) ? mankai_admin_portal_profile_work_copy() : array();
	$entity_route = 'sessions';
	foreach ( $sessions as $sid ) {
		$sid = (int) $sid;
		if ( $sid < 1 ) {
			continue;
		}
		$session_rows[] = array(
			'id'    => $sid,
			'title' => get_the_title( $sid ),
			'url'   => function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url(
					'sessions',
					array(
						'cp_session_id' => $sid,
						'cp_surface'    => 'mobile',
					)
				)
				: '',
		);
	}

	if ( empty( $work['sessions'] ) ) {
		$session_rows = array();
	}

	$money_fmt = static function ( $amt ) {
		$amt = (float) $amt;
		return function_exists( 'mankai_portal_format_money' ) ? mankai_portal_format_money( $amt ) : '$' . number_format( $amt, 2 );
	};

	$create_urls = function_exists( 'mankai_admin_portal_profile_create_urls' )
		? mankai_admin_portal_profile_create_urls( $user_id, array( 'cp_surface' => 'mobile' ) )
		: array();

	return array(
		'user_id'           => $user_id,
		'name'              => $full_name,
		'email'             => $email,
		'phone'             => (string) $phone,
		'type'              => $type,
		'type_badge_html'   => $type_badge_html,
		'total_paid'        => (float) $total_paid,
		'total_owed'        => (float) $total_owed,
		'remaining'         => (float) $remaining,
		'total_paid_fmt'    => call_user_func( $money_fmt, $total_paid ),
		'total_owed_fmt'    => call_user_func( $money_fmt, $total_owed ),
		'remaining_fmt'     => call_user_func( $money_fmt, $remaining ),
		'sessions'          => $session_rows,
		'session_count'     => count( $session_rows ),
		'is_photo'          => ! empty( $work['sessions'] ),
		'entity_route'      => $entity_route,
		'list_back_url'     => $users_list_back_url,
		'create_entity_url' => (string) ( $create_urls['primary'] ?? '' ),
		'show_sessions'     => ! empty( $work['sessions'] ),
		'wp_edit_url'       => get_edit_user_link( $user_id ),
	);
}

/**
 * The staff client profile: the classic profile screen (?cp_ws_classic=1&cp_user_id=), the Clients workspace pane
 * (mankai_workspace_is_embed()) and the classic view of a lead with a portal user all print it. Its data comes from
 * user-profile-data.php and its sections from user-profile-sections.php.
 *
 * @param int $user_id WordPress user ID.
 */
function mankai_admin_portal_render_user_profile( $user_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		echo '<div class="wrap admin-page-layout"><div class="crm-empty crm-empty--ap-list" role="alert"><p class="crm-empty__title">' . esc_html__( 'User not found.', 'mankai-crm' ) . '</p></div></div>';
		return;
	}

	$work      = function_exists( 'mankai_admin_portal_profile_work_copy' ) ? mankai_admin_portal_profile_work_copy() : array();
	$work_args = function_exists( 'mankai_admin_portal_profile_work_action_args' ) ? mankai_admin_portal_profile_work_action_args( $user_id ) : array();
	$view      = array_merge(
		array(
			'user_id'   => $user_id,
			'work'      => $work,
			'work_args' => $work_args,
		),
		mankai_admin_portal_user_profile_list_args(),
		mankai_admin_portal_user_profile_identity( $user_id, $user )
	);
	$view      = array_merge( $view, mankai_admin_portal_user_profile_records( $user_id, $view['email'] ) );
	$view      = array_merge( $view, mankai_admin_portal_user_profile_summary( $user_id, $view['sessions'], $view['payments'], $view['leads'] ) );
	$view      = array_merge( $view, mankai_admin_portal_user_profile_actions( $user_id, $view['email'], $work_args ) );
	$view      = array_merge( $view, mankai_admin_portal_user_profile_links( $user_id, $view['profile_type_filter'], $view['profile_search'] ) );

	if ( ! ( function_exists( 'mankai_workspace_is_embed' ) && mankai_workspace_is_embed() ) ) {
		mankai_admin_portal_user_profile_register_command_bar( $view );
	}

	$view                      = array_merge( $view, mankai_admin_portal_user_profile_story_data( $user_id, $view['leads'], $view['quotes'], $view['sessions'], $view['payments'] ) );
	$view['lead_appointments'] = mankai_admin_portal_user_profile_lead_appointments( $work, $view['leads'] );
	mankai_admin_portal_user_profile_render_page( $user, $view );
}
