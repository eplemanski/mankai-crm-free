<?php
/**
 * Staff conversation workspace: three-pane inbox at /mkportal/conversations/.
 *
 * Selecting a conversation updates the right pane without a full page load.
 * Deep links (`/conversations/{id}/` and `?conversation=`) still open here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_conv_allowed_html' ) ) {
	require_once __DIR__ . '/allowed-html.php';
}
require_once __DIR__ . '/staff-workspace-page.php';
require_once __DIR__ . '/staff-workspace-pane.php';
require_once __DIR__ . '/staff-workspace-card-composer.php';
require_once __DIR__ . '/staff-workspace-drawer.php';
require_once __DIR__ . '/staff-workspace-drawer-story.php';

if ( ! function_exists( 'mankai_conv_ui_enqueue_style' ) && is_readable( __DIR__ . '/ui-components.php' ) ) {
	require_once __DIR__ . '/ui-components.php';
}
if ( ! function_exists( 'mankai_conv_pins_get' ) && is_readable( __DIR__ . '/pins.php' ) ) {
	require_once __DIR__ . '/pins.php';
}
if ( ! function_exists( 'mankai_conv_staff_compose' ) && is_readable( __DIR__ . '/staff-compose.php' ) ) {
	require_once __DIR__ . '/staff-compose.php';
}
if ( ! function_exists( 'mankai_conv_staff_bucket_sql' ) && is_readable( __DIR__ . '/staff-buckets.php' ) ) {
	require_once __DIR__ . '/staff-buckets.php';
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Open action-card counts, last context chip, and delivery-failure flags.
 *
 * @param array<int, array<string, mixed>> $rows List rows.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_staff_workspace_hydrate_rows( array $rows ) {
	if ( ! $rows || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return $rows;
	}
	$ids = array();
	foreach ( $rows as $row ) {
		$cid = absint( $row['id'] ?? 0 );
		if ( $cid ) {
			$ids[] = $cid;
		}
	}
	if ( ! $ids ) {
		return $rows;
	}

	global $wpdb;

	$actions = array();
	if ( function_exists( 'mankai_conv_cards_table' ) && function_exists( 'mankai_conv_card_open_states' ) ) {
		$cards  = mankai_conv_cards_table();
		$states = mankai_conv_card_open_states();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$crows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT conversation_id, COUNT(*) AS n FROM {$cards}
				 WHERE conversation_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND state IN (' . implode( ',', array_fill( 0, count( $states ), '%s' ) ) . ')
				 GROUP BY conversation_id',
				array_merge( $ids, $states )
			),
			ARRAY_A
		);
		foreach ( (array) $crows as $crow ) {
			$actions[ absint( $crow['conversation_id'] ?? 0 ) ] = absint( $crow['n'] ?? 0 );
		}
	}

	$failed = array();
	$parts  = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$prows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT conversation_id FROM {$parts}
			 WHERE conversation_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND party_type = 'client' AND revoked_at IS NULL
			   AND delivery_state IN ('undeliverable','soft_fail')
			 GROUP BY conversation_id",
			$ids
		),
		ARRAY_A
	);
	foreach ( (array) $prows as $prow ) {
		$failed[ absint( $prow['conversation_id'] ?? 0 ) ] = true;
	}

	$ctx  = array();
	$msgs = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$mrows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.conversation_id, m.ctx_object_type, m.ctx_title
			 FROM {$msgs} m
			 INNER JOIN (
				SELECT conversation_id, MAX(seq) AS max_seq FROM {$msgs}
				 WHERE conversation_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND deleted_at IS NULL
				   AND ctx_object_type <> '' AND ctx_object_type <> 'page'
				 GROUP BY conversation_id
			 ) latest ON latest.conversation_id = m.conversation_id AND latest.max_seq = m.seq",
			$ids
		),
		ARRAY_A
	);
	foreach ( (array) $mrows as $mrow ) {
		$cid   = absint( $mrow['conversation_id'] ?? 0 );
		$title = sanitize_text_field( (string) ( $mrow['ctx_title'] ?? '' ) );
		$type  = sanitize_key( (string) ( $mrow['ctx_object_type'] ?? '' ) );
		if ( $cid && ( '' !== $title || '' !== $type ) ) {
			$ctx[ $cid ] = '' !== $title ? $title : $type;
		}
	}

	foreach ( $rows as $i => $row ) {
		$id                            = absint( $row['id'] ?? 0 );
		$rows[ $i ]['action_count']    = isset( $actions[ $id ] ) ? $actions[ $id ] : 0;
		$rows[ $i ]['delivery_failed'] = ! empty( $failed[ $id ] );
		$rows[ $i ]['ctx_label']       = isset( $ctx[ $id ] ) ? $ctx[ $id ] : '';
	}
	return $rows;
}

/**
 * Candidate contacts for an ambiguous conversation. Never pre-selects.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<int, array{id:int,name:string}>
 */
function mankai_conv_staff_ambiguous_candidates( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_claim_latest' ) ) {
		return array();
	}
	$claim = mankai_conv_claim_latest( $conversation_id );
	if ( ! is_array( $claim ) ) {
		return array();
	}
	$raw = $claim['candidate_ids'] ?? '';
	$ids = array();
	if ( is_string( $raw ) && '' !== $raw ) {
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			$ids = array_values( array_unique( array_filter( array_map( 'absint', $decoded ) ) ) );
		}
	}
	if ( ! $ids ) {
		return array();
	}
	$names = array();
	if ( function_exists( 'mankai_contacts_table' ) && function_exists( 'mankai_contact_schema_ready' ) && mankai_contact_schema_ready() ) {
		global $wpdb;
		$table = mankai_contacts_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$crows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, display_name FROM {$table} WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				$ids
			),
			ARRAY_A
		);
		foreach ( (array) $crows as $crow ) {
			$names[ absint( $crow['id'] ?? 0 ) ] = sanitize_text_field( (string) ( $crow['display_name'] ?? '' ) );
		}
	}
	$out = array();
	foreach ( $ids as $id ) {
		$label = isset( $names[ $id ] ) && '' !== $names[ $id ]
			? $names[ $id ]
			: sprintf(
				/* translators: %d: contact ID */
				__( 'Contact #%d', 'mankai-crm' ),
				$id
			);
		$out[] = array(
			'id'   => $id,
			'name' => $label,
		);
	}
	return $out;
}

