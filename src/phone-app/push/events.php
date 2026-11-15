<?php
/**
 * Staff push copy for studio events.
 *
 * Each listener builds a title, a body, a private body, and a phone URL,
 * then queues one job per staff member who turned that kind on. A missing
 * record sends nothing. Nothing here throws.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register one listener per studio event.
 *
 * @return void
 */
function mankai_portal_pro_push_events_register() {
	add_action( 'mankai_conversation_client_message', 'mankai_portal_pro_push_on_client_message', 10, 3 );
	add_action( 'mankai_conv_card_completed', 'mankai_portal_pro_push_on_card_completed', 10, 2 );
	add_action( 'mankai_portal_booking_submitted', 'mankai_portal_pro_push_on_booking_submitted', 10, 3 );
	add_action( 'mankai_portal_lead_appointment_booked', 'mankai_portal_pro_push_on_lead_appointment_booked', 10, 2 );
	add_action( 'mankai_portal_session_created', 'mankai_portal_pro_push_on_session_created', 10, 2 );
	add_action( 'mankai_portal_session_rescheduled', 'mankai_portal_pro_push_on_session_rescheduled', 10, 4 );
	add_action( 'mankai_portal_session_status_changed', 'mankai_portal_pro_push_on_session_status_changed', 10, 2 );
	add_action( 'mankai_appointment_status_changed', 'mankai_portal_pro_push_on_appointment_status_changed', 10, 2 );
	add_action( 'mankai_portal_payment_recorded', 'mankai_portal_pro_push_on_payment_recorded', 10, 3 );
	add_action( 'mankai_portal_print_order_placed', 'mankai_portal_pro_push_on_print_order_placed', 10, 4 );
	add_action( 'mankai_portal_invoice_overdue', 'mankai_portal_pro_push_on_invoice_overdue', 10, 2 );
	add_action( 'mankai_portal_questionnaire_completed', 'mankai_portal_pro_push_on_questionnaire_completed', 10, 2 );
	add_action( 'mankai_portal_document_signed', 'mankai_portal_pro_push_on_document_signed', 10, 3 );
	add_action( 'mankai_quote_approved', 'mankai_portal_pro_push_on_quote_approved', 10, 2 );
	add_action( 'mankai_quote_declined', 'mankai_portal_pro_push_on_quote_declined', 10, 2 );
	add_action( 'mankai_quote_changes_requested', 'mankai_portal_pro_push_on_quote_changes_requested', 10, 2 );
	add_action( 'mankai_portal_gallery_selections_submitted', 'mankai_portal_pro_push_on_gallery_selections_submitted', 10, 2 );
	add_action( 'mankai_portal_gallery_expiring', 'mankai_portal_pro_push_on_gallery_expiring', 10, 3 );
	add_action( 'mankai_portal_contact_form_submitted', 'mankai_portal_pro_push_on_contact_form_submitted', 10, 4 );
}

/**
 * Run a listener and swallow anything it throws.
 *
 * @param callable $callback Listener body.
 * @return void
 */
function mankai_portal_pro_push_events_guard( $callback ) {
	try {
		$callback();
	} catch ( \Throwable $thrown ) {
		unset( $thrown );
	}
}

/**
 * Queue one event. Titles stop at 40 characters. Bodies stop at 120.
 *
 * @param string $event Event name.
 * @param string $title Public title.
 * @param string $body  Public body.
 * @param string $hidden Private body, with no client name.
 * @param array  $extra url, tag, urgency, ttl, delay, collapse_key, badge, recipients.
 * @return int[]
 */
