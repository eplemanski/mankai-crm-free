<?php
/**
 * Deleting a quote, and taking it back (src/shared/undo-delete.php).
 *
 * The quote moves to the WordPress trash, which keeps its post, its lines, its status, its dates and every link exactly
 * as they were. A trashed quote is gone from everything that reads a quote: mankai_quote_get() returns nothing for it, so
 * the lists and counts, the editor, the Messages cards, the client's link and the quote PDF no longer find it (the client
 * sees "no longer available"), and a client cannot accept it. The reminder cron reads published quotes only. Nothing
 * leaves the studio for a quote delete.
 *
 * What a hard delete also did stays for the end of the window: the PDF a send stored is removed, and the post is deleted
 * for good (the delete the quote always had), only when the window closes with nobody having taken it back. Undo
 * untrashes the quote with the status it had, and the client's link works again, unless a newer quote has gone out to
 * that client meanwhile (sending one archives the client's other open quotes, and a trashed quote is not one of them):
 * Undo then refuses, so a client never has two open quotes.
 *
 * Needs what the delete needed: the finances permission and access to quotes.
 *
 * Loaded on every admin request (the Undo request needs the kind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_quote_delete_undo_kinds' );

/**
 * Add the quote delete kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_quote_delete_undo_kinds( $kinds ) {
	if ( ! defined( 'MANKAI_QUOTE_CPT' ) ) {
		return $kinds;
	}
	$kinds['quote_delete'] = mankai_undo_post_kind(
		array(
			'post_types'   => array( MANKAI_QUOTE_CPT ),
			'can'          => 'mankai_quote_delete_undo_can',
			'guard'        => 'mankai_quote_delete_undo_guard',
			'purge'        => true,
			'before_purge' => 'mankai_quote_delete_stored_pdf',
			'after'        => 'mankai_quote_delete_undo_after',
			'url'          => 'mankai_quote_delete_undo_url',
			'message'      => __( 'Quote restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * Whether the signed-in user may take this quote's delete back: the finances permission and access to the quote.
 *
 * @param int $quote_id Quote post ID.
 * @return bool
 */
function mankai_quote_delete_undo_can( $quote_id ) {
	return mankai_portal_user_can_manage_finance()
		&& mankai_portal_user_can_staff_access_entity( get_current_user_id(), (int) $quote_id );
}

/**
 * Refuse to bring back a quote that was out with the client when another quote is out with them now.
 *
 * @param int[]               $ids    The quote (one).
 * @param callable            $write  Restores the quote.
 * @param array<string,mixed> $record The undo record.
 * @return array<string,mixed>|WP_Error
 */
function mankai_quote_delete_undo_guard( array $ids, callable $write, array $record ) {
	unset( $record );
	$quote_id = (int) reset( $ids );
	$status   = (string) get_post_meta( $quote_id, 'mankai_quote_status', true );
	$user_id  = absint( get_post_meta( $quote_id, 'mankai_client_user_id', true ) );
	if ( $user_id && in_array( $status, array( 'sent', 'changes_requested' ), true ) && array_diff( array_map( 'intval', (array) mankai_quote_get_active_for_user( $user_id ) ), array( $quote_id ) ) ) {
		return new WP_Error( 'undo_newer_quote', __( 'Can’t undo. Another quote has been sent to this client since. Archive that quote first, then undo.', 'mankai-crm' ) );
	}
	return $write();
}

/**
 * Delete a quote for staff: to the trash with an Undo offer where the site keeps a trash, for good where it does not.
 *
 * @param int $quote_id Quote post ID.
 * @return array{ok:bool,undo:array<string,mixed>|null} Whether the quote is gone, and the Undo offer.
 */
function mankai_quote_delete_with_undo( $quote_id ) {
	$quote_id = absint( $quote_id );
	$undo     = null;
	if ( mankai_undo_available() && 'trash' !== get_post_status( $quote_id ) ) {
		wp_trash_post( $quote_id );
		$undo = 'trash' === get_post_status( $quote_id ) ? mankai_undo_register_trashed_posts( 'quote_delete', array( $quote_id ), __( 'Quote deleted', 'mankai-crm' ) ) : null;
	}
	if ( null === $undo ) {
		// Nothing can finish it later: finish it now, as the old delete did.
		mankai_quote_delete_stored_pdf( $quote_id );
		return array(
			'ok'   => (bool) wp_delete_post( $quote_id, true ),
			'undo' => null,
		);
	}
	return array(
		'ok'   => true,
		'undo' => $undo,
	);
}

/**
 * After a quote is back: the counts and the quotes list read it again.
 *
 * @param int $quote_id Quote post ID.
 * @return void
 */
function mankai_quote_delete_undo_after( $quote_id ) {
	clean_post_cache( (int) $quote_id );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}
}

/**
 * Where staff land after Undo: the quote that came back, in the quotes workspace.
 *
 * @param int[] $ids The quote (one).
 * @return string
 */
function mankai_quote_delete_undo_url( array $ids ) {
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'quotes', array( 'cp_quote_id' => (int) reset( $ids ) ) ) : '';
}
