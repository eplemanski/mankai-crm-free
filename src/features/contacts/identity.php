<?php
/**
 * Contact identity — canonical identity layer plus the contact helpers extracted
 * from the Communication Hub.
 *
 * Two halves:
 *
 * 1. **Extracted helpers.** Sixteen functions moved verbatim out of
 *    src/features/inbox/communication.php and renamed `cp_comm_*` →
 *    `cp_contact_*`. They are contact/lead code, not email code, and are called
 *    from quotes, calendar, forms, booking and the clients UI. Extracting them
 *    is what makes deleting the inbox module safe. Thin deprecated aliases under
 *    the old names live at the bottom of this file so no caller has to change.
 *
 * 2. **Canonical identity.** `mankai_contacts` is the identity; email is a lookup and
 *    notification attribute. `mankai_contact_resolve_by_email()` returns 0, 1, or N
 *    candidates and reports N > 1 as `ambiguous` — it never picks the oldest
 *    match. The extracted `mankai_contact_find_lead_id_by_email_ci()` does pick the
 *    oldest (`ORDER BY p.ID ASC LIMIT 1`); that is preserved deliberately for
 *    the existing callers, and is exactly the silent-misattribution behaviour the
 *    canonical layer exists to replace.
 *
 * This module knows nothing about conversations or message content, and never
 * creates a WordPress user: leads are account-less by design.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The lookup of a WordPress user's contact, with its per-request memory; the writes below clear it.
require_once __DIR__ . '/wp-user-lookup.php';

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- queries
// interpolate only table names built from $wpdb->prefix; values use prepare().

/*
-------------------------------------------------------------------------
 * Extracted helpers (moved from src/features/inbox/communication.php)
 * ----------------------------------------------------------------------
 */

/**
 * User ID used when the current request cannot create comm CPT posts (e.g. public contact form AJAX).
 *
 * @return int
 */
function mankai_contact_get_system_user_id() {
	static $cached = null;
	if ( null !== $cached ) {
		return $cached;
	}
	$uid = (int) apply_filters( 'mankai_comm_system_user_id', 0 );
	if ( $uid > 0 && get_userdata( $uid ) ) {
		$cached = $uid;
		return $cached;
	}
	$users  = get_users(
		array(
			'role'    => 'administrator',
			'number'  => 1,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'fields'  => 'ID',
		)
	);
	$cached = ! empty( $users[0] ) ? (int) $users[0] : 1;
	return $cached;
}

/**
 * Whether the current user may create comm threads/messages.
 *
 * @return bool
 */
function mankai_contact_can_insert_comm_posts() {
	return function_exists( 'current_user_can' ) && current_user_can( 'edit_posts' );
}

/**
 * Run a callback as a user that can publish comm CPTs (restores previous user after).
 *
 * @param callable $callback Callback that returns mixed.
 * @return mixed
 */
function mankai_contact_run_with_system_user( $callback ) {
	$prev = get_current_user_id();
	$sys  = mankai_contact_get_system_user_id();
	if ( $sys && $sys !== $prev ) {
		wp_set_current_user( $sys );
	}
	try {
		return $callback();
	} finally {
		if ( $sys && $sys !== $prev ) {
			wp_set_current_user( $prev );
		}
	}
}

/**
 * WordPress user ID for an email address, or 0.
 *
 * @param string $email Email address.
 * @return int
 */
function mankai_contact_match_user( $email ) {
	$email = sanitize_email( $email );
	if ( ! $email ) {
		return 0;
	}
	$user = get_user_by( 'email', $email );
	return $user ? $user->ID : 0;
}

/**
 * Strip reply/forward prefixes and case from a subject line.
 *
 * @param string $subject Raw subject.
 * @return string
 */
function mankai_contact_normalize_subject( $subject ) {
	$subject = preg_replace( '/^(Re|Fwd|Fw)\s*:\s*/i', '', trim( $subject ) );
	$subject = preg_replace( '/^(Re|Fwd|Fw)\s*:\s*/i', '', trim( $subject ) );
	return strtolower( trim( $subject ) );
}

/**
 * Return the best display name for a conversation keyed by email.
 *
 * Priority: WP user display_name → lead-name guess → raw email.
 *
 * @param string $email Email address.
 * @return string
 */
function mankai_contact_guess_conversation_name( $email ) {
	$uid = mankai_contact_match_user( $email );
	if ( $uid ) {
		$user = get_userdata( $uid );
		if ( $user && $user->display_name ) {
			return $user->display_name;
		}
	}
	$guess = mankai_contact_guess_lead_name_from_email( $email );
	if ( $guess && __( 'New Lead', 'mankai-crm' ) !== $guess ) {
		return $guess;
	}
	return $email;
}

/**
 * True if this WordPress user has at least one session (active client).
 *
 * @param int $user_id User ID.
 * @return bool
 */
function mankai_contact_user_is_connected_client( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return false;
	}
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$found       = get_posts(
		array(
			'post_type'              => $session_cpt,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => $user_id,
					'compare' => '=',
				),
			),
		)
	);
	return ! empty( $found );
}

/**
 * True if this email belongs to a WP user who is a connected client (has session/project).
 *
 * @param string $email Email address.
 * @return bool
 */
function mankai_contact_is_email_connected_client( $email ) {
	$email = sanitize_email( (string) $email );
	if ( ! is_email( $email ) ) {
		return false;
	}
	$user = get_user_by( 'email', $email );
	if ( ! $user ) {
		return false;
	}
	return mankai_contact_user_is_connected_client( $user->ID );
}

/**
 * Find lead post ID by client_email (case-insensitive). Returns oldest matching lead ID.
 *
 * Oldest-wins is preserved from the original implementation for the existing
 * callers. New code that needs to know about multiple matches must use
 * {@see mankai_contact_find_lead_ids_by_email_ci()} or
 * {@see mankai_contact_resolve_by_email()}, which report ambiguity instead of
 * silently choosing.
 *
 * @param string $email Normalized email.
 * @return int Lead ID or 0.
 */