function mankai_portal_pro_push_events_send( $event, $title, $body, $hidden, array $extra = array() ) {
	$quiet = isset( $extra['title_hidden'] ) ? (string) $extra['title_hidden'] : '';
	unset( $extra['title_hidden'] );
	if ( '' === $quiet || ! function_exists( 'mankai_portal_pro_push_get_prefs' ) ) {
		return mankai_portal_pro_push_events_notify( $event, $title, $body, $hidden, $extra );
	}
	$lists = mankai_portal_pro_push_events_name_lists( $extra['recipients'] ?? null );
	unset( $extra['recipients'] );
	$jobs = array();
	if ( $lists[0] ) {
		$shown               = $extra;
		$shown['recipients'] = $lists[0];
		$jobs                = array_merge( $jobs, mankai_portal_pro_push_events_notify( $event, $title, $body, $hidden, $shown ) );
	}
	if ( $lists[1] ) {
		$hidden_copy               = $extra;
		$hidden_copy['recipients'] = $lists[1];
		$jobs                      = array_merge( $jobs, mankai_portal_pro_push_events_notify( $event, $quiet, $body, $hidden, $hidden_copy ) );
	}
	return $jobs;
}

/**
 * Staff ids who show names, then staff ids who hide them.
 *
 * @param int[]|null $recipients Chosen recipients, or null for every staff member.
 * @return array{0:int[],1:int[]}
 */
function mankai_portal_pro_push_events_name_lists( $recipients ) {
	if ( is_array( $recipients ) ) {
		$ids = $recipients;
	} elseif ( function_exists( 'mankai_portal_pro_push_staff_directory' ) ) {
		$ids = mankai_portal_pro_push_staff_directory();
	} else {
		$ids = array();
	}
	$show = array();
	$hide = array();
	foreach ( $ids as $user_id ) {
		$user_id = (int) $user_id;
		$prefs   = mankai_portal_pro_push_get_prefs( $user_id );
		if ( is_array( $prefs ) && array_key_exists( 'show_names', $prefs ) && empty( $prefs['show_names'] ) ) {
			$hide[] = $user_id;
			continue;
		}
		$show[] = $user_id;
	}
	return array( $show, $hide );
}

/**
 * Queue one event for one recipient list.
 *
 * @param string $event  Event name.
 * @param string $title  Title.
 * @param string $body   Public body.
 * @param string $hidden Private body.
 * @param array  $extra  Notify arguments.
 * @return int[]
 */
function mankai_portal_pro_push_events_notify( $event, $title, $body, $hidden, array $extra ) {
	if ( ! function_exists( 'mankai_portal_pro_push_notify' ) ) {
		return array();
	}
	$args = array(
		'title'        => function_exists( 'mankai_portal_pro_push_limit_text' ) ? mankai_portal_pro_push_limit_text( (string) $title, 40 ) : (string) $title,
		'body'         => function_exists( 'mankai_portal_pro_push_clip_body' ) ? mankai_portal_pro_push_clip_body( (string) $body, 120 ) : (string) $body,
		'body_private' => function_exists( 'mankai_portal_pro_push_clip_body' ) ? mankai_portal_pro_push_clip_body( (string) $hidden, 120 ) : (string) $hidden,
	);
	foreach ( $extra as $key => $value ) {
		if ( null === $value ) {
			continue;
		}
		$args[ $key ] = $value;
	}
	return mankai_portal_pro_push_notify( (string) $event, $args );
}

/**
 * "Session" while that module is on, otherwise "Appointment".
 *
 * @return string
 */
function mankai_portal_pro_push_events_session_word() {
	$on = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	return $on ? __( 'Session', 'mankai-crm' ) : __( 'Appointment', 'mankai-crm' );
}

/**
 * Plain text with tags and extra spaces removed.
 *
 * @param string $text Source text.
 * @return string
 */
function mankai_portal_pro_push_events_plain( $text ) {
	$text = (string) $text;
	$text = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $text ) : (string) preg_replace( '/<[^>]*>/', '', $text );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = preg_replace( '/\s+/u', ' ', $text );
	return trim( (string) $text );
}

/**
 * One meta value as text.
 *
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 * @return string
 */
function mankai_portal_pro_push_events_meta( $post_id, $key ) {
	if ( ! function_exists( 'get_post_meta' ) ) {
		return '';
	}
	return trim( (string) get_post_meta( absint( $post_id ), mankai_portal_meta_key( (string) $key ), true ) );
}

/**
 * A person's display name, or an empty string.
 *
 * @param int $user_id User ID.
 * @return string
 */
