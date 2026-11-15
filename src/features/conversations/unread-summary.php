<?php
/**
 * Staff unread summary: cheap global poll payload and listener enqueue.
 *
 * No emails, contact IDs, or token material, and no message bodies except one case:
 * a poll that sends `since` also gets the first words of each message newer than
 * that cursor, so the new-message card can show them (see
 * mankai_conv_unread_summary_attach_previews()). Counts are always scoped to the calling
 * staff member's participant rows — never the any-staff aggregate
 * (`mankai_conv_unread_count( 0 )`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Bounded unread rows plus a cursor for one staff user.
 *
 * `cursor` is the highest client message id this staff member can see. Every row carries
 * `newest_message_id`, the id of that conversation's newest unread client message, in the
 * same id space: a row whose id is above the cursor an earlier poll returned got a message
 * since that poll, and only such a row deserves a new-message card.
 *
 * @param int $staff_user_id Staff WP user ID. Must be non-zero.
 * @return array{total:int,conversations:array<int,array<string,mixed>>,cursor:int}
 */
function mankai_conv_unread_summary_for_staff( $staff_user_id ) {
	$empty = array(
		'total'         => 0,
		'conversations' => array(),
		'cursor'        => 0,
	);

	$staff_user_id = absint( $staff_user_id );
	// The `mankai_conv_pre_unread_summary` filter may give the summary in place of the query (test suite only: MANKAI_PHPUNIT_SEAMS).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_unread_summary', null, $staff_user_id ) : null;
	if ( is_array( $pre ) ) {
		return $pre;
	}
	if ( ! $staff_user_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return $empty;
	}

	$total = function_exists( 'mankai_conv_unread_count_cached' )
		? (int) mankai_conv_unread_count_cached( $staff_user_id )
		: 0;

	global $wpdb;
	$msgs  = mankai_conv_messages_table();
	$parts = mankai_conv_participants_table();
	$convs = mankai_conv_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$cursor = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT MAX(m.id) FROM {$msgs} m
			 INNER JOIN {$convs} c ON c.id = m.conversation_id
			   AND c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL
			 INNER JOIN {$parts} p ON p.conversation_id = m.conversation_id
			   AND p.party_type = 'staff' AND p.revoked_at IS NULL AND p.user_id = %d
			 WHERE m.author_type = 'client' AND m.deleted_at IS NULL",
			$staff_user_id
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT c.id, COUNT(m.id) AS unread, MAX(m.id) AS newest_message_id, c.last_message_at, c.subject
			 FROM {$convs} c
			 INNER JOIN {$parts} p ON p.conversation_id = c.id
			   AND p.party_type = 'staff' AND p.revoked_at IS NULL AND p.user_id = %d
			 INNER JOIN {$msgs} m ON m.conversation_id = c.id
			   AND m.author_type = 'client' AND m.deleted_at IS NULL AND m.seq > p.last_read_seq
			 WHERE c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL
			 GROUP BY c.id, c.last_message_at, c.subject
			 ORDER BY c.last_message_at DESC, c.id DESC
			 LIMIT 20",
			$staff_user_id
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		$rows = array();
	}

	$ids = array();
	foreach ( $rows as $row ) {
		$cid = absint( $row['id'] ?? 0 );
		if ( $cid ) {
			$ids[] = $cid;
		}
	}
	$labels = $ids ? mankai_conv_unread_summary_labels( $ids ) : array();

	$conversations = array();
	foreach ( $rows as $row ) {
		$cid = absint( $row['id'] ?? 0 );
		if ( ! $cid ) {
			continue;
		}
		$conversations[] = array(
			'id'                => $cid,
			'unread'            => absint( $row['unread'] ?? 0 ),
			'label'             => (string) ( $labels[ $cid ] ?? mankai_conv_unread_summary_fallback_label( $row ) ),
			'last_at'           => mankai_conv_unread_summary_iso8601( (string) ( $row['last_message_at'] ?? '' ) ),
			'newest_message_id' => absint( $row['newest_message_id'] ?? 0 ),
		);
	}

	// A message that lands between the two queries must not sit above the cursor, or the next poll would announce it again.
	$cursor = max( array_merge( array( $cursor ), array_column( $conversations, 'newest_message_id' ) ) );

	return array(
		'total'         => $total,
		'conversations' => $conversations,
		'cursor'        => $cursor,
	);
}