function mankai_contact_find_lead_id_by_email_ci( $email ) {
	global $wpdb;

	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return 0;
	}

	$email = strtolower( trim( (string) sanitize_email( $email ) ) );
	if ( ! is_email( $email ) ) {
		return 0;
	}

	$lead_cpt = MANKAI_PORTAL_LEAD_CPT;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$pid = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = 'mankai_client_email'
			WHERE p.post_type = %s AND p.post_status = 'publish'
			AND LOWER(TRIM(pm.meta_value)) = %s
			ORDER BY p.ID ASC
			LIMIT 1",
			$lead_cpt,
			$email
		)
	);

	return $pid ? (int) $pid : 0;
}

/**
 * Find an existing lead post for this email or linked user.
 *
 * @param string $email   Contact email.
 * @param int    $user_id Optional thread-assigned user ID.
 * @return int Lead post ID or 0.
 */
function mankai_contact_find_lead_for_contact( $email, $user_id = 0 ) {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return 0;
	}
	$user_id = absint( $user_id );
	if ( $user_id ) {
		$by_uid = get_posts(
			array(
				'post_type'              => MANKAI_PORTAL_LEAD_CPT,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'meta_query'             => array(
					array(
						'key'     => 'mankai_client_user_id',
						'value'   => $user_id,
						'compare' => '=',
					),
				),
			)
		);
		if ( ! empty( $by_uid ) ) {
			return (int) $by_uid[0];
		}
	}
	$email = strtolower( trim( (string) sanitize_email( $email ) ) );
	if ( ! $email ) {
		return 0;
	}

	$by_ci = mankai_contact_find_lead_id_by_email_ci( $email );
	if ( $by_ci ) {
		return $by_ci;
	}

	$by_email = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_LEAD_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_client_email',
					'value'   => $email,
					'compare' => '=',
				),
			),
		)
	);
	return ! empty( $by_email ) ? (int) $by_email[0] : 0;
}

/**
 * Admin URL to view/edit a single lead.
 *
 * @param int $lead_id Lead post ID.
 * @return string
 */
function mankai_contact_get_lead_admin_url( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id ) {
		return '';
	}
	// Open the lead on the Clients workspace (canonical; /leads/ redirects here).
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $lead_id ) );
	}
	return admin_url( 'admin.php?page=cp-ledger-portal-leads&cp_view_lead=' . $lead_id );
}

/**
 * Ensure quick-add lead email matches the thread contact or the selected WP user.
 *
 * @param int    $thread_id   Thread ID (0 if from Users page).
 * @param int    $wp_user_id  WP user ID from Users page (0 if from thread).
 * @param string $client_email Submitted email (already sanitized).
 * @param bool   $allow_standalone When true, allow email-only lead creation with no thread or WP user (admin Add lead form).
 * @return true|\WP_Error
 */
function mankai_contact_quick_add_lead_validate_context( $thread_id, $wp_user_id, $client_email, $allow_standalone = false ) {
	$client_email = strtolower( sanitize_email( $client_email ) );
	if ( ! is_email( $client_email ) ) {
		return new WP_Error( 'bad_email', __( 'Invalid email.', 'mankai-crm' ) );
	}
	if ( $thread_id ) {
		$sender  = strtolower( sanitize_email( (string) get_post_meta( $thread_id, 'mankai_sender_email', true ) ) );
		$tid_uid = absint( get_post_meta( $thread_id, 'mankai_user_id', true ) );
		$allowed = array();
		if ( $sender ) {
			$allowed[] = $sender;
		}
		if ( $tid_uid ) {
			$u = get_userdata( $tid_uid );
			if ( $u ) {
				$allowed[] = strtolower( $u->user_email );
			}
		}
		$allowed = array_unique( array_filter( $allowed ) );
		if ( empty( $allowed ) ) {
			return new WP_Error( 'thread', __( 'No contact email on this thread.', 'mankai-crm' ) );
		}
		if ( ! in_array( $client_email, $allowed, true ) ) {
			return new WP_Error( 'email_mismatch', __( 'Email must match this thread contact.', 'mankai-crm' ) );
		}
		return true;
	}
	if ( $wp_user_id ) {
		$u = get_userdata( $wp_user_id );
		if ( ! $u ) {
			return new WP_Error( 'bad_user', __( 'Invalid user.', 'mankai-crm' ) );
		}
		if ( strtolower( $u->user_email ) !== $client_email ) {
			return new WP_Error( 'email_mismatch', __( 'Email must match this user account.', 'mankai-crm' ) );
		}
		return true;
	}
	if ( $allow_standalone && ! $thread_id && ! $wp_user_id ) {
		return true;
	}
	return new WP_Error( 'context', __( 'Invalid request.', 'mankai-crm' ) );
}

/**
 * Whether the current user can create lead CPT posts (used before elevating privileges).
 *
 * @return bool
 */
function mankai_contact_can_insert_lead_posts() {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return false;
	}
	$pto = get_post_type_object( MANKAI_PORTAL_LEAD_CPT );
	return $pto && current_user_can( $pto->cap->create_posts );
}

/**
 * Create a lead with elevated privileges when needed (cron, public AJAX, etc.).
 *
 * @param array $data Lead data for mankai_fb_create_lead().
 * @return int|\WP_Error Lead ID or error.
 */
function mankai_contact_safe_create_lead( array $data ) {
	if ( ! function_exists( 'mankai_fb_create_lead' ) ) {
		return new WP_Error( 'no_leads', __( 'Lead system is not available.', 'mankai-crm' ) );
	}

	// One lead per email: reuse the one lead with this address; when several share it, reusing one would guess.
	if ( ! empty( $data['client_email'] ) && function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ) {
		$existing_id = mankai_contact_find_unique_lead_id_by_email_ci( $data['client_email'] );
		if ( $existing_id ) {
			return $existing_id;
		}
	}

	if ( mankai_contact_can_insert_lead_posts() ) {
		return mankai_fb_create_lead( $data );
	}
	return mankai_contact_run_with_system_user(
		function () use ( $data ) {
			return mankai_fb_create_lead( $data );
		}
	);
}