function mankai_portal_pro_push_events_name( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! function_exists( 'get_userdata' ) ) {
		return '';
	}
	$user = get_userdata( $user_id );
	if ( ! is_object( $user ) ) {
		return '';
	}
	$name = trim( (string) ( $user->display_name ?? '' ) );
	if ( '' === $name ) {
		$name = trim( (string) ( $user->first_name ?? '' ) );
	}
	return mankai_portal_pro_push_events_plain( $name );
}

/**
 * Client name for a public sentence. Missing names read "A client".
 *
 * @param int $user_id User ID.
 * @return string
 */
function mankai_portal_pro_push_events_client( $user_id ) {
	$name = mankai_portal_pro_push_events_name( $user_id );
	return '' !== $name ? $name : __( 'A client', 'mankai-crm' );
}

/**
 * Post title as plain text.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_pro_push_events_post_title( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return '';
	}
	if ( function_exists( 'get_post_field' ) ) {
		$title = mankai_portal_pro_push_events_plain( (string) get_post_field( 'post_title', $post_id, 'raw' ) );
		if ( '' !== $title ) {
			return $title;
		}
	}
	if ( function_exists( 'get_the_title' ) ) {
		return mankai_portal_pro_push_events_plain( (string) get_the_title( $post_id ) );
	}
	return '';
}

/**
 * Date and time in the site's formats, when WordPress can print them.
 *
 * @param string $date Stored Y-m-d.
 * @param string $time Stored H:i.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_parts( $date, $time ) {
	$date = trim( (string) $date );
	$time = trim( (string) $time );
	if ( function_exists( 'mankai_portal_session_mail_when' ) && function_exists( 'mankai_portal_normalize_stored_civil_ymd' ) && function_exists( 'wp_date' ) && function_exists( 'wp_timezone' ) ) {
		$when = mankai_portal_session_mail_when( $date, $time );
		return array( (string) ( $when['date'] ?? $date ), (string) ( $when['time'] ?? $time ) );
	}
	if ( ! function_exists( 'wp_date' ) || ! function_exists( 'wp_timezone' ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return array( $date, $time );
	}
	$has_time = false;
	$hi       = '12:00';
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $time, $match ) ) {
		$hi       = sprintf( '%02d:%02d', (int) $match[1], (int) $match[2] );
		$has_time = true;
	}
	$at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $hi, wp_timezone() );
	if ( ! $at ) {
		return array( $date, $time );
	}
	$date_format = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'F j, Y' ) : 'F j, Y';
	$time_format = function_exists( 'get_option' ) ? (string) get_option( 'time_format', 'g:i a' ) : 'g:i a';
	if ( '' === $date_format ) {
		$date_format = 'F j, Y';
	}
	if ( '' === $time_format ) {
		$time_format = 'g:i a';
	}
	$printed_date = wp_date( $date_format, $at->getTimestamp() );
	$printed_time = $has_time ? wp_date( $time_format, $at->getTimestamp() ) : '';
	return array( (string) $printed_date, (string) $printed_time );
}

/**
 * "October 20, 2026 at 3:30 pm", or just the date when there is no time.
 *
 * @param string $date Stored Y-m-d.
 * @param string $time Stored H:i.
 * @return string
 */
function mankai_portal_pro_push_events_clock( $date, $time ) {
	$parts = mankai_portal_pro_push_events_parts( $date, $time );
	if ( '' !== $parts[0] && '' !== $parts[1] ) {
		return sprintf(
			/* translators: 1: date, 2: time. */
			__( '%1$s at %2$s', 'mankai-crm' ),
			$parts[0],
			$parts[1]
		);
	}
	return '' !== $parts[0] ? $parts[0] : $parts[1];
}

