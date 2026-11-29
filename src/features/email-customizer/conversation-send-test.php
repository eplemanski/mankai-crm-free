<?php
/**
 * Send test for the three conversation templates.
 *
 * Those emails are built from the conversation, not from the template body.
 * Send test uses the same builders with a fixed sample thread. Nothing here
 * writes options, posts, or conversation rows.
 *
 * Loaded from design-editor-sections.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fixed sample conversation for Send test. Not stored.
 *
 * @return array{client_name:string,studio_name:string,messages:array<int,array{name:string,text:string}>}
 */
function mankai_portal_ec_conversation_sample() {
	/* translators: A typical full name in your language, shown as the client in the sample conversation of an email test. */
	$client = __( 'Jordan Lee', 'mankai-crm' );
	$studio = 'Mankai Studio';
	return array(
		'client_name' => $client,
		'studio_name' => $studio,
		'card_title'  => __( 'Approve the quote', 'mankai-crm' ),
		'messages'    => array(
			array(
				'name' => $client,
				'text' => __( 'Can we move Saturday to 10:00 AM?', 'mankai-crm' ),
			),
			array(
				'name' => $studio,
				'text' => __( 'Yes, Saturday at 10:00 AM works.', 'mankai-crm' ),
			),
		),
	);
}

/**
 * Sender line and quote for each sample message, on the mail style tokens.
 *
 * @param array{messages?:array<int,array{name?:string,text?:string}>} $sample Sample thread, or the same shape with fewer messages.
 * @return string
 */
function mankai_portal_ec_conversation_thread_html( array $sample ) {
	$tokens   = mankai_conv_mail_style_tokens( '' );
	$messages = isset( $sample['messages'] ) && is_array( $sample['messages'] ) ? $sample['messages'] : array();
	$html     = '';
	foreach ( $messages as $message ) {
		if ( ! is_array( $message ) ) {
			continue;
		}
		$html .= mankai_conv_mail_sender_line( (string) ( $message['name'] ?? '' ), '', $tokens );
		$html .= mankai_conv_mail_quote_block( (string) ( $message['text'] ?? '' ), $tokens );
	}
	return $html;
}

/**
 * Conversation Send-test fragment. The branded shell is added by the sender.
 *
 * Action-card and identify-verify emails lead with that notice, then both
 * messages. A missed-messages email quotes the latest message in the notice
 * and the earlier message under it, so each sentence appears once.
 *
 * @param string $event_key Template key.
 * @return string
 */
function mankai_portal_ec_conversation_test_fragment( $event_key ) {
	$key      = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : (string) $event_key;
	$sample   = mankai_portal_ec_conversation_sample();
	$messages = isset( $sample['messages'] ) && is_array( $sample['messages'] ) ? $sample['messages'] : array();
	$thread   = mankai_portal_ec_conversation_thread_html( $sample );
	$latest   = isset( $messages[1]['text'] ) ? (string) $messages[1]['text'] : '';
	$earlier  = array(
		'messages' => array( isset( $messages[0] ) && is_array( $messages[0] ) ? $messages[0] : array() ),
	);

	if ( 'conversation_action_card' === $key ) {
		return mankai_conv_card_notify_render_html(
			array(
				'title'       => (string) ( $sample['card_title'] ?? '' ),
				'kind'        => 'card',
				'preview'     => '',
				'include_cta' => false,
			)
		) . $thread;
	}

	if ( 'conversation_identify_verify' === $key ) {
		return mankai_conv_identify_render_html(
			array(
				'include_cta' => false,
			)
		) . $thread;
	}

	return mankai_conv_notify_render_html(
		array(
			'sender'      => (string) ( $sample['studio_name'] ?? '' ),
			'count'       => 2,
			'preview'     => $latest,
			'timestamp'   => mankai_portal_email_events_sample_day( '2026-03-14', 'long_fixed' ),
			'include_cta' => false,
		)
	) . mankai_portal_ec_conversation_thread_html( $earlier );
}

