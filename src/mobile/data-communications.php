<?php
/**
 * The phone Messages page's data: compose, a conversation's thread, and the list of conversations.
 *
 * Moved out of renderers.php (sweep 5, 2026-10) so each phone data builder there stays under 100 lines; the code is
 * the same code, in the same order.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// How many messages the phone thread shows when it opens, and how many each "Load older messages" adds.
if ( ! defined( 'MANKAI_MOBILE_THREAD_PAGE' ) ) {
	define( 'MANKAI_MOBILE_THREAD_PAGE', 50 );
}

/**
 * Builds the Compose screen's data.
 *
 * @param string $mobile_hub    The Messages page's phone address.
 * @param string $ajax_url      The admin-ajax address.
 * @param string $compose_nonce Nonce for composing.
 * @return array<string, mixed>
 */
function mankai_mobile_communications_compose_data( $mobile_hub, $ajax_url, $compose_nonce ) {
	$prefill_to      = mankai_request_get_email( 'cp_compose_to' );
	$prefill_subject = mankai_request_get_text( 'cp_compose_subject' );
	$prefill_entity  = mankai_request_get_int( 'cp_compose_entity' );

	return array(
		'view'            => 'compose',
		'route_slug'      => 'communications',
		'title'           => __( 'Compose', 'mankai-crm' ),
		'ajax_url'        => $ajax_url,
		'compose_nonce'   => $compose_nonce,
		'prefill_to'      => $prefill_to,
		'prefill_subject' => $prefill_subject,
		'prefill_entity'  => $prefill_entity,
		'list_back_url'   => $mobile_hub,
		'full_page'       => true,
	);
}

/**
 * Builds a conversation's thread screen data, or the marker for a conversation that is gone.
 *
 * @param int    $eid            Conversation ID.
 * @param string $mobile_hub     The Messages page's phone address.
 * @param string $ajax_url       The admin-ajax address.
 * @param string $pipeline_nonce Nonce for replying.
 * @return array<string, mixed>
 */
