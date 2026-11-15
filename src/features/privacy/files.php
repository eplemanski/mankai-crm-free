<?php
/**
 * Files a person sent, and files kept for them.
 *
 * Uploads are WordPress attachments flagged private and tied to the person: the owner recorded on
 * the file (_mankai_private_media_owner), the lead or session a form upload was claimed by
 * (_mankai_fu_entity), or the session's list of assets the client submitted. Files in conversations
 * are attachments tied to the conversation (_mankai_conv_conversation_id).
 *
 * Export lists every such file (name, kind, type, date). The files themselves are not in the
 * export; the studio sends them separately.
 *
 * Erase deletes what the person sent (form uploads, client uploads, assets they submitted) and the
 * files attached to their conversations, through mankai_privacy_delete_upload() (WordPress's attachment
 * delete plus the files it leaves in private storage) and the conversation attachment delete. Files the studio made for the person (galleries, documents) are
 * not touched: they are the studio's work.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'post-query.php' );
mankai_privacy_load( 'post-units.php' );
mankai_privacy_load( 'messages.php' );
mankai_privacy_load( 'file-delete.php' );

/**
 * Kinds of upload that come from the client, as the private media feature records them.
 *
 * @return string[]
 */
function mankai_privacy_client_upload_contexts() {
	return array( 'questionnaire_file', 'client_upload' );
}

/**
 * Plain names for the kinds of private file.
 *
 * @return array<string,string>
 */
function mankai_privacy_upload_context_labels() {
	return array(
		'questionnaire_file' => __( 'Form upload', 'mankai-crm' ),
		'client_upload'      => __( 'Client upload', 'mankai-crm' ),
		'project_file'       => __( 'Session file', 'mankai-crm' ),
		'expense_receipt'    => __( 'Receipt', 'mankai-crm' ),
		'gallery'            => __( 'Gallery photo', 'mankai-crm' ),
		'message'            => __( 'Message file', 'mankai-crm' ),
		'document'           => __( 'Document', 'mankai-crm' ),
		'filebase'           => __( 'Profile photo or media library file', 'mankai-crm' ),
	);
}

/**
 * Ids of the person's sessions and leads: the records a form upload is claimed by.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return int[]
 */
function mankai_privacy_entity_ids( array $subject ) {
	$sessions = mankai_privacy_post_unit_specs()['sessions'];
	return array_values( array_unique( array_merge( $subject['lead_ids'], mankai_privacy_post_ids( $sessions['types'], $subject, $sessions['keys'] ) ) ) );
}

/**
 * Attachment ids in the sessions' lists of assets the client submitted.
 *
 * @param int[] $session_ids Session and lead ids.
 * @return int[]
 */
