<?php
/**
 * Erasing a person's messages.
 *
 * A conversation that no other identified client is in is emptied: every message loses its text and
 * its page details, the tasks sent in it lose their wording and links, the participant rows lose
 * the name and address, the address claims and access tokens are deleted, and the conversation is
 * hidden from the staff lists. The rows stay, so counts and the order of events stay true; there is
 * just nothing left in them. A conversation someone else is also a client in only loses the
 * person's own messages, the tasks sent to them, their access links and their participant row.
 *
 * What is done is recorded on the participant rows: an erased row no longer carries the person's
 * identity (messages.php: mankai_privacy_participant_erased_sql()), so a person is found only in the
 * conversations where their own row is still live. Erasing one client of a shared conversation
 * therefore leaves it for the other, who is erased in the same way later; whoever is last also
 * empties the rest of the thread. The marker event only keeps a conversation that is tied to the
 * person without a participant row from being scrubbed twice.
 *
 * The addresses the person typed into website chats are deleted wherever they were typed, without
 * touching the conversation (messages-claims.php).
 *
 * Emails sent to the address are removed from the delivery log, and queued retries of mail to it
 * are deleted (a retry holds the whole message). Files attached to messages are deleted by the
 * Files unit, which runs first.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The event that marks a conversation as scrubbed.
 *
 * @return string
 */
function mankai_privacy_conversation_marker() {
	return 'privacy_erased';
}

/**
 * Runs one statement over a list of ids, with the ids as %d placeholders after the other values.
 *
 * @param string           $sql    Statement with {IDS} where the id list goes, and %i/%s/%d placeholders before it.
 * @param array<int,mixed> $values Values for the placeholders before {IDS}.
 * @param int[]            $ids    Ids.
 * @return void
 */
function mankai_privacy_query_ids( $sql, array $values, array $ids ) {
	global $wpdb;
	if ( ! $ids ) {
		return;
	}
	$sql = str_replace( '{IDS}', implode( ', ', array_fill( 0, count( $ids ), '%d' ) ), $sql );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; the statement is built from placeholders only.
	$wpdb->query( $wpdb->prepare( $sql, array_merge( $values, $ids ) ) );
}

/**
 * Empties the messages and tasks of conversations only the person was a client in.
 *
 * @param int[] $solo Conversation ids.
 * @return void
 */
function mankai_privacy_scrub_solo_content( array $solo ) {
	$now = gmdate( 'Y-m-d H:i:s' );
	mankai_privacy_query_ids(
		"UPDATE %i SET body_text = '', body_html = '', ctx_title = '', ctx_path = '', ctx_referrer_host = '', ctx_visitor_uuid = '', ctx_extra = NULL, ip_hash = '', ua_hash = '', author_label = IF( author_type = 'client', %s, author_label ), deleted_at = IFNULL( deleted_at, %s ) WHERE conversation_id IN ({IDS})",
		array( mankai_conv_messages_table(), mankai_privacy_placeholder_name(), $now ),
		$solo
	);
	mankai_privacy_scrub_cards( 'conversation_id IN ({IDS})', array(), $solo );
	mankai_privacy_query_ids( 'DELETE FROM %i WHERE conversation_id IN ({IDS})', array( mankai_conv_claims_table() ), $solo );
	mankai_privacy_query_ids( 'DELETE FROM %i WHERE conversation_id IN ({IDS})', array( mankai_conv_tokens_table() ), $solo );
	mankai_privacy_query_ids( "UPDATE %i SET meta = NULL, ip_hash = '' WHERE conversation_id IN ({IDS})", array( mankai_conv_events_table() ), $solo );
	// Notices to the studio about these conversations name the person in their subject.
	if ( function_exists( 'mankai_mail_log_table' ) ) {
		mankai_privacy_query_ids( 'DELETE FROM %i WHERE conversation_id IN ({IDS})', array( mankai_mail_log_table() ), $solo );
	}
	mankai_privacy_query_ids(
		"UPDATE %i SET lead_fields = NULL, subject = '', csat_comment = NULL, visitor_uuid = NULL, status = 'closed', secret_version = secret_version + 1, deleted_at = IFNULL( deleted_at, %s ), updated_at = %s WHERE id IN ({IDS})",
		array( mankai_conv_table(), $now, $now ),
		$solo
	);
}

/**
 * Empties the tasks that match a condition: their wording and links go, and one still open is cancelled.
 *
 * @param string           $where  Condition with {IDS} where the id list goes.
 * @param array<int,mixed> $values Values for the placeholders in the condition before {IDS}.
 * @param int[]            $ids    Ids for {IDS}.
 * @return void
 */
function mankai_privacy_scrub_cards( $where, array $values, array $ids ) {
	mankai_privacy_query_ids(
		"UPDATE %i SET title = '', body = NULL, cta_url = '', meta = NULL, cancelled_at = IF( state IN ( 'completed', 'expired', 'cancelled', 'superseded' ), cancelled_at, %s ), state = IF( state IN ( 'completed', 'expired', 'cancelled', 'superseded' ), state, 'cancelled' ) WHERE {$where}",
		array_merge( array( mankai_conv_cards_table(), gmdate( 'Y-m-d H:i:s' ) ), $values ),
		$ids
	);
}

/**
 * Empties the person's own messages, tasks and access links in a conversation someone else is also
 * a client in.
 *
 * @param int   $conversation_id Conversation id.
 * @param int[] $own             The person's participant ids in it.
 * @param int[] $contact_ids     The person's contact ids (tasks are sent to a contact).
 * @return void
 */
