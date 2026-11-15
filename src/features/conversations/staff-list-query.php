<?php
/**
 * Staff conversations list query: the steps behind mankai_conv_staff_query_list().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Cleans the arguments of mankai_conv_staff_query_list() the way the list reads them.
 *
 * @param string $status        Status filter, or ''.
 * @param string $search        Text search.
 * @param int    $page          1-based page.
 * @param int    $per_page      Page size.
 * @param int    $staff_user_id Viewer for unread counts.
 * @param array  $args          Optional. `bucket`, `scope_user_id`, `ids`.
 * @return array<string, mixed>|null The cleaned values, or null when an ids filter holds no usable id.
 */
function mankai_conv_staff_query_list_args( $status, $search, $page, $per_page, $staff_user_id, $args ) {
	$args     = is_array( $args ) ? $args : array();
	$only_ids = array();
	if ( ! empty( $args['ids'] ) && is_array( $args['ids'] ) ) {
		$only_ids = array_values( array_unique( array_filter( array_map( 'absint', $args['ids'] ) ) ) );
		if ( ! $only_ids ) {
			return null;
		}
	}
	$bucket = isset( $args['bucket'] ) ? sanitize_key( (string) $args['bucket'] ) : '';
	if ( '' !== $bucket && function_exists( 'mankai_conv_staff_bucket_normalize' ) ) {
		$bucket = mankai_conv_staff_bucket_normalize( $bucket );
	}
	$scope_user_id = isset( $args['scope_user_id'] ) ? absint( $args['scope_user_id'] ) : 0;
	$status        = sanitize_key( (string) $status );
	$allowed       = function_exists( 'mankai_conv_statuses' ) ? mankai_conv_statuses() : array();
	if ( ! in_array( $status, $allowed, true ) ) {
		$status = '';
	}
	if ( '' !== $bucket ) {
		$status = '';
	}
	$search        = sanitize_text_field( (string) $search );
	$page          = max( 1, absint( $page ) );
	$per_page      = max( 1, min( 50, absint( $per_page ) ) );
	$staff_user_id = absint( $staff_user_id );
	$offset        = ( $page - 1 ) * $per_page;

	return array(
		'only_ids'      => $only_ids,
		'bucket'        => $bucket,
		'scope_user_id' => $scope_user_id,
		'status'        => $status,
		'search'        => $search,
		'per_page'      => $per_page,
		'staff_user_id' => $staff_user_id,
		'offset'        => $offset,
	);
}

/**
 * Builds the search predicate: the subject, a participant name, the latest message and the contact name.
 *
 * @param string $search Cleaned search text (not empty).
 * @param string $parts  Participants table.
 * @param string $msgs   Messages table.
 * @return array{sql: string, params: array<int, string>}
 */
function mankai_conv_staff_query_list_search_clause( $search, $parts, $msgs ) {
	global $wpdb;

	$like_core      = ( $wpdb && method_exists( $wpdb, 'esc_like' ) )
		? $wpdb->esc_like( $search )
		: addcslashes( $search, '_%\\' );
	$like           = '%' . $like_core . '%';
	$contact_clause = '';
	if ( function_exists( 'mankai_contacts_table' ) && function_exists( 'mankai_contact_schema_ready' ) && mankai_contact_schema_ready() ) {
		$contacts_table = mankai_contacts_table();
		$contact_clause = ' OR EXISTS (
				SELECT 1 FROM ' . $contacts_table . ' ctsearch
				WHERE ctsearch.id = c.contact_id AND ctsearch.display_name LIKE %s
			)';
	}
	$sql = '( c.subject LIKE %s
			OR EXISTS (
				SELECT 1 FROM ' . $parts . ' psearch
				WHERE psearch.conversation_id = c.id AND psearch.revoked_at IS NULL
					AND psearch.display_name LIKE %s
			)
			OR EXISTS (
				SELECT 1 FROM ' . $msgs . ' msearch
				WHERE msearch.conversation_id = c.id AND msearch.deleted_at IS NULL
					AND msearch.body_text LIKE %s
					AND msearch.seq = (
						SELECT MAX(m2.seq) FROM ' . $msgs . ' m2
						WHERE m2.conversation_id = c.id AND m2.deleted_at IS NULL
					)
			)' . $contact_clause . ' )';

	$params = array( $like, $like, $like );
	if ( '' !== $contact_clause ) {
		$params[] = $like;
	}

	return array(
		'sql'    => $sql,
		'params' => $params,
	);
}

/**
 * Builds the WHERE clause of the list and its values: live rows, the ids, status, tab rule, scope and search.
 *
 * @param array<string, mixed> $q     Cleaned arguments from mankai_conv_staff_query_list_args().
 * @param string               $parts Participants table.
 * @param string               $msgs  Messages table.
 * @return array{sql: string, params: array<int, mixed>}
 */