function mankai_privacy_submitted_asset_ids( array $session_ids ) {
	$ids = array();
	foreach ( $session_ids as $session_id ) {
		foreach ( (array) get_post_meta( $session_id, 'mankai_asset_submissions', true ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['attachment_id'] ) ) {
				$ids[] = (int) $row['attachment_id'];
			}
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Private files tied to the person.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @param array<string,mixed> $args    scope: all (export) or sent (only what the client sent), limit, offset.
 * @return int[] Attachment ids, ascending.
 */
function mankai_privacy_upload_ids( array $subject, array $args = array() ) {
	global $wpdb;
	$entities = mankai_privacy_entity_ids( $subject );
	$assets   = mankai_privacy_submitted_asset_ids( $entities );
	$conds    = array();
	$values   = array();
	if ( $subject['user_id'] > 0 ) {
		$ctx = '';
		if ( 'sent' === ( $args['scope'] ?? 'all' ) ) {
			$contexts = mankai_privacy_client_upload_contexts();
			$ctx      = ' AND EXISTS ( SELECT 1 FROM %i mc WHERE mc.post_id = p.ID AND mc.meta_key = %s AND mc.meta_value IN (' . implode( ', ', array_fill( 0, count( $contexts ), '%s' ) ) . ') )';
		}
		$conds[]  = '( EXISTS ( SELECT 1 FROM %i mo WHERE mo.post_id = p.ID AND mo.meta_key = %s AND mo.meta_value = %s )' . $ctx . ' )';
		$values[] = $wpdb->postmeta;
		$values[] = '_mankai_private_media_owner';
		$values[] = (string) $subject['user_id'];
		if ( '' !== $ctx ) {
			$values = array_merge( $values, array( $wpdb->postmeta, '_mankai_private_media_context' ), $contexts );
		}
	}
	if ( $entities ) {
		$conds[] = 'EXISTS ( SELECT 1 FROM %i me WHERE me.post_id = p.ID AND me.meta_key = %s AND me.meta_value IN (' . implode( ', ', array_fill( 0, count( $entities ), '%s' ) ) . ') )';
		$values  = array_merge( $values, array( $wpdb->postmeta, '_mankai_fu_entity' ), array_map( 'strval', $entities ) );
	}
	if ( $assets ) {
		$conds[] = 'p.ID IN (' . implode( ', ', array_fill( 0, count( $assets ), '%d' ) ) . ')';
		$values  = array_merge( $values, $assets );
	}
	if ( ! $conds ) {
		return array();
	}
	$sql    = "SELECT p.ID FROM %i p WHERE p.post_type = 'attachment' AND EXISTS ( SELECT 1 FROM %i mf WHERE mf.post_id = p.ID AND mf.meta_key = '_mankai_private_media' AND mf.meta_value = '1' ) AND ( " . implode( ' OR ', $conds ) . ' ) ORDER BY p.ID ASC';
	$values = array_merge( array( $wpdb->posts, $wpdb->postmeta ), $values );
	$limit  = (int) ( $args['limit'] ?? 0 );
	if ( $limit > 0 ) {
		$sql     .= ' LIMIT %d OFFSET %d';
		$values[] = $limit;
		$values[] = max( 0, (int) ( $args['offset'] ?? 0 ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- core tables; the statement is built from placeholders only.
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $values ) ) );
}

/**
 * Files attached to messages in conversations only the person is a client in.
 *
 * @param array<string,mixed> $subject  From mankai_privacy_subject().
 * @param bool                $live_only Leave out files whose bytes are already deleted.
 * @param int                 $limit    0 for all.
 * @return array<int,int> Attachment id => conversation id.
 */
function mankai_privacy_conversation_file_ids( array $subject, $live_only, $limit = 0 ) {
	global $wpdb;
	$out = array();
	foreach ( mankai_privacy_conversation_ids( $subject ) as $conversation_id ) {
		if ( mankai_privacy_conversation_scope( $conversation_id, $subject )['shared'] ) {
			continue;
		}
		$sql = "SELECT p.ID FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_mankai_conv_conversation_id' AND m.meta_value = %s WHERE p.post_type = 'attachment'";
		if ( $live_only ) {
			$sql .= " AND NOT EXISTS ( SELECT 1 FROM %i d WHERE d.post_id = p.ID AND d.meta_key = '_mankai_conv_deleted' )";
		}
		$values = $live_only
			? array( $wpdb->posts, $wpdb->postmeta, (string) $conversation_id, $wpdb->postmeta )
			: array( $wpdb->posts, $wpdb->postmeta, (string) $conversation_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- core tables; the statement is built from placeholders only.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( $sql, $values ) ) as $attachment_id ) {
			$out[ (int) $attachment_id ] = $conversation_id;
			if ( $limit > 0 && count( $out ) >= $limit ) {
				return $out;
			}
		}
	}
	return $out;
}

/**
 * The export item for one file.
 *
 * @param int $attachment_id Attachment id.
 * @return array<string,mixed>|null
 */
function mankai_privacy_file_item( $attachment_id ) {
	$post = get_post( $attachment_id );
	if ( ! $post ) {
		return null;
	}
	$name = '';
	foreach ( array( '_mankai_fu_original_name', '_mankai_conv_original_name' ) as $key ) {
		$name = '' !== $name ? $name : (string) get_post_meta( $attachment_id, $key, true );
	}
	$name   = '' !== $name ? $name : (string) $post->post_title;
	$labels = mankai_privacy_upload_context_labels();
	$kind   = (string) get_post_meta( $attachment_id, '_mankai_private_media_context', true );
	$rows   = array(
		array(
			'name'  => __( 'File name', 'mankai-crm' ),
			'value' => $name,
		),
		array(
			'name'  => __( 'Kind', 'mankai-crm' ),
			'value' => $labels[ $kind ] ?? ( get_post_meta( $attachment_id, '_mankai_conv_conversation_id', true ) ? __( 'Message file', 'mankai-crm' ) : __( 'File', 'mankai-crm' ) ),
		),
		array(
			'name'  => __( 'Type', 'mankai-crm' ),
			'value' => (string) $post->post_mime_type,
		),
		array(
			'name'  => __( 'Added', 'mankai-crm' ),
			'value' => mankai_privacy_export_time( (string) $post->post_date ),
		),
	);
	return array(
		'group_id'    => 'mankai-files',
		'group_label' => __( 'Mankai files', 'mankai-crm' ),
		'item_id'     => 'mankai-file-' . (int) $attachment_id,
		'data'        => $rows,
	);
}

/**
 * The files export: every private file tied to the person, then the files in their conversations.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_files( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	$size    = mankai_privacy_page_size();
	$uploads = mankai_privacy_upload_ids(
		$subject,
		array(
			'scope'  => 'all',
			'limit'  => $size,
			'offset' => ( $page - 1 ) * $size,
		)
	);
	$ids     = $uploads;
	if ( 1 === $page ) {
		$ids = array_values( array_unique( array_merge( $ids, array_keys( mankai_privacy_conversation_file_ids( $subject, false ) ) ) ) );
	}
	$items = array();
	foreach ( $ids as $id ) {
		$item = mankai_privacy_file_item( $id );
		if ( $item ) {
			$items[] = $item;
		}
	}
	return array(
		'data' => $items,
		'done' => count( $uploads ) < $size,
	);
}

/**
 * The files erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (only the first carries the message).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_files( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$size    = mankai_privacy_page_size();
	$uploads = mankai_privacy_upload_ids(
		$subject,
		array(
			'scope' => 'sent',
			'limit' => $size,
		)
	);
	foreach ( $uploads as $id ) {
		mankai_privacy_delete_upload( $id );
	}
	$in_threads = array();
	if ( function_exists( 'mankai_conv_attachment_delete' ) ) {
		$in_threads = mankai_privacy_conversation_file_ids( $subject, true, $size );
		foreach ( $in_threads as $attachment_id => $conversation_id ) {
			mankai_conv_attachment_delete( $conversation_id, $attachment_id );
		}
	}
	$message  = 1 === $page && ( $uploads || $in_threads ) ? __( 'Files the person sent (form uploads and client uploads) and the files in their conversations were deleted. Galleries, documents and other files the studio made for them were kept.', 'mankai-crm' ) : '';
	$has_more = count( $uploads ) >= $size || count( $in_threads ) >= $size;
	return mankai_privacy_erase_result( $uploads || $in_threads, false, array( $message ), ! $has_more || $page > 400 );
}
