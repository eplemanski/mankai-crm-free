<?php
/**
 * Quick-response merge for the staff conversation workspace.
 *
 * Templates live in the existing `mankai_comm_quick_emails` option
 * (`{id, title, body}`). This file does not revive inbox storage or
 * `cp_comm_get_thread()`. Unknown and empty tokens become '' so a raw
 * `{token}` never reaches the client. A leftover `{token}` after merge
 * is unresolved and must not be sent.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Token names the conversation resolver knows.
 *
 * @return string[]
 */
function mankai_conv_quick_response_token_names() {
	return array(
		'site_name',
		'site_url',
		'date',
		'time',
		'current_user_name',
		'current_user_email',
		'thread_subject',
		'sender_name',
		'sender_email',
		'client_name',
		'client_email',
		'first_name',
		'project_title',
	);
}

/**
 * Whether $text still contains a `{token}` placeholder.
 *
 * @param string $text Body after (or before) merge.
 * @return bool
 */
function mankai_conv_quick_response_has_unresolved( $text ) {
	return (bool) preg_match( '/\{[a-z0-9_]+\}/i', (string) $text );
}

/**
 * Replace `{token}` placeholders. Missing and unknown tokens become ''.
 *
 * @param string               $body    Template body.
 * @param array<string,string> $context Token => value map.
 * @return string
 */
function mankai_conv_quick_response_merge( $body, array $context = array() ) {
	$body = (string) $body;
	if ( '' === $body ) {
		return '';
	}
	$known = array_fill_keys( mankai_conv_quick_response_token_names(), '' );
	foreach ( $context as $key => $value ) {
		$known[ sanitize_key( (string) $key ) ] = (string) $value;
	}
	return (string) preg_replace_callback(
		'/\{([a-z0-9_]+)\}/i',
		static function ( $m ) use ( $known ) {
			// The pattern has one mandatory capture group, so $m[1] always exists.
			$key = strtolower( (string) $m[1] );
			return isset( $known[ $key ] ) ? (string) $known[ $key ] : '';
		},
		$body
	);
}

/**
 * Saved templates. Empty array when the option is missing or malformed.
 *
 * @return array<int, array{id:string,title:string,body:string}>
 */
function mankai_conv_quick_response_templates() {
	$option = defined( 'MANKAI_COMM_QE_OPTION' ) ? MANKAI_COMM_QE_OPTION : 'mankai_comm_quick_emails';
	$rows   = function_exists( 'get_option' ) ? get_option( $option, array() ) : array();
	if ( ! is_array( $rows ) ) {
		return array();
	}
	if ( function_exists( 'mankai_comm_quick_emails_follow_stock' ) ) {
		$rows = mankai_comm_quick_emails_follow_stock( $rows );
	}
	$out = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = sanitize_text_field( (string) ( $row['id'] ?? '' ) );
		if ( '' === $id ) {
			continue;
		}
		$out[] = array(
			'id'    => $id,
			'title' => sanitize_text_field( (string) ( $row['title'] ?? '' ) ),
			'body'  => (string) ( $row['body'] ?? '' ),
		);
	}
	return $out;
}

/**
 * One template by id.
 *
 * @param string $id Template id.
 * @return array{id:string,title:string,body:string}|null
 */
function mankai_conv_quick_response_template( $id ) {
	$id = sanitize_text_field( (string) $id );
	if ( '' === $id ) {
		return null;
	}
	foreach ( mankai_conv_quick_response_templates() as $row ) {
		if ( $row['id'] === $id ) {
			return $row;
		}
	}
	return null;
}

/**
 * Merge context from a conversation's contact, project chip, and viewer.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<string,string>
 */
