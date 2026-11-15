<?php
/**
 * Messages: the conversations a person took part in, and the emails sent to their address.
 *
 * A conversation belongs to a person when they are a client in it: their account, their contact or
 * their email address is on one of its client participants. A conversation that has no identified
 * client at all (a website chat before the visitor was identified) is also theirs when it is their
 * contact's, or the visitor gave their address: in an email claim or in the details the chat
 * collected. An address typed into a conversation that has another identified client never makes it
 * the person's. An email claim is only the visitor's statement that an address is theirs; once it
 * is verified the person is a participant (or their messages are moved into their own thread), so
 * the participant link already covers it. The claim itself, the address that was typed, is the
 * person's data wherever it was typed (messages-claims.php).
 *
 * Where someone else is also a client in a conversation, only the person's own messages, their own
 * participant settings and the tasks sent to them are theirs. This file finds the conversations
 * and exports them, together with the delivery log of emails sent to the address. Erasing is in
 * messages-erase.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'export-format.php' );
mankai_privacy_load( 'messages-claims.php' );
mankai_privacy_load( 'messages-erase.php' );

/**
 * Conversations per export page. A conversation can hold hundreds of messages.
 *
 * @return int
 */
function mankai_privacy_conversation_page_size() {
	return 10;
}

/**
 * The text an erased participant row's email hash is made from. The row is given a hash of this and
 * its own id, which no address has, so an erased row can be told from a live one afterwards.
 *
 * @return string
 */
function mankai_privacy_erased_hash_seed() {
	return 'privacy-erased-';
}

/**
 * SQL for a participant row that an erase already made anonymous.
 *
 * @param string $alias Table alias of the participants table.
 * @return string
 */
function mankai_privacy_participant_erased_sql( $alias ) {
	return "{$alias}.email_hash = SHA2( CONCAT( '" . mankai_privacy_erased_hash_seed() . "', {$alias}.id ), 256 )";
}

/**
 * SQL that matches a participant row to the person.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @param string              $alias   Table alias of the participants table.
 * @return array{0:string,1:array<int,mixed>} The condition and its values; never matches when the person has no identity.
 */
function mankai_privacy_participant_match( array $subject, $alias ) {
	$parts  = array();
	$params = array();
	if ( $subject['user_id'] > 0 ) {
		$parts[]  = "{$alias}.user_id = %d";
		$params[] = $subject['user_id'];
	}
	if ( '' !== $subject['hash'] ) {
		$parts[]  = "{$alias}.email_hash = %s";
		$params[] = $subject['hash'];
	}
	if ( $subject['contact_ids'] ) {
		$parts[] = "{$alias}.contact_id IN (" . implode( ', ', array_fill( 0, count( $subject['contact_ids'] ), '%d' ) ) . ')';
		$params  = array_merge( $params, $subject['contact_ids'] );
	}
	return array( $parts ? '(' . implode( ' OR ', $parts ) . ')' : '( 1 = 0 )', $params );
}

/**
 * SQL for a client participant who is somebody else: identified, not the person, and not already
 * made anonymous by an erase. A visitor nobody has identified yet is not somebody else.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @param string              $alias   Table alias of the participants table.
 * @return array{0:string,1:array<int,mixed>} The condition and its values.
 */
function mankai_privacy_other_client_sql( array $subject, $alias ) {
	list( $match, $params ) = mankai_privacy_participant_match( $subject, $alias );
	$sql                    = "{$alias}.party_type = 'client' AND NOT {$match} AND NOT ( " . mankai_privacy_participant_erased_sql( $alias ) . " ) AND NOT ( {$alias}.user_id = 0 AND {$alias}.contact_id = 0 AND {$alias}.email_hash = '' )";
	return array( $sql, $params );
}

/**
 * SQL for the conversations that have no identified client but the person, and are tied to the
 * person some other way: their contact's, or an address the visitor gave (a claim or the details
 * the chat collected).
 *
 * @param array<string,mixed> $subject  From mankai_privacy_subject().
 * @param bool                $unerased Leave out conversations already scrubbed (they carry the marker event).
 * @return array{0:string,1:array<int,mixed>} The condition and its values; '' when the person has no such link.
 */