/**
 * Date and time stored on a session or a lead appointment.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_pro_push_events_clock_meta( $post_id ) {
	$date = mankai_portal_pro_push_events_meta( $post_id, 'session_date' );
	if ( '' === $date ) {
		$date = mankai_portal_pro_push_events_meta( $post_id, 'appointment_date' );
	}
	$time = mankai_portal_pro_push_events_meta( $post_id, 'session_time' );
	if ( '' === $time ) {
		$time = mankai_portal_pro_push_events_meta( $post_id, 'appointment_time' );
	}
	return mankai_portal_pro_push_events_clock( $date, $time );
}

/**
 * Session type label.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_pro_push_events_type_label( $session_id ) {
	$key = sanitize_key( mankai_portal_pro_push_events_meta( $session_id, 'session_type' ) );
	if ( '' === $key ) {
		return __( 'session', 'mankai-crm' );
	}
	if ( function_exists( 'mankai_get_session_type_label' ) ) {
		$label = mankai_portal_pro_push_events_plain( (string) mankai_get_session_type_label( $key ) );
		if ( '' !== $label ) {
			return $label;
		}
	}
	return $key;
}

/**
 * Money the way the studio payment email prints it, as plain text.
 *
 * @param mixed $amount  Amount.
 * @param int   $post_id Post whose currency to use.
 * @return string
 */
function mankai_portal_pro_push_events_money( $amount, $post_id = 0 ) {
	$currency = '';
	if ( $post_id && function_exists( 'mankai_portal_get_currency' ) ) {
		$currency = (string) mankai_portal_get_currency( $post_id );
	}
	if ( function_exists( 'mankai_portal_format_money' ) ) {
		return mankai_portal_pro_push_events_plain( (string) mankai_portal_format_money( $amount, $currency ) );
	}
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return (string) mankai_portal_format_money_plain( $amount, $currency );
	}
	return (string) $amount;
}

/**
 * Whether this post is a session.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_pro_push_events_is_session( $post_id ) {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || ! function_exists( 'get_post_type' ) ) {
		return false;
	}
	return MANKAI_PORTAL_SESSION_CPT === (string) get_post_type( absint( $post_id ) );
}

/**
 * Phone URL for a route.
 *
 * @param string $route Route slug.
 * @param array  $query Query arguments.
 * @return string
 */
function mankai_portal_pro_push_events_url( $route, array $query = array() ) {
	if ( ! function_exists( 'mankai_portal_pro_push_app_url' ) ) {
		return '';
	}
	return (string) mankai_portal_pro_push_app_url( (string) $route, $query );
}

/**
 * Phone URL for a session.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_pro_push_events_session_url( $session_id ) {
	return mankai_portal_pro_push_events_url( 'sessions', array( 'cp_session_id' => absint( $session_id ) ) );
}

/**
 * Phone URL for a lead.
 *
 * @param int $lead_id Lead post ID.
 * @return string
 */
function mankai_portal_pro_push_events_lead_url( $lead_id ) {
	return mankai_portal_pro_push_events_url( 'users', array( 'cp_view_lead' => absint( $lead_id ) ) );
}

/**
 * Phone URL for a client.
 *
 * @param int $user_id Client user ID.
 * @return string
 */
function mankai_portal_pro_push_events_user_url( $user_id ) {
	return mankai_portal_pro_push_events_url( 'users', array( 'cp_user_id' => absint( $user_id ) ) );
}

/**
 * Phone URL for a conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_portal_pro_push_events_thread_url( $conversation_id ) {
	return mankai_portal_pro_push_events_url( 'communications', array( 'conversation' => absint( $conversation_id ) ) );
}

/**
 * Phone home.
 *
 * @return string
 */
function mankai_portal_pro_push_events_home_url() {
	return mankai_portal_pro_push_events_url( '' );
}

/**
 * Session if this post is one or points at one, else its client, else home.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_pro_push_events_record_url( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return mankai_portal_pro_push_events_home_url();
	}
	if ( mankai_portal_pro_push_events_is_session( $post_id ) ) {
		return mankai_portal_pro_push_events_session_url( $post_id );
	}
	$session = absint( mankai_portal_pro_push_events_meta( $post_id, 'session_id' ) );
	if ( ! $session ) {
		$session = absint( mankai_portal_pro_push_events_meta( $post_id, 'converted_to' ) );
	}
	if ( $session && mankai_portal_pro_push_events_is_session( $session ) ) {
		return mankai_portal_pro_push_events_session_url( $session );
	}
	$client = absint( mankai_portal_pro_push_events_meta( $post_id, 'client_user_id' ) );
	if ( $client ) {
		return mankai_portal_pro_push_events_user_url( $client );
	}
	return mankai_portal_pro_push_events_home_url();
}

/**
 * Client user on a session, lead, gallery, or quote.
 *
 * @param int $post_id Post ID.
 * @return int
 */