function mankai_mobile_communications_conversation_data( $eid, $mobile_hub, $ajax_url, $pipeline_nonce ) {
	if ( function_exists( 'mankai_conv_staff_handle_thread_actions' ) ) {
		mankai_conv_staff_handle_thread_actions( $eid );
	}

	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $eid ) : null;
	if ( ! $conversation ) {
		return array(
			'view'           => 'conversation',
			'route_slug'     => 'communications',
			'missing_thread' => true,
		);
	}

	$thread   = mankai_mobile_communications_thread_messages( $eid );
	$msgs     = $thread['messages'];
	$has_more = $thread['has_more'];

	$contact       = function_exists( 'mankai_contact_get' ) ? mankai_contact_get( (int) ( $conversation['contact_id'] ?? 0 ) ) : null;
	$contact_name  = is_array( $contact ) ? (string) ( $contact['display_name'] ?? '' ) : '';
	$contact_email = is_array( $contact ) ? (string) ( $contact['primary_email'] ?? '' ) : '';
	if ( '' === $contact_name ) {
		$contact_name = mankai_mobile_communications_given_name( $eid, (string) ( $conversation['subject'] ?? '' ) );
	}

	if ( function_exists( 'mankai_conv_staff_ensure_self_participant' ) ) {
		mankai_conv_staff_ensure_self_participant( $eid );
	}

	$conv_status    = sanitize_key( (string) ( $conversation['status'] ?? 'open' ) );
	$identity_state = sanitize_key( (string) ( $conversation['identity_state'] ?? '' ) );

	// The person at the top of the thread opens their client page, or their lead page when they have no
	// account; a sender who is no known contact has no page.
	$contact_id  = absint( $conversation['contact_id'] ?? 0 );
	$client_uid  = is_array( $contact ) ? absint( $contact['user_id'] ?? $contact['wp_user_id'] ?? 0 ) : 0;
	$lead_id     = is_array( $contact ) ? absint( $contact['lead_id'] ?? 0 ) : 0;
	$profile_url = function_exists( 'mankai_mobile_people_url' ) ? mankai_mobile_people_url( $client_uid, $lead_id ) : '';

	$avatar_row = mankai_mobile_inbox_thread_row_avatar( $contact_name, $contact_email );

	$most_recent_thread_id = $eid;
	$bucket_back           = function_exists( 'mankai_mobile_communications_bucket' ) ? mankai_mobile_communications_bucket() : 'needs_reply';
	$list_back             = add_query_arg(
		array(
			'cp_surface' => 'mobile',
			'bucket'     => $bucket_back,
		),
		$mobile_hub
	);

	$quick_emails = mankai_mobile_communications_quick_emails();

	// The tokens the desktop fills for this conversation ({client_name}, {thread_subject}, ...), for quick emails.
	$merge_ctx = function_exists( 'mankai_conv_quick_response_context_for_conversation' ) ? mankai_conv_quick_response_context_for_conversation( $eid ) : array();

	return array(
		'view'              => 'conversation',
		'route_slug'        => 'communications',
		'conversation_id'   => $eid,
		'thread_id'         => $most_recent_thread_id,
		'contact_name'      => $contact_name,
		'contact_email'     => $contact_email,
		'contact_id'        => $contact_id,
		'client_user_id'    => $client_uid,
		'profile_url'       => $profile_url,
		'conv_status'       => $conv_status,
		'identity_state'    => $identity_state,
		'avatar_url'        => (string) ( $avatar_row['avatar_url'] ?? '' ),
		'status_labels'     => function_exists( 'mankai_conv_staff_status_labels' ) ? mankai_conv_staff_status_labels() : array(),
		'thread_action_url' => mankai_mobile_communications_thread_url( $eid ),
		'status_nonce'      => wp_create_nonce( 'mankai_conv_staff_thread_' . $eid ),
		'rest_root'         => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'mankai-crm/v1/' ) ) : '',
		'rest_nonce'        => wp_create_nonce( 'wp_rest' ),
		'csrf_token'        => function_exists( 'mankai_conv_csrf_token' ) ? mankai_conv_csrf_token( $eid ) : '',
		'messages'          => $msgs,
		'has_more_messages' => $has_more,
		'list_back_url'     => $list_back,
		'ajax_url'          => $ajax_url,
		'reply_nonce'       => $pipeline_nonce,
		'quick_emails'      => $quick_emails,
		'merge_context'     => $merge_ctx,
		'reply_label'       => mankai_mobile_communications_reply_label( $conversation, $contact_email ),
	);
}

/**
 * The name a person gave on their side of the conversation (a website chat visitor gives one before a live chat), the
 * way the desktop thread's header reads it (mankai_conv_staff_thread_contact_name()); the subject when nobody gave one.
 *
 * @param int    $eid     Conversation ID.
 * @param string $subject The conversation's subject.
 * @return string '' when there is neither, which the thread shows as Unknown sender.
 */
function mankai_mobile_communications_given_name( $eid, $subject ) {
	foreach ( function_exists( 'mankai_conv_get_participants' ) ? (array) mankai_conv_get_participants( $eid, 'client' ) : array() as $part ) {
		$name = is_array( $part ) ? sanitize_text_field( (string) ( $part['display_name'] ?? '' ) ) : '';
		if ( '' !== $name ) {
			return $name;
		}
	}
	return (string) $subject;
}

/**
 * The word on the reply side of the thread's Reply / Note switch. On a website chat: Chat while the visitor is in the
 * chat right now (seen within the presence window the desktop header's dot uses), or when there is no address to email
 * at all (a visitor who gave none), since the reply shows in their chat window. Email otherwise, as before.
 *
 * @param array  $conversation  Conversation row.
 * @param string $contact_email The contact's address, or ''.
 * @return string
 */