/**
 * Emails that should never get an auto-created lead (admin mailbox, system addresses).
 *
 * @param string $email                        Email address.
 * @param bool   $block_admin_and_inbox_logins When true (default), treat the site admin email and
 *                                            Communication Hub inbox login as blocked - correct for
 *                                            inbound auto-lead. When false, only system-style local
 *                                            parts (no-reply, postmaster, …) and the
 *                                            `mankai_comm_auto_lead_block_email` filter apply - use for
 *                                            staff-initiated flows (e.g. calendar quick-add) where the
 *                                            same address may legitimately be the client.
 * @return bool True to skip auto lead / treat as blocked for the given context.
 */
function mankai_contact_is_auto_lead_email_blocked( $email, $block_admin_and_inbox_logins = true ) {
	$email = strtolower( trim( (string) sanitize_email( $email ) ) );
	if ( ! is_email( $email ) ) {
		return true;
	}
	if ( $block_admin_and_inbox_logins ) {
		$admin = strtolower( sanitize_email( (string) get_option( 'admin_email', '' ) ) );
		if ( $admin && $email === $admin ) {
			return true;
		}
	}
	$local = strstr( $email, '@', true );
	if ( $local && preg_match( '/^(no-?reply|mailer-daemon|postmaster|bounce|donotreply|do-not-reply)$/i', $local ) ) {
		return true;
	}
	return (bool) apply_filters( 'mankai_comm_auto_lead_block_email', false, $email );
}

/**
 * Guess a display name from an email local part when no name is known.
 *
 * @param string $email Email address.
 * @return string
 */
function mankai_contact_guess_lead_name_from_email( $email ) {
	$email = sanitize_email( (string) $email );
	$local = strstr( $email, '@', true );
	if ( false === $local || '' === $local ) {
		return __( 'New Lead', 'mankai-crm' );
	}
	$local = str_replace( array( '.', '_', '+' ), ' ', $local );
	$local = preg_replace( '/[^a-z0-9 ]+/i', ' ', $local );
	$local = trim( preg_replace( '/\s+/', ' ', $local ) );
	if ( '' === $local ) {
		return __( 'New Lead', 'mankai-crm' );
	}
	return ucwords( $local );
}

/*
-------------------------------------------------------------------------
 * Canonical identity layer
 * ----------------------------------------------------------------------
 */

/**
 * Canonical hash for an email address.
 *
 * The single normalisation used everywhere: lowercase + trim, then SHA-256.
 * Never hash ad hoc — a second recipe would silently split one identity in two.
 * Plus-addressing is deliberately NOT stripped here: this hashes the address as
 * given. {@see mankai_contact_email_match_hashes()} handles plus-address lookup.
 *
 * @param string $email Email address.
 * @return string 64-char lowercase hex digest, or '' for an empty address.
 */
function mankai_contact_email_hash( $email ) {
	$email = strtolower( trim( (string) $email ) );
	if ( '' === $email ) {
		return '';
	}
	return hash( 'sha256', $email );
}

/**
 * Strip plus-addressing from an email's local part, FOR MATCHING ONLY.
 *
 * `ava+wedding@example.test` → `ava@example.test`. The original address is what
 * gets stored; this form is only ever used to widen a lookup.
 *
 * @param string $email Email address.
 * @return string Normalised address, or '' when not parseable.
 */
function mankai_contact_normalize_email_for_match( $email ) {
	$email = strtolower( trim( (string) $email ) );
	if ( '' === $email || false === strpos( $email, '@' ) ) {
		return '';
	}
	$parts  = explode( '@', $email );
	$domain = array_pop( $parts );
	$local  = implode( '@', $parts );
	$plus   = strpos( $local, '+' );
	if ( false !== $plus ) {
		$local = substr( $local, 0, $plus );
	}
	if ( '' === $local || '' === $domain ) {
		return '';
	}
	return $local . '@' . $domain;
}

/**
 * Every hash an address should be looked up under: the address itself, plus its
 * plus-stripped form when that differs.
 *
 * @param string $email Email address.
 * @return string[] Distinct SHA-256 hashes (may be empty).
 */
function mankai_contact_email_match_hashes( $email ) {
	$hashes = array();
	$exact  = mankai_contact_email_hash( $email );
	if ( '' !== $exact ) {
		$hashes[] = $exact;
	}
	$base = mankai_contact_normalize_email_for_match( $email );
	if ( '' !== $base ) {
		$base_hash = mankai_contact_email_hash( $base );
		if ( '' !== $base_hash && ! in_array( $base_hash, $hashes, true ) ) {
			$hashes[] = $base_hash;
		}
	}
	return $hashes;
}

/**
 * Every published lead whose `client_email` matches, case-insensitively and
 * ignoring surrounding whitespace.
 *
 * Unlike {@see mankai_contact_find_lead_id_by_email_ci()} this returns ALL matches, so callers see ambiguity.
 *
 * @param string $email Email address.
 * @param bool   $exact Skip the plus-stripped form.
 * @return int[] Lead post IDs, oldest first.
 */
function mankai_contact_find_lead_ids_by_email_ci( $email, $exact = false ) {
	global $wpdb;

	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return array();
	}

	$candidates = array();
	foreach ( array( strtolower( trim( (string) $email ) ), $exact ? '' : mankai_contact_normalize_email_for_match( $email ) ) as $variant ) {
		if ( '' !== $variant && ! in_array( $variant, $candidates, true ) ) {
			$candidates[] = $variant;
		}
	}
	if ( empty( $candidates ) ) {
		return array();
	}

	$lead_cpt = MANKAI_PORTAL_LEAD_CPT;
	$in_list  = implode( ', ', array_fill( 0, count( $candidates ), '%s' ) );
	$params   = array_merge( array( $lead_cpt ), $candidates );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = 'mankai_client_email'
			WHERE p.post_type = %s AND p.post_status = 'publish'
			AND LOWER(TRIM(pm.meta_value)) IN ({$in_list})
			ORDER BY p.ID ASC",
			$params
		)
	);

	return array_values( array_map( 'intval', (array) $ids ) );
}

