<?php
/**
 * Deleting a session, and taking it back (src/shared/undo-delete.php).
 *
 * Delete session moves the session to the WordPress trash and nothing else: its payments, deposits, gallery
 * link and files stay as they are, because the cleanup that detaches them runs only when a trashed session
 * is deleted for good (cpts/delete-cleanup.php). So Undo is WordPress's untrash, with the status the
 * session had. It goes through the same overlap check as every staff save (schedule-guard.php), because the
 * time may have been booked in the meantime: then Undo refuses and says what holds it.
 *
 * Loaded on every admin request (the Undo request needs the kind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_portal_session_undo_kinds' );

/**
 * Add the session kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_session_undo_kinds( $kinds ) {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return $kinds;
	}
	$kinds['session'] = mankai_undo_post_kind(
		array(
			'post_types' => array( MANKAI_PORTAL_SESSION_CPT ),
			'guard'      => 'mankai_portal_session_undo_guard',
			'after'      => 'mankai_portal_session_undo_after',
			'url'        => 'mankai_portal_session_undo_url',
			'message'    => __( 'Session restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * Run a session's restore only when its time is still free: the same check, under the same locks, as a
 * staff save that books the session again.
 *
 * A booking the session already overlapped when it was deleted does not count: only a time taken since does.
 *
 * @param int[]               $ids    The session (one).
 * @param callable            $write  The untrash.
 * @param array<string,mixed> $record The undo record.
 * @return mixed|WP_Error What the restore gave back, or the refusal naming what holds the time.
 */
function mankai_portal_session_undo_guard( array $ids, callable $write, array $record = array() ) {
	$session_id = (int) reset( $ids );
	if ( ! function_exists( 'mankai_portal_session_slot_guard' ) ) {
		return $write();
	}
	$ignore = (array) ( $record['snapshot']['overlaps'] ?? array() );
	$out    = mankai_portal_session_slot_guard(
        $session_id,
        array(),
        $write,
        array(
			'reason' => 'restore',
			'ignore' => $ignore,
        )
    );
	if ( is_wp_error( $out ) && 'slot_busy' === $out->get_error_code() ) {
		return new WP_Error( 'slot_busy', __( 'Can’t undo right now. That day is being saved by someone else. Try again in a moment.', 'mankai-crm' ) );
	}
	return $out;
}

/**
 * After a session is back: the counts, the client's standing and the invoices ledger read it again.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_session_undo_after( $session_id ) {
	clean_post_cache( (int) $session_id );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'session' );
		mankai_workspace_invalidate_counts( 'client' );
		mankai_workspace_invalidate_counts( 'invoice' );
	}
}

/**
 * Where staff land after Undo: the session that came back.
 *
 * @param int[] $ids The session (one).
 * @return string
 */
function mankai_portal_session_undo_url( array $ids ) {
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	return (string) mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => (int) reset( $ids ) ) );
}

/**
 * Whether Delete session can be taken back, so it is one click: the link carries its nonce. Without undo
 * (a site that keeps no trash) the link opens the confirm screen first.
 *
 * @param string $url        The delete link without a nonce.
 * @param int    $session_id Session post ID.
 * @return string The link to use.
 */
function mankai_portal_session_delete_link( $url, $session_id ) {
	// A plain query argument, not wp_nonce_url(): the menus escape the link themselves and wp_nonce_url() returns it escaped.
	return mankai_undo_available() ? add_query_arg( array( '_wpnonce' => wp_create_nonce( 'mankai_delete_session_' . absint( $session_id ) ) ), $url ) : $url;
}

/**
 * Move a session to the trash for staff, offer Undo, and say where to go next.
 *
 * Nothing leaves the studio here: trashing sends no email and tells no client. A session already in the
 * trash (the link opened twice) gets no second Undo.
 *
 * @param int $session_id Session post ID.
 * @return string The address to redirect to: the sessions list, carrying the Undo offer.
 */
function mankai_portal_session_trash_for_staff( $session_id ) {
	$session_id = absint( $session_id );
	$was_live   = 'trash' !== get_post_status( $session_id );
	$overlaps   = $was_live ? mankai_portal_session_overlaps_now( $session_id ) : array();
	wp_trash_post( $session_id );
	$undo = $was_live ? mankai_undo_register_trashed_posts( 'session', array( $session_id ), __( 'Session deleted', 'mankai-crm' ), array( 'overlaps' => $overlaps ) ) : null;
	$args = null !== $undo ? mankai_undo_url_args( $undo ) : array( 'cp_deleted' => '1' );
	return mankai_admin_portal_url( 'sessions', $args );
}

/**
 * The bookings a session overlaps right now ("kind:id"), so that bringing it back is only refused for a
 * time taken after the delete, not for an overlap that was already there (the guard lets such sessions be).
 *
 * @param int $session_id Session post ID.
 * @return string[]
 */
function mankai_portal_session_overlaps_now( $session_id ) {
	if ( ! function_exists( 'mankai_portal_session_slot_conflict' ) ) {
		return array();
	}
	$conflict = mankai_portal_session_slot_conflict( mankai_portal_session_slot_now( $session_id ), array( 'reason' => 'restore' ), true );
	$keys     = array();
	if ( is_wp_error( $conflict ) ) {
		foreach ( (array) ( $conflict->get_error_data()['conflicts'] ?? array() ) as $hit ) {
			$keys[] = ( $hit['kind'] ?? 'session' ) . ':' . (int) ( $hit['id'] ?? 0 );
		}
	}
	return $keys;
}