function mankai_portal_pro_push_events_owner( $post_id ) {
	return absint( mankai_portal_pro_push_events_meta( $post_id, 'client_user_id' ) );
}

/**
 * First 100 characters of a message, or the attachment sentence.
 *
 * @param array<string,mixed> $message Message row from the hook, plus any loaded columns.
 * @return string Empty when there is nothing to say.
 */
function mankai_portal_pro_push_events_message_text( array $message ) {
	$text  = (string) ( $message['body_text'] ?? '' );
	$count = (int) ( $message['attachment_count'] ?? 0 );
	if ( ! array_key_exists( 'body_text', $message ) && ! array_key_exists( 'attachment_count', $message ) ) {
		$loaded = mankai_portal_pro_push_events_message_row( absint( $message['id'] ?? 0 ) );
		if ( is_array( $loaded ) ) {
			if ( '' === trim( $text ) ) {
				$text = (string) ( $loaded['body_text'] ?? '' );
			}
			if ( 1 > $count ) {
				$count = (int) ( $loaded['attachment_count'] ?? 0 );
			}
		}
	}
	$plain = mankai_portal_pro_push_events_plain( $text );
	if ( '' === $plain && 0 < $count ) {
		return __( 'Sent an attachment', 'mankai-crm' );
	}
	if ( '' === $plain ) {
		return '';
	}
	if ( function_exists( 'mb_substr' ) && 100 < mb_strlen( $plain ) ) {
		return mb_substr( $plain, 0, 100 );
	}
	return $plain;
}

/**
 * Body text and attachment count for one message.
 *
 * @param int $message_id Message ID.
 * @return array<string,mixed>|null
 */
function mankai_portal_pro_push_events_message_row( $message_id ) {
	global $wpdb;

	$message_id = absint( $message_id );
	if ( ! $message_id || ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return null;
	}
	$table = mankai_conv_messages_table();
	if ( ! is_string( $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
		return null;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the conversations helper, checked above.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT body_text, attachment_count, ctx_surface FROM {$table} WHERE id = %d", $message_id ), ARRAY_A );
	return is_array( $row ) ? $row : null;
}

/**
 * The number a client-message push puts on the phone app's icon: conversations that need a reply.
 *
 * The bottom bar shows the same number (mankai_conv_staff_needs_reply_count()). Every staff member's
 * Messages list is the whole studio's, so the recipient does not change it.
 *
 * @param int $user_id Recipient. Unused.
 * @return int
 */
function mankai_portal_pro_push_events_messages_badge( $user_id ) {
	unset( $user_id );
	return function_exists( 'mankai_conv_staff_needs_reply_count' ) ? (int) mankai_conv_staff_needs_reply_count() : 0;
}

/**
 * Staff who are not looking at this conversation right now.
 *
 * Null means "use the normal staff list". An array replaces that list.
 *
 * @param int $conversation_id Conversation ID.
 * @return int[]|null
 */
function mankai_portal_pro_push_events_message_recipients( $conversation_id ) {
	if ( ! function_exists( 'mankai_conv_staff_presence_suppression_enabled' ) || ! mankai_conv_staff_presence_suppression_enabled() ) {
		return null;
	}
	if ( ! function_exists( 'mankai_conv_get_participants' ) || ! function_exists( 'mankai_conv_participant_presence_state' ) || ! function_exists( 'mankai_portal_pro_push_staff_directory' ) ) {
		return null;
	}
	$skip = array();
	$rows = mankai_conv_get_participants( absint( $conversation_id ), 'staff' );
	if ( ! is_array( $rows ) ) {
		$rows = array();
	}
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$state = (string) mankai_conv_participant_presence_state( $row );
		if ( in_array( $state, array( 'active', 'visible' ), true ) ) {
			$skip[] = (int) ( $row['user_id'] ?? 0 );
		}
	}
	$ids = array();
	foreach ( mankai_portal_pro_push_staff_directory() as $user_id ) {
		$user_id = (int) $user_id;
		if ( ! in_array( $user_id, $skip, true ) ) {
			$ids[] = $user_id;
		}
	}
	return $ids;
}

/**
 * Client user id carried on a message row, or the conversation's client.
 *
 * @param array<string,mixed> $message         Message row.
 * @param int                 $conversation_id Conversation ID.
 * @return int
 */
function mankai_portal_pro_push_events_message_client( array $message, $conversation_id ) {
	$client = absint( $message['client_user_id'] ?? 0 );
	if ( $client || ! function_exists( 'mankai_conv_get_participants' ) ) {
		return $client;
	}
	$rows = mankai_conv_get_participants( absint( $conversation_id ), 'client' );
	if ( ! is_array( $rows ) ) {
		return 0;
	}
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$client = absint( $row['user_id'] ?? 0 );
		if ( $client ) {
			return $client;
		}
	}
	return 0;
}