/**
 * A lead's linked WordPress user, read straight from postmeta.
 *
 * Deliberately SQL rather than `get_post_meta()`: the surrounding resolver already
 * queries leads directly, and mixing the two makes the function's behaviour depend
 * on whether an object-cache/meta layer is warm — which is exactly what made this
 * lookup fragile under test.
 *
 * @param int $lead_id Lead post ID.
 * @return int WP user ID, or 0.
 */
function mankai_contact_lead_client_user_id( $lead_id ) {
	global $wpdb;

	$lead_id = absint( $lead_id );
	if ( ! $lead_id ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$val = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'mankai_client_user_id' LIMIT 1",
			$lead_id
		)
	);
	return $val ? absint( $val ) : 0;
}

/**
 * Load a contact row by ID, excluding tombstones.
 *
 * @param int $contact_id Contact ID.
 * @return array<string, mixed>|null Row, or null when absent or merged away.
 */
function mankai_contact_get( $contact_id ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	if ( ! $contact_id || ! mankai_contact_schema_ready() ) {
		return null;
	}
	$table = mankai_contacts_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND merged_into_contact_id = 0", $contact_id ),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Canonical contact IDs holding this address, from either the contacts table's
 * primary email or the per-contact address table. Tombstones are excluded.
 *
 * @param string $email Email address.
 * @param bool   $exact Only this exact address, no plus-stripped form (for binding, not finding).
 * @return int[] Distinct contact IDs, lowest first.
 */
function mankai_contact_ids_by_email( $email, $exact = false ) {
	global $wpdb;

	if ( ! mankai_contact_schema_ready() ) {
		return array();
	}
	$hashes = $exact ? array_values( array_filter( array( mankai_contact_email_hash( $email ) ) ) ) : mankai_contact_email_match_hashes( $email );
	if ( empty( $hashes ) ) {
		return array();
	}

	$contacts = mankai_contacts_table();
	$emails   = mankai_contact_emails_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$direct = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT id FROM {$contacts} WHERE merged_into_contact_id = 0 AND primary_email_hash IN (" . implode( ', ', array_fill( 0, count( $hashes ), '%s' ) ) . ')',
			$hashes
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$linked = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT e.contact_id FROM {$emails} e
			INNER JOIN {$contacts} c ON c.id = e.contact_id AND c.merged_into_contact_id = 0
			WHERE e.email_hash IN (" . implode( ', ', array_fill( 0, count( $hashes ), '%s' ) ) . ')',
			$hashes
		)
	);

	$ids = array_map( 'intval', array_merge( (array) $direct, (array) $linked ) );
	$ids = array_values( array_unique( array_filter( $ids ) ) );
	sort( $ids );
	return $ids;
}

/**
 * The canonical contact for a lead post, or 0.
 *
 * @param int $lead_id Lead post ID.
 * @return int Contact ID or 0.
 */
function mankai_contact_for_lead( $lead_id ) {
	global $wpdb;

	$lead_id = absint( $lead_id );
	if ( ! $lead_id || ! mankai_contact_schema_ready() ) {
		return 0;
	}
	$table = mankai_contacts_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE lead_id = %d AND merged_into_contact_id = 0 ORDER BY id ASC LIMIT 1",
			$lead_id
		)
	);
	return $id ? (int) $id : 0;
}

/**
 * Resolve an email address to canonical identities.
 *
 * Considers, in one pass: `mankai_contacts.primary_email_hash`,
 * `mankai_contact_emails.email_hash`, WordPress users by `user_email`, and published
 * `mankai_crm_lead` by `client_email`. Matching is case-insensitive, whitespace-trimmed,
 * and, unless `$exact`, also tries the plus-stripped form of the address. Storage
 * keeps the address as supplied; tombstoned contacts are never returned.
 *
 * Records that already belong to the same canonical contact — and a lead whose
 * `client_user_id` is one of the matched users — collapse into one identity, so
 * a converted lead with an account is `single_user`, not `ambiguous`.
 *
 * `kind` values:
 * - `none`        — nothing matched.
 * - `single_user` — exactly one identity, and it has a WordPress account.
 * - `single_lead` — exactly one identity, without an account. A bare canonical
 *                   contact with neither account nor lead reports `single_lead`
 *                   too: downstream handling is identical (attach to that
 *                   contact) and `contact_ids` states precisely which one.
 * - `ambiguous`   — two or more distinct identities. **Never** resolved by
 *                   picking the oldest; the caller must escalate to staff.
 *
 * @param string $email Email address.
 * @param bool   $exact Only this exact address: what binding a thread or claim needs, since a+x@ is not a@.
 * @return array{kind: string, contact_ids: int[], candidates: array<int, array<string, mixed>>}
 */