function mankai_mobile_communications_reply_label( array $conversation, $contact_email ) {
	if ( 'widget' !== (string) ( $conversation['origin'] ?? '' ) ) {
		return __( 'Email', 'mankai-crm' );
	}
	$parts  = function_exists( 'mankai_conv_get_participants' ) ? (array) mankai_conv_get_participants( absint( $conversation['id'] ?? 0 ), 'client' ) : array();
	$seen   = function_exists( 'mankai_conv_staff_client_last_seen' ) ? trim( (string) mankai_conv_staff_client_last_seen( $parts ) ) : '';
	$window = defined( 'MANKAI_CONV_PRESENCE_WINDOW' ) ? (int) MANKAI_CONV_PRESENCE_WINDOW : 90;
	$online = '' !== $seen && ( time() - (int) strtotime( $seen . ' UTC' ) ) <= $window;
	$email  = is_email( trim( (string) $contact_email ) );
	foreach ( $parts as $part ) {
		$email = $email || ( is_array( $part ) && is_email( (string) ( $part['contact_email'] ?? '' ) ) );
	}
	return ( $online || ! $email ) ? __( 'Chat', 'mankai-crm' ) : __( 'Email', 'mankai-crm' );
}

/**
 * Loads a conversation's newest messages for the thread screen, oldest first, and whether older ones remain
 * ("Load older messages" fetches them: mankai_mobile_ajax_older_messages()).
 *
 * @param int $eid Conversation ID.
 * @return array{messages: array<int, array<string, mixed>>, has_more: bool}
 */
function mankai_mobile_communications_thread_messages( $eid ) {
	$window = function_exists( 'mankai_conv_get_messages_window' )
		? mankai_conv_get_messages_window(
			$eid,
			array(
				'audience' => 'staff',
				'limit'    => MANKAI_MOBILE_THREAD_PAGE,
			)
		)
		: array(
			'rows'     => array(),
			'has_more' => false,
		);

	return array(
		'messages' => mankai_mobile_communications_message_records( $window['rows'] ),
		'has_more' => $window['has_more'],
	);
}

/**
 * The thread screen's rows for stored messages: what each bubble shows (who, when, the cleaned body) and its id and seq.
 *
 * @param array<int, mixed> $raw_msgs Message rows from mankai_conv_get_messages_window().
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_communications_message_records( array $raw_msgs ) {
	$msgs = array();
	foreach ( $raw_msgs as $m ) {
		if ( ! is_array( $m ) ) {
			continue;
		}
		$author_type = sanitize_key( (string) ( $m['author_type'] ?? '' ) );
		$kind        = sanitize_key( (string) ( $m['kind'] ?? '' ) );
		$dir         = ( 'client' === $author_type ) ? 'inbound' : 'outbound';
		$body_html   = (string) ( $m['body_html'] ?? '' );
		$body_text   = (string) ( $m['body_text'] ?? '' );
		$display     = $body_html ? wp_kses_post( $body_html ) : wp_kses_post( wpautop( $body_text ) );
		$created     = (string) ( $m['created_at'] ?? '' );
		$msgs[]      = array(
			'id'              => (int) ( $m['id'] ?? 0 ),
			'seq'             => absint( $m['seq'] ?? 0 ),
			'direction'       => $dir,
			'date_label'      => $created ? mankai_portal_client_date( 'long', (int) strtotime( $created . ' UTC' ) ) . ' ' . mankai_portal_client_date( 'time', (int) strtotime( $created . ' UTC' ) ) : '', // Stored in UTC: shown in the studio's time.
			'sender'          => (string) ( $m['author_label'] ?? '' ),
			'body_html'       => $display,
			'is_note'         => ( 'note' === $kind ),
			'subject_divider' => '',
		);
	}
	return $msgs;
}

/**
 * Reads the stored quick emails for the thread screen.
 *
 * @return array<int, array{id: string, title: string, body: string}>
 */
