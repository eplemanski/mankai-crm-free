<?php
/**
 * MiniBrain eager stub (SLS-08): clocks, prune, cache, overlay chrome.
 * Scanners + remaining AJAX stay in minibrain.php (lazy).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_MINIBRAIN_SNOOZE_META' ) ) {
	define( 'MANKAI_MINIBRAIN_SNOOZE_META', '_mankai_minibrain_snoozed' );
}
if ( ! defined( 'MANKAI_MINIBRAIN_CELEBRATE_META' ) ) {
	define( 'MANKAI_MINIBRAIN_CELEBRATE_META', '_mankai_minibrain_celebrate' );
}
if ( ! defined( 'MANKAI_MINIBRAIN_DONE_META' ) ) {
	define( 'MANKAI_MINIBRAIN_DONE_META', '_mankai_minibrain_done' );
}
if ( ! defined( 'MANKAI_MINIBRAIN_CACHE_PREFIX' ) ) {
	define( 'MANKAI_MINIBRAIN_CACHE_PREFIX', 'mankai_minibrain_count_' );
}
if ( ! defined( 'MANKAI_MINIBRAIN_CACHE_TTL' ) ) {
	define( 'MANKAI_MINIBRAIN_CACHE_TTL', 45 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'MANKAI_MINIBRAIN_ORPHAN_PRUNE_LOCK' ) ) {
	define( 'MANKAI_MINIBRAIN_ORPHAN_PRUNE_LOCK', 'mankai_minibrain_orphan_prune_lock' );
}
if ( ! defined( 'MANKAI_MINIBRAIN_SESSION_STATUS_SINCE_META' ) ) {
	define( 'MANKAI_MINIBRAIN_SESSION_STATUS_SINCE_META', '_mankai_session_status_since' );
}

add_action( 'mankai_portal_session_status_changed', 'mankai_minibrain_on_session_status_changed_clock', 5, 2 );
add_action( 'mankai_portal_session_created', 'mankai_minibrain_on_session_created_clock', 10, 2 );

/**
 * Restart a session's status clock when its status changes.
 *
 * @param int    $session_id Session post ID.
 * @param string $new_status New session_status slug (unused; clock is for current state).
 */
function mankai_minibrain_on_session_status_changed_clock( $session_id, $new_status = '' ) {
	unset( $new_status );
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return;
	}
	update_post_meta( $session_id, MANKAI_MINIBRAIN_SESSION_STATUS_SINCE_META, current_time( 'mysql' ) );
}
/**
 * Seed status clock on create so legacy dwell logic has a baseline before the first explicit transition.
 *
 * @param int    $session_id Session post ID.
 * @param string $source     Source slug from hook.
 */
function mankai_minibrain_on_session_created_clock( $session_id, $source = '' ) {
	unset( $source );
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return;
	}
	if ( get_post_meta( $session_id, MANKAI_MINIBRAIN_SESSION_STATUS_SINCE_META, true ) ) {
		return;
	}
	update_post_meta( $session_id, MANKAI_MINIBRAIN_SESSION_STATUS_SINCE_META, current_time( 'mysql' ) );
}
// ── AJAX: Badge Count ──────────────────────────────────────

/**
 * Cache-key suffix from work modules (invalidates when dimmers change).
 */
function mankai_minibrain_badge_mode_suffix() {
	if ( function_exists( 'mankai_shell_command_work_modules' ) ) {
		$m = mankai_shell_command_work_modules();
		return sprintf(
			's%dg%d',
			(int) ! empty( $m['sessions'] ),
			(int) ! empty( $m['galleries'] )
		);
	}

	return 'none';
}
/**
 * Transient key of one user's cached badge count.
 *
 * @param int $user_id User ID.
 * @return string
 */
function mankai_minibrain_cache_key( $user_id ) {
	return MANKAI_MINIBRAIN_CACHE_PREFIX . $user_id . '_' . mankai_minibrain_badge_mode_suffix();
}
/**
 * Last known action totals per scanner-module suffix (refreshed on full MiniBrain scan only).
 *
 * @param int $user_id User ID.
 * @return array<string, int>
 */
