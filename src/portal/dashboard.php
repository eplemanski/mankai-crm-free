<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'client-galleries.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'dashboard-home.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'activity-list.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'dashboard-updates.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'dashboard-attention.php';

// Dashboard rendering and update stream.

// ====== PORTAL PAGES (shortcodes-only rendering) ======
//


/**
 * Title, due, and link for a session Add-action card on the dashboard.
 *
 * Link is always {@see mankai_portal_svp_session_todo_url} (card CTA, else session to-do band).
 *
 * @param array<string, mixed> $card       Card row.
 * @param int                  $session_id Session post ID.
 * @param string               $sess_url   Session view URL fallback.
 * @return array{title:string,due:string,due_ts:int,created_ts:int,url:string}
 */
function mankai_portal_dashboard_session_card_fields( array $card, $session_id, $sess_url = '' ) {
	$session_id = absint( $session_id );
	$view       = function_exists( 'mankai_conv_card_view_model' ) ? mankai_conv_card_view_model( $card, 'client' ) : array();
	$title      = sanitize_text_field( (string) ( $view['title'] ?? ( $card['title'] ?? '' ) ) );
	if ( '' === $title ) {
		$title = sanitize_text_field( (string) ( $view['heading'] ?? '' ) );
	}
	if ( '' === $title ) {
		$title = sanitize_text_field( (string) ( $view['for_label'] ?? '' ) );
	}
	if ( '' === $title && function_exists( 'mankai_conv_card_cta_label' ) ) {
		$title = mankai_conv_card_cta_label( $card );
	}

	$due_at = trim( (string) ( $card['due_at'] ?? '' ) );
	$due_ts = 0;
	if ( '' !== $due_at ) {
		$due_ts = (int) strtotime( $due_at . ' UTC' );
	}
	$due = '';
	if ( $due_ts ) {
		$due = sprintf(
			/* translators: %s: due date */
			__( 'Due %s', 'mankai-crm' ),
			mankai_portal_client_date( 'short', $due_ts )
		);
	}

	$created    = trim( (string) ( $card['created_at'] ?? '' ) );
	$created_ts = $created ? (int) strtotime( $created . ' UTC' ) : 0;

	$url = '';
	if ( function_exists( 'mankai_portal_svp_session_todo_url' ) ) {
		$url = (string) mankai_portal_svp_session_todo_url( $card, $session_id );
	}
	if ( '' === $url ) {
		$url = (string) $sess_url;
		if ( '' !== $url && false === strpos( $url, '#cp-svp-todos' ) ) {
			$url .= '#cp-svp-todos';
		}
	}

	return array(
		'title'      => $title,
		'due'        => $due,
		'due_ts'     => $due_ts,
		'created_ts' => $created_ts,
		'url'        => $url,
	);
}

/**
 * Returns session, gallery, document, and print-order updates for a client.
 *
 * @param int $user_id Client user ID.
 * @param int $limit   Maximum number of updates to return. Zero returns all.
 * @return array Update rows sorted newest first.
 */