/**
 * The subject a live send would use when the studio has not rewritten it.
 *
 * @param string              $key    Template key.
 * @param array<string,mixed> $sample Sample conversation.
 * @return string
 */
function mankai_portal_ec_conversation_test_subject( $key, array $sample ) {
	$studio = (string) ( $sample['studio_name'] ?? '' );
	if ( 'conversation_missed_messages' === $key && function_exists( 'mankai_conv_notify_first_subject' ) ) {
		return mankai_conv_notify_first_subject( $studio, 2 );
	}
	if ( 'conversation_action_card' === $key ) {
		/* translators: %s: card title */
		return sprintf( __( 'Action needed: %s', 'mankai-crm' ), (string) ( $sample['card_title'] ?? '' ) );
	}
	$site = function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '' );
	if ( '' !== $site ) {
		/* translators: %s: site name */
		return sprintf( __( 'Confirm your email to continue your conversation with %s', 'mankai-crm' ), $site );
	}
	return __( 'Confirm your email to continue your conversation', 'mankai-crm' );
}

/**
 * Send a conversation test through the live mail builder, or the ordinary test for any other key.
 *
 * The ajax handler has already checked the nonce and manage_options. The
 * fragment is passed through; mankai_conv_send_client_mail() wraps it.
 *
 * @param string $event_key Template key.
 * @return array{ok:bool,message:string,event_key?:string,recipient?:string}
 */
function mankai_portal_ec_send_test( $event_key ) {
	$key  = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : (string) $event_key;
	$keys = function_exists( 'mankai_portal_email_conversation_event_keys' )
		? mankai_portal_email_conversation_event_keys()
		: array(
			'conversation_identify_verify',
			'conversation_action_card',
			'conversation_missed_messages',
		);
	if ( ! is_array( $keys ) || ! in_array( $key, $keys, true ) ) {
		if ( function_exists( 'mankai_portal_email_events_send_test' ) ) {
			return mankai_portal_email_events_send_test( $key );
		}
		return array(
			'ok'      => false,
			'message' => __( 'Send failed.', 'mankai-crm' ),
		);
	}

	$config = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$global = ( is_array( $config ) && isset( $config['global'] ) && is_array( $config['global'] ) ) ? $config['global'] : array();
	$to     = function_exists( 'sanitize_email' ) ? sanitize_email( (string) ( $global['admin_test_email'] ?? '' ) ) : (string) ( $global['admin_test_email'] ?? '' );
	if ( ! function_exists( 'is_email' ) || ! is_email( $to ) ) {
		return array(
			'ok'      => false,
			'message' => __( 'Admin Test Email is missing or invalid.', 'mankai-crm' ),
		);
	}

	$sample = mankai_portal_ec_conversation_sample();
	$url    = 'https://example.test/conversation/sample';
	$sent   = mankai_conv_send_client_mail(
		$to,
		mankai_portal_ec_conversation_test_subject( $key, $sample ),
		mankai_portal_ec_conversation_test_fragment( $key ),
		array(
			'event_key'     => $key,
			// The confirm email has no button, live or test: its code is typed into the chat.
			'cta_url'       => 'conversation_identify_verify' === $key ? '' : $url,
			'event_context' => array(
				'contact_name'      => (string) ( $sample['client_name'] ?? '' ),
				'contact_email'     => 'jordan@example.test',
				'sender_name'       => (string) ( $sample['studio_name'] ?? '' ),
				'message'           => (string) ( $sample['messages'][1]['text'] ?? '' ),
				'card_title'        => (string) ( $sample['card_title'] ?? '' ),
				'conversation_url'  => $url,
				'conversation_code' => '123 456',
			),
		)
	);

	return array(
		'ok'        => (bool) $sent,
		'event_key' => $key,
		'recipient' => $to,
		'message'   => $sent ? __( 'Email sent successfully.', 'mankai-crm' ) : __( 'wp_mail returned false.', 'mankai-crm' ),
	);
}