function mankai_privacy_open_link_sql( array $subject, $unerased ) {
	global $wpdb;
	$links  = array();
	$values = array();
	if ( $subject['contact_ids'] ) {
		$links[] = 'c.contact_id IN (' . implode( ', ', array_fill( 0, count( $subject['contact_ids'] ), '%d' ) ) . ')';
		$values  = array_merge( $values, $subject['contact_ids'] );
	}
	if ( '' !== $subject['hash'] ) {
		$links[] = 'c.id IN ( SELECT k.conversation_id FROM %i k WHERE k.email_hash = %s )';
		$links[] = 'c.lead_fields LIKE %s';
		$values  = array_merge( $values, array( mankai_conv_claims_table(), $subject['hash'], '%' . $wpdb->esc_like( $subject['email'] ) . '%' ) );
	}
	if ( ! $links ) {
		return array( '', array() );
	}
	list( $other, $other_values ) = mankai_privacy_other_client_sql( $subject, 'o' );
	$sql                          = '( ( ' . implode( ' OR ', $links ) . ' ) AND NOT EXISTS ( SELECT 1 FROM %i o WHERE o.conversation_id = c.id AND ' . $other . ' )';
	$values                       = array_merge( $values, array( mankai_conv_participants_table() ), $other_values );
	if ( $unerased ) {
		$sql     .= ' AND NOT EXISTS ( SELECT 1 FROM %i e WHERE e.conversation_id = c.id AND e.event = %s )';
		$values[] = mankai_conv_events_table();
		$values[] = mankai_privacy_conversation_marker();
	}
	return array( $sql . ' )', $values );
}

/**
 * Ids of the conversations that belong to the person.
 *
 * A conversation the person is a client in is found through that participant row, so once the row
 * is made anonymous the conversation is no longer found for them, and another client of the same
 * conversation is still found for theirs. Conversations tied to the person some other way carry the
 * marker event after they are scrubbed.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @param array<string,mixed> $args    limit (0 = all), offset, unerased (skip ones already scrubbed).
 * @return int[] Ascending.
 */
function mankai_privacy_conversation_ids( array $subject, array $args = array() ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	list( $match, $params )     = mankai_privacy_participant_match( $subject, 'p' );
	$conds                      = array( "c.id IN ( SELECT p.conversation_id FROM %i p WHERE p.party_type = 'client' AND {$match} )" );
	$values                     = array_merge( array( mankai_conv_participants_table() ), $params );
	list( $open, $open_values ) = mankai_privacy_open_link_sql( $subject, ! empty( $args['unerased'] ) );
	if ( '' !== $open ) {
		$conds[] = $open;
		$values  = array_merge( $values, $open_values );
	}
	$sql    = 'SELECT c.id FROM %i c WHERE ( ' . implode( ' OR ', $conds ) . ' ) ORDER BY c.id ASC';
	$values = array_merge( array( mankai_conv_table() ), $values );
	$limit  = (int) ( $args['limit'] ?? 0 );
	if ( $limit > 0 ) {
		$sql     .= ' LIMIT %d OFFSET %d';
		$values[] = $limit;
		$values[] = max( 0, (int) ( $args['offset'] ?? 0 ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; the statement is built from placeholders only.
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $values ) ) );
}

/**
 * How the person stands in a conversation: whether another identified client is also in it, and
 * which participant rows are theirs. In a shared conversation only the rows that match the person
 * are theirs. In a conversation nobody else is identified in, every client row that is not already
 * anonymous is theirs, including the name a visitor typed before giving an address.
 *
 * @param int                 $conversation_id Conversation id.
 * @param array<string,mixed> $subject         From mankai_privacy_subject().
 * @return array{shared:bool,mine:int[]}
 */