function mankai_contact_resolve_by_email( $email, $exact = false ) {
	$result = array(
		'kind'        => 'none',
		'contact_ids' => array(),
		'candidates'  => array(),
	);

	$email = trim( (string) $email );
	if ( '' === $email ) {
		return $result;
	}

	$contact_ids = mankai_contact_ids_by_email( $email, $exact );

	$user_ids = array();
	foreach ( array( strtolower( $email ), $exact ? '' : mankai_contact_normalize_email_for_match( $email ) ) as $variant ) {
		if ( '' === $variant ) {
			continue;
		}
		$user = get_user_by( 'email', $variant );
		if ( $user && ! in_array( (int) $user->ID, $user_ids, true ) ) {
			$user_ids[] = (int) $user->ID;
		}
	}

	$lead_ids = mankai_contact_find_lead_ids_by_email_ci( $email, $exact );

	if ( empty( $contact_ids ) && empty( $user_ids ) && empty( $lead_ids ) ) {
		return $result;
	}

	// Group everything that provably describes the same person.
	$groups = array();

	foreach ( $contact_ids as $cid ) {
		$row = mankai_contact_get( $cid );
		if ( null === $row ) {
			continue;
		}
		$groups[ 'contact:' . $cid ] = array(
			'contact_id' => $cid,
			'user_ids'   => absint( $row['wp_user_id'] ) ? array( absint( $row['wp_user_id'] ) ) : array(),
			'lead_ids'   => absint( $row['lead_id'] ) ? array( absint( $row['lead_id'] ) ) : array(),
			'sources'    => array( 'contact' ),
		);
	}

	foreach ( $user_ids as $uid ) {
		$key = mankai_contact_group_key_for_user( $groups, $uid );
		if ( null === $key ) {
			$key            = 'user:' . $uid;
			$groups[ $key ] = array(
				'contact_id' => 0,
				'user_ids'   => array(),
				'lead_ids'   => array(),
				'sources'    => array(),
			);
		}
		if ( ! in_array( $uid, $groups[ $key ]['user_ids'], true ) ) {
			$groups[ $key ]['user_ids'][] = $uid;
		}
		if ( ! in_array( 'wp_user', $groups[ $key ]['sources'], true ) ) {
			$groups[ $key ]['sources'][] = 'wp_user';
		}
	}

	foreach ( $lead_ids as $lid ) {
		$lead_user = mankai_contact_lead_client_user_id( $lid );
		$key       = mankai_contact_group_key_for_lead( $groups, $lid, $lead_user );
		if ( null === $key ) {
			$key            = 'lead:' . $lid;
			$groups[ $key ] = array(
				'contact_id' => 0,
				'user_ids'   => array(),
				'lead_ids'   => array(),
				'sources'    => array(),
			);
		}
		if ( ! in_array( $lid, $groups[ $key ]['lead_ids'], true ) ) {
			$groups[ $key ]['lead_ids'][] = $lid;
		}
		if ( $lead_user && ! in_array( $lead_user, $groups[ $key ]['user_ids'], true ) ) {
			$groups[ $key ]['user_ids'][] = $lead_user;
		}
		if ( ! in_array( 'lead', $groups[ $key ]['sources'], true ) ) {
			$groups[ $key ]['sources'][] = 'lead';
		}
	}

	$candidates = array_values( $groups );

	$result['candidates']  = $candidates;
	$result['contact_ids'] = $contact_ids;

	if ( count( $candidates ) > 1 ) {
		$result['kind'] = 'ambiguous';
		return $result;
	}

	$only           = $candidates[0];
	$result['kind'] = ! empty( $only['user_ids'] ) ? 'single_user' : 'single_lead';

	return $result;
}

/**
 * Group key already holding this WordPress user, or null.
 *
 * @param array<string, array<string, mixed>> $groups   Groups built so far.
 * @param int                                 $user_id  WP user ID.
 * @return string|null
 */
function mankai_contact_group_key_for_user( array $groups, $user_id ) {
	foreach ( $groups as $key => $group ) {
		if ( in_array( (int) $user_id, (array) $group['user_ids'], true ) ) {
			return (string) $key;
		}
	}
	return null;
}

/**
 * Group key that already accounts for this lead — either because the lead itself
 * is listed, or because the lead's linked WordPress user is.
 *
 * @param array<string, array<string, mixed>> $groups    Groups built so far.
 * @param int                                 $lead_id   Lead post ID.
 * @param int                                 $lead_user Lead's `client_user_id` (0 when none).
 * @return string|null
 */
function mankai_contact_group_key_for_lead( array $groups, $lead_id, $lead_user ) {
	foreach ( $groups as $key => $group ) {
		if ( in_array( (int) $lead_id, (array) $group['lead_ids'], true ) ) {
			return (string) $key;
		}
	}
	if ( $lead_user ) {
		return mankai_contact_group_key_for_user( $groups, $lead_user );
	}
	return null;
}

/**
 * Per-email critical-section lock, mirroring the coupon idiom
 * (src/features/coupons/domain.php:131-157): atomic via add_option uniqueness,
 * or wp_cache_add under a persistent object cache.
 *
 * @param string $key Lock discriminator.
 * @return bool True when this request holds the lock.
 */
function mankai_contact_acquire_lock( $key ) {
	$lock_id = md5( (string) $key );
	$use_oc  = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' );
	$retries = 5;
	while ( $retries-- > 0 ) {
		if ( $use_oc ) {
			if ( wp_cache_add( $lock_id, 1, 'mankai_contact_lock', 10 ) ) {
				return true;
			}
		} elseif ( add_option( 'mankai_contact_lock_' . $lock_id, microtime( true ), '', false ) ) {
			return true;
		}
		usleep( 50000 );
	}
	return false;
}

/**
 * Release a lock taken with {@see mankai_contact_acquire_lock()}.
 *
 * @param string $key Same discriminator used to acquire.
 * @return void
 */
function mankai_contact_release_lock( $key ) {
	$lock_id = md5( (string) $key );
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $lock_id, 'mankai_contact_lock' );
	} else {
		delete_option( 'mankai_contact_lock_' . $lock_id );
	}
}

/**
 * Find or create the canonical contact for an identity.
 *
 * Lookup order inside the lock: linked WordPress user, then linked lead, and —
 * only when neither was supplied — the address. Creation is lazy: nothing
 * backfills contacts for existing users or leads; a row appears the first time
 * someone asks for one.
 *
 * **Never creates a WordPress user.** Leads are account-less by design.
 *
 * @param array{email?: string, display_name?: string, wp_user_id?: int, lead_id?: int} $args Identity attributes.
 * @return int Contact ID, or 0 when the row could not be created.
 */