/**
 * Display names the caller is already authorized to see. Never emails.
 *
 * @param int[] $conversation_ids Conversation IDs.
 * @return array<int,string>
 */
function mankai_conv_unread_summary_labels( array $conversation_ids ) {
	global $wpdb;

	$conversation_ids = array_values( array_unique( array_filter( array_map( 'absint', $conversation_ids ) ) ) );
	if ( ! $conversation_ids ) {
		return array();
	}

	$parts = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$prows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT conversation_id, display_name FROM {$parts}
			 WHERE conversation_id IN (" . implode( ',', array_fill( 0, count( $conversation_ids ), '%d' ) ) . ") AND party_type = 'client' AND revoked_at IS NULL
			 ORDER BY id ASC",
			$conversation_ids
		),
		ARRAY_A
	);

	$out = array();
	foreach ( (array) $prows as $prow ) {
		$cid = absint( $prow['conversation_id'] ?? 0 );
		if ( ! $cid || isset( $out[ $cid ] ) ) {
			continue;
		}
		$name = sanitize_text_field( (string) ( $prow['display_name'] ?? '' ) );
		if ( '' !== $name ) {
			$out[ $cid ] = $name;
		}
	}

	if ( function_exists( 'mankai_contacts_table' ) && function_exists( 'mankai_contact_schema_ready' ) && mankai_contact_schema_ready() ) {
		$convs    = mankai_conv_table();
		$contacts = mankai_contacts_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$crows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, ct.display_name
				 FROM {$convs} c
				 INNER JOIN {$contacts} ct ON ct.id = c.contact_id
				 WHERE c.id IN (" . implode( ',', array_fill( 0, count( $conversation_ids ), '%d' ) ) . ") AND c.contact_id > 0 AND ct.display_name <> ''",
				$conversation_ids
			),
			ARRAY_A
		);
		foreach ( (array) $crows as $crow ) {
			$cid  = absint( $crow['id'] ?? 0 );
			$name = sanitize_text_field( (string) ( $crow['display_name'] ?? '' ) );
			if ( $cid && '' !== $name ) {
				$out[ $cid ] = $name;
			}
		}
	}

	return $out;
}

/**
 * The first words of each given client message, for the card that announces it.
 *
 * One query for all of them, by primary key. The ids come from the rows the summary just built
 * (unread client messages of conversations this staff member is on); the query still refuses
 * anything that is not a live client message.
 *
 * @param int[] $message_ids Message IDs.
 * @return array<int,string> Message ID => one-line preview; empty when the message has no text.
 */
function mankai_conv_unread_summary_previews( array $message_ids ) {
	global $wpdb;

	$message_ids = array_values( array_unique( array_filter( array_map( 'absint', $message_ids ) ) ) );
	if ( ! $message_ids || ! function_exists( 'mankai_conv_format_preview_text' ) ) {
		return array();
	}

	$msgs = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, body_text FROM {$msgs}
			 WHERE id IN (" . implode( ',', array_fill( 0, count( $message_ids ), '%d' ) ) . ") AND author_type = 'client' AND deleted_at IS NULL",
			$message_ids
		),
		ARRAY_A
	);

	$out = array();
	foreach ( (array) $rows as $row ) {
		$mid = absint( $row['id'] ?? 0 );
		if ( $mid ) {
			$out[ $mid ] = mankai_conv_format_preview_text( (string) ( $row['body_text'] ?? '' ), 80 );
		}
	}
	return $out;
}

/**
 * Give each row whose newest message is above `$since` the first words of that message.
 *
 * Every other row gets an empty preview, so the routine poll never carries a body.
 *
 * @param array<int,array<string,mixed>> $rows  Rows with `newest_message_id`.
 * @param int                            $since The cursor the caller saw on its previous poll.
 * @return array<int,array<string,mixed>>
 */