function mankai_minibrain_get_last_badge_counts( $user_id ) {
	$user_id = absint( $user_id );
	$raw     = get_user_meta( $user_id, 'mankai_minibrain_last_badge_counts', true );
	return is_array( $raw ) ? $raw : array();
}
/**
 * Save a user's last full-scan total for one scanner-module suffix.
 *
 * @param int    $user_id User ID.
 * @param string $suffix  From {@see mankai_minibrain_badge_mode_suffix()}.
 * @param int    $count   Total items.
 * @return void
 */
function mankai_minibrain_set_last_badge_count( $user_id, $suffix, $count ) {
	$user_id = absint( $user_id );
	$suffix  = sanitize_key( (string) $suffix );
	if ( '' === $suffix ) {
		$suffix = 'none';
	}
	$arr            = mankai_minibrain_get_last_badge_counts( $user_id );
	$arr[ $suffix ] = (int) $count;
	update_user_meta( $user_id, 'mankai_minibrain_last_badge_counts', $arr );
}
/**
 * How many things are waiting on the studio: the number in the Overview To do card's heading.
 *
 * It reads the card's own sources (kept ten minutes, see src/features/dashboard/overview-todo-sources.php),
 * so the badge on the Today's Tasks button, the number in that panel and the card's heading are one count.
 * Nothing here scans: this is cheap enough to ask on every page. One row from each source is enough to count
 * (anything the viewer put aside is read in full, see mankai_dashboard_overview_todo_groups()).
 *
 * The phone counts only the kinds of work the phone can finish.
 *
 * @param string $surface desk or phone.
 * @return int
 */
function mankai_minibrain_todo_total( $surface = 'desk' ) {
	if ( ! function_exists( 'mankai_dashboard_overview_todo_groups' ) || ! function_exists( 'mankai_dashboard_overview_todo_waiting' ) ) {
		return 0;
	}
	$groups = mankai_dashboard_overview_todo_groups( 1 );
	if ( 'phone' === $surface ) {
		require_once __DIR__ . '/minibrain-todo.php';
		$known = mankai_minibrain_todo_kinds();
		foreach ( $groups as $key => $group ) {
			if ( empty( $known[ (string) ( $group['key'] ?? $key ) ]['phone'] ) && 'tasks' !== (string) ( $group['key'] ?? $key ) ) {
				unset( $groups[ $key ] );
			}
		}
	}
	return mankai_dashboard_overview_todo_waiting( $groups );
}

/**
 * Transient key of one user's kept phone count (the phone counts only what the phone can finish).
 *
 * @param int $user_id User ID.
 * @return string
 */
function mankai_minibrain_phone_cache_key( $user_id ) {
	return 'mankai_minibrain_phone_' . absint( $user_id );
}

/**
 * The number on the phone's Today's tasks button: what the phone can finish, kept like the computer's badge and dropped
 * with it whenever something that changes the list happens.
 *
 * @return int
 */
function mankai_minibrain_phone_count() {
	$key  = mankai_minibrain_phone_cache_key( get_current_user_id() );
	$kept = get_transient( $key );
	if ( false !== $kept ) {
		return (int) $kept;
	}
	$count = mankai_minibrain_todo_total( 'phone' );
	set_transient( $key, $count, MANKAI_MINIBRAIN_CACHE_TTL );
	return $count;
}

/**
 * The current admin's badge count, counted now from the card's sources and kept for the next page's first paint.
 * The answer of the badge AJAX call and the number a CRM page prints for its first badge.
 *
 * @return int
 */
function mankai_minibrain_badge_count() {
	$uid   = get_current_user_id();
	$key   = mankai_minibrain_cache_key( $uid );
	$count = mankai_minibrain_todo_total();
	$kept  = get_transient( $key );
	if ( false === $kept || (int) $kept !== $count ) {
		set_transient( $key, $count, MANKAI_MINIBRAIN_CACHE_TTL );
	}
	mankai_minibrain_set_last_badge_count( $uid, mankai_minibrain_badge_mode_suffix(), $count );
	return $count;
}

