<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The client's updates feed: the rows one session, its to-dos, its documents, the client's galleries and the print orders add.

/**
 * When a session is, for its feed rows: its session date, else the day it was added.
 *
 * @param int $sid Session post ID.
 * @return int|false Timestamp, as real Unix time.
 */
function mankai_portal_updates_session_ts( $sid ) {
	$sess_date = (string) get_post_meta( $sid, 'mankai_session_date', true );
	return $sess_date ? mankai_portal_local_to_unix( $sess_date ) : (int) get_post_time( 'U', true, $sid );
}

/**
 * The day a session was booked: the day the booking page stamped on it, else the day it was added.
 *
 * @param int       $sid      Session post ID.
 * @param int|false $fallback Timestamp to use when neither day is known.
 * @return int|false Timestamp of that day, as real Unix time.
 */
function mankai_portal_updates_session_booked_ts( $sid, $fallback ) {
	$booked_at = (string) get_post_meta( $sid, '_mankai_booked_at', true );
	$ts        = $booked_at ? mankai_portal_local_to_unix( $booked_at ) : 0;
	if ( ! $ts ) {
		$ts = (int) get_post_time( 'U', true, $sid );
	}
	return $ts ? $ts : $fallback;
}

/**
 * Returns the update rows for one session: its status, open to-dos and documents. Its gallery's rows come
 * from mankai_portal_updates_client_gallery_rows(), with the client's other galleries.
 *
 * @param WP_Post $sess_post Session post.
 * @return array Update rows in the order the feed builds them.
 */
function mankai_portal_updates_session_rows( $sess_post ) {
	$updates     = array();
	$sid         = absint( $sess_post->ID );
	$sess_title  = $sess_post->post_title ? $sess_post->post_title : __( 'Session', 'mankai-crm' );
	$sess_date   = (string) get_post_meta( $sid, 'mankai_session_date', true );
	$sess_ts     = mankai_portal_updates_session_ts( $sid );
	$sess_status = (string) get_post_meta( $sid, 'mankai_session_status', true );
	$sess_url    = function_exists( 'mankai_portal_get_view_session_url' ) ? mankai_portal_get_view_session_url( $sid ) : '';
	$sess_label  = $sess_title;

	// Status change as an "update" entry. A booked session's row is dated the day it was booked; its session day is still ahead.
	if ( $sess_status ) {
		$status_label = mankai_get_session_status_label( $sess_status );
		$status_ts    = $sess_ts;
		if ( in_array( mankai_portal_session_status_display_slug( $sess_status ), array( 'payment_pending', 'booked' ), true ) ) {
			$status_ts = mankai_portal_updates_session_booked_ts( $sid, $sess_ts );
		}
		$updates[] = array(
			'type'        => 'update',
			'project_id'  => $sid,
			'project'     => $sess_label,
			'project_url' => $sess_url,
			'ts'          => $status_ts,
			'date'        => $sess_date,
			'title'       => sprintf(
				/* translators: %s: session status label */
				__( 'Session %s', 'mankai-crm' ),
				$status_label
			),
			'message'     => '',
		);
	}

	// Session to-dos: open Add-action cards (not leftover action items).
	$updates = array_merge( $updates, mankai_portal_updates_todo_rows( $sid, $sess_label, $sess_url, $sess_ts ) );

	// Document instances linked to session.
	return array_merge( $updates, mankai_portal_updates_document_rows( $sid, $sess_label, $sess_url, $sess_ts ) );
}

/**
 * Returns the update rows for the client's galleries: every gallery the gallery page opens for them
 * (client-galleries.php), published or delivered. One under a session in the feed carries that session's
 * name and link; one under none of them (made without a session, say) carries its own.
 *
 * @param int                $user_id  Client user ID.
 * @param array<int,WP_Post> $sessions The client's sessions in the feed.
 * @return array Update rows.
 */
function mankai_portal_updates_client_gallery_rows( $user_id, array $sessions ) {
	$by_id = array();
	foreach ( $sessions as $sess_post ) {
		$by_id[ absint( $sess_post->ID ) ] = $sess_post;
	}
	$updates = array();
	$records = function_exists( 'mankai_portal_client_gallery_records' ) ? mankai_portal_client_gallery_records( $user_id, array( 'published', 'delivered' ), 50 ) : array();
	foreach ( $records as $gallery ) {
		$gid  = absint( $gallery['ID'] ?? 0 );
		$sess = $by_id[ absint( $gallery['session_id'] ?? 0 ) ] ?? null;
		if ( $sess ) {
			$label = $sess->post_title ? $sess->post_title : __( 'Session', 'mankai-crm' );
			$url   = function_exists( 'mankai_portal_get_view_session_url' ) ? mankai_portal_get_view_session_url( $sess->ID ) : '';
			$rows  = mankai_portal_updates_gallery_rows( $gid, absint( $sess->ID ), $label, $url, mankai_portal_updates_session_ts( $sess->ID ) );
		} else {
			$label = '' !== (string) ( $gallery['post_title'] ?? '' ) ? (string) $gallery['post_title'] : __( 'Gallery', 'mankai-crm' );
			$url   = function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gid ) : '';
			$rows  = mankai_portal_updates_gallery_rows( $gid, 0, $label, $url, (int) get_post_time( 'U', true, $gid ) );
		}
		$updates = array_merge( $updates, $rows );
	}
	return $updates;
}