function mankai_conv_staff_query_list_where( array $q, $parts, $msgs ) {
	$only_ids      = $q['only_ids'];
	$status        = $q['status'];
	$bucket        = $q['bucket'];
	$scope_user_id = $q['scope_user_id'];
	$search        = $q['search'];

	$where  = array( 'c.merged_into_conversation_id = 0', 'c.deleted_at IS NULL' );
	$params = array();

	if ( $only_ids ) {
		$where[] = 'c.id IN (' . implode( ',', array_fill( 0, count( $only_ids ), '%d' ) ) . ')';
		$params  = array_merge( $params, $only_ids );
	}

	if ( '' !== $status ) {
		$where[]  = 'c.status = %s';
		$params[] = $status;
	}

	if ( '' !== $bucket && function_exists( 'mankai_conv_staff_bucket_sql' ) ) {
		$bucket_sql = mankai_conv_staff_bucket_sql( $bucket );
		if ( '' !== $bucket_sql ) {
			$where[] = $bucket_sql;
		}
	}

	if ( $scope_user_id ) {
		$where[]  = "EXISTS (
			SELECT 1 FROM {$parts} pscope
			WHERE pscope.conversation_id = c.id
				AND pscope.party_type = 'staff'
				AND pscope.revoked_at IS NULL
				AND pscope.user_id = %d
		)";
		$params[] = $scope_user_id;
	}

	if ( '' !== $search ) {
		$clause  = mankai_conv_staff_query_list_search_clause( $search, $parts, $msgs );
		$where[] = $clause['sql'];
		$params  = array_merge( $params, $clause['params'] );
	}

	return array(
		'sql'    => implode( ' AND ', $where ),
		'params' => $params,
	);
}

/**
 * Returns the index hint for the default list, or an empty string when a filter is active.
 *
 * @param array<string, mixed> $q Cleaned arguments from mankai_conv_staff_query_list_args().
 * @return string
 */
function mankai_conv_staff_query_list_index_hint( array $q ) {
	// Default list is merged=0 + deleted_at IS NULL + ORDER BY last_message_at.
	// Tiny tables make the optimizer prefer a scan; pin the hot path to the
	// covering list index so it cannot regress into ALL + filesort.
	$index_hint = '';
	if ( '' === $q['search'] && '' === $q['bucket'] && ! $q['scope_user_id'] && ! $q['only_ids'] ) {
		$index_hint = ( '' === $q['status'] )
			? ' FORCE INDEX (`list_activity`)'
			: ' FORCE INDEX (`status_activity`)';
	}
	return $index_hint;
}

/**
 * Collects the conversation ids and the contact ids of the rows the list query found.
 *
 * @param array<int, array<string, mixed>> $rows Conversation rows.
 * @return array{ids: int[], contact_ids: int[]}
 */
function mankai_conv_staff_query_list_ids( array $rows ) {
	$ids         = array();
	$contact_ids = array();
	foreach ( $rows as $row ) {
		$cid = absint( $row['id'] ?? 0 );
		if ( $cid ) {
			$ids[] = $cid;
		}
		$contact_id = absint( $row['contact_id'] ?? 0 );
		if ( $contact_id ) {
			$contact_ids[] = $contact_id;
		}
	}

	return array(
		'ids'         => $ids,
		'contact_ids' => $contact_ids,
	);
}

/**
 * Looks up the display names of the contacts the rows belong to.
 *
 * @param int[] $contact_ids Contact ids from the rows.
 * @return array<int, string> Names keyed by contact id.
 */
function mankai_conv_staff_query_list_contact_names( array $contact_ids ) {
	global $wpdb;

	$contact_names = array();
	if ( $contact_ids && function_exists( 'mankai_contacts_table' ) && function_exists( 'mankai_contact_schema_ready' ) && mankai_contact_schema_ready() ) {
		$contacts_table = mankai_contacts_table();
		$contact_ids    = array_values( array_unique( array_filter( array_map( 'absint', $contact_ids ) ) ) );
		if ( $contact_ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$crows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, display_name FROM {$contacts_table} WHERE id IN (" . implode( ',', array_fill( 0, count( $contact_ids ), '%d' ) ) . ')',
					$contact_ids
				),
				ARRAY_A
			);
			foreach ( (array) $crows as $crow ) {
				$contact_names[ absint( $crow['id'] ?? 0 ) ] = sanitize_text_field( (string) ( $crow['display_name'] ?? '' ) );
			}
		}
	}

	return $contact_names;
}

/**
 * Looks up what each row shows besides its own columns: the client and staff names, the preview and the unread count.
 *
 * @param int[]  $ids           Conversation ids of the rows.
 * @param string $parts         Participants table.
 * @param string $msgs          Messages table.
 * @param int    $staff_user_id Viewer for unread counts.
 * @return array{staff_names: array, clients: array, previews: array, unread_map: array}
 */