/**
 * Recent notification events for the context drawer.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_staff_delivery_history( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_events_table' ) || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	global $wpdb;
	$table = mankai_conv_events_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT event, created_at, meta FROM {$table}
			 WHERE conversation_id = %d AND event IN ('notify_queued','notify_sent','notify_suppressed','notify_failed')
			 ORDER BY id DESC LIMIT 8",
			$conversation_id
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * The workspace's markup: rail, list, detail and the New message dialog, printed by the `conversations` resource
 * for the browser-drawn page.
 *
 * @param int                 $selected Open conversation, or 0.
 * @param array<string,mixed> $request  The list's request: search, bucket, page (mankai_conv_staff_workspace_request()).
 * @return void
 */
function mankai_conv_staff_workspace_echo_page( $selected, array $request ) {
	$search = $request['search'];
	$bucket = $request['bucket'];
	$page   = $request['page'];

	$uid    = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$scope  = 0; // The list is the studio's, not one person's.
	$result = function_exists( 'mankai_conv_staff_query_list' )
		? mankai_conv_staff_query_list(
			'',
			$search,
			$page,
			30,
			$uid,
			array(
				// A search looks through every chat, not just the open tab.
				'bucket'        => '' !== $search ? 'all' : $bucket,
				'scope_user_id' => $scope,
			)
		)
		: array(
			'rows'  => array(),
			'total' => 0,
		);
	$rows   = $result['rows'];
	$counts = mankai_conv_staff_bucket_counts( $scope );

	$pins        = function_exists( 'mankai_conv_pins_get' ) ? mankai_conv_pins_get( $uid ) : array();
	$pinned_rows = mankai_conv_staff_workspace_pinned_rows( $pins, $search, $uid, $scope );
	if ( $pinned_rows ) {
		$pinned_ids = array();
		foreach ( $pinned_rows as $prow ) {
			$pinned_ids[] = absint( $prow['id'] ?? 0 );
		}
		$rows = array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $pinned_ids ) {
					return ! in_array( absint( $row['id'] ?? 0 ), $pinned_ids, true );
				}
			)
		);
	}
	$list_url = function_exists( 'mankai_conv_staff_list_url' ) ? mankai_conv_staff_list_url() : '';
	// Workspace is full-bleed like Today: no shell command-bar header.
	// Title + New message live in the list-column masthead.

	$cs_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' );
	$rest_root = function_exists( 'rest_url' ) ? rest_url( 'mankai-crm/v1/' ) : '';
	$nonce     = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '';
	$detail_on = $selected > 0 ? ' is-detail' : '';

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-ap-list-page cp-conversations-list-page cp-conversations-workspace-page cp-conversations-list-page--fullbleed' . ( $cs_portal ? ' cp-conversations-list-page--portal-shell' : '' ) . '">';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'Messages', 'mankai-crm' ) . '</h1>';
	echo '<div class="cp-conv-workspace' . esc_attr( $detail_on ) . '" data-cp-conv-workspace="1"';
	echo ' data-bucket="' . esc_attr( $bucket ) . '"';
	echo ' data-search="' . esc_attr( $search ) . '"';
	echo ' data-selected="' . esc_attr( (string) $selected ) . '"';
	echo ' data-list-url="' . esc_url( $list_url ) . '"';
	echo ' data-rest="' . esc_url( $rest_root ) . '"';
	echo ' data-nonce="' . esc_attr( $nonce ) . '">';

	mankai_conv_staff_workspace_echo_rail( $bucket, $counts, $search, $list_url );
	mankai_conv_staff_workspace_echo_middle( $rows, $selected, $bucket, $search, $list_url, $pinned_rows, $pins );
	mankai_conv_staff_workspace_echo_detail( $selected );
	echo '</div>';
	mankai_conv_staff_workspace_echo_compose_overlay();
	echo '</div>';
}

/**
 * Hydrated rows for the user's pinned conversations, in pin order.
 *
 * Hidden while searching — search results should be search results.
 *
 * @param int[]  $pins   Pinned conversation IDs.
 * @param string $search Active search term.
 * @param int    $uid    Viewer user ID.
 * @param int    $scope  Scope user ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_staff_workspace_pinned_rows( array $pins, $search, $uid, $scope ) {
	if ( ! $pins || '' !== (string) $search || ! function_exists( 'mankai_conv_staff_query_list' ) ) {
		return array();
	}
	$result = mankai_conv_staff_query_list(
		'',
		'',
		1,
		count( $pins ),
		absint( $uid ),
		array(
			'ids'           => $pins,
			'scope_user_id' => absint( $scope ),
		)
	);
	$rows   = isset( $result['rows'] ) && is_array( $result['rows'] ) ? $result['rows'] : array();
	if ( ! $rows ) {
		return array();
	}
	$by_id = array();
	foreach ( $rows as $row ) {
		$by_id[ absint( $row['id'] ?? 0 ) ] = $row;
	}
	$ordered = array();
	foreach ( $pins as $pin ) {
		if ( isset( $by_id[ $pin ] ) ) {
			$ordered[] = $by_id[ $pin ];
		}
	}
	return $ordered;
}

/**
 * Left rail.
 *
 * @param string             $bucket   Active bucket.
 * @param array<string, int> $counts   Counts.
 * @param string             $search   Search term.
 * @param string             $list_url Hub URL.
 * @return void
 */