function mankai_conv_unread_summary_attach_previews( array $rows, $since ) {
	$since = absint( $since );
	$ids   = array();
	foreach ( $rows as $row ) {
		if ( (int) ( $row['newest_message_id'] ?? 0 ) > $since ) {
			$ids[] = (int) $row['newest_message_id'];
		}
	}

	$previews = $ids ? mankai_conv_unread_summary_previews( $ids ) : array();
	foreach ( $rows as $i => $row ) {
		$mid                   = (int) ( $row['newest_message_id'] ?? 0 );
		$rows[ $i ]['preview'] = isset( $previews[ $mid ] ) ? sanitize_text_field( $previews[ $mid ] ) : '';
	}
	return $rows;
}

/**
 * The cursor a poll says it saw last time (`since`), or null when it sends none.
 *
 * The route does not declare the parameter (rest.php is over its size limit), so it is cleaned here.
 *
 * @param mixed $request Request.
 * @return int|null
 */
function mankai_conv_unread_summary_since( $request ) {
	if ( ! is_object( $request ) || ! method_exists( $request, 'get_param' ) ) {
		return null;
	}
	$since = $request->get_param( 'since' );
	return ( null === $since || '' === $since ) ? null : absint( $since );
}

/**
 * Last-resort label that is still not an email or body.
 *
 * @param array<string,mixed> $row Summary row.
 * @return string
 */
function mankai_conv_unread_summary_fallback_label( array $row ) {
	$subject = sanitize_text_field( (string) ( $row['subject'] ?? '' ) );
	if ( '' !== $subject ) {
		return $subject;
	}
	return __( 'Conversation', 'mankai-crm' );
}

/**
 * UTC datetime to ISO-8601 Z.
 *
 * @param string $utc MySQL UTC datetime.
 * @return string
 */
function mankai_conv_unread_summary_iso8601( $utc ) {
	$utc = trim( (string) $utc );
	if ( '' === $utc ) {
		return '';
	}
	$ts = strtotime( $utc . ' UTC' );
	if ( ! $ts ) {
		return '';
	}
	return gmdate( 'Y-m-d\TH:i:s\Z', $ts );
}

/**
 * Nav badge markup with a stable class JS can update.
 *
 * @param int $unread The number to show: conversations that need a reply (mankai_conv_staff_needs_reply_count()).
 * @return string HTML.
 */
function mankai_conv_staff_unread_badge_html( $unread ) {
	$unread = absint( $unread );
	$style  = 'background:#dc2626;color:#fff;font-size:10px;padding:1px 6px;border-radius:99px;margin-left:4px;font-weight:700;';
	if ( $unread < 1 ) {
		$style .= 'display:none;';
	}
	return '<span class="cp-conv-unread-badge" style="' . esc_attr( $style ) . '">' . (string) $unread . '</span>';
}

/**
 * Staff-only permission for the global summary route.
 *
 * @return true|WP_Error
 */
function mankai_conv_rest_staff_permission() {
	if ( function_exists( 'mankai_conv_rest_is_staff' ) && mankai_conv_rest_is_staff() ) {
		return true;
	}
	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( $uid > 0 ) {
		return new WP_Error(
			'cp_conv_rest_forbidden',
			__( 'You are not allowed to view conversations.', 'mankai-crm' ),
			array( 'status' => 403 )
		);
	}
	return new WP_Error(
		'cp_conv_rest_auth',
		__( 'You are not allowed to view conversations.', 'mankai-crm' ),
		array( 'status' => 401 )
	);
}

/**
 * Rate-limit the global unread poll.
 *
 * @param int $user_id Staff user ID.
 * @return true|WP_Error
 */
function mankai_conv_rest_unread_summary_rate_limit( $user_id ) {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) || ! function_exists( 'mankai_pi_client_ip' ) ) {
		return true;
	}
	$limited = mankai_pi_rate_limit(
		'conv_unread_summary',
		array( mankai_pi_client_ip(), (string) absint( $user_id ) ),
		20,
		60
	);
	if ( is_wp_error( $limited ) ) {
		return new WP_Error(
			'cp_conv_rest_rate',
			__( 'Too many requests. Please wait a moment and try again.', 'mankai-crm' ),
			array( 'status' => 429 )
		);
	}
	return true;
}