function mankai_conv_staff_query_list_row_lookups( array $ids, $parts, $msgs, $staff_user_id ) {
	global $wpdb;

	$staff_names = array();
	$clients     = array();
	$previews    = array();
	$unread_map  = array();
	if ( $ids ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$prows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT conversation_id, party_type, display_name, contact_email FROM {$parts}
				 WHERE conversation_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND party_type IN ('client','staff') AND revoked_at IS NULL
				 ORDER BY id ASC",
				$ids
			),
			ARRAY_A
		);
		foreach ( (array) $prows as $prow ) {
			$sid   = absint( $prow['conversation_id'] ?? 0 );
			$ptype = sanitize_key( (string) ( $prow['party_type'] ?? '' ) );
			if ( ! $sid ) {
				continue;
			}
			if ( 'client' === $ptype && ! isset( $clients[ $sid ] ) ) {
				$clients[ $sid ] = array(
					'display_name'  => sanitize_text_field( (string) ( $prow['display_name'] ?? '' ) ),
					'contact_email' => sanitize_email( (string) ( $prow['contact_email'] ?? '' ) ),
				);
			}
			if ( 'staff' !== $ptype ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $prow['display_name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			if ( ! isset( $staff_names[ $sid ] ) ) {
				$staff_names[ $sid ] = array();
			}
			$staff_names[ $sid ][] = $name;
		}

		$previews = function_exists( 'mankai_conv_last_previews' )
			? mankai_conv_last_previews( $ids, 'staff', 120 )
			: array();

		if ( $staff_user_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$urows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT m.conversation_id, COUNT(*) AS n
					 FROM {$msgs} m
					 INNER JOIN {$parts} p ON p.conversation_id = m.conversation_id
						AND p.party_type = 'staff' AND p.revoked_at IS NULL AND p.user_id = %d
					 WHERE m.conversation_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")
						AND m.author_type = 'client' AND m.deleted_at IS NULL AND m.seq > p.last_read_seq
					 GROUP BY m.conversation_id",
					array_merge( array( $staff_user_id ), $ids )
				),
				ARRAY_A
			);
			foreach ( (array) $urows as $urow ) {
				$unread_map[ absint( $urow['conversation_id'] ?? 0 ) ] = absint( $urow['n'] ?? 0 );
			}
		}
	}

	return array(
		'staff_names' => $staff_names,
		'clients'     => $clients,
		'previews'    => $previews,
		'unread_map'  => $unread_map,
	);
}

/**
 * Builds the list rows: display name, preview, times, unread count, status and who it is assigned to.
 *
 * @param array<int, array<string, mixed>> $rows          Conversation rows.
 * @param array<int, string>               $contact_names Contact names keyed by contact id.
 * @param array<string, array>             $lookups       Result of mankai_conv_staff_query_list_row_lookups().
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_staff_query_list_build_rows( array $rows, array $contact_names, array $lookups ) {
	$staff_names = $lookups['staff_names'];
	$clients     = $lookups['clients'];
	$previews    = $lookups['previews'];
	$unread_map  = $lookups['unread_map'];

	$can_email = mankai_conv_staff_can_see_participant_email();
	$out       = array();
	foreach ( $rows as $row ) {
		$id         = absint( $row['id'] ?? 0 );
		$contact_id = absint( $row['contact_id'] ?? 0 );
		$display    = isset( $clients[ $id ] ) ? (string) $clients[ $id ]['display_name'] : '';
		if ( '' === $display && $contact_id && isset( $contact_names[ $contact_id ] ) ) {
			$display = $contact_names[ $contact_id ];
		}
		if ( '' === $display && $can_email && isset( $clients[ $id ] ) ) {
			$display = (string) $clients[ $id ]['contact_email'];
		}
		if ( '' === $display ) {
			$subject = sanitize_text_field( (string) ( $row['subject'] ?? '' ) );
			$display = '' !== $subject ? $subject : sprintf(
				/* translators: %d: conversation ID */
				__( 'Conversation #%d', 'mankai-crm' ),
				$id
			);
		}

		$assigned = '';
		if ( ! empty( $staff_names[ $id ] ) ) {
			$assigned = implode( ', ', array_values( array_unique( $staff_names[ $id ] ) ) );
		}

		$out[] = array(
			'id'              => $id,
			'display_name'    => $display,
			'preview'         => isset( $previews[ $id ] ) ? $previews[ $id ] : '',
			'last_message_at' => (string) ( $row['last_message_at'] ?? '' ),
			'last_client_at'  => (string) ( $row['last_client_at'] ?? '' ),
			'last_staff_at'   => (string) ( $row['last_staff_at'] ?? '' ),
			'snooze_until'    => (string) ( $row['snooze_until'] ?? '' ),
			'unread'          => isset( $unread_map[ $id ] ) ? $unread_map[ $id ] : 0,
			'status'          => sanitize_key( (string) ( $row['status'] ?? 'open' ) ),
			'assigned'        => $assigned,
			'identity_state'  => sanitize_key( (string) ( $row['identity_state'] ?? '' ) ),
			'action_count'    => 0,
			'delivery_failed' => false,
			'ctx_label'       => '',
		);
	}

	return $out;
}