/**
 * The badge count a CRM page prints as the badge's first answer, or null for a user the badge call would refuse
 * (the same permission check as mankai_minibrain_ajax_get_count()).
 *
 * @return int|null
 */
function mankai_minibrain_initial_badge_count() {
	return current_user_can( 'manage_options' ) ? mankai_minibrain_badge_count() : null;
}

/**
 * AJAX: the current admin's badge count, counted now from the card's sources and kept for the next page's
 * first paint (the badge prints from the kept count; this refreshes it).
 *
 * @return void
 */
function mankai_minibrain_ajax_get_count() {
	check_ajax_referer( 'mankai_minibrain', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}

	wp_send_json_success( array( 'count' => mankai_minibrain_badge_count() ) );
}
/**
 * A new deck nonce for a page that has been open long, through WordPress's Heartbeat (the same filter that brings the
 * app's, mankai_app_refresh_nonces()): the app draws screens in place, so a page is not reloaded for days and the
 * deck's nonce, made when the page loaded, would expire. The deck's script takes it on `heartbeat-tick`.
 *
 * @param array<string,mixed> $response The Heartbeat answer.
 * @return array<string,mixed>
 */
function mankai_minibrain_refresh_nonce( $response, $data = array() ) {
	$response = is_array( $response ) ? $response : array();
	if ( function_exists( 'mankai_app_heartbeat_is_stale' ) && mankai_app_heartbeat_is_stale( $data ) ) {
		return mankai_app_heartbeat_stale( $response );
	}
	if ( current_user_can( 'manage_options' ) ) {
		$response['mankai_minibrain'] = array( 'nonce' => wp_create_nonce( 'mankai_minibrain' ) );
	}
	return $response;
}
// ── Snooze Helpers ─────────────────────────────────────────

/**
 * A user's snoozed and dismissed items: item ID => until (PHP_INT_MAX = dismissed).
 *
 * @param int $user_id User ID.
 * @return array<string, int>
 */
function mankai_minibrain_get_snoozed( $user_id ) {
	$raw = get_user_meta( $user_id, MANKAI_MINIBRAIN_SNOOZE_META, true );
	return is_array( $raw ) ? $raw : array();
}
/**
 * The item keys a user has put aside right now: snoozed until later, or dismissed for good.
 *
 * The Overview To do card and Today's Tasks both leave these out, so they count the same things.
 *
 * @param int $user_id User ID (0: the current user).
 * @return string[]
 */
function mankai_minibrain_hidden_item_ids( $user_id = 0 ) {
	$now    = time();
	$hidden = array();
	foreach ( mankai_minibrain_get_snoozed( $user_id ? absint( $user_id ) : get_current_user_id() ) as $item_id => $until ) {
		if ( (int) $until > $now ) {
			$hidden[] = (string) $item_id;
		}
	}
	return $hidden;
}
/**
 * Post IDs referenced by a MiniBrain item key (snooze/dismiss). Empty if not post-based.
 *
 * Keys are built in scanners, e.g. quote_stale_12, doc_unsigned_5_hash, cal_busy_2026-03-30.
 *
 * @param string $item_id Item id stored in snooze meta.
 * @return int[] Unique positive IDs.
 */
function mankai_minibrain_item_id_post_refs( $item_id ) {
	$item_id = (string) $item_id;
	if ( '' === $item_id ) {
		return array();
	}
	// A reply's key ends in a conversation ID, a busy-day hint in a date, a payment digest and the offer in nothing.
	if ( preg_match( '/^(cal_busy_|comm_reply_|fin_old_balances|pay_auto_offer)/', $item_id ) ) {
		return array();
	}
	// doc_unsigned_{entity_id}_{suffix}
	if ( preg_match( '/^doc_unsigned_(\d+)_/', $item_id, $m ) ) {
		return array( absint( $m[1] ) );
	}
	if ( preg_match( '/_(\d+)$/', $item_id, $m ) ) {
		return array( absint( $m[1] ) );
	}
	return array();
}
/**
 * True if the post no longer exists or is in trash (underlying entity removed).
 *
 * @param int $post_id Post ID.
 */