/**
 * GET /conversations/unread-summary
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_unread_summary( $request ) {
	$staff = mankai_conv_rest_staff_permission();
	if ( is_wp_error( $staff ) ) {
		return $staff;
	}

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( ! $uid ) {
		return new WP_Error(
			'cp_conv_rest_auth',
			__( 'You are not allowed to view conversations.', 'mankai-crm' ),
			array( 'status' => 401 )
		);
	}

	$rate = mankai_conv_rest_unread_summary_rate_limit( $uid );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}

	return new WP_REST_Response( mankai_conv_unread_summary_payload( $uid, $request ), 200 );
}

/**
 * What the unread summary answers for one staff member: the badge count, the conversations with news, and the
 * cursor to carry on from. The visible-tab presence signal is written here too. Shared by GET
 * /conversations/unread-summary and the live chat poll (GET /guided/live/pending?unread=1), which asks both
 * questions in one request.
 *
 * @param int                  $uid     Staff user ID.
 * @param WP_REST_Request|null $request The request (reads visible and since).
 * @return array<string,mixed>
 */
function mankai_conv_unread_summary_payload( $uid, $request ) {
	$summary = mankai_conv_unread_summary_for_staff( $uid );
	$safe    = array();
	foreach ( (array) ( $summary['conversations'] ?? array() ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$safe[] = array(
			'id'                => absint( $row['id'] ?? 0 ),
			'unread'            => absint( $row['unread'] ?? 0 ),
			'label'             => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
			'last_at'           => sanitize_text_field( (string) ( $row['last_at'] ?? '' ) ),
			'newest_message_id' => absint( $row['newest_message_id'] ?? 0 ),
			'preview'           => '',
		);
	}

	// Only a poll that says where it left off gets the first words of what is new since then.
	$since = mankai_conv_unread_summary_since( $request );
	if ( null !== $since ) {
		$safe = mankai_conv_unread_summary_attach_previews( $safe, $since );
	}

	// Presence signal: only a visible, successful poll writes it.
	$visible = is_object( $request ) && method_exists( $request, 'get_param' )
		? absint( $request->get_param( 'visible' ) )
		: 0;
	if ( $visible && function_exists( 'mankai_conv_staff_mark_seen' ) ) {
		mankai_conv_staff_mark_seen( $uid, true );
	}

	return array(
		'total'         => absint( $summary['total'] ?? 0 ),
		// What the navigation badge shows: conversations that need a reply, not unread messages.
		'needs_reply'   => function_exists( 'mankai_conv_staff_needs_reply_count' ) ? mankai_conv_staff_needs_reply_count() : 0,
		'conversations' => $safe,
		'cursor'        => absint( $summary['cursor'] ?? 0 ),
	);
}

/**
 * The unread summary a CRM page prints as the listener's first answer, or null for someone the summary route would
 * refuse (the same permission check as GET /conversations/unread-summary).
 *
 * It is the route's own answer (mankai_conv_unread_summary_payload()) without a cursor to compare with, as a first
 * poll is. Loading the page counts as a visible poll: the person is marked as present, unless the browser is only
 * prerendering the page.
 *
 * @return array<string,mixed>|null
 */
function mankai_conv_listener_initial_summary() {
	if ( is_wp_error( mankai_conv_rest_staff_permission() ) ) {
		return null;
	}
	$uid = absint( get_current_user_id() );
	if ( ! $uid ) {
		return null;
	}
	// The listener is enqueued twice on a CRM page (the shell's assets, then this file's own hook): built once.
	static $built = array();
	if ( isset( $built[ $uid ] ) ) {
		return $built[ $uid ];
	}
	$summary = mankai_conv_unread_summary_payload( $uid, null );
	// The server cannot tell a page opened in a background tab from one in front, so such a page counts as
	// present for the mark's lifetime (under a minute); the first visible poll took that for granted too.
	$purpose = isset( $_SERVER['HTTP_SEC_PURPOSE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_PURPOSE'] ) ) : '';
	if ( false === strpos( $purpose, 'prerender' ) && function_exists( 'mankai_conv_staff_mark_seen' ) ) {
		mankai_conv_staff_mark_seen( $uid, true );
	}
	$built[ $uid ] = $summary;
	return $summary;
}