function mankai_conv_staff_workspace_echo_rail( $bucket, array $counts, $search, $list_url ) {
	echo '<nav class="cp-conv-workspace__rail" aria-label="' . esc_attr__( 'Conversation buckets', 'mankai-crm' ) . '">';
	echo '<div class="cp-conv-workspace__masthead">';
	echo '<h2 class="cp-conv-workspace__masthead-title">' . esc_html__( 'Messages', 'mankai-crm' ) . '</h2>';
	echo '<button type="button" class="cp-conv-workspace__compose" data-cp-conv-compose-open="1" data-cp-choice-dialog-open="cp-conv-compose" aria-haspopup="dialog">';
	echo '<svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg>';
	echo '<span>' . esc_html__( 'New message', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '</div>';
	echo '<div class="cp-conv-workspace__buckets-wrap is-at-start">';
	echo '<ul class="cp-conv-workspace__buckets">';
	foreach ( mankai_conv_staff_workspace_buckets() as $key => $label ) {
		$args = array( 'bucket' => $key );
		if ( '' !== $search ) {
			$args['cp_conv_search'] = $search;
		}
		$url   = $list_url ? add_query_arg( $args, $list_url ) : '';
		$count = absint( $counts[ $key ] ?? 0 );
		$cls   = 'cp-conv-workspace__bucket';
		if ( $key === $bucket ) {
			$cls .= ' is-active';
		}
		echo '<li>';
		echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '" data-bucket="' . esc_attr( $key ) . '">';
		echo '<span class="cp-conv-workspace__bucket-label">' . esc_html( $label ) . '</span>';
		echo '<span class="cp-conv-workspace__bucket-count">' . esc_html( (string) $count ) . '</span>';
		echo '</a></li>';
	}
	echo '</ul></div></nav>';
}

/**
 * Middle pane: search + rows.
 *
 * @param array<int, array<string, mixed>> $rows     Rows.
 * @param int                              $selected Selected id.
 * @param string                           $bucket   Bucket.
 * @param string                           $search   Search.
 * @param string                           $list_url Hub URL.
 * @param array<int, array<string, mixed>> $pinned_rows Pinned rows in pin order.
 * @param int[]                            $pins        Pinned IDs for pin-state on rows.
 * @return void
 */
function mankai_conv_staff_workspace_echo_middle( array $rows, $selected, $bucket, $search, $list_url, array $pinned_rows = array(), array $pins = array() ) {
	echo '<section class="cp-conv-workspace__list" aria-label="' . esc_attr__( 'Conversations', 'mankai-crm' ) . '">';
	mankai_portal_echo_get_form_open( $list_url, 'cp-conv-workspace__search', array( 'bucket', 'cp_conv_search' ), 'search' );
	echo '<input type="hidden" name="bucket" value="' . esc_attr( $bucket ) . '" />';
	echo '<svg class="cp-conv-workspace__search-icon" viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.4 13.4 3.2 3.2"/></svg>';
	echo '<label class="screen-reader-text" for="cp-conv-workspace-search">' . esc_html__( 'Search conversations', 'mankai-crm' ) . '</label>';
	echo '<input type="text" role="searchbox" inputmode="search" id="cp-conv-workspace-search" name="cp_conv_search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search conversations…', 'mankai-crm' ) . '" autocomplete="off" />';
	echo '<button type="submit" class="crm-btn crm-btn--secondary crm-btn--sm">' . esc_html__( 'Search', 'mankai-crm' ) . '</button>';
	echo '</form>';
	echo '<div class="cp-conv-workspace__rows" data-cp-conv-rows="1">';
	echo wp_kses( mankai_conv_staff_workspace_rows_html( $rows, $pinned_rows, $pins, $selected, $bucket, $search ), mankai_conv_allowed_html() );
	echo '</div>' . wp_kses( mankai_conv_staff_workspace_links_html(), mankai_conv_allowed_html() ) . '</section>';
}

/**
 * Rows-area HTML: pinned group first, then the bucket rows. One builder for
 * the page render and the workspace REST refresh so the two cannot drift.
 *
 * @param array<int, array<string, mixed>> $rows        Bucket rows (pinned already excluded).
 * @param array<int, array<string, mixed>> $pinned_rows Pinned rows in pin order.
 * @param int[]                            $pins        Pinned IDs for pin-state on rows.
 * @param int                              $selected    Selected conversation ID.
 * @param string                           $bucket      Bucket.
 * @param string                           $search      Search.
 * @return string
 */
function mankai_conv_staff_workspace_rows_html( array $rows, array $pinned_rows, array $pins, $selected, $bucket, $search ) {
	ob_start();
	if ( $pinned_rows ) {
		echo '<p class="cp-conv-workspace__group-label">';
		echo '<svg viewBox="0 0 20 20" width="11" height="11" fill="currentColor" aria-hidden="true"><path d="M13.8 2.6 17.4 6.2a1 1 0 0 1-.3 1.6l-2.3 1a.9.9 0 0 0-.5.5l-1.2 3a1 1 0 0 1-1.6.3L9.2 10.3l-4.5 4.5a.7.7 0 0 1-1-1l4.5-4.5-2.3-2.3a1 1 0 0 1 .3-1.6l3-1.2a.9.9 0 0 0 .5-.5l1-2.3a1 1 0 0 1 1.6-.3z"/></svg>';
		echo '<span>' . esc_html__( 'Pinned', 'mankai-crm' ) . '</span></p>';
		foreach ( $pinned_rows as $row ) {
			mankai_conv_staff_workspace_echo_row( $row, $selected, $bucket, $search, true );
		}
		if ( $rows ) {
			echo '<p class="cp-conv-workspace__group-label">' . esc_html__( 'Conversations', 'mankai-crm' ) . '</p>';
		}
	}
	if ( $rows ) {
		foreach ( $rows as $row ) {
			$is_pinned = in_array( absint( $row['id'] ?? 0 ), $pins, true );
			mankai_conv_staff_workspace_echo_row( $row, $selected, $bucket, $search, $is_pinned );
		}
	} elseif ( ! $pinned_rows ) {
		echo '<div class="cp-conv-workspace__list-empty empty-state" role="status">';
		if ( function_exists( 'mankai_illust_echo' ) ) {
			mankai_illust_echo( '' !== $search ? 'no-search-results' : 'no-messages', array( 'placement' => '' !== $search ? 'search' : 'empty' ) );
		}
		echo '<p>' . esc_html__( 'No conversations in this bucket.', 'mankai-crm' ) . '</p>';
		echo '</div>';
	}
	return (string) ob_get_clean();
}