/**
 * Name to print for a client message. A participant with no account still has a name.
 *
 * @param array<string,mixed> $message         Message row.
 * @param int                 $conversation_id Conversation ID.
 * @return string
 */
function mankai_portal_pro_push_events_message_label( array $message, $conversation_id ) {
	$client = mankai_portal_pro_push_events_message_client( $message, $conversation_id );
	if ( $client ) {
		return mankai_portal_pro_push_events_client( $client );
	}
	if ( function_exists( 'mankai_conv_get_participants' ) ) {
		$rows = mankai_conv_get_participants( absint( $conversation_id ), 'client' );
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$label = mankai_portal_pro_push_events_plain( (string) ( $row['display_name'] ?? '' ) );
				if ( '' !== $label ) {
					return $label;
				}
			}
		}
	}
	return __( 'A client', 'mankai-crm' );
}

/**
 * Whether this post is still in the database.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_pro_push_events_live( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! function_exists( 'get_post_status' ) ) {
		return false;
	}
	return false !== get_post_status( $post_id );
}

/**
 * A session or lead has a stored date.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_pro_push_events_has_date( $post_id ) {
	$date = mankai_portal_pro_push_events_meta( $post_id, 'session_date' );
	if ( '' === $date ) {
		$date = mankai_portal_pro_push_events_meta( $post_id, 'appointment_date' );
	}
	return '' !== $date;
}

/**
 * Contact-form and booking transcripts are announced by their own events.
 *
 * @param array<string,mixed> $message Message row from the hook.
 * @return bool
 */
function mankai_portal_pro_push_events_message_is_transcript( array $message ) {
	$surface = array_key_exists( 'ctx_surface', $message ) ? sanitize_key( (string) $message['ctx_surface'] ) : '';
	if ( '' === $surface ) {
		$loaded  = mankai_portal_pro_push_events_message_row( absint( $message['id'] ?? 0 ) );
		$surface = is_array( $loaded ) ? sanitize_key( (string) ( $loaded['ctx_surface'] ?? '' ) ) : '';
	}
	return in_array( $surface, array( 'form', 'booking' ), true );
}

/**
 * Appointment date and time last compared, as Y-m-d H:i.
 *
 * @param int $lead_id Lead post ID.
 * @return string Empty when the lead has no date.
 */
function mankai_portal_pro_push_events_appointment_stamp( $lead_id ) {
	$date = mankai_portal_pro_push_events_meta( $lead_id, 'appointment_date' );
	$time = mankai_portal_pro_push_events_meta( $lead_id, 'appointment_time' );
	// Older leads keep the time inside appointment_date ("Y-m-d H:i").
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{1,2}:\d{2})/', $date, $legacy ) ) {
		$date = $legacy[1];
		$time = '' !== $time ? $time : $legacy[2];
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return '';
	}
	$hi = '00:00';
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $time, $match ) ) {
		$hour = (int) $match[1];
		$min  = (int) $match[2];
		if ( $hour > 23 || $min > 59 ) {
			return '';
		}
		$hi = sprintf( '%02d:%02d', $hour, $min );
	}
	return $date . ' ' . $hi;
}

/**
 * True when this reschedule is the date we already announced.
 *
 * @param int $lead_id Lead post ID.
 * @return bool
 */