function mankai_portal_get_user_updates( $user_id, $limit = 0 ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return array();
	}

	// Sessions is the only work module left. The old both-off fallback already
	// forced it on whenever Projects was off, so this is now always true.
	$sessions_on = true;
	$updates     = array();

	// Sessions module: pull updates from sessions (historical photographer chrome).
	if ( $sessions_on ) {
		$sessions_query = new WP_Query(
			array(
				'post_type'      => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'meta_query'     => array(
					array(
						'key'   => 'mankai_client_user_id',
						'value' => $user_id,
						'type'  => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $sessions_query->posts as $sess_post ) {
			$updates = array_merge( $updates, mankai_portal_updates_session_rows( $sess_post ) );
		}

		wp_reset_postdata();

		// Every gallery the client may open, under their session or under none.
		$updates = array_merge( $updates, mankai_portal_updates_client_gallery_rows( $user_id, $sessions_query->posts ) );

		// Print orders for this user.
		$updates = array_merge( $updates, mankai_portal_updates_print_order_rows( $user_id ) );
	}

	usort(
		$updates,
		function ( $a, $b ) {
			return (int) $b['ts'] <=> (int) $a['ts'];
		}
	);

	if ( $limit > 0 ) {
		$updates = array_slice( $updates, 0, absint( $limit ) );
	}

	return $updates;
}

// Removed (audit A6-48): cp_portal_render_dashboard_quick_actions(), cp_portal_render_dashboard_quick_action_chooser() - no references.

/**
 * Builds attention items for a client's dashboard.
 *
 * @param int $user_id Client user ID.
 * @return array Attention rows sorted by priority.
 */
function mankai_portal_build_attention_items( $user_id ) {
	$items    = array();
	$user_id  = absint( $user_id );
	$is_photo = true;
	$sess_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';

	$galleries_url = function_exists( 'mankai_portal_get_overview_url' ) ? mankai_portal_get_overview_url() : '';
	$icons         = mankai_portal_attention_icons();
	$seen_fp       = array();

	if ( $is_photo ) {
		$sess_q = new WP_Query(
			array(
				'post_type'      => $sess_cpt,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'   => 'mankai_client_user_id',
						'value' => $user_id,
						'type'  => 'NUMERIC',
					),
				),
			)
		);
		$scan   = array(
			'items'             => $items,
			'seen_fp'           => $seen_fp,
			'delivered_count'   => 0,
			'first_gallery_url' => '',
		);
		foreach ( $sess_q->posts as $sid ) {
			$scan = mankai_portal_attention_scan_session( $sid, $icons, $scan );
		}
		$items             = $scan['items'];
		$seen_fp           = $scan['seen_fp'];
		$delivered_count   = $scan['delivered_count'];
		$first_gallery_url = $scan['first_gallery_url'];
		if ( $delivered_count > 0 && ( ! function_exists( 'mankai_portal_module_enabled' ) || mankai_portal_module_enabled( 'galleries' ) ) ) {
			$items[] = mankai_portal_attention_gallery_item( $delivered_count, $first_gallery_url, $galleries_url, $icons['gallery'] );
		}
	}

	if ( function_exists( 'mankai_portal_obligation_open_quotes_for_user' ) ) {
		$items = array_merge( $items, mankai_portal_attention_quote_items( $user_id, $icons['contract'], $seen_fp ) );
	}

	usort(
		$items,
		static function ( $a, $b ) {
			return ( (int) ( $a['priority'] ?? 99 ) ) <=> ( (int) ( $b['priority'] ?? 99 ) );
		}
	);

	return $items;
}

// Removed (audit A6-48): cp_portal_render_attention_section(), cp_portal_render_client_notifications_home_nudge() - no references.

/**
 * Renders the client dashboard after attaching username payments.
 *
 * @return string Portal markup, or a login prompt when the visitor is logged out.
 */
function mankai_portal_shortcode_dashboard() {
	mankai_portal_set_active_route_hint( 'dashboard' );
	if ( ! is_user_logged_in() ) {
		return '<p>' . esc_html__( 'Please log in to access your dashboard.', 'mankai-crm' ) . '</p>';
	}

	$user_id = get_current_user_id();
	mankai_portal_auto_attach_username_payments( $user_id );

	return mankai_portal_wrap_portal( mankai_portal_render_dashboard_home( $user_id ) );
}

// Removed (audit A6-48): cp_portal_render_dashboard_support_cta() - no references.

/**
 * Renders the notification list and marks it seen.
 *
 * @return string Portal markup, or an empty string when the visitor is logged out.
 */
function mankai_portal_shortcode_all_updates() {
	mankai_portal_set_active_route_hint( 'notifications' );
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$user_id   = get_current_user_id();
	$prev_seen = (int) get_user_meta( $user_id, 'mankai_portal_notifications_last_seen', true );
	update_user_meta( $user_id, 'mankai_portal_notifications_last_seen', time() );

	return mankai_portal_wrap_portal( mankai_portal_render_activity_list( $user_id, $prev_seen ), 0, 'notifications' );
}