/**
 * One conversation-list-row. Name + preview only — no dates. Identity lives
 * on the open thread, not in the list.
 *
 * @param array<string, mixed> $row      Row.
 * @param int                  $selected Selected id.
 * @param string               $bucket   Bucket.
 * @param string               $search   Search.
 * @param bool                 $pinned   Whether the row is pinned.
 * @return void
 */
function mankai_conv_staff_workspace_echo_row( array $row, $selected, $bucket, $search, $pinned = false ) {
	$id     = absint( $row['id'] ?? 0 );
	$ident  = sanitize_key( (string) ( $row['identity_state'] ?? '' ) );
	$unread = absint( $row['unread'] ?? 0 );
	$name   = (string) ( $row['display_name'] ?? '' );
	$args   = array( 'bucket' => $bucket );
	if ( '' !== $search ) {
		$args['cp_conv_search'] = $search;
	}
	$url = function_exists( 'mankai_conv_staff_thread_url' )
		? add_query_arg( $args, mankai_conv_staff_thread_url( $id ) )
		: '';
	$cls = 'conversation-list-row';
	if ( $id && absint( $selected ) === $id ) {
		$cls .= ' is-selected';
	}
	if ( $unread > 0 ) {
		$cls .= ' is-unread';
	}
	if ( $pinned ) {
		$cls .= ' is-pinned';
	}

	echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '" data-id="' . esc_attr( (string) $id ) . '" data-identity-state="' . esc_attr( $ident ) . '" data-pinned="' . ( $pinned ? '1' : '0' ) . '">';
	echo '<span class="conversation-list-row__avatar">';
	if ( function_exists( 'mankai_conv_ui_avatar_html' ) ) {
		echo wp_kses( mankai_conv_ui_avatar_html( $name, $name . '#' . $id ), mankai_conv_allowed_html() );
	}
	echo '</span>';
	echo '<span class="conversation-list-row__main">';
	echo '<span class="conversation-list-row__primary">';
	echo '<span class="conversation-list-row__name">' . esc_html( $name ) . '</span>';
	echo '</span>';
	echo '<span class="conversation-list-row__line">';
	echo '<span class="conversation-list-row__preview">' . esc_html( (string) ( $row['preview'] ?? '' ) ) . '</span>';
	echo '</span>';
	if ( ! empty( $row['delivery_failed'] ) ) {
		echo '<span class="conversation-list-row__fail delivery-warning">' . esc_html_x( 'Delivery failed', 'a message could not be delivered', 'mankai-crm' ) . '</span>';
	}
	echo '</span>';
	$pin_label = $pinned ? __( 'Unpin conversation', 'mankai-crm' ) : __( 'Pin conversation', 'mankai-crm' );
	echo '<span class="conversation-list-row__pin" role="button" tabindex="0" data-cp-conv-pin="' . esc_attr( (string) $id ) . '" aria-pressed="' . ( $pinned ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $pin_label ) . '" title="' . esc_attr( $pin_label ) . '">';
	echo '<svg viewBox="0 0 20 20" width="13" height="13" fill="currentColor" aria-hidden="true"><path d="M13.8 2.6 17.4 6.2a1 1 0 0 1-.3 1.6l-2.3 1a.9.9 0 0 0-.5.5l-1.2 3a1 1 0 0 1-1.6.3L9.2 10.3l-4.5 4.5a.7.7 0 0 1-1-1l4.5-4.5-2.3-2.3a1 1 0 0 1 .3-1.6l3-1.2a.9.9 0 0 0 .5-.5l1-2.3a1 1 0 0 1 1.6-.3z"/></svg>';
	echo '</span>';
	echo '</a>';
}

