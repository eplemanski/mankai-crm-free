<?php
/**
 * Abilities: email for an app that sends for the studio (`email.takeover-list`, `email.send`).
 *
 * - `email.takeover-list`: the two emails of Mankai's an add-on may send its own version of instead (the reply to a new
 *   inquiry, the review request), and which add-on does now (the `mankai_api_email_takeover` filter).
 * - `email.send`: one email through Mankai's own sending (mankai_mail()), for an app's mail when the studio has no
 *   sending service of its own. Suppression applies: an address stopped on the stream is not sent to, and the answer
 *   says why. It is not offered to AI assistants.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the email abilities.
 *
 * @return void
 */
function mankai_api_register_email_abilities() {
	mankai_register_ability(
		'email.takeover-list',
		array(
			'label'            => __( 'Emails an add-on can send instead', 'mankai-crm' ),
			'description'      => __( 'The emails of Mankai\'s an add-on may send its own version of (the reply to a new inquiry, the review request) and which add-on sends each now (`taken_by`, empty when Mankai does). An add-on takes one over with the mankai_api_email_takeover filter. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'events' ),
				'properties' => array(
					'events' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'required'   => array( 'key', 'label', 'taken_by' ),
							'properties' => array(
								'key'      => array( 'type' => 'string' ),
								'label'    => array( 'type' => 'string' ),
								'taken_by' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			'execute_callback' => 'mankai_api_email_takeover_list',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_api_register_email_send_ability();
}
add_action( 'mankai_api_init', 'mankai_api_register_email_abilities', 5 );

/**
 * Register `email.send`.
 *
 * @return void
 */
function mankai_api_register_email_send_ability() {
	mankai_register_ability(
		'email.send',
		array(
			'label'            => __( 'Send an email', 'mankai-crm' ),
			'description'      => __( 'Sends one email from the studio through Mankai\'s own sending, for an app\'s mail when the studio has no sending service. `stream` is service (the default) or marketing; an address stopped on that stream is not sent to (`suppressed`, with `reasons`). A marketing email gets the address\'s unsubscribe headers when none are given. Only List-Unsubscribe headers are taken. Sent twice with the same `idempotency_key`, it goes once.', 'mankai-crm' ),
			'scope'            => 'messages.write',
			'risk'             => 'sends-to-clients',
			'assistants'       => false,
			'input_schema'     => array(
				'required'   => array( 'to', 'subject' ),
				'properties' => mankai_api_email_send_properties(),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'sent', 'suppressed', 'reasons' ),
				'properties' => array(
					'sent'       => array( 'type' => 'boolean' ),
					'suppressed' => array( 'type' => 'boolean' ),
					'reasons'    => mankai_api_string_list_schema(),
				),
			),
			'execute_callback' => 'mankai_api_email_send',
			'dry_run_callback' => 'mankai_api_email_send_dry',
			'editable'         => array( 'subject' ),
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}

/**
 * `email.send`'s input.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_email_send_properties() {
	return array(
		'to'              => mankai_api_email_schema(),
		'subject'         => array(
			'type'      => 'string',
			'minLength' => 1,
			'maxLength' => 200,
		),
		// HTML is kept as written here (a pattern keeps a string as checked) and cleaned for email when sent.
		'html'            => array(
			'type'      => 'string',
			'maxLength' => 500000,
			'pattern'   => '^[\s\S]*$',
		),
		'text'            => array(
			'type'      => 'string',
			'format'    => 'textarea-field',
			'maxLength' => 100000,
		),
		'reply_to'        => mankai_api_email_schema(),
		'from_name'       => array(
			'type'      => 'string',
			'maxLength' => 100,
		),
		'headers'         => array(
			'type'     => 'array',
			'maxItems' => 5,
			// One line each, kept as written (a header's <address> is not a tag).
			'items'    => array(
				'type'      => 'string',
				'maxLength' => 1000,
				'pattern'   => '^[^\r\n]*$',
			),
		),
		'stream'          => array(
			'type'    => 'string',
			'enum'    => array( 'service', 'marketing' ),
			'default' => 'service',
		),
		'idempotency_key' => array(
			'type'    => 'string',
			'pattern' => '^[A-Za-z0-9._:-]{8,64}$',
		),
	);
}

/**
 * The emails an add-on may take over: key => what it is called.
 *
 * @return array<string,string>
 */
function mankai_api_email_takeover_keys() {
	$defs  = function_exists( 'mankai_portal_email_events_get_event_definitions' ) ? (array) mankai_portal_email_events_get_event_definitions() : array();
	$stock = array(
		'lead_auto_reply' => __( 'Reply to a new inquiry', 'mankai-crm' ),
		'review_request'  => __( 'Review request', 'mankai-crm' ),
	);
	foreach ( $stock as $key => $label ) {
		$own           = is_array( $defs[ $key ] ?? null ) ? (string) ( $defs[ $key ]['label'] ?? '' ) : '';
		$stock[ $key ] = '' !== $own ? $own : $label;
	}
	return $stock;
}

/**
 * `email.takeover-list`.
 *
 * @return array<string,mixed>
 */
function mankai_api_email_takeover_list() {
	/** This filter is documented in src/api/slots.php (`mankai_api_email_takeover`). */
	$taken  = apply_filters( 'mankai_api_email_takeover', array() );
	$taken  = is_array( $taken ) ? $taken : array();
	$events = array();
	foreach ( mankai_api_email_takeover_keys() as $key => $label ) {
		$events[] = array(
			'key'      => $key,
			'label'    => $label,
			'taken_by' => isset( $taken[ $key ] ) && is_scalar( $taken[ $key ] ) ? sanitize_text_field( (string) $taken[ $key ] ) : '',
		);
	}
	return array( 'events' => $events );
}

/**
 * HTML an app sent, cleaned for an email: the post content WordPress allows, plus the parts an email's layout uses
 * (its head and style sheet, table attributes). Scripts, forms and frames go.
 *
 * @param string $html As sent.
 * @return string
 */
function mankai_api_email_html( $html ) {
	if ( ! function_exists( 'wp_kses' ) || ! function_exists( 'wp_kses_allowed_html' ) ) {
		return (string) $html;
	}
	$allowed = wp_kses_allowed_html( 'post' );
	$layout  = array(
		'style'   => true,
		'class'   => true,
		'align'   => true,
		'valign'  => true,
		'bgcolor' => true,
		'width'   => true,
		'height'  => true,
	);
	foreach ( array( 'html', 'head', 'body', 'title', 'center', 'table', 'tbody', 'thead', 'tr', 'td', 'th', 'div', 'span', 'img', 'a', 'p' ) as $tag ) {
		$allowed[ $tag ] = array_merge( is_array( $allowed[ $tag ] ?? null ) ? $allowed[ $tag ] : array(), $layout );
	}
	$allowed['table'] = array_merge(
		$allowed['table'],
		array(
			'role'        => true,
			'border'      => true,
			'cellpadding' => true,
			'cellspacing' => true,
		)
	);
	$allowed['meta']  = array(
		'name'       => true,
		'content'    => true,
		'charset'    => true,
		'http-equiv' => true,
	);
	$allowed['style'] = array(
		'type'  => true,
		'media' => true,
	);
	return wp_kses( (string) $html, $allowed );
}

/**
 * An email's body: its HTML cleaned for email, else its text as HTML; '' when it has neither.
 *
 * @param array<string,mixed> $input Clean input.
 * @return string
 */
function mankai_api_email_body( array $input ) {
	$html = trim( (string) ( $input['html'] ?? '' ) );
	if ( '' !== $html ) {
		return mankai_api_email_html( $html );
	}
	$text = trim( (string) ( $input['text'] ?? '' ) );
	return '' !== $text ? nl2br( esc_html( $text ) ) : '';
}

/**
 * The headers an email goes out with: only List-Unsubscribe lines of those sent, on one line each; for a marketing
 * email with none, the address's own (contacts.unsubscribe-link).
 *
 * @param array<string,mixed> $input Clean input.
 * @return string[]
 */
function mankai_api_email_headers( array $input ) {
	$out = array();
	foreach ( (array) ( $input['headers'] ?? array() ) as $line ) {
		$line = trim( str_replace( array( "\r", "\n" ), '', (string) $line ) );
		if ( 0 === stripos( $line, 'List-Unsubscribe' ) ) {
			$out[] = $line;
		}
	}
	if ( ! $out && 'marketing' === $input['stream'] && function_exists( 'mankai_unsubscribe_headers' ) ) {
		$out = array_values( array_map( 'strval', (array) mankai_unsubscribe_headers( (string) $input['to'], 'marketing' ) ) );
	}
	return $out;
}

/**
 * Why an address may not be sent to on a stream: the suppression's reasons, empty when it may.
 *
 * @param array<string,mixed> $input Clean input.
 * @return string[]
 */
function mankai_api_email_blocks( array $input ) {
	if ( ! function_exists( 'mankai_suppression_blocks' ) ) {
		return array();
	}
	return array_values( array_map( 'strval', (array) mankai_suppression_blocks( (string) $input['to'], (string) $input['stream'] ) ) );
}

/**
 * `email.send`: who would get what.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_email_send_dry( array $input ) {
	if ( ! function_exists( 'mankai_mail' ) ) {
		return mankai_api_email_unavailable();
	}
	$blocks = mankai_api_email_blocks( $input );
	return array(
		'summary' => $blocks
			/* translators: 1: an email address, 2: why, such as "unsubscribed". */
			? sprintf( __( 'Would not email %1$s: email to them is stopped (%2$s).', 'mankai-crm' ), (string) $input['to'], implode( ', ', $blocks ) )
			/* translators: 1: an email address, 2: the email's subject. */
			: sprintf( __( 'Would email %1$s: "%2$s".', 'mankai-crm' ), (string) $input['to'], (string) $input['subject'] ),
		'changes' => array( (string) $input['subject'] ),
	);
}

/**
 * The answer when this site cannot send email through Mankai.
 *
 * @return WP_Error
 */
function mankai_api_email_unavailable() {
	return new WP_Error( 'mankai_api_unavailable', __( 'Email cannot be sent through Mankai on this site.', 'mankai-crm' ), array( 'status' => 503 ) );
}

/**
 * Where a sent email's answer is kept for its idempotency key, or '' without one.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return string
 */
function mankai_api_email_sent_key( array $input, array $context ) {
	$key = (string) ( $input['idempotency_key'] ?? '' );
	return '' !== $key ? 'mankai_api_mail_' . md5( mankai_api_call_via( $context ) . '|' . $key ) : '';
}

/**
 * `email.send`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_email_send( array $input, array $context = array() ) {
	if ( ! function_exists( 'mankai_mail' ) ) {
		return mankai_api_email_unavailable();
	}
	$blocks = mankai_api_email_blocks( $input );
	if ( $blocks ) {
		return array(
			'sent'       => false,
			'suppressed' => true,
			'reasons'    => $blocks,
		);
	}
	$key  = mankai_api_email_sent_key( $input, $context );
	$seen = '' !== $key ? get_transient( $key ) : false;
	if ( is_array( $seen ) ) {
		return $seen;
	}
	$html = mankai_api_email_body( $input );
	if ( '' === $html ) {
		return new WP_Error(
            'mankai_api_invalid',
            __( 'Some of the input is not right.', 'mankai-crm' ),
            array(
				'status' => 400,
				'fields' => array( 'html' => __( 'Give the email\'s html or its text.', 'mankai-crm' ) ),
            )
        );
	}
	$args = array(
		'stream'          => (string) $input['stream'],
		'headers'         => mankai_api_email_headers( $input ),
		'reply_to'        => (string) ( $input['reply_to'] ?? '' ),
		'from_name'       => (string) ( $input['from_name'] ?? '' ),
		'event_key'       => 'api_email',
		'context_type'    => 'api',
		'idempotency_key' => '' !== $key ? substr( 'api:' . (string) $input['idempotency_key'], 0, 64 ) : '',
	);
	$done = array(
		'sent'       => (bool) mankai_mail( (string) $input['to'], (string) $input['subject'], $html, array_filter( $args ) ),
		'suppressed' => false,
		'reasons'    => array(),
	);
	if ( '' !== $key && $done['sent'] ) {
		set_transient( $key, $done, DAY_IN_SECONDS );
	}
	return $done;
}