function mankai_minibrain_post_ref_is_stale( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	$st = get_post_status( $post_id );
	if ( ! $st ) {
		return true;
	}
	return 'trash' === $st;
}
/**
 * Drop snooze/dismiss rows whose referenced posts were deleted or trashed.
 *
 * @param array<string, int> $snoozed Snooze map (mutated).
 * @return bool Whether any key was removed.
 */
function mankai_minibrain_prune_snoozed_orphan_post_keys( array &$snoozed ) {
	$changed = false;
	foreach ( array_keys( $snoozed ) as $item_id ) {
		$refs = mankai_minibrain_item_id_post_refs( $item_id );
		if ( empty( $refs ) ) {
			continue;
		}
		foreach ( $refs as $pid ) {
			if ( mankai_minibrain_post_ref_is_stale( $pid ) ) {
				unset( $snoozed[ $item_id ] );
				$changed = true;
				break;
			}
		}
	}
	return $changed;
}
/**
 * Drop a user's expired snoozes and orphaned keys, and cap the dismissed list.
 *
 * @param int $user_id User ID.
 * @return array<string, int> The pruned map.
 */
function mankai_minibrain_prune_snoozed( $user_id ) {
	$snoozed = mankai_minibrain_get_snoozed( $user_id );
	$now     = time();
	$changed = false;

	// Remove expired timed snoozes.
	foreach ( $snoozed as $id => $until ) {
		if ( $until < $now && PHP_INT_MAX !== $until ) {
			unset( $snoozed[ $id ] );
			$changed = true;
		}
	}

	// Remove snoozed/dismissed keys whose underlying posts no longer exist.
	if ( mankai_minibrain_prune_snoozed_orphan_post_keys( $snoozed ) ) {
		$changed = true;
	}

	// Cap permanently dismissed entries to prevent unbounded growth.
	$max_dismissed = 200;
	$dismissed     = array_filter(
		$snoozed,
		function ( $v ) {
			return PHP_INT_MAX === $v;
		}
	);
	if ( count( $dismissed ) > $max_dismissed ) {
		$ids_to_remove = array_slice( array_keys( $dismissed ), 0, count( $dismissed ) - $max_dismissed );
		foreach ( $ids_to_remove as $id ) {
			unset( $snoozed[ $id ] );
		}
		$changed = true;
	}

	if ( $changed ) {
		update_user_meta( $user_id, MANKAI_MINIBRAIN_SNOOZE_META, $snoozed );
	}
	return $snoozed;
}
/**
 * Periodically prune orphan snooze/dismiss keys for all users who have MiniBrain meta.
 * Throttled to once per day per site; runs on an admin request from a privileged user.
 */
function mankai_minibrain_maybe_prune_orphans_all_users() {
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$lock = MANKAI_MINIBRAIN_ORPHAN_PRUNE_LOCK . '_' . get_current_blog_id();
	if ( get_transient( $lock ) ) {
		return;
	}
	set_transient( $lock, 1, DAY_IN_SECONDS );

	global $wpdb;
	$uids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s LIMIT 500",
			MANKAI_MINIBRAIN_SNOOZE_META
		)
	);
	foreach ( $uids as $uid ) {
		mankai_minibrain_prune_snoozed( (int) $uid );
	}
}
add_action( 'admin_init', 'mankai_minibrain_maybe_prune_orphans_all_users', 999 );

// ── Cache Invalidation ─────────────────────────────────────

/**
 * Drop the cached "Today's Tasks" count for one admin, or for every admin
 * (up to 20) when $user_id is 0.
 *
 * The count lives under mankai_minibrain_cache_key(): prefix, user, work-module
 * suffix. The `_ph` / `_dv` keys this used to delete belonged to the retired
 * portal modes, so no live count was ever dropped.
 *
 * @param int $user_id Admin user ID, or 0 for every admin.
 * @return void
 */