function mankai_privacy_conversation_scope( $conversation_id, array $subject ) {
	global $wpdb;
	list( $other, $other_values ) = mankai_privacy_other_client_sql( $subject, 'o' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $other is built from %d and %s only.
	$others = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i o WHERE o.conversation_id = %d AND {$other}", array_merge( array( mankai_conv_participants_table(), $conversation_id ), $other_values ) ) );
	if ( $others > 0 ) {
		list( $where, $params ) = mankai_privacy_participant_match( $subject, 'p' );
	} else {
		$where  = 'NOT ( ' . mankai_privacy_participant_erased_sql( 'p' ) . ' )';
		$params = array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $where is built from %d and %s only.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.id FROM %i p WHERE p.conversation_id = %d AND p.party_type = 'client' AND {$where}", array_merge( array( mankai_conv_participants_table(), $conversation_id ), $params ) ) );
	return array(
		'shared' => $others > 0,
		'mine'   => array_map( 'intval', (array) $ids ),
	);
}

/**
 * One message as an export row: when, who, and what was said.
 *
 * @param array<string,mixed> $message Message row.
 * @return array{name:string,value:string}
 */
function mankai_privacy_message_row( array $message ) {
	$who   = '' !== (string) $message['author_label'] ? (string) $message['author_label'] : (string) $message['author_type'];
	$text  = trim( (string) $message['body_text'] );
	$extra = json_decode( (string) ( $message['ctx_extra'] ?? '' ), true );
	$files = array();
	foreach ( (array) ( is_array( $extra ) ? ( $extra['attachments'] ?? array() ) : array() ) as $file ) {
		$files[] = (string) ( is_array( $file ) ? ( $file['filename'] ?? $file['name'] ?? '' ) : '' );
	}
	$files = array_filter( $files );
	if ( $files ) {
		/* translators: %s: file names. */
		$text .= ( '' !== $text ? "\n" : '' ) . sprintf( __( 'Files: %s', 'mankai-crm' ), implode( ', ', $files ) );
	}
	return array(
		'name'  => mankai_privacy_export_time( (string) $message['created_at'], true ) . ' - ' . $who,
		'value' => '' !== $text ? $text : '-',
	);
}

/**
 * The person's own settings in a conversation, and the tasks sent in it.
 *
 * @param int        $conversation_id Conversation id.
 * @param int[]      $mine            The person's participant ids in it.
 * @param int[]|null $card_contacts   The contacts whose tasks are the person's; null for every task (nobody else is in it).
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_conversation_extra_rows( $conversation_id, array $mine, $card_contacts ) {
	global $wpdb;
	$rows = array();
	if ( $mine ) {
		$in = implode( ', ', array_fill( 0, count( $mine ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $in is a list of %d.
		$parts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT display_name, contact_email, timezone, notify_pref, muted_until, created_at FROM %i WHERE id IN ({$in}) ORDER BY id ASC", array_merge( array( mankai_conv_participants_table() ), $mine ) ), ARRAY_A );
		foreach ( $parts as $part ) {
			$rows = array_merge(
				$rows,
				mankai_privacy_row_rows(
					$part,
					array(
						'display_name'  => __( 'Name in the conversation', 'mankai-crm' ),
						'contact_email' => __( 'Email in the conversation', 'mankai-crm' ),
						'timezone'      => __( 'Time zone', 'mankai-crm' ),
						'notify_pref'   => __( 'Email notifications', 'mankai-crm' ),
						'muted_until'   => __( 'Notifications muted until', 'mankai-crm' ),
						'created_at'    => __( 'Joined', 'mankai-crm' ),
					),
					array(
						'muted_until' => true,
						'created_at'  => true,
					)
				)
			);
		}
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$cards = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT title, state, created_at, contact_id FROM %i WHERE conversation_id = %d ORDER BY id ASC', mankai_conv_cards_table(), $conversation_id ), ARRAY_A );
	foreach ( $cards as $card ) {
		if ( null !== $card_contacts && ! in_array( (int) $card['contact_id'], $card_contacts, true ) ) {
			continue;
		}
		$rows[] = array(
			'name'  => mankai_privacy_export_time( (string) $card['created_at'], true ) . ' - ' . __( 'task', 'mankai-crm' ),
			'value' => trim( (string) $card['title'] . ' (' . (string) $card['state'] . ')' ),
		);
	}
	return $rows;
}

/**
 * The export item for one conversation.
 *
 * @param int                 $conversation_id Conversation id.
 * @param array<string,mixed> $subject         From mankai_privacy_subject().
 * @return array<string,mixed>|null
 */
function mankai_privacy_conversation_item( $conversation_id, array $subject ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$conv = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', mankai_conv_table(), $conversation_id ), ARRAY_A );
	if ( ! is_array( $conv ) ) {
		return null;
	}
	$scope  = mankai_privacy_conversation_scope( $conversation_id, $subject );
	$mine   = $scope['mine'];
	$shared = $scope['shared'];
	$own    = $shared ? $mine : array();
	$fields = array(
		'subject'      => __( 'Subject', 'mankai-crm' ),
		'status'       => __( 'Status', 'mankai-crm' ),
		'origin'       => __( 'Started from', 'mankai-crm' ),
		'lead_fields'  => __( 'Details given in chat', 'mankai-crm' ),
		'csat_score'   => __( 'Satisfaction rating', 'mankai-crm' ),
		'csat_comment' => __( 'Rating comment', 'mankai-crm' ),
		'created_at'   => __( 'Started', 'mankai-crm' ),
	);
	if ( $shared ) {
		// Details and a rating given in a thread two clients share cannot be told apart, so they are not the person's.
		unset( $fields['lead_fields'], $fields['csat_score'], $fields['csat_comment'] );
	}
	$rows = mankai_privacy_row_rows( $conv, $fields );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$messages = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %d ORDER BY seq ASC', mankai_conv_messages_table(), $conversation_id ), ARRAY_A );
	foreach ( $messages as $message ) {
		if ( $own && ! in_array( (int) $message['author_participant_id'], $own, true ) ) {
			continue;
		}
		$rows[] = mankai_privacy_message_row( $message );
	}
	$rows = array_merge( $rows, mankai_privacy_conversation_extra_rows( $conversation_id, $mine, $shared ? $subject['contact_ids'] : null ) );
	return array(
		'group_id'    => 'mankai-messages',
		'group_label' => __( 'Mankai conversations', 'mankai-crm' ),
		'item_id'     => 'mankai-conversation-' . (int) $conversation_id,
		'data'        => $rows,
	);
}

/**
 * The delivery log rows for emails sent to the address.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @param int                 $limit   Rows to return.
 * @param int                 $offset  Rows to skip.
 * @return array<int,array<string,mixed>>
 */
function mankai_privacy_mail_log_rows( array $subject, $limit, $offset ) {
	global $wpdb;
	if ( '' === $subject['hash'] || ! function_exists( 'mankai_mail_log_table' ) ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT subject, event_key, status, created_at FROM %i WHERE to_hash = %s OR ( %d > 0 AND user_id = %d ) ORDER BY id ASC LIMIT %d OFFSET %d', mankai_mail_log_table(), $subject['hash'], $subject['user_id'], $subject['user_id'], $limit, $offset ), ARRAY_A );
}

/**
 * The messages export.
 *
 * Page n carries the nth batch of conversations and the nth batch of the email log.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_messages( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	$size    = mankai_privacy_conversation_page_size();
	$ids     = mankai_privacy_conversation_ids(
		$subject,
		array(
			'limit'  => $size,
			'offset' => ( $page - 1 ) * $size,
		)
	);
	$items   = array();
	foreach ( $ids as $id ) {
		$item = mankai_privacy_conversation_item( $id, $subject );
		if ( $item ) {
			$items[] = $item;
		}
	}
	$claims = 1 === (int) $page ? mankai_privacy_claim_item( $subject ) : null;
	if ( $claims ) {
		$items[] = $claims;
	}
	$mail = mankai_privacy_mail_log_rows( $subject, 100, ( $page - 1 ) * 100 );
	if ( $mail ) {
		$rows = array();
		foreach ( $mail as $row ) {
			$rows[] = array(
				'name'  => mankai_privacy_export_time( (string) $row['created_at'], true ),
				'value' => trim( (string) $row['subject'] . ' (' . (string) $row['status'] . ')' ),
			);
		}
		$items[] = array(
			'group_id'    => 'mankai-email-log',
			'group_label' => __( 'Mankai email history', 'mankai-crm' ),
			'item_id'     => 'mankai-email-log-' . $page,
			'data'        => $rows,
		);
	}
	return array(
		'data' => $items,
		'done' => count( $ids ) < $size && count( $mail ) < 100,
	);
}