/**
 * Returns the update rows for one gallery: published, delivered and selections submitted.
 *
 * @param int       $gallery_id Gallery post ID.
 * @param int       $sid        Its session post ID, 0 when the row names the gallery itself.
 * @param string    $sess_label Session (or gallery) title shown on the row.
 * @param string    $sess_url   Session (or gallery) view URL.
 * @param int|false $sess_ts    Session timestamp, the fallback for the gallery's own dates.
 * @return array Update rows.
 */
function mankai_portal_updates_gallery_rows( $gallery_id, $sid, $sess_label, $sess_url, $sess_ts ) {
	$updates    = array();
	$gal_status = (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );
	$gal_mode   = (string) get_post_meta( $gallery_id, 'mankai_gallery_mode', true );
	$gal_mode   = $gal_mode ? $gal_mode : 'standard';

	if ( in_array( $gal_status, array( 'published', 'delivered' ), true ) ) {
		$pub_at      = (string) get_post_meta( $gallery_id, 'mankai_published_at', true );
		$gal_ts      = $pub_at ? mankai_portal_local_to_unix( $pub_at ) : $sess_ts;
		$gal_url     = function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : '';
		$wants_picks = function_exists( 'mankai_portal_gallery_needs_client_selections' )
			? mankai_portal_gallery_needs_client_selections( $gallery_id )
			: ( 'soft_proof' === $gal_mode );
		$gal_msg     = $wants_picks
			? __( 'Ready for selections.', 'mankai-crm' )
			: __( 'Ready to browse.', 'mankai-crm' );
		$updates[]   = array(
			'type'        => 'document',
			'project_id'  => $sid,
			'project'     => $sess_label,
			'project_url' => $sess_url,
			'ts'          => $gal_ts,
			'date'        => $pub_at,
			'title'       => $wants_picks ? __( 'Proofs ready', 'mankai-crm' ) : __( 'Gallery ready', 'mankai-crm' ),
			'message'     => $gal_msg,
			'action_url'  => $gal_url,
		);
	}

	// Gallery delivered event: it opens the gallery, as the delivered email does.
	if ( 'delivered' === $gal_status ) {
		$deliv_at  = (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true );
		$deliv_ts  = $deliv_at ? mankai_portal_local_to_unix( $deliv_at ) : $sess_ts;
		$deliv_url = function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : '';
		$updates[] = array(
			'type'        => 'document',
			'project_id'  => $sid,
			'project'     => $sess_label,
			'project_url' => $sess_url,
			'ts'          => $deliv_ts,
			'date'        => $deliv_at,
			'title'       => __( 'Photos delivered', 'mankai-crm' ),
			'message'     => __( 'Ready to download.', 'mankai-crm' ),
			'action_url'  => $deliv_url,
		);
	}

	// Client submitted selections.
	$sel_submitted    = (bool) get_post_meta( $gallery_id, 'mankai_selections_submitted', true );
	$sel_submitted_at = (string) get_post_meta( $gallery_id, 'mankai_selections_submitted_at', true );
	if ( $sel_submitted ) {
		$sel_ts    = $sel_submitted_at ? mankai_portal_local_to_unix( $sel_submitted_at ) : $sess_ts;
		$updates[] = array(
			'type'        => 'update',
			'project_id'  => $sid,
			'project'     => $sess_label,
			'project_url' => $sess_url,
			'ts'          => $sel_ts,
			'date'        => $sel_submitted_at,
			'title'       => __( 'Image selections submitted', 'mankai-crm' ),
			'message'     => '',
			'action_url'  => function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : '',
		);
	}

	return $updates;
}

/**
 * Returns the update rows for a session's open to-do cards.
 *
 * @param int       $sid        Session post ID.
 * @param string    $sess_label Session title shown on the row.
 * @param string    $sess_url   Session view URL.
 * @param int|false $sess_ts    Session timestamp, the fallback for a card with no created time.
 * @return array Update rows.
 */
function mankai_portal_updates_todo_rows( $sid, $sess_label, $sess_url, $sess_ts ) {
	$updates  = array();
	$ai_items = function_exists( 'mankai_portal_session_open_action_cards' )
		? mankai_portal_session_open_action_cards( $sid )
		: array();
	foreach ( (array) $ai_items as $card ) {
		if ( ! is_array( $card ) ) {
			continue;
		}
		$fields = mankai_portal_dashboard_session_card_fields( $card, $sid, $sess_url );
		if ( '' === $fields['title'] ) {
			continue;
		}
		$ai_ts     = $fields['created_ts'] ? $fields['created_ts'] : $sess_ts;
		$updates[] = array(
			'type'        => 'todo',
			'project_id'  => $sid,
			'project'     => $sess_label,
			'project_url' => $sess_url,
			'ts'          => $ai_ts,
			'date'        => $ai_ts ? wp_date( 'Y-m-d', $ai_ts ) : '',
			'title'       => $fields['title'],
			'message'     => '',
			'due'         => $fields['due'],
			'todo_status' => 'open',
			'action_url'  => $fields['url'],
		);
	}
	return $updates;
}