function mankai_mobile_communications_quick_emails() {
	$quick_emails = array();
	$qe_option    = defined( 'MANKAI_COMM_QE_OPTION' ) ? MANKAI_COMM_QE_OPTION : 'mankai_comm_quick_emails';
	$qe_raw       = get_option( $qe_option, array() );
	if ( is_array( $qe_raw ) ) {
		if ( function_exists( 'mankai_comm_quick_emails_follow_stock' ) ) {
			$qe_raw = mankai_comm_quick_emails_follow_stock( $qe_raw );
		}
		foreach ( $qe_raw as $qe ) {
			if ( ! is_array( $qe ) || empty( $qe['title'] ) ) {
				continue;
			}
			$quick_emails[] = array(
				'id'    => (string) ( $qe['id'] ?? '' ),
				'title' => (string) $qe['title'],
				'body'  => (string) ( $qe['body'] ?? '' ),
			);
		}
	}

	return $quick_emails;
}

/**
 * Builds the Messages list screen's data for the active bucket and page.
 *
 * @param string $mobile_hub    The Messages page's phone address.
 * @param string $ajax_url      The admin-ajax address.
 * @param string $compose_nonce Nonce for composing.
 * @return array<string, mixed>
 */
function mankai_mobile_communications_list_data( $mobile_hub, $ajax_url, $compose_nonce ) {
	$bucket   = function_exists( 'mankai_mobile_communications_bucket' ) ? mankai_mobile_communications_bucket() : 'needs_reply';
	$paged    = max( 1, mankai_request_get_int( 'cp_comm_page', 1 ) );
	$per_page = 50;

	$list        = function_exists( 'mankai_conv_staff_query_list' )
		? mankai_conv_staff_query_list(
			'',
			'',
			$paged,
			$per_page,
			get_current_user_id(),
			array( 'bucket' => $bucket )
		)
		: array(
			'rows'  => array(),
			'total' => 0,
		);
	$list_rows   = isset( $list['rows'] ) && is_array( $list['rows'] ) ? $list['rows'] : array();
	$found_posts = isset( $list['total'] ) ? (int) $list['total'] : 0;
	$max_pages   = max( 1, (int) ceil( $found_posts / $per_page ) );
	if ( $paged > $max_pages ) {
		$paged = $max_pages;
	}

	$status_labels = function_exists( 'mankai_conv_staff_status_labels' ) ? mankai_conv_staff_status_labels() : array();
	$entities      = mankai_mobile_communications_list_entities( $list_rows, $mobile_hub, $status_labels );

	$pagination = mankai_mobile_communications_list_pagination( $paged, $max_pages, $found_posts, $per_page, $bucket, $mobile_hub );

	$actions = array(
		array(
			'id'              => 'compose',
			'label'           => __( 'Compose', 'mankai-crm' ),
			'url'             => '#',
			'primary'         => true,
			'mobile_behavior' => 'sheet',
			'surface'         => array( 'bar' => true ),
		),
	);

	$unread_total = function_exists( 'mankai_conv_staff_needs_reply_count' ) ? (int) mankai_conv_staff_needs_reply_count() : 0; // The title's badge is the bottom bar's number: the Needs Reply tab's count.

	return array(
		'view'            => 'list',
		'route_slug'      => 'communications',
		'title'           => __( 'Messages', 'mankai-crm' ),
		'entities'        => $entities,
		'search_action'   => $mobile_hub,
		'bucket'          => $bucket,
		'pill_buckets'    => function_exists( 'mankai_conv_staff_workspace_buckets' ) ? mankai_conv_staff_workspace_buckets() : array(),
		'bucket_counts'   => function_exists( 'mankai_conv_staff_bucket_counts' ) ? mankai_conv_staff_bucket_counts() : array(),
		'pagination'      => $pagination,
		'actions'         => $actions,
		'ajax_url'        => $ajax_url,
		'compose_nonce'   => $compose_nonce,
		'unread_total'    => $unread_total,
		'compose_prefill' => array(
			'to'      => mankai_request_get_email( 'cp_compose_to' ),
			'subject' => mankai_request_get_text( 'cp_compose_subject' ),
		),
		'empty_message'   => ( 'needs_reply' !== $bucket && 'all' !== $bucket )
			? __( 'No conversations in this view.', 'mankai-crm' )
			: __( 'No conversations yet.', 'mankai-crm' ),
	);
}