function mankai_contact_get_or_create( array $args ) {
	global $wpdb;

	if ( ! mankai_contact_schema_ready() ) {
		return 0;
	}

	$email      = sanitize_email( (string) ( $args['email'] ?? '' ) );
	$wp_user_id = absint( $args['wp_user_id'] ?? 0 );
	$lead_id    = absint( $args['lead_id'] ?? 0 );
	$name       = sanitize_text_field( (string) ( $args['display_name'] ?? '' ) );

	if ( ( '' === $email && ! $wp_user_id && ! $lead_id ) || mankai_portal_user_is_unconfirmed_placeholder( $wp_user_id ) ) {
		return 0;
	}

	$hash       = mankai_contact_email_hash( $email );
	$lock_key   = 'contact:' . ( '' !== $hash ? $hash : ( $wp_user_id ? 'u' . $wp_user_id : 'l' . $lead_id ) );
	$locked     = mankai_contact_acquire_lock( $lock_key );
	$contacts   = mankai_contacts_table();
	$now        = gmdate( 'Y-m-d H:i:s' );
	$contact_id = 0;

	try {
		if ( $wp_user_id ) {
			$contact_id = mankai_contact_for_wp_user( $wp_user_id );
		}
		if ( ! $contact_id && $lead_id ) {
			$contact_id = mankai_contact_for_lead( $lead_id );
		}
		// Fall back to the address ONLY when the caller gave no distinguishing
		// identity. A supplied wp_user_id or lead_id that matched nothing above
		// is a different person from whoever already holds this address —
		// attaching them here is exactly the silent merge Correction 1 forbids,
		// so a new contact is created instead. Two contacts sharing an address is
		// a legal state; mankai_contact_resolve_by_email() reports it as ambiguous.
		if ( ! $contact_id && ! $wp_user_id && ! $lead_id && '' !== $hash ) {
			// Exact-address match only: the plus-stripped widening in
			// mankai_contact_resolve_by_email() is for reporting candidates, not for
			// silently attaching a new identity to an existing contact.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$found      = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$contacts} WHERE primary_email_hash = %s AND merged_into_contact_id = 0 ORDER BY id ASC LIMIT 1",
					$hash
				)
			);
			$contact_id = $found ? (int) $found : 0;
		}

		if ( ! $contact_id ) {
			$inserted = $wpdb->insert(
				$contacts,
				array(
					'wp_user_id'             => $wp_user_id,
					'lead_id'                => $lead_id,
					'display_name'           => $name,
					'primary_email'          => $email,
					'primary_email_hash'     => $hash,
					'merged_into_contact_id' => 0,
					'created_at'             => $now,
					'updated_at'             => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
			if ( ! $inserted ) {
				return 0;
			}
			$contact_id = (int) $wpdb->insert_id;
			mankai_contact_for_wp_user_forget();
		}
	} finally {
		if ( $locked ) {
			mankai_contact_release_lock( $lock_key );
		}
	}

	if ( ! $contact_id ) {
		return 0;
	}

	if ( $wp_user_id ) {
		mankai_contact_link_wp_user( $contact_id, $wp_user_id );
	}
	if ( $lead_id ) {
		mankai_contact_link_lead( $contact_id, $lead_id );
	}
	if ( '' !== $email ) {
		mankai_contact_add_email( $contact_id, $email, true );
	}

	return $contact_id;
}

/**
 * Attach a WordPress account to a contact that has none (matching is by email, so never move a linked one).
 *
 * @param int $contact_id Contact ID.
 * @param int $user_id    WP user ID.
 * @return bool True when the contact ends up carrying this user.
 */
function mankai_contact_link_wp_user( $contact_id, $user_id ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	$user_id    = absint( $user_id );
	if ( ! $contact_id || ! $user_id ) {
		return false;
	}
	$row = mankai_contact_get( $contact_id );
	if ( null === $row ) {
		return false;
	}
	if ( absint( $row['wp_user_id'] ) ) {
		return absint( $row['wp_user_id'] ) === $user_id;
	}
	$updated = $wpdb->update(
		mankai_contacts_table(),
		array(
			'wp_user_id' => $user_id,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => $contact_id ),
		array( '%d', '%s' ),
		array( '%d' )
	);
	mankai_contact_for_wp_user_forget();
	return false !== $updated;
}

/**
 * Attach a lead post to a contact that has none; a contact already tied to another lead keeps it.
 *
 * @param int $contact_id Contact ID.
 * @param int $lead_id    Lead post ID.
 * @return bool True when the contact ends up carrying this lead.
 */
function mankai_contact_link_lead( $contact_id, $lead_id ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	$lead_id    = absint( $lead_id );
	if ( ! $contact_id || ! $lead_id ) {
		return false;
	}
	$row = mankai_contact_get( $contact_id );
	if ( null === $row ) {
		return false;
	}
	if ( absint( $row['lead_id'] ) ) {
		return absint( $row['lead_id'] ) === $lead_id;
	}
	$updated = $wpdb->update(
		mankai_contacts_table(),
		array(
			'lead_id'    => $lead_id,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => $contact_id ),
		array( '%d', '%s' ),
		array( '%d' )
	);
	return false !== $updated;
}

/**
 * Attach an address to a contact.
 *
 * The address is stored with its original case; `email_hash` carries the
 * normalised lookup form. Re-adding the same address to the same contact is a
 * no-op that returns the existing row ID — `UNIQUE KEY contact_email` makes that
 * uniqueness per-contact only, so two contacts may legitimately hold the same
 * address.
 *
 * @param int    $contact_id Contact ID.
 * @param string $email      Email address.
 * @param bool   $is_primary Mark as the contact's primary address.
 * @return int Row ID in `mankai_contact_emails`, or 0 on failure.
 */
function mankai_contact_add_email( $contact_id, $email, $is_primary = false ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	$email      = sanitize_email( (string) $email );
	$hash       = mankai_contact_email_hash( $email );
	if ( ! $contact_id || '' === $hash || ! mankai_contact_schema_ready() ) {
		return 0;
	}
	if ( null === mankai_contact_get( $contact_id ) ) {
		return 0;
	}

	$table = mankai_contact_emails_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$existing = $wpdb->get_var(
		$wpdb->prepare( "SELECT id FROM {$table} WHERE contact_id = %d AND email_hash = %s LIMIT 1", $contact_id, $hash )
	);

	if ( $existing ) {
		$row_id = (int) $existing;
		if ( $is_primary ) {
			$wpdb->update( $table, array( 'is_primary' => 1 ), array( 'id' => $row_id ), array( '%d' ), array( '%d' ) );
			mankai_contact_set_primary_email( $contact_id, $email );
		}
		return $row_id;
	}

	$inserted = $wpdb->insert(
		$table,
		array(
			'contact_id'  => $contact_id,
			'email'       => $email,
			'email_hash'  => $hash,
			'is_primary'  => $is_primary ? 1 : 0,
			'verified_at' => null,
			'created_at'  => gmdate( 'Y-m-d H:i:s' ),
		),
		array( '%d', '%s', '%s', '%d', '%s', '%s' )
	);
	if ( ! $inserted ) {
		return 0;
	}
	$row_id = (int) $wpdb->insert_id;

	if ( $is_primary ) {
		mankai_contact_set_primary_email( $contact_id, $email );
	}

	return $row_id;
}