function mankai_minibrain_invalidate_cache( $user_id = 0 ) {
	$user_ids = $user_id
		? array( $user_id )
		: get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
				'number' => 20,
			)
		);
	foreach ( (array) $user_ids as $uid ) {
		delete_transient( mankai_minibrain_cache_key( absint( $uid ) ) );
		delete_transient( mankai_minibrain_phone_cache_key( absint( $uid ) ) );
	}
}
// ── Auto-Resolution Hooks ──────────────────────────────────

/**
 * Drop the cached badge count whenever something that changes the task list
 * happens (the scanners' `resolve_on` hooks).
 *
 * @return void
 */
function mankai_minibrain_register_auto_resolve_hooks() {
	$hooks = array(
		// Every message a client sends in Messages (src/features/workflows/messages-triggers.php).
		'mankai_conversation_client_message',
		'mankai_portal_payment_recorded',
		'mankai_portal_document_signed',
		'mankai_portal_session_status_changed',
		'mankai_portal_gallery_delivered',
		'mankai_portal_gallery_selections_submitted',
		'mankai_quote_approved',
		'mankai_quote_changes_requested',
		'mankai_quote_declined',
		'mankai_portal_lead_converted',
		'mankai_portal_questionnaire_completed',
		'mankai_portal_session_created',
		'mankai_portal_booking_submitted',
		'mankai_portal_project_update_added',
		'mankai_quote_sent',
		'mankai_portal_gallery_created',
	);
	foreach ( $hooks as $hook ) {
		add_action( $hook, 'mankai_minibrain_on_auto_resolve', 99 );
	}
}
/**
 * Auto-resolve listener: drop every admin's cached badge count.
 *
 * @return void
 */
function mankai_minibrain_on_auto_resolve() {
	mankai_minibrain_invalidate_cache();
}
// ── HTML: Trigger Button (header toolbar or sidebar dock) ──────

/**
 * MiniBrain open trigger.
 *
 * @param string $variant `header` (compact circle), `nav` (sidebar dock chip), or `menu` (account dropdown row).
 * @return string
 */
function mankai_admin_portal_render_minibrain_trigger_button( $variant = 'header' ) {
	$uid    = get_current_user_id();
	$cached = get_transient( mankai_minibrain_cache_key( $uid ) );
	if ( false === $cached ) {
		$counts = mankai_minibrain_get_last_badge_counts( $uid );
		$suf    = mankai_minibrain_badge_mode_suffix();
		if ( array_key_exists( $suf, $counts ) ) {
			$cached = (int) $counts[ $suf ];
		}
	}

	$badge_html = '';
	if ( false === $cached ) {
		$badge_html = '<span class="cp-minibrain-trigger__badge cp-minibrain-trigger__badge--loading" data-minibrain-badge></span>';
	} elseif ( (int) $cached > 0 ) {
		$count      = (int) $cached;
		$badge_html = '<span class="cp-minibrain-trigger__badge" data-minibrain-badge>' . esc_html( $count > 99 ? '99+' : $count ) . '</span>';
	}

	$variant = in_array( $variant, array( 'nav', 'menu' ), true ) ? $variant : 'header';
	$class   = 'cp-minibrain-trigger';
	if ( 'menu' === $variant ) {
		$class .= ' cp-minibrain-trigger--menu cp-admin-portal-sidebar__account-item';
	} elseif ( 'nav' === $variant ) {
		$class .= ' cp-minibrain-trigger--nav cp-admin-portal-sidebar__dock-tool';
	} else {
		$class .= ' cp-ap-header-brain';
	}

	$html  = '<button type="button" class="' . esc_attr( $class ) . '" id="cp-minibrain-trigger" data-minibrain-open aria-haspopup="dialog" aria-label="' . esc_attr__( 'Today\'s Tasks', 'mankai-crm' ) . '" title="' . esc_attr__( 'Today\'s Tasks', 'mankai-crm' ) . '">';
	$html .= '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12l2.4 2.4L16.5 8.8"/></svg></span>';
	$html .= '<span class="cp-minibrain-trigger__label">' . esc_html__( 'Today\'s Tasks', 'mankai-crm' ) . '</span>';
	$html .= $badge_html;
	$html .= '</button>';

	return $html;
}
// ── HTML: Full-Screen Overlay (the swipe deck) ─────────────────