/**
 * Right pane: thread, composer, identity, context drawer.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_staff_workspace_echo_pane( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) ) {
		echo '<div class="cp-conv-workspace__empty empty-state"><p>' . esc_html__( 'That conversation could not be found.', 'mankai-crm' ) . '</p></div>';
		return;
	}
	$conversation = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conversation ) ) {
		echo '<div class="cp-conv-workspace__empty empty-state"><p>' . esc_html__( 'That conversation could not be found.', 'mankai-crm' ) . '</p></div>';
		return;
	}

	if ( function_exists( 'mankai_conv_staff_handle_thread_actions' ) ) {
		mankai_conv_staff_handle_thread_actions( $conversation_id );
	}

	$pane         = mankai_conv_staff_workspace_pane_load( $conversation_id );
	$participants = $pane['participants'];
	$self_pid     = $pane['self_pid'];
	$messages     = $pane['messages'];
	$last_seq     = $pane['last_seq'];

	$contact_name   = function_exists( 'mankai_conv_staff_thread_contact_name' )
		? mankai_conv_staff_thread_contact_name( $conversation, $participants )
		: '';
	$seen           = mankai_conv_staff_workspace_pane_presence( $participants );
	$presence       = $seen['presence'];
	$is_online      = $seen['is_online'];
	$identity_state = sanitize_key( (string) ( $conversation['identity_state'] ?? '' ) );
	$status         = sanitize_key( (string) ( $conversation['status'] ?? 'open' ) );
	$thread_url     = function_exists( 'mankai_conv_staff_thread_url' ) ? mankai_conv_staff_thread_url( $conversation_id ) : '';
	$csrf           = function_exists( 'mankai_conv_csrf_token' ) ? mankai_conv_csrf_token( $conversation_id ) : '';

	echo '<div class="cp-conv-workspace__pane" data-conversation-id="' . esc_attr( (string) $conversation_id ) . '" data-csrf="' . esc_attr( $csrf ) . '">';
	echo '<button type="button" class="cp-conv-workspace__back" data-cp-conv-back="1">' . esc_html__( '← Conversations', 'mankai-crm' ) . '</button>';

	mankai_conv_staff_workspace_pane_echo_header( $conversation, $conversation_id, $contact_name, $presence, $is_online, $identity_state );

	if ( 'ambiguous' === $identity_state ) {
		mankai_conv_staff_workspace_echo_identity( $conversation_id, $thread_url );
	}

	echo '<div class="cp-conv-thread" data-cp-conv-thread="1" data-cp-conv-poll="manual" data-conversation-id="' . esc_attr( (string) $conversation_id ) . '" data-since-seq="' . esc_attr( (string) $last_seq ) . '" data-csrf="' . esc_attr( $csrf ) . '">';
	if ( function_exists( 'mankai_conv_ui_live_region_markup' ) ) {
		echo wp_kses( mankai_conv_ui_live_region_markup(), mankai_conv_allowed_html() );
	}
	mankai_conv_staff_workspace_pane_echo_log( $messages, $participants, $identity_state, $conversation_id, $self_pid );
	if ( 'closed' === $status || 'archived' === $status ) {
		// Ended threads are read-only, so there is no reply box to type into a
		// dead channel. mankai_conv_post_message() refuses the write regardless.
		mankai_conv_staff_workspace_pane_echo_ended( $status, $thread_url, $conversation_id );
	} else {
		$session_bind = mankai_request_get_int( 'cp_session_id' );
		mankai_conv_staff_workspace_echo_composer( $conversation_id, $thread_url, $contact_name, true, $session_bind );
	}
	echo '</div>';

	mankai_conv_staff_workspace_echo_drawer( $conversation, $participants, $thread_url, $messages );
	echo '</div>';
}

/**
 * Ambiguous-identity picker. Nothing is pre-selected.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $thread_url      POST target.
 * @return void
 */
function mankai_conv_staff_workspace_echo_identity( $conversation_id, $thread_url ) {
	$candidates = mankai_conv_staff_ambiguous_candidates( $conversation_id );
	echo '<section class="ambiguous-identity cp-conv-workspace__identity" data-cp-conv-identity="1">';
	echo '<p class="cp-conv-workspace__identity-lead">' . esc_html__( 'More than one contact matches this address. Choose who this conversation belongs to. Nothing is selected until you pick.', 'mankai-crm' ) . '</p>';
	if ( ! $candidates ) {
		echo '<p class="cp-conv-workspace__identity-empty">' . esc_html__( 'No candidate contacts are on file for this address.', 'mankai-crm' ) . '</p>';
		echo '</section>';
		return;
	}
	echo '<form method="post" action="' . esc_url( $thread_url ) . '" class="cp-conv-workspace__identity-form">';
	if ( function_exists( 'wp_nonce_field' ) ) {
		wp_nonce_field( 'mankai_conv_staff_thread_' . absint( $conversation_id ) );
	}
	echo '<input type="hidden" name="cp_conv_staff_action" value="resolve_identity" />';
	echo '<ul class="cp-conv-workspace__candidates">';
	foreach ( $candidates as $candidate ) {
		$id = absint( $candidate['id'] ?? 0 );
		echo '<li><label class="cp-conv-workspace__candidate">';
		echo '<input type="radio" name="cp_conv_contact_id" value="' . esc_attr( (string) $id ) . '" required />';
		echo '<span>' . esc_html( (string) ( $candidate['name'] ?? '' ) ) . '</span>';
		echo '</label></li>';
	}
	echo '</ul>';
	echo '<button type="submit" class="crm-btn crm-btn--primary crm-btn--sm">' . esc_html__( 'Link this contact', 'mankai-crm' ) . '</button>';
	echo '</form></section>';
}

/**
 * Two-state composer. Note mode changes chrome; one Send button.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $thread_url      Form action.
 * @param string $contact_name    Optional contact label for the placeholder.
 * @param bool   $allow_attachments Whether to show the attach-files control.
 * @param int    $session_id        Optional session the composer is bound to.
 * @return void
 */