/**
 * Point a contact's primary address at a specific email.
 *
 * @param int    $contact_id Contact ID.
 * @param string $email      Email address, stored with original case.
 * @return bool
 */
function mankai_contact_set_primary_email( $contact_id, $email ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	$email      = sanitize_email( (string) $email );
	$hash       = mankai_contact_email_hash( $email );
	if ( ! $contact_id || '' === $hash ) {
		return false;
	}
	$updated = $wpdb->update(
		mankai_contacts_table(),
		array(
			'primary_email'      => $email,
			'primary_email_hash' => $hash,
			'updated_at'         => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => $contact_id ),
		array( '%s', '%s', '%s' ),
		array( '%d' )
	);
	return false !== $updated;
}

/**
 * Mark a contact's address as verified.
 *
 * @param int    $contact_id Contact ID.
 * @param string $email      Email address.
 * @return bool True when a row was marked verified.
 */
function mankai_contact_verify_email( $contact_id, $email ) {
	global $wpdb;

	$contact_id = absint( $contact_id );
	$hash       = mankai_contact_email_hash( sanitize_email( (string) $email ) );
	if ( ! $contact_id || '' === $hash || ! mankai_contact_schema_ready() ) {
		return false;
	}
	$updated = $wpdb->update(
		mankai_contact_emails_table(),
		array( 'verified_at' => gmdate( 'Y-m-d H:i:s' ) ),
		array(
			'contact_id' => $contact_id,
			'email_hash' => $hash,
		),
		array( '%s' ),
		array( '%d', '%s' )
	);
	return (bool) $updated;
}

/*
-------------------------------------------------------------------------
 * Deprecated aliases
 *
 * These keep the twelve caller files in quotes, calendar, forms, booking and the
 * clients UI working unchanged now that src/features/inbox/communication.php
 * has been deleted (it no longer exists in this codebase). The aliases stay
 * function_exists-guarded as a harmless leftover from when communication.php
 * still declared these same names unguarded and loaded alongside this module —
 * see docs/implementation/conversations/DECISIONS.md D-01-1.
 *
 * Every alias is listed in docs/implementation/conversations/KNOWN_ISSUES.md
 * under "Temporary compatibility aliases still present" until its callers are
 * repointed. That table carries the per-alias "Safe to remove?" gate; read it
 * before deleting any of these.
 *
 * Audit B4-18 status (re-derived 2026-09-12): eleven of the sixteen now have
 * ZERO callers anywhere in src/, includes/, assets/**, tests/, tools/ and
 * build/ — only their own function_exists guard and definition below:
 *   mankai_comm_get_system_user_id, mankai_comm_can_insert_comm_posts,
 *   mankai_comm_run_with_system_user, mankai_comm_match_user,
 *   mankai_comm_normalize_subject, mankai_comm_guess_conversation_name,
 *   mankai_comm_user_is_connected_client, mankai_comm_is_email_connected_client,
 *   mankai_comm_find_lead_for_contact, mankai_comm_quick_add_lead_validate_context,
 *   mankai_comm_can_insert_lead_posts
 * They are NOT yet removable. KNOWN_ISSUES.md gates seven of them on "after
 * Phase 03" and four on "after Phase 08"; docs/implementation/conversations/
 * STATE.md still records Phase 03 as in_progress and Phase 08 as pending.
 * These are also global function names that shipped in released builds, so an
 * external snippet or companion plugin can still call them. Deleting them is a
 * breaking change with no way to prove no external caller exists.
 * Removal criterion, concretely: STATE.md marks Phases 03 and 08 complete, AND
 * the release notes carry a deprecation notice for these names.
 *
 * The remaining five (mankai_comm_find_lead_id_by_email_ci, mankai_comm_safe_create_lead,
 * mankai_comm_is_auto_lead_email_blocked, mankai_comm_guess_lead_name_from_email,
 * mankai_comm_get_lead_admin_url) still have live in-tree callers in quotes,
 * calendar, forms, booking and the clients UI. Keep.
 * ----------------------------------------------------------------------
 */

if ( ! function_exists( 'mankai_comm_get_system_user_id' ) ) {
	/**
	 * Returns the user ID used when a request cannot create posts.
	 *
	 * @deprecated Use mankai_contact_get_system_user_id().
	 * @return int
	 */
	function mankai_comm_get_system_user_id() {
		return mankai_contact_get_system_user_id();
	}
}

if ( ! function_exists( 'mankai_comm_can_insert_comm_posts' ) ) {
	/**
	 * Checks whether the current user may create conversation posts.
	 *
	 * @deprecated Use mankai_contact_can_insert_comm_posts().
	 * @return bool
	 */
	function mankai_comm_can_insert_comm_posts() {
		return mankai_contact_can_insert_comm_posts();
	}
}

if ( ! function_exists( 'mankai_comm_run_with_system_user' ) ) {
	/**
	 * Runs a callback as a user that can publish conversation posts.
	 *
	 * @deprecated Use mankai_contact_run_with_system_user().
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	function mankai_comm_run_with_system_user( $callback ) {
		return mankai_contact_run_with_system_user( $callback );
	}
}

if ( ! function_exists( 'mankai_comm_match_user' ) ) {
	/**
	 * Returns the WordPress user ID for an email address.
	 *
	 * @deprecated Use mankai_contact_match_user().
	 * @param string $email Email address.
	 * @return int
	 */
	function mankai_comm_match_user( $email ) {
		return mankai_contact_match_user( $email );
	}
}