/**
 * The "Today's Tasks" overlay shell: the header (Close and the title; at the top right the deck's count and progress
 * bar, put in `[data-deck-progress-slot]` by the script, and how many are open) and an empty room the deck script
 * builds the cards in (`[data-deck-root]`). The script is assets/js/todays-tasks-deck.js; the request address and
 * nonce reach it through window.mankaiTasksDeckConfig.
 *
 * The phone prints no overlay: its Tasks page carries a `[data-cp-tasks-deck-host]` the script starts the deck in.
 *
 * @return string
 */
function mankai_admin_portal_render_minibrain_overlay() {
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return '';
	}
	$svg_open = '<svg viewBox="0 0 24 24" width="%1$d" height="%1$d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
	$icon_x   = sprintf( $svg_open, 16 ) . '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

	// A11Y-002: `inert` keeps the hidden overlay's controls out of the tab order and the accessibility tree (axe
	// aria-hidden-focus); the deck script toggles it together with aria-hidden on open and close.
	$html  = '<div class="cp-minibrain-overlay" id="cp-minibrain-overlay" data-minibrain-overlay aria-hidden="true" inert>';
	$html .= '<div class="cp-minibrain-overlay__container" role="dialog" aria-modal="true" aria-labelledby="cp-minibrain-heading">';

	$html .= '<header class="cp-minibrain-header"><div class="cp-minibrain-header__inner">';
	$html .= '<div class="cp-minibrain-header__start">';
	$html .= '<button type="button" class="cp-tasks-deck-pillbtn" data-minibrain-close>' . $icon_x . '<span>' . esc_html__( 'Close', 'mankai-crm' ) . '</span></button>';
	$html .= '<h2 id="cp-minibrain-heading" class="cp-minibrain-title">' . esc_html__( 'Today\'s Tasks', 'mankai-crm' ) . '</h2>';
	$html .= '</div>';
	$html .= '<div class="cp-minibrain-header__end">';
	$html .= '<div class="cp-minibrain-header__progress" data-deck-progress-slot></div>';
	$html .= '<span class="cp-minibrain-summary" data-minibrain-summary aria-live="polite"></span>';
	$html .= '</div>';
	$html .= '</div></header>';

	$html .= '<div class="cp-tasks-deck cp-tasks-deck--desk" data-deck-root></div>';

	$html .= '</div>';
	$html .= '</div>';

	return $html;
}

// The deck script's words (mankai_minibrain_script_text()) live in their own file.
require_once __DIR__ . '/minibrain-strings.php';

/**
 * The Celebrations choice in Account settings (the desktop panel and the phone page print the sections plugged into
 * mankai_mobile_account_settings_sections): how the deck celebrates a finished task. On the desktop it is the Today's
 * Tasks accordion of the panel's edit view; on the phone, one of the account page's sections, closed until it is
 * tapped (mankai_mobile_account_section_open()). Saved at once by
 * assets/js/todays-tasks-pref.js through the deck's own request.
 *
 * @param WP_User $user The person whose account it is.
 * @return void
 */