function mankai_privacy_scrub_shared_content( $conversation_id, array $own, array $contact_ids ) {
	$now = gmdate( 'Y-m-d H:i:s' );
	mankai_privacy_query_ids(
		"UPDATE %i SET body_text = '', body_html = '', ctx_title = '', ctx_path = '', ctx_referrer_host = '', ctx_visitor_uuid = '', ctx_extra = NULL, ip_hash = '', ua_hash = '', author_label = %s, deleted_at = IFNULL( deleted_at, %s ) WHERE conversation_id = %d AND author_participant_id IN ({IDS})",
		array( mankai_conv_messages_table(), mankai_privacy_placeholder_name(), $now, $conversation_id ),
		$own
	);
	mankai_privacy_query_ids( 'DELETE FROM %i WHERE conversation_id = %d AND participant_id IN ({IDS})', array( mankai_conv_tokens_table(), $conversation_id ), $own );
	mankai_privacy_scrub_cards( 'conversation_id = %d AND contact_id IN ({IDS})', array( $conversation_id ), $contact_ids );
}

/**
 * Takes the name and address off the person's participant rows, and marks the rows as erased.
 *
 * @param int[] $participant_ids Participant row ids.
 * @return void
 */
function mankai_privacy_scrub_participants( array $participant_ids ) {
	mankai_privacy_query_ids(
		"UPDATE %i SET contact_email = '', display_name = %s, email_hash = SHA2( CONCAT( %s, id ), 256 ), user_id = 0, contact_id = 0, timezone = '', revoked_at = IFNULL( revoked_at, %s ) WHERE id IN ({IDS})",
		array( mankai_conv_participants_table(), mankai_privacy_placeholder_name(), mankai_privacy_erased_hash_seed(), gmdate( 'Y-m-d H:i:s' ) ),
		$participant_ids
	);
}

/**
 * Records that a conversation has been scrubbed, so one that is tied to the person without a
 * participant row of theirs is not found again.
 *
 * @param int $conversation_id Conversation id.
 * @return void
 */
function mankai_privacy_mark_conversation( $conversation_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$wpdb->insert(
		mankai_conv_events_table(),
		array(
			'conversation_id' => (int) $conversation_id,
			'event'           => mankai_privacy_conversation_marker(),
			'actor_type'      => 'system',
			'created_at'      => gmdate( 'Y-m-d H:i:s' ),
		)
	);
}

/**
 * Scrubs a batch of conversations.
 *
 * @param int[]               $ids     Conversation ids.
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return bool Whether any conversation was shared with someone else.
 */
function mankai_privacy_scrub_conversations( array $ids, array $subject ) {
	$solo   = array();
	$shared = false;
	$own    = array();
	foreach ( $ids as $id ) {
		$scope = mankai_privacy_conversation_scope( $id, $subject );
		if ( $scope['shared'] ) {
			$shared = true;
			mankai_privacy_scrub_shared_content( $id, $scope['mine'], $subject['contact_ids'] );
		} else {
			$solo[] = $id;
		}
		$own = array_merge( $own, $scope['mine'] );
	}
	mankai_privacy_scrub_solo_content( $solo );
	mankai_privacy_scrub_participants( $own );
	foreach ( $ids as $id ) {
		mankai_privacy_mark_conversation( $id );
	}
	return $shared;
}

/**
 * Removes the person from the email delivery log and the queued mail retries.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return int Rows removed.
 */
function mankai_privacy_erase_mail( array $subject ) {
	global $wpdb;
	$removed = 0;
	if ( '' === $subject['hash'] ) {
		return 0;
	}
	if ( function_exists( 'mankai_mail_log_table' ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$removed += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE to_hash = %s OR ( %d > 0 AND user_id = %d )', mankai_mail_log_table(), $subject['hash'], $subject['user_id'], $subject['user_id'] ) );
	}
	if ( function_exists( 'mankai_portal_jobs_table' ) ) {
		// A retry job keeps the whole message, so it goes. The address is stored JSON-encoded in the payload.
		$like = '%' . $wpdb->esc_like( '"to":' . wp_json_encode( $subject['email'] ) ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$removed += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE queue = 'mail_retry' AND payload LIKE %s", mankai_portal_jobs_table(), $like ) );
	}
	return $removed;
}

/**
 * The messages erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (only the first carries the messages to the studio).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_messages( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$size     = mankai_privacy_conversation_page_size();
	$ids      = mankai_privacy_conversation_ids(
		$subject,
		array(
			'limit'    => $size,
			'unerased' => true,
		)
	);
	$shared   = $ids ? mankai_privacy_scrub_conversations( $ids, $subject ) : false;
	$claims   = mankai_privacy_erase_claims( $subject );
	$mail     = mankai_privacy_erase_mail( $subject );
	$messages = array();
	if ( 1 === $page && $claims ) {
		$messages[] = __( 'Email addresses this person typed into website chats were deleted, wherever they were typed.', 'mankai-crm' );
	}
	if ( 1 === $page && $mail ) {
		$messages[] = __( 'Emails sent to this address were removed from the delivery log, and queued retries of them were deleted.', 'mankai-crm' );
	}
	if ( 1 === $page && $ids ) {
		$messages[] = __( 'Conversations with this person were emptied: the message text, the page details, the tasks sent in them and the sign-in links were removed, and the conversations were hidden from the lists. Files attached to messages were deleted.', 'mankai-crm' );
		if ( $shared ) {
			$messages[] = __( 'A conversation that someone else also took part in kept that person\'s messages; only this person\'s own messages were removed.', 'mankai-crm' );
		}
	}
	return mankai_privacy_erase_result( $ids || $mail > 0 || $claims > 0, false, $messages, count( $ids ) < $size || $page > 400 );
}