if ( ! function_exists( 'mankai_comm_normalize_subject' ) ) {
	/**
	 * Strips reply prefixes and lowercases a subject line.
	 *
	 * @deprecated Use mankai_contact_normalize_subject().
	 * @param string $subject Subject line.
	 * @return string
	 */
	function mankai_comm_normalize_subject( $subject ) {
		return mankai_contact_normalize_subject( $subject );
	}
}

if ( ! function_exists( 'mankai_comm_guess_conversation_name' ) ) {
	/**
	 * Returns a display name for a conversation keyed by email.
	 *
	 * @deprecated Use mankai_contact_guess_conversation_name().
	 * @param string $email Email address.
	 * @return string
	 */
	function mankai_comm_guess_conversation_name( $email ) {
		return mankai_contact_guess_conversation_name( $email );
	}
}

if ( ! function_exists( 'mankai_comm_user_is_connected_client' ) ) {
	/**
	 * Checks whether a user has at least one published session.
	 *
	 * @deprecated Use mankai_contact_user_is_connected_client().
	 * @param int $user_id WP user ID.
	 * @return bool
	 */
	function mankai_comm_user_is_connected_client( $user_id ) {
		return mankai_contact_user_is_connected_client( $user_id );
	}
}

if ( ! function_exists( 'mankai_comm_is_email_connected_client' ) ) {
	/**
	 * Checks whether an email belongs to a connected client.
	 *
	 * @deprecated Use mankai_contact_is_email_connected_client().
	 * @param string $email Email address.
	 * @return bool
	 */
	function mankai_comm_is_email_connected_client( $email ) {
		return mankai_contact_is_email_connected_client( $email );
	}
}

if ( ! function_exists( 'mankai_comm_find_lead_id_by_email_ci' ) ) {
	/**
	 * Returns the oldest lead post ID for an email address.
	 *
	 * @deprecated Use mankai_contact_find_lead_id_by_email_ci(), or
	 *             mankai_contact_resolve_by_email() when ambiguity matters.
	 * @param string $email Email address.
	 * @return int
	 */
	function mankai_comm_find_lead_id_by_email_ci( $email ) {
		return mankai_contact_find_lead_id_by_email_ci( $email );
	}
}

if ( ! function_exists( 'mankai_comm_find_lead_for_contact' ) ) {
	/**
	 * Returns an existing lead post for an email or linked user.
	 *
	 * @deprecated Use mankai_contact_find_lead_for_contact().
	 * @param string $email   Email address.
	 * @param int    $user_id WP user ID.
	 * @return int
	 */
	function mankai_comm_find_lead_for_contact( $email, $user_id = 0 ) {
		return mankai_contact_find_lead_for_contact( $email, $user_id );
	}
}

if ( ! function_exists( 'mankai_comm_get_lead_admin_url' ) ) {
	/**
	 * Returns the admin URL for a lead.
	 *
	 * @deprecated Use mankai_contact_get_lead_admin_url().
	 * @param int $lead_id Lead post ID.
	 * @return string
	 */
	function mankai_comm_get_lead_admin_url( $lead_id ) {
		return mankai_contact_get_lead_admin_url( $lead_id );
	}
}

if ( ! function_exists( 'mankai_comm_quick_add_lead_validate_context' ) ) {
	/**
	 * Checks that a quick-add lead email matches the thread or user.
	 *
	 * @deprecated Use mankai_contact_quick_add_lead_validate_context().
	 * @param int    $thread_id        Thread ID.
	 * @param int    $wp_user_id       WP user ID.
	 * @param string $client_email     Submitted email.
	 * @param bool   $allow_standalone Allow email-only creation.
	 * @return true|\WP_Error
	 */
	function mankai_comm_quick_add_lead_validate_context( $thread_id, $wp_user_id, $client_email, $allow_standalone = false ) {
		return mankai_contact_quick_add_lead_validate_context( $thread_id, $wp_user_id, $client_email, $allow_standalone );
	}
}

if ( ! function_exists( 'mankai_comm_can_insert_lead_posts' ) ) {
	/**
	 * Checks whether the current user can create lead posts.
	 *
	 * @deprecated Use mankai_contact_can_insert_lead_posts().
	 * @return bool
	 */
	function mankai_comm_can_insert_lead_posts() {
		return mankai_contact_can_insert_lead_posts();
	}
}

if ( ! function_exists( 'mankai_comm_safe_create_lead' ) ) {
	/**
	 * Creates a lead, reusing an existing one for the same email.
	 *
	 * @deprecated Use mankai_contact_safe_create_lead().
	 * @param array $data Lead data.
	 * @return int|\WP_Error
	 */
	function mankai_comm_safe_create_lead( array $data ) {
		return mankai_contact_safe_create_lead( $data );
	}
}

if ( ! function_exists( 'mankai_comm_is_auto_lead_email_blocked' ) ) {
	/**
	 * Checks whether an email must not receive an auto-created lead.
	 *
	 * @deprecated Use mankai_contact_is_auto_lead_email_blocked().
	 * @param string $email                        Email address.
	 * @param bool   $block_admin_and_inbox_logins Block admin/inbox logins too.
	 * @return bool
	 */
	function mankai_comm_is_auto_lead_email_blocked( $email, $block_admin_and_inbox_logins = true ) {
		return mankai_contact_is_auto_lead_email_blocked( $email, $block_admin_and_inbox_logins );
	}
}

if ( ! function_exists( 'mankai_comm_guess_lead_name_from_email' ) ) {
	/**
	 * Builds a display name from an email local part.
	 *
	 * @deprecated Use mankai_contact_guess_lead_name_from_email().
	 * @param string $email Email address.
	 * @return string
	 */
	function mankai_comm_guess_lead_name_from_email( $email ) {
		return mankai_contact_guess_lead_name_from_email( $email );
	}
}