/**
 * Returns the update rows for the documents linked to a session: signed ones and ones awaiting a signature.
 *
 * @param int       $sid        Session post ID.
 * @param string    $sess_label Session title shown on the row.
 * @param string    $sess_url   Session view URL.
 * @param int|false $sess_ts    Session timestamp, the fallback for a document with no render time.
 * @return array Update rows.
 */
function mankai_portal_updates_document_rows( $sid, $sess_label, $sess_url, $sess_ts ) {
	$updates = array();
	if ( ! function_exists( 'mankai_portal_doc_get_project_instances' ) ) {
		return $updates;
	}
	$doc_instances = mankai_portal_doc_get_project_instances( $sid );
	foreach ( $doc_instances as $dinst ) {
		$d_rendered = (string) ( $dinst['rendered_at'] ?? '' );
		$d_ts       = $d_rendered ? mankai_portal_local_to_unix( $d_rendered ) : $sess_ts;
		$d_signed   = function_exists( 'mankai_portal_doc_is_signed' ) && mankai_portal_doc_is_signed( $dinst );
		$d_title    = (string) ( $dinst['title'] ?? __( 'Document', 'mankai-crm' ) );
		if ( $d_signed ) {
			$s_ts      = mankai_portal_local_to_unix( $dinst['signed_at'] ?? '' );
			$updates[] = array(
				'type'        => 'document',
				'project_id'  => $sid,
				'project'     => $sess_label,
				'project_url' => $sess_url,
				'ts'          => $s_ts ? $s_ts : $d_ts,
				'date'        => $s_ts ? wp_date( 'Y-m-d', $s_ts ) : '',
				'title'       => sprintf(
					/* translators: %s: document title */
					__( '%s - Signed', 'mankai-crm' ),
					$d_title
				),
				'message'     => $s_ts ? sprintf( /* translators: %s: date the document was signed */ __( 'Signed %s', 'mankai-crm' ), mankai_portal_client_date( 'short', $s_ts ) ) : '',
			);
		} else {
			$updates[] = array(
				'type'        => 'todo',
				'project_id'  => $sid,
				'project'     => $sess_label,
				'project_url' => $sess_url,
				'ts'          => $d_ts,
				'date'        => $d_ts ? wp_date( 'Y-m-d', $d_ts ) : '',
				'title'       => sprintf(
					/* translators: %s: document title */
					__( '%s - Awaiting signature', 'mankai-crm' ),
					$d_title
				),
				'message'     => '',
				'todo_status' => 'open',
			);
		}
	}
	return $updates;
}

/**
 * Returns the update rows for a client's print orders.
 *
 * @param int $user_id Client user ID.
 * @return array Update rows.
 */
function mankai_portal_updates_print_order_rows( $user_id ) {
	$updates = array();
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return $updates;
	}
	$print_ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
				array(
					'key'   => 'mankai_payment_category',
					'value' => 'print_order',
				),
			),
		)
	);
	foreach ( (array) $print_ids as $po_id ) {
		$po_id     = absint( $po_id );
		$po_date   = get_the_date( 'Y-m-d', $po_id );
		$po_ts     = $po_date ? mankai_portal_local_to_unix( $po_date ) : 0;
		$po_amt    = function_exists( 'mankai_portal_payment_get_display_net_amount' )
			? (float) mankai_portal_payment_get_display_net_amount( $po_id )
			: (float) get_post_meta( $po_id, 'mankai_amount', true );
		$gal_id    = (int) get_post_meta( $po_id, 'mankai_print_order_gallery_id', true );
		$gal_t     = $gal_id ? get_the_title( $gal_id ) : '';
		$ps_url    = function_exists( 'mankai_portal_get_print_order_url' ) ? mankai_portal_get_print_order_url( $po_id ) : ''; // The order itself: the bare Print orders address goes to the Overview.
		$updates[] = array(
			'type'        => 'update',
			'project_id'  => $po_id,
			'project'     => $gal_t ? $gal_t : __( 'Print order', 'mankai-crm' ),
			'project_url' => $ps_url,
			'ts'          => $po_ts,
			'date'        => $po_date,
			'title'       => __( 'Print order placed', 'mankai-crm' ),
			// The print order is a payment post and carries its own
			// `currency` meta, so the amount is formatted in that
			// payment's currency (legacy rows with none are USD, per
			// mankai_portal_get_currency()) instead of a hardcoded '$'.
			// Plain formatter: the sibling 'message' values here are
			// plain strings, not markup.
			'message'     => $po_amt > 0
				? ( function_exists( 'mankai_portal_format_money_plain' )
					? mankai_portal_format_money_plain( $po_amt, function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( $po_id ) : '' )
					: '$' . number_format( $po_amt, 2 ) )
				: '',
			'action_url'  => $ps_url,
		);
	}
	return $updates;
}