function mankai_portal_pro_push_events_appointment_repeat( $lead_id ) {
	$stamp = mankai_portal_pro_push_events_appointment_stamp( $lead_id );
	return '' !== $stamp && mankai_portal_pro_push_events_meta( $lead_id, '_mankai_push_appointment_seen' ) === $stamp;
}

/**
 * Remember the appointment date just announced.
 *
 * @param int $lead_id Lead post ID.
 * @return void
 */
function mankai_portal_pro_push_events_appointment_mark( $lead_id ) {
	$stamp = mankai_portal_pro_push_events_appointment_stamp( $lead_id );
	if ( '' === $stamp || ! function_exists( 'update_post_meta' ) ) {
		return;
	}
	update_post_meta( absint( $lead_id ), '_mankai_push_appointment_seen', $stamp );
}

/**
 * Forget the announced date, so moving back to a cancelled slot is announced.
 *
 * @param int $lead_id Lead post ID.
 * @return void
 */
function mankai_portal_pro_push_events_appointment_forget( $lead_id ) {
	if ( function_exists( 'delete_post_meta' ) ) {
		delete_post_meta( absint( $lead_id ), '_mankai_push_appointment_seen' );
	}
}

/**
 * Public and private sentences for a new booking.
 *
 * @param string $client    Client name.
 * @param string $type      Session type.
 * @param int    $post_id   Session post ID.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_booking( $client, $type, $post_id ) {
	if ( ! mankai_portal_pro_push_events_has_date( $post_id ) ) {
		return array(
			sprintf(
				/* translators: 1: client name, 2: session type. */
				__( '%1$s booked %2$s.', 'mankai-crm' ),
				$client,
				$type
			),
			sprintf(
				/* translators: %s: session type. */
				__( 'A client booked %s.', 'mankai-crm' ),
				$type
			),
		);
	}
	$clock = mankai_portal_pro_push_events_clock_meta( $post_id );
	return array(
		sprintf(
			/* translators: 1: client name, 2: session type, 3: date and time. */
			__( '%1$s booked %2$s for %3$s.', 'mankai-crm' ),
			$client,
			$type,
			$clock
		),
		sprintf(
			/* translators: 1: session type, 2: date and time. */
			__( 'A client booked %1$s for %2$s.', 'mankai-crm' ),
			$type,
			$clock
		),
	);
}

/**
 * Public and private sentences for a new lead appointment.
 *
 * @param string $client  Client name.
 * @param int    $post_id Lead post ID.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_appointment_new( $client, $post_id ) {
	if ( ! mankai_portal_pro_push_events_has_date( $post_id ) ) {
		return array(
			sprintf(
				/* translators: %s: client name. */
				__( '%s booked an appointment.', 'mankai-crm' ),
				$client
			),
			__( 'A client booked an appointment.', 'mankai-crm' ),
		);
	}
	$clock = mankai_portal_pro_push_events_clock_meta( $post_id );
	return array(
		sprintf(
			/* translators: 1: client name, 2: date and time. */
			__( '%1$s booked %2$s.', 'mankai-crm' ),
			$client,
			$clock
		),
		sprintf(
			/* translators: %s: date and time. */
			__( 'A client booked %s.', 'mankai-crm' ),
			$clock
		),
	);
}

/**
 * Public and private sentences for a session staff added.
 *
 * @param string $staff   Staff name.
 * @param string $client  Client name.
 * @param int    $post_id Session post ID.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_added( $staff, $client, $post_id ) {
	if ( ! mankai_portal_pro_push_events_has_date( $post_id ) ) {
		return array(
			sprintf(
				/* translators: 1: staff name, 2: client name. */
				__( '%1$s added %2$s.', 'mankai-crm' ),
				$staff,
				$client
			),
			sprintf(
				/* translators: %s: staff name. */
				__( '%s added a client.', 'mankai-crm' ),
				$staff
			),
		);
	}
	$clock = mankai_portal_pro_push_events_clock_meta( $post_id );
	return array(
		sprintf(
			/* translators: 1: staff name, 2: client name, 3: date and time. */
			__( '%1$s added %2$s on %3$s.', 'mankai-crm' ),
			$staff,
			$client,
			$clock
		),
		sprintf(
			/* translators: 1: staff name, 2: date and time. */
			__( '%1$s added a client on %2$s.', 'mankai-crm' ),
			$staff,
			$clock
		),
	);
}