function mankai_minibrain_account_section( $user ) {
	if ( ! $user instanceof WP_User || ! user_can( $user, 'manage_options' ) ) {
		return;
	}
	$pref     = sanitize_key( (string) get_user_meta( $user->ID, MANKAI_MINIBRAIN_CELEBRATE_META, true ) );
	$choices  = array(
		'full' => array( __( 'Full', 'mankai-crm' ), __( 'Confetti and other small surprises, a different one each time', 'mankai-crm' ) ),
		'calm' => array( __( 'Calm', 'mankai-crm' ), __( 'A quiet check mark, no motion', 'mankai-crm' ) ),
		'off'  => array( __( 'Off', 'mankai-crm' ), __( 'Nothing but the message', 'mankai-crm' ) ),
	);
	$on_phone = function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface();
	// The accordion helpers belong to the desktop account panel (account-settings/renderer.php); guarded like its partial.
	$accordion = ! $on_phone && function_exists( 'mankai_portal_account_panel_accordion_open' ) && function_exists( 'mankai_portal_account_panel_accordion_close' );

	$section = $on_phone && function_exists( 'mankai_mobile_account_section_open' ) && function_exists( 'mankai_mobile_account_section_close' );
	if ( $on_phone && ! $section ) {
		return;
	}
	if ( $section ) {
		echo mankai_mobile_account_section_open( 'tasks', __( 'Today’s Tasks', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built
	} elseif ( $accordion ) {
		echo mankai_portal_account_panel_accordion_open( 'tasks', __( 'Today’s Tasks', 'mankai-crm' ), __( 'Celebrations', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}
	// The choice saves itself, so the panel's unsaved-changes guard ignores it.
	echo '<fieldset class="cp-tasks-deck-pref" data-deck-pref data-cp-guard-ignore="1"><legend class="cp-tasks-deck-pref__legend">' . esc_html__( 'Celebrations', 'mankai-crm' ) . '</legend>';
	foreach ( $choices as $value => $words ) {
		echo '<label class="cp-tasks-deck-pref__opt"><input type="radio" name="cp_deck_celebrate" value="' . esc_attr( $value ) . '"' . checked( $pref, $value, false ) . ' />';
		echo '<span class="cp-tasks-deck-pref__text"><b>' . esc_html( $words[0] ) . '</b><small>' . esc_html( $words[1] ) . '</small></span></label>';
	}
	echo '<p class="cp-tasks-deck-pref__note" role="status" data-deck-pref-note data-saved="' . esc_attr__( 'Saved.', 'mankai-crm' ) . '" data-failed="' . esc_attr__( 'That was not saved. Please try again.', 'mankai-crm' ) . '">';
	echo '' === $pref ? esc_html__( 'Not chosen yet: calm if your device asks for less motion, otherwise full.', 'mankai-crm' ) : '';
	echo '</p></fieldset>';
	if ( $section ) {
		echo mankai_mobile_account_section_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
	} elseif ( $accordion ) {
		echo mankai_portal_account_panel_accordion_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
	}
}
add_action( 'mankai_mobile_account_settings_sections', 'mankai_minibrain_account_section' );

/**
 * Add the Today's Tasks route: the phone's deck page (src/mobile/tasks-deck.php) lives at it. On the computer the
 * deck is the overlay, so the page only says where it is.
 *
 * @param array<string,array<string,mixed>> $routes Route map.
 * @return array<string,array<string,mixed>>
 */
function mankai_minibrain_register_route( $routes ) {
	$routes          = is_array( $routes ) ? $routes : array();
	$routes['tasks'] = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Today’s Tasks', 'mankai-crm' ),
	);
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_minibrain_register_route', 40 );

add_action( 'wp_ajax_mankai_minibrain_get_count', 'mankai_minibrain_ajax_get_count' );
add_filter( 'wp_refresh_nonces', 'mankai_minibrain_refresh_nonce', 10, 2 );
if ( function_exists( 'mankai_minibrain_register_auto_resolve_hooks' ) ) {
	mankai_minibrain_register_auto_resolve_hooks();
}

if ( function_exists( 'mankai_portal_lazy_register' ) ) {
	mankai_portal_lazy_register(
		'shell/minibrain.php',
		array(
			'ajax' => array(
				'mankai_minibrain_scan'     => 'mankai_minibrain_ajax_scan',
				'mankai_minibrain_preview'  => 'mankai_minibrain_ajax_preview',
				'mankai_minibrain_act'      => 'mankai_minibrain_ajax_act',
				'mankai_minibrain_snooze'   => 'mankai_minibrain_ajax_snooze',
				'mankai_minibrain_unsnooze' => 'mankai_minibrain_ajax_unsnooze',
				'mankai_minibrain_dismiss'  => 'mankai_minibrain_ajax_dismiss',
				'mankai_minibrain_prefs'    => 'mankai_minibrain_ajax_prefs',
				'mankai_minibrain_done'     => 'mankai_minibrain_ajax_done',
			),
		)
	);
}