/**
 * The words on the listener's cards. The script has no translation of its own, so they are
 * translated here and handed over with its other data.
 *
 * `moreMany` keeps its %d for the script to fill: how many conversations are folded into the
 * "more" card is only known when a poll comes back.
 *
 * @return array<string,string>
 */
function mankai_conv_listener_strings() {
	return array(
		'newMessage' => __( 'New message', 'mankai-crm' ),
		/* translators: %d: number of other conversations that got a message. */
		'moreOne'    => sprintf( _n( '+%d more new message', '+%d more new messages', 1, 'mankai-crm' ), 1 ),
		/* translators: %d: number of other conversations that got a message. */
		'moreMany'   => _n( '+%d more new message', '+%d more new messages', 2, 'mankai-crm' ),
	);
}

/**
 * Enqueue the global staff listener on CRM surfaces.
 *
 * Skips the open-thread poller. Two pollers on one page is a bug.
 *
 * @return void
 */
function mankai_conv_enqueue_staff_listener() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	// CRM screens only. MANKAI_ADMIN_PORTAL_ACTIVE says nothing here: it is defined on every request (audit A2-12).
	if ( ! function_exists( 'mankai_admin_portal_is_plugin_screen' ) || ! mankai_admin_portal_is_plugin_screen() ) {
		return;
	}
	if ( function_exists( 'wp_script_is' ) && wp_script_is( 'mankai-conversation-poll', 'enqueued' ) ) {
		return;
	}
	if ( ! ( function_exists( 'mankai_conv_rest_is_staff' ) ? mankai_conv_rest_is_staff() : mankai_conv_user_is_staff() ) ) {
		return;
	}

	$rel = 'assets/js/cp-conv-listener.js';
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$ver = mankai_portal_get_asset_version( $rel, $ver );
	}

	$css_rel = 'assets/css/cp-conv-listener.css';
	if ( defined( 'MANKAI_PORTAL_DIR' ) && file_exists( trailingslashit( MANKAI_PORTAL_DIR ) . $css_rel ) ) {
		wp_enqueue_style(
			'mankai-conv-listener',
			plugins_url( $css_rel, MANKAI_PORTAL_FILE ),
			array(),
			$ver
		);
	}

	wp_enqueue_script(
		'mankai-conv-listener',
		plugins_url( $rel, MANKAI_PORTAL_FILE ),
		array(),
		$ver,
		true
	);

	$uid      = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	$list_url = function_exists( 'mankai_conv_staff_thread_url' ) ? mankai_conv_staff_thread_url( 0 ) : '';
	$tpl_url  = function_exists( 'mankai_conv_staff_thread_url' ) ? mankai_conv_staff_thread_url( 999001 ) : '';
	$tpl_url  = str_replace( '999001', '%d', $tpl_url );

	$config = array(
		'restRoot'  => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'mankai-crm/v1/' ) ) : '',
		'nonce'     => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
		'listUrl'   => esc_url_raw( $list_url ),
		'threadUrl' => esc_url_raw( $tpl_url ),
		'sound'     => ! empty( $settings['notification_sound'] ),
		'userId'    => $uid,
		'text'      => mankai_conv_listener_strings(),
	);
	// The first answer rides with the page, so the listener does not ask for it at load.
	$initial = mankai_conv_listener_initial_summary();
	if ( null !== $initial ) {
		$config['initialSummary'] = $initial;
	}
	wp_localize_script( 'mankai-conv-listener', 'mankaiConvListener', $config );
}

/**
 * Hook the listener into both staff shells.
 *
 * @return void
 */
function mankai_conv_register_staff_listener_enqueue() {
	if ( ! function_exists( 'add_action' ) ) {
		return;
	}
	add_action( 'wp_enqueue_scripts', 'mankai_conv_enqueue_staff_listener', 30 );
	add_action( 'admin_enqueue_scripts', 'mankai_conv_enqueue_staff_listener', 30 );
}
if ( function_exists( 'add_action' ) ) {
	mankai_conv_register_staff_listener_enqueue();
}
