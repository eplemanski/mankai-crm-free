<?php
/**
 * Abilities that reach a client: `invoices.send-reminder` and `messages.send`.
 *
 * Both default to Ask first: an app's call waits on the Approvals list until someone at the studio sends it
 * (approvals.php). A reminder changes no amount; it is the same reminder the invoice's own button sends.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the abilities that reach a client.
 *
 * @return void
 */
function mankai_api_register_client_send_abilities() {
	$text = array( 'type' => 'string' );
	mankai_register_ability(
		'invoices.send-reminder',
		array(
			'label'               => __( 'Send a payment reminder', 'mankai-crm' ),
			'description'         => __( 'Emails the client the payment reminder for an invoice (or a session billed as one), the same one the invoice\'s Send payment reminder button sends. It changes no amount. Refused when nothing is left to pay or a reminder went out too recently. Only people who manage money may send it. Find invoices with money.outstanding.', 'mankai-crm' ),
			'scope'               => 'money.write',
			'risk'                => 'sends-to-clients',
			'permission_callback' => 'mankai_api_money_allowed',
			'input_schema'        => array(
				'required'   => array( 'invoice_id' ),
				'properties' => array(
					'invoice_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'invoice_id', 'summary', 'emailed' ),
				'properties' => array(
					'invoice_id' => array( 'type' => 'integer' ),
					'summary'    => $text,
					'emailed'    => array( 'type' => 'boolean' ),
				),
			),
			'execute_callback'    => 'mankai_api_invoices_send_reminder',
			'dry_run_callback'    => 'mankai_api_invoices_send_reminder_dry',
			'stability'           => 'preview',
		)
	);
	mankai_register_ability(
		'messages.send',
		array(
			'label'            => __( 'Message a client', 'mankai-crm' ),
			'description'      => __( 'Writes to a client in their conversation in Messages, from the studio. They get it in their portal and by email, as with any message the studio writes. Plain text; a closed conversation is opened again. Keep it short, kind and in the studio\'s voice.', 'mankai-crm' ),
			'scope'            => 'messages.write',
			'risk'             => 'sends-to-clients',
			'input_schema'     => array(
				'required'   => array( 'client_id', 'message' ),
				'properties' => array(
					'client_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'message'   => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 5000,
					),
					'kind'      => array(
						'type'        => 'string',
						'enum'        => array( 'service', 'marketing' ),
						'default'     => 'service',
						'description' => __( 'service (default): about the client\'s work with the studio. marketing: it sells; refused to a client who unsubscribed from marketing email.', 'mankai-crm' ),
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'client_id', 'summary' ),
				'properties' => array(
					'client_id'       => array( 'type' => 'integer' ),
					'conversation_id' => array( 'type' => 'integer' ),
					'message_id'      => array( 'type' => 'integer' ),
					'summary'         => $text,
				),
			),
			'execute_callback' => 'mankai_api_messages_send',
			'dry_run_callback' => 'mankai_api_messages_send_dry',
			'editable'         => array( 'message' ),
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_client_send_abilities', 5 );

/**
 * The open invoice record asked for (money.outstanding's), or null.
 *
 * @param int $id Invoice or session id.
 * @return array<string,mixed>|null
 */
function mankai_api_open_invoice_record( $id ) {
	foreach ( mankai_api_invoice_records() as $rec ) {
		if ( (int) $rec['id'] === (int) $id ) {
			return $rec;
		}
	}
	return null;
}

/**
 * `invoices.send-reminder`: who would get what.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_invoices_send_reminder_dry( array $input, array $context = array() ) {
	$rec = mankai_api_open_invoice_record( (int) $input['invoice_id'] );
	if ( null === $rec ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no invoice with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$hidden = mankai_api_record_hidden_from_ai( (int) ( $rec['uid'] ?? 0 ), $context );
	if ( $hidden ) {
		return $hidden;
	}
	$left = round( max( 0.0, (float) ( $rec['rem'] ?? 0 ) ), 2 );
	$cur  = (string) ( $rec['cur'] ?? '' );
	$who  = '' !== (string) ( $rec['cn'] ?? '' ) ? (string) $rec['cn'] : __( 'the client', 'mankai-crm' );
	return array(
		/* translators: 1: the client's name, 2: the amount left to pay, 3: the invoice's title. */
		'summary' => sprintf( __( 'Would email %1$s a reminder that %2$s is left to pay on "%3$s".', 'mankai-crm' ), $who, function_exists( 'mankai_portal_format_money_plain' ) ? mankai_portal_format_money_plain( $left, $cur ) : number_format( $left, 2 ), (string) ( $rec['n'] ?? '' ) ),
		'changes' => array(),
	);
}

/**
 * `invoices.send-reminder`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_invoices_send_reminder( array $input, array $context = array() ) {
	$id  = (int) $input['invoice_id'];
	$rec = mankai_api_open_invoice_record( $id );
	// The invoice's own client when the Invoices list does not hold it (yet): the list is kept for a while.
	$hidden = mankai_api_record_hidden_from_ai( null !== $rec ? (int) ( $rec['uid'] ?? 0 ) : mankai_api_record_client_id( 'invoice', $id ), $context );
	if ( $hidden ) {
		return $hidden;
	}
	if ( ! function_exists( 'mankai_portal_invoice_reminder_send' ) ) {
		require_once dirname( mankai_api_dir() ) . '/features/invoices/reminder-send.php';
	}
	$outcome = mankai_portal_invoice_reminder_send( $id );
	if ( empty( $outcome['ok'] ) ) {
		return new WP_Error( 'mankai_api_refused', (string) $outcome['message'], array( 'status' => 409 ) );
	}
	return array(
		'invoice_id' => $id,
		'summary'    => (string) $outcome['message'],
		'emailed'    => ! empty( $outcome['data']['emailed'] ),
	);
}

/**
 * The client a message goes to, or why not.
 *
 * @param array<string,mixed> $input Clean input.
 * @return WP_User|WP_Error
 */
function mankai_api_message_client( array $input ) {
	$user = get_userdata( (int) $input['client_id'] );
	if ( ! $user instanceof WP_User || ! mankai_api_is_client( $user ) ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no client with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$stopped = mankai_api_message_suppressed( (string) $user->user_email, (string) ( $input['kind'] ?? 'service' ) );
	return $stopped ? $stopped : $user;
}

/**
 * Why a message may not go to this address, from the suppression list (src/features/consent/suppression.php): every
 * message is refused after a bounce or a studio stop on all email; a marketing one after an unsubscribe too.
 *
 * @param string $email The client's address.
 * @param string $kind  service or marketing.
 * @return WP_Error|null
 */
function mankai_api_message_suppressed( $email, $kind ) {
	$reasons = function_exists( 'mankai_suppression_blocks' ) ? mankai_suppression_blocks( $email, 'marketing' === $kind ? 'marketing' : 'service' ) : array();
	if ( array() === $reasons ) {
		return null;
	}
	$words = array(
		'bounced'      => __( 'Email to this client\'s address bounced, so Mankai sends nothing to it.', 'mankai-crm' ),
		'invalid'      => __( 'This client\'s email address does not work, so Mankai sends nothing to it.', 'mankai-crm' ),
		'complained'   => __( 'This client marked an email from the studio as spam, so Mankai sends them no marketing.', 'mankai-crm' ),
		'unsubscribed' => __( 'This client unsubscribed from marketing email.', 'mankai-crm' ),
		'manual'       => __( 'The studio stopped email to this client\'s address.', 'mankai-crm' ),
	);
	return new WP_Error( 'mankai_api_suppressed', $words[ $reasons[0] ] ?? $words['manual'], array( 'status' => 409 ) );
}

/**
 * `messages.send`: who would get what.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_messages_send_dry( array $input ) {
	$user = mankai_api_message_client( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	return array(
		/* translators: %s: the client's name. */
		'summary' => sprintf( __( 'Would message %s in their conversation.', 'mankai-crm' ), mankai_api_client_name( (int) $user->ID ) ),
		'changes' => array( sanitize_textarea_field( (string) $input['message'] ) ),
	);
}

/**
 * `messages.send`: write it into the client's conversation, as a workflow's "Send a message" step does.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_messages_send( array $input ) {
	$user = mankai_api_message_client( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	$ready = function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready() && function_exists( 'mankai_portal_wf_messages_action_deliver' );
	$body  = sanitize_textarea_field( (string) $input['message'] );
	if ( ! $ready || '' === $body ) {
		return new WP_Error( 'mankai_api_unavailable', __( 'Messages is not available on this site.', 'mankai-crm' ), array( 'status' => 503 ) );
	}
	$context      = array( 'client_user_id' => (int) $user->ID );
	$client       = mankai_portal_wf_messages_action_client( 0, $context );
	$conversation = mankai_portal_wf_messages_action_find( 0, $context, $client );
	$conversation = $conversation ? $conversation : mankai_portal_wf_messages_action_start( $client );
	if ( ! $conversation ) {
		return new WP_Error( 'mankai_api_refused', __( 'This client has no conversation to write in.', 'mankai-crm' ), array( 'status' => 409 ) );
	}
	$row = mankai_portal_wf_messages_action_deliver( $conversation, $body, 0, 'api' );
	if ( empty( $row['success'] ) ) {
		return new WP_Error( 'mankai_api_refused', (string) ( $row['label'] ?? __( 'The message could not be sent.', 'mankai-crm' ) ), array( 'status' => 409 ) );
	}
	return array(
		'client_id'       => (int) $user->ID,
		'conversation_id' => (int) ( $row['conversation_id'] ?? 0 ),
		'message_id'      => (int) ( $row['message_id'] ?? 0 ),
		/* translators: %s: the client's name. */
		'summary'         => sprintf( __( 'Messaged %s.', 'mankai-crm' ), mankai_api_client_name( (int) $user->ID ) ),
	);
}