function mankai_conv_staff_workspace_echo_composer( $conversation_id, $thread_url, $contact_name = '', $allow_attachments = true, $session_id = 0 ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		$session_id = mankai_request_get_int( 'cp_session_id' );
	}
	$templates = function_exists( 'mankai_conv_quick_response_templates' ) ? mankai_conv_quick_response_templates() : array();
	// Tasks (sign, pay, upload...) and their reminders act on a client's portal
	// account, so they only exist for someone who has one.
	$conversation_row = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( absint( $conversation_id ) ) : null;
	$can_add_tasks    = is_array( $conversation_row )
		&& function_exists( 'mankai_conv_conversation_has_client_account' )
		&& mankai_conv_conversation_has_client_account( $conversation_row );
	$reply_ph         = __( 'Write a reply…', 'mankai-crm' );
	$name             = trim( (string) $contact_name );
	if ( '' !== $name ) {
		$reply_ph = sprintf(
			/* translators: %s: contact name */
			__( 'Message %s…', 'mankai-crm' ),
			$name
		);
	}
	$note_ph = __( 'Write an internal note…', 'mankai-crm' );
	$accept  = '';
	if ( $allow_attachments ) {
		$accept = function_exists( 'mankai_conv_attachment_accept_attr' ) ? mankai_conv_attachment_accept_attr() : '.jpg,.jpeg,.png,.pdf';
	}

	echo '<div class="composer-wrap">';
	echo '<form class="composer cp-conv-reply is-reply" id="cp-conv-reply" action="' . esc_url( $thread_url ) . '" method="post" data-composer-mode="message">';
	echo '<div class="composer__drop" data-cp-conv-drop="1">';
	echo '<div class="composer__modes" role="tablist" aria-label="' . esc_attr__( 'Composer mode', 'mankai-crm' ) . '">';
	echo '<button type="button" class="composer__mode is-active" data-composer-mode="message" aria-pressed="true">' . esc_html__( 'Reply', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="composer__mode" data-composer-mode="note" aria-pressed="false">' . esc_html__( 'Internal note', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '<label class="screen-reader-text" for="cp-conv-reply-body">' . esc_html__( 'Message', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-conv-reply-body" name="body_text" class="cp-conv-reply__input composer__input" rows="2" placeholder="' . esc_attr( $reply_ph ) . '" data-placeholder-reply="' . esc_attr( $reply_ph ) . '" data-placeholder-note="' . esc_attr( $note_ph ) . '"></textarea>';
	echo '<p class="composer__notehint">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="4.5" y="10" width="15" height="10" rx="2"/><path d="M8 10V7.5a4 4 0 0 1 8 0V10"/></svg>';
	echo esc_html__( 'Notes never reach the client. They stay with your team.', 'mankai-crm' );
	echo '</p>';
	if ( $allow_attachments ) {
		echo '<input id="cp-conv-reply-files" class="cp-conv-reply__file" type="file" name="attachments[]" multiple accept="' . esc_attr( $accept ) . '" />';
	}
	echo '<ul class="cp-conv-reply__pending" data-cp-conv-pending="1" hidden></ul>';
	echo '<div class="composer__bar">';
	if ( $allow_attachments ) {
		echo '<label class="composer__tool composer__tool--icon" for="cp-conv-reply-files" title="' . esc_attr__( 'Attach files', 'mankai-crm' ) . '">';
		echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="m20 11.5-7.8 7.8a5 5 0 0 1-7-7l8.2-8.2a3.3 3.3 0 0 1 4.7 4.7l-8.2 8.1a1.7 1.7 0 0 1-2.4-2.4l7.6-7.5"/></svg>';
		echo '<span class="screen-reader-text">' . esc_html__( 'Attach files', 'mankai-crm' ) . '</span>';
		echo '</label>';
	}
	if ( $templates ) {
		echo '<div class="composer__qr-wrap">';
		echo '<button type="button" class="composer__tool" data-cp-conv-qr-toggle="1" aria-expanded="false" aria-haspopup="listbox" aria-label="' . esc_attr__( 'Quick response', 'mankai-crm' ) . '">';
		echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M13 2.5 4.5 13.5H11l-1 8 9-11.5h-6.5l.5-7.5Z"/></svg>';
		echo '<span>' . esc_html__( 'Quick response', 'mankai-crm' ) . '</span>';
		echo '</button>';
		echo '<div class="composer__qr-menu" data-cp-conv-qr-menu="1" role="listbox" hidden>';
		foreach ( $templates as $tpl ) {
			if ( ! is_array( $tpl ) || '' === (string) ( $tpl['id'] ?? '' ) ) {
				continue;
			}
			echo '<button type="button" class="composer__qr-item" role="option" data-cp-conv-qr="' . esc_attr( (string) $tpl['id'] ) . '">' . esc_html( (string) ( $tpl['title'] ?? $tpl['id'] ) ) . '</button>';
		}
		echo '</div></div>';
	}
	if ( $can_add_tasks ) {
		echo '<button type="button" class="composer__tool" data-cp-conv-add-action="1" aria-label="' . esc_attr__( 'Add task', 'mankai-crm' ) . '">';
		echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3.5" y="5.5" width="17" height="13" rx="2.5"/><path d="M12 9v6M9 12h6"/></svg>';
		echo '<span>' . esc_html__( 'Add task', 'mankai-crm' ) . '</span>';
		echo '</button>';
		// No Nudge here: reminders live on each open task card ("Send reminder"),
		// where it is clear which task the client is being reminded about.
	}
	echo '<button type="submit" class="composer__send" data-cp-conv-kind="message" aria-label="' . esc_attr__( 'Send reply', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M12 19V5.5"/><path d="m5.5 11.5 6.5-6 6.5 6"/></svg>';
	echo '</button>';
	echo '</div></div>';
	echo '<p class="cp-conv-reply__error" id="cp-conv-reply-error" hidden></p>';
	echo '<input type="hidden" name="conversation_id" value="' . esc_attr( (string) $conversation_id ) . '" />';
	$csrf = function_exists( 'mankai_conv_csrf_token' ) ? mankai_conv_csrf_token( $conversation_id ) : '';
	if ( '' !== $csrf ) {
		echo '<input type="hidden" name="csrf" value="' . esc_attr( $csrf ) . '" />';
	}
	echo '</form>';
	if ( $can_add_tasks ) {
		mankai_conv_staff_workspace_echo_card_composer( $conversation_id, $session_id );
	}
	echo '</div>';
}

/**
 * Add Action composer. Session view binds the current session; inbox still picks an object.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $session_id      Optional session the composer is bound to.
 * @return void
 */
function mankai_conv_staff_workspace_echo_card_composer( $conversation_id, $session_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$session_id      = absint( $session_id );
	$session_mode    = $session_id > 0;
	$actions         = mankai_conv_staff_card_composer_actions( $conversation_id, $session_id, $session_mode );

	$modal_class = 'cp-conv-card-modal';
	if ( $session_mode ) {
		$modal_class .= ' cp-conv-card-modal--session';
	}
	echo '<div class="' . esc_attr( $modal_class ) . ' cp-shell-overlay cp-shell-overlay--page" data-cp-conv-card-composer hidden';
	if ( $session_id ) {
		echo ' data-cp-card-session="' . esc_attr( (string) $session_id ) . '"';
	}
	echo '>';
	echo '<div class="cp-conv-card-modal__card cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-conv-card-modal-title">';
	echo '<div class="cp-shell-popup__header">';
	echo '<h3 class="cp-shell-popup__title" id="cp-conv-card-modal-title">' . esc_html__( 'Add a task', 'mankai-crm' ) . '</h3>';
	if ( ! empty( $actions ) ) {
		echo '<p class="cp-shell-popup__lede">' . esc_html( $session_mode ? __( 'One thing at a time. Pick the action first.', 'mankai-crm' ) : __( 'Send the client a card with one clear thing to do.', 'mankai-crm' ) ) . '</p>';
	}
	echo '<button type="button" class="cp-shell-popup__close" data-cp-card-cancel aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	echo '</div>';
	echo '<div class="cp-shell-popup__body">';

	if ( empty( $actions ) ) {
		mankai_conv_staff_card_composer_echo_empty( $session_mode );
		return;
	}

	echo '<div class="cp-conv-card-modal__body" data-cp-card-steps data-step="1">';
	mankai_conv_staff_card_composer_echo_step_choose( $actions );
	mankai_conv_staff_card_composer_echo_step_object( $session_mode );
	mankai_conv_staff_card_composer_echo_step_note();
	echo '</div>';
	echo '</div>';

	mankai_conv_staff_workspace_echo_card_composer_footer();
	echo '</div></div>';
}

/**
 * The Add a task dialog's foot: the line that says what is happening, the sign-in note, and the footer bar with
 * Cancel on the left and Continue (a next step, blue) or Send task (green) on the right.
 *
 * @return void
 */
function mankai_conv_staff_workspace_echo_card_composer_footer() {
	echo '<p class="cp-conv-card-modal__state" data-cp-card-state hidden></p>';
	echo '<p class="cp-conv-card-modal__auth" data-cp-card-auth hidden></p>';
	$icon_next = function_exists( 'mankai_admin_portal_choice_dialog_icon' ) ? mankai_admin_portal_choice_dialog_icon( 'chevron-right' ) : '';
	$icon_send = function_exists( 'mankai_admin_portal_choice_dialog_icon' ) ? mankai_admin_portal_choice_dialog_icon( 'check' ) : '';
	echo '<div class="cp-shell-popup__footer">';
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-card-cancel>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--primary" data-cp-card-next hidden><span>' . esc_html__( 'Continue', 'mankai-crm' ) . '</span>' . wp_kses( $icon_next, mankai_conv_allowed_html() ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--success" data-cp-card-send disabled hidden>' . wp_kses( $icon_send, mankai_conv_allowed_html() ) . '<span>' . esc_html__( 'Send task', 'mankai-crm' ) . '</span></button>';
	echo '</div>';
}

/**
 * Details panel: contact card, open actions, shared files, delivery, tokens.
 *
 * @param array<string, mixed>             $conversation Conversation row.
 * @param array<int, array<string, mixed>> $participants Participants.
 * @param string                           $thread_url   POST target.
 * @param array<int, array<string, mixed>> $messages     Loaded thread messages (for shared files).
 * @return void
 */
function mankai_conv_staff_workspace_echo_drawer( array $conversation, array $participants, $thread_url, array $messages = array() ) {
	$conversation_id = absint( $conversation['id'] ?? 0 );
	$name            = function_exists( 'mankai_conv_staff_thread_contact_name' )
		? mankai_conv_staff_thread_contact_name( $conversation, $participants )
		: '';
	$emails          = mankai_conv_staff_drawer_emails( $conversation_id, $participants );
	$email           = $emails['email'];
	$submitted_email = $emails['submitted'];
	$history         = mankai_conv_staff_delivery_history( $conversation_id );

	$open_cards = array();
	if ( function_exists( 'mankai_conv_open_cards_for_contact' ) ) {
		$open_cards = mankai_conv_open_cards_for_contact( absint( $conversation['contact_id'] ?? 0 ), $conversation_id );
	}

	$files = mankai_conv_staff_drawer_files( $messages );

	$status          = sanitize_key( (string) ( $conversation['status'] ?? 'open' ) );
	$contact_id      = absint( $conversation['contact_id'] ?? 0 );
	$links           = mankai_conv_staff_drawer_client_links( $contact_id );
	$client_id       = $links['client_id'];
	$profile_url     = $links['profile_url'];
	$obligation_rows = array();
	if ( $client_id && function_exists( 'mankai_portal_obligation_client_list_for_user' ) ) {
		$obligation_rows = mankai_portal_obligation_client_list_for_user( $client_id );
	}

	echo '<aside class="cp-conv-workspace__drawer" data-cp-conv-context-drawer hidden>';
	mankai_conv_staff_drawer_echo_head();

	mankai_conv_staff_drawer_echo_contact( $name, $conversation_id, $email, $submitted_email, $profile_url );

	// Plain sentences instead of label/value rows: what is going on, and what
	// (if anything) staff should do about it.
	$story = mankai_conv_staff_drawer_story( $conversation, $participants, $email, $submitted_email, $history, $client_id, $contact_id );
	mankai_conv_staff_drawer_echo_story( $story );

	// Only worth a section when there is something in it.
	mankai_conv_staff_drawer_echo_waiting( $obligation_rows, $open_cards );

	mankai_conv_staff_drawer_echo_files( $files );

	mankai_conv_staff_drawer_echo_manage( $conversation, $conversation_id, $status, $thread_url );
	echo '</aside>';
}

/**
 * The Details "What's happening" lines: who this is, whether you can reach
 * them, whose turn it is, and anything that went wrong. Sentences, not data.
 *
 * Each line is array{tone:string,html:string}. html is already escaped; the
 * only markup is <strong> around an email or name. Tones: act (needs you),
 * wait, ok, warn, info.
 *
 * @param array<string,mixed>            $conversation    Conversation row.
 * @param array<int,array<string,mixed>> $participants    Participants.
 * @param string                         $email           Confirmed contact email ('' if hidden/unknown).
 * @param string                         $submitted_email Unconfirmed email typed into the chat.
 * @param array<int,array<string,mixed>> $history         Notify events, newest first.
 * @param int                            $client_id       Linked WP user id, or 0.
 * @param int                            $contact_id      Linked contact id, or 0.
 * @return array<int,array{tone:string,html:string}>
 */
function mankai_conv_staff_drawer_story( array $conversation, array $participants, $email, $submitted_email, array $history, $client_id, $contact_id ) {
	$status   = sanitize_key( (string) ( $conversation['status'] ?? 'open' ) );
	$identity = sanitize_key( (string) ( $conversation['identity_state'] ?? '' ) );
	$is_guest = function_exists( 'mankai_conv_is_guest_chat' ) ? mankai_conv_is_guest_chat( $conversation ) : ( 0 === absint( $contact_id ) );
	$started  = mankai_conv_staff_story_ago( $conversation['created_at'] ?? '' );

	return array_merge(
		mankai_conv_staff_story_origin( $conversation, $client_id, $is_guest, $started ),
		mankai_conv_staff_story_reach( $identity, $is_guest, $email, $submitted_email ),
		mankai_conv_staff_story_presence( $status, $participants ),
		mankai_conv_staff_story_turn( $conversation, $status ),
		mankai_conv_staff_story_alerts( $history ),
		mankai_conv_staff_story_rating( $conversation )
	);
}

/**
 * "New message" dialog: who it is for, and the first line (mankai_conv_compose_dialog_render(), staff-compose.php).
 *
 * @return void
 */
function mankai_conv_staff_workspace_echo_compose_overlay() {
	mankai_conv_compose_dialog_render();
}

/**
 * Register workspace REST routes. Lives here so rest.php stays untouched.
 *
 * @return void
 */
function mankai_conv_staff_workspace_rest_register() {
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/workspace',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_staff_workspace_rest_list',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/workspace-pane',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_staff_workspace_rest_pane',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
			'args'                => array(
				'id'         => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'session_id' => array(
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
				),
			),
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/quick-response',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_staff_workspace_rest_quick_response',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
			'args'                => array(
				'id' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);
}

/**
 * GET /conversations/workspace
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_staff_workspace_rest_list( $request ) {
	$params = ( is_object( $request ) && method_exists( $request, 'get_param' ) ) ? $request : null;
	$bucket = $params ? (string) $params->get_param( 'bucket' ) : '';
	$search = $params ? (string) $params->get_param( 'search' ) : '';
	$page   = $params ? absint( $params->get_param( 'page' ) ) : 1;
	$bucket = mankai_conv_staff_bucket_normalize( $bucket );
	$uid    = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$scope  = 0; // The list is the studio's, not one person's.
	$result = function_exists( 'mankai_conv_staff_query_list' )
		// Same rule as the page render: a search looks through every chat.
		? mankai_conv_staff_query_list(
			'',
			$search,
			$page ? $page : 1,
			30,
			$uid,
			array(
				'bucket'        => '' !== $search ? 'all' : $bucket,
				'scope_user_id' => $scope,
			)
		)
		: array(
			'rows'  => array(),
			'total' => 0,
		);
	$rows = isset( $result['rows'] ) && is_array( $result['rows'] ) ? $result['rows'] : array();

	$pins        = function_exists( 'mankai_conv_pins_get' ) ? mankai_conv_pins_get( $uid ) : array();
	$pinned_rows = ( $page < 2 ) ? mankai_conv_staff_workspace_pinned_rows( $pins, $search, $uid, $scope ) : array();
	if ( $pinned_rows ) {
		$pinned_ids = array();
		foreach ( $pinned_rows as $prow ) {
			$pinned_ids[] = absint( $prow['id'] ?? 0 );
		}
		$rows = array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $pinned_ids ) {
					return ! in_array( absint( $row['id'] ?? 0 ), $pinned_ids, true );
				}
			)
		);
	}
	$html = mankai_conv_staff_workspace_rows_html( $rows, $pinned_rows, $pins, 0, $bucket, $search );
	return new WP_REST_Response(
		array(
			'bucket' => $bucket,
			'counts' => mankai_conv_staff_bucket_counts( $scope ),
			'total'  => absint( $result['total'] ?? 0 ),
			'html'   => $html,
		),
		200
	);
}

/**
 * GET /conversations/{id}/workspace-pane
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_staff_workspace_rest_pane( $request ) {
	$id = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	if ( ! $id || ! function_exists( 'mankai_conv_get' ) || ! mankai_conv_get( $id ) ) {
		return new WP_REST_Response( array( 'code' => 'not_found' ), 404 );
	}
	$session_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'session_id' ) ) : 0;
	if ( $session_id > 0 ) {
		$_GET['cp_session_id'] = $session_id;
	}
	ob_start();
	mankai_conv_staff_workspace_echo_pane( $id );
	$html = (string) ob_get_clean();
	return new WP_REST_Response(
		array(
			'id'   => $id,
			'csrf' => function_exists( 'mankai_conv_csrf_token' ) ? mankai_conv_csrf_token( $id ) : '',
			'url'  => function_exists( 'mankai_conv_staff_thread_url' ) ? mankai_conv_staff_thread_url( $id ) : '',
			'html' => $html,
		),
		200
	);
}

/**
 * POST /conversations/{id}/quick-response
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_staff_workspace_rest_quick_response( $request ) {
	$id  = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	$tpl = '';
	if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
		$tpl = sanitize_text_field( (string) $request->get_param( 'template' ) );
	}
	$preview = function_exists( 'mankai_conv_quick_response_preview' )
		? mankai_conv_quick_response_preview( $tpl, $id )
		: array(
			'ok'         => false,
			'body'       => '',
			'unresolved' => true,
		);
	return new WP_REST_Response( $preview, ! empty( $preview['ok'] ) || '' !== (string) ( $preview['body'] ?? '' ) ? 200 : 400 );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'rest_api_init', 'mankai_conv_staff_workspace_rest_register' );
}