/**
 * Public and private sentences for a cancellation.
 *
 * @param string $word    Session or Appointment.
 * @param string $client  Client name.
 * @param int    $post_id Post ID.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_cancelled( $word, $client, $post_id ) {
	if ( ! mankai_portal_pro_push_events_has_date( $post_id ) ) {
		return array(
			sprintf(
				/* translators: 1: Session or Appointment, 2: client name. */
				__( 'The %1$s with %2$s was cancelled.', 'mankai-crm' ),
				$word,
				$client
			),
			sprintf(
				/* translators: %s: Session or Appointment. */
				__( 'The %s with a client was cancelled.', 'mankai-crm' ),
				$word
			),
		);
	}
	$clock = mankai_portal_pro_push_events_clock_meta( $post_id );
	return array(
		sprintf(
			/* translators: 1: client name, 2: date and time. */
			__( '%1$s on %2$s was cancelled.', 'mankai-crm' ),
			$client,
			$clock
		),
		sprintf(
			/* translators: %s: date and time. */
			__( 'A client on %s was cancelled.', 'mankai-crm' ),
			$clock
		),
	);
}

/**
 * Title, public body, and private body for a lead appointment change.
 *
 * @param string $client  Client name.
 * @param string $status  rescheduled, cancelled, or canceled.
 * @param int    $lead_id Lead post ID.
 * @return array{0:string,1:string,2:string}
 */
function mankai_portal_pro_push_events_lead_change( $client, $status, $lead_id ) {
	if ( 'rescheduled' === $status ) {
		if ( ! mankai_portal_pro_push_events_has_date( $lead_id ) ) {
			return array(
				__( 'Appointment moved', 'mankai-crm' ),
				sprintf(
					/* translators: %s: client name. */
					__( '%s: appointment moved.', 'mankai-crm' ),
					$client
				),
				__( 'A client: appointment moved.', 'mankai-crm' ),
			);
		}
		$clock = mankai_portal_pro_push_events_clock_meta( $lead_id );
		return array(
			__( 'Appointment moved', 'mankai-crm' ),
			sprintf(
				/* translators: 1: client name, 2: date and time. */
				__( '%1$s: now %2$s.', 'mankai-crm' ),
				$client,
				$clock
			),
			sprintf(
				/* translators: %s: date and time. */
				__( 'A client: now %s.', 'mankai-crm' ),
				$clock
			),
		);
	}
	$pair = mankai_portal_pro_push_events_pair_cancelled( __( 'Appointment', 'mankai-crm' ), $client, $lead_id );
	return array( __( 'Appointment cancelled', 'mankai-crm' ), $pair[0], $pair[1] );
}

/**
 * Public and private sentences for a finished questionnaire.
 *
 * @param string $client  Client name.
 * @param int    $post_id Post ID.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_questionnaire( $client, $post_id ) {
	if ( ! mankai_portal_pro_push_events_has_date( $post_id ) ) {
		return array(
			sprintf(
				/* translators: %s: client name. */
				__( '%s filled in the questionnaire.', 'mankai-crm' ),
				$client
			),
			__( 'A client filled in the questionnaire.', 'mankai-crm' ),
		);
	}
	$date  = mankai_portal_pro_push_events_meta( $post_id, 'session_date' );
	$parts = mankai_portal_pro_push_events_parts( '' !== $date ? $date : mankai_portal_pro_push_events_meta( $post_id, 'appointment_date' ), '' );
	return array(
		sprintf(
			/* translators: 1: client name, 2: date. */
			__( '%1$s filled in the questionnaire for %2$s.', 'mankai-crm' ),
			$client,
			$parts[0]
		),
		sprintf(
			/* translators: %s: date. */
			__( 'A client filled in the questionnaire for %s.', 'mankai-crm' ),
			$parts[0]
		),
	);
}

require_once __DIR__ . '/events-listeners.php';

if ( function_exists( 'add_action' ) ) {
	mankai_portal_pro_push_events_register();
}