function mankai_conv_quick_response_context_for_conversation( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	$empty           = array_fill_keys( mankai_conv_quick_response_token_names(), '' );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) ) {
		return $empty;
	}
	$conversation = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conversation ) ) {
		return $empty;
	}

	$ctx = $empty;
	if ( function_exists( 'get_bloginfo' ) ) {
		$ctx['site_name'] = (string) get_bloginfo( 'name' );
	}
	if ( function_exists( 'home_url' ) ) {
		$ctx['site_url'] = (string) home_url( '/' );
	}
	$ctx['date']           = mankai_portal_client_date( 'long_fixed' );
	$ctx['time']           = mankai_portal_client_date( 'time' );
	$ctx['thread_subject'] = sanitize_text_field( (string) ( $conversation['subject'] ?? '' ) );

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( $uid && function_exists( 'get_userdata' ) ) {
		$user = get_userdata( $uid );
		if ( $user ) {
			$ctx['current_user_name']  = sanitize_text_field( (string) ( $user->display_name ?? '' ) );
			$ctx['current_user_email'] = sanitize_email( (string) ( $user->user_email ?? '' ) );
			$ctx['sender_name']        = $ctx['current_user_name'];
			$ctx['sender_email']       = $ctx['current_user_email'];
		}
	}

	$client_name  = '';
	$client_email = '';
	if ( function_exists( 'mankai_conv_get_participants' ) ) {
		foreach ( mankai_conv_get_participants( $conversation_id, 'client' ) as $part ) {
			$client_name  = sanitize_text_field( (string) ( $part['display_name'] ?? '' ) );
			$client_email = sanitize_email( (string) ( $part['contact_email'] ?? '' ) );
			if ( '' !== $client_name || '' !== $client_email ) {
				break;
			}
		}
	}
	$contact_id = absint( $conversation['contact_id'] ?? 0 );
	if ( '' === $client_name && $contact_id && function_exists( 'mankai_contact_get' ) ) {
		$contact = mankai_contact_get( $contact_id );
		if ( is_array( $contact ) ) {
			$client_name  = sanitize_text_field( (string) ( $contact['display_name'] ?? '' ) );
			$client_email = $client_email ? $client_email : sanitize_email( (string) ( $contact['email'] ?? '' ) );
		}
	}
	$ctx['client_name']  = $client_name;
	$ctx['client_email'] = $client_email;
	$first               = trim( (string) strtok( $client_name, ' ' ) );
	$ctx['first_name']   = $first;

	if ( function_exists( 'mankai_conv_get_messages' ) ) {
		$messages = mankai_conv_get_messages(
			$conversation_id,
			array(
				'audience' => 'staff',
				'limit'    => 20,
			)
		);
		foreach ( array_reverse( (array) $messages ) as $msg ) {
			if ( ! is_array( $msg ) ) {
				continue;
			}
			$title = sanitize_text_field( (string) ( $msg['ctx_title'] ?? '' ) );
			if ( '' !== $title && 'page' !== sanitize_key( (string) ( $msg['ctx_object_type'] ?? '' ) ) ) {
				$ctx['project_title'] = $title;
				break;
			}
		}
	}

	return $ctx;
}

/**
 * Resolve a template against a conversation. `ok` is false when a `{token}` remains.
 *
 * @param string $template_id     Template id.
 * @param int    $conversation_id Conversation ID.
 * @return array{ok:bool,body:string,unresolved:bool}
 */
function mankai_conv_quick_response_preview( $template_id, $conversation_id ) {
	$row = mankai_conv_quick_response_template( $template_id );
	if ( ! $row ) {
		return array(
			'ok'         => false,
			'body'       => '',
			'unresolved' => false,
		);
	}
	$body       = mankai_conv_quick_response_merge(
		$row['body'],
		mankai_conv_quick_response_context_for_conversation( $conversation_id )
	);
	$unresolved = mankai_conv_quick_response_has_unresolved( $body );
	return array(
		'ok'         => ! $unresolved && '' !== trim( $body ),
		'body'       => $body,
		'unresolved' => $unresolved,
	);
}