/**
 * Shapes the conversation rows into the phone's list entities.
 *
 * @param array<int, mixed>    $list_rows     Rows from {@see mankai_conv_staff_query_list()}.
 * @param string               $mobile_hub    The Messages page's phone address.
 * @param array<string,string> $status_labels Conversation status labels.
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_communications_list_entities( $list_rows, $mobile_hub, $status_labels ) {
	$entities = array();
	foreach ( $list_rows as $c ) {
		if ( ! is_array( $c ) ) {
			continue;
		}
		$cid           = absint( $c['id'] ?? 0 );
		$contact_name  = (string) ( $c['display_name'] ?? '' );
		$contact_email = '';
		$last          = (string) ( $c['last_message_at'] ?? '' );
		$time_ago      = $last
			? mankai_portal_time_ago( (int) strtotime( $last . ' UTC' ), time() )
			: '';
		$snippet       = (string) ( $c['preview'] ?? '' );
		$conv_status   = sanitize_key( (string) ( $c['status'] ?? '' ) );
		$avatar_row    = mankai_mobile_inbox_thread_row_avatar( $contact_name, $contact_email );
		$url           = function_exists( 'mankai_mobile_communications_thread_url' )
			? mankai_mobile_communications_thread_url( $cid )
			: add_query_arg(
				array(
					'conversation' => $cid,
					'cp_surface'   => 'mobile',
				),
				$mobile_hub
			);

		$entities[] = array(
			'id'              => $cid,
			'title'           => $contact_name,
			'sender'          => $contact_name,
			'contact_email'   => $contact_email,
			'preview'         => $snippet,
			'time_ago'        => $time_ago,
			'unread'          => ! empty( $c['unread'] ),
			'url'             => $url,
			'avatar_url'      => (string) ( $avatar_row['avatar_url'] ?? '' ),
			'avatar_initials' => (string) ( $avatar_row['avatar_initials'] ?? '?' ),
			'status_label'    => isset( $status_labels[ $conv_status ] ) ? (string) $status_labels[ $conv_status ] : $conv_status,
			'thread_count'    => 1,
		);
	}

	return $entities;
}

/**
 * Builds the previous and next page links of the Messages list (empty when there is one page).
 *
 * @param int    $paged       The page being shown.
 * @param int    $max_pages   How many pages there are.
 * @param int    $found_posts How many conversations match.
 * @param int    $per_page    Conversations per page.
 * @param string $bucket      The active bucket.
 * @param string $mobile_hub  The Messages page's phone address.
 * @return array<string, mixed>
 */
function mankai_mobile_communications_list_pagination( $paged, $max_pages, $found_posts, $per_page, $bucket, $mobile_hub ) {
	$pagination = array();
	if ( $max_pages > 1 ) {
		$clean_base = remove_query_arg( array( 'cp_comm_page', 'csearch', 'filter', 'inbox' ), $mobile_hub );
		$page_args  = array(
			'cp_surface' => 'mobile',
			'bucket'     => $bucket,
		);
		$pagination = array(
			'paged'     => $paged,
			'max_pages' => $max_pages,
			'prev_url'  => $paged > 1 ? add_query_arg( array_merge( $page_args, array( 'cp_comm_page' => $paged - 1 ) ), $clean_base ) : '',
			'next_url'  => $paged < $max_pages ? add_query_arg( array_merge( $page_args, array( 'cp_comm_page' => $paged + 1 ) ), $clean_base ) : '',
			'total'     => $found_posts,
			'per_page'  => $per_page,
		);
	}

	return $pagination;
}
