<?php
/**
 * Abilities: what Mankai knows about a person's email (`contacts.consent`, `contacts.language`,
 * `contacts.suppression-check`, `contacts.suppression-list`, `contacts.unsubscribe-link`). The consent log and the
 * suppression list are src/features/consent/'s; these read them for an app that sends email for the studio, which
 * checks every address here before it writes.
 *
 * Nothing about a client kept away from AI is shown to an AI assistant: an answer naming one is not found, and rows
 * about one are left out.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the contact abilities that read.
 *
 * @return void
 */
function mankai_api_register_contact_abilities() {
	mankai_register_ability(
		'contacts.consent',
		array(
			'label'            => __( 'Marketing consent of an address', 'mankai-crm' ),
			'description'      => __( 'Whether someone agreed to the studio\'s marketing email, how and when (the words they saw, the version of them, where), whether it is stopped (suppressed) and why, the last 20 changes, the language Mankai writes to them in, and their lead and client. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => mankai_api_email_input(),
			'output_schema'    => mankai_api_contacts_consent_schema(),
			'execute_callback' => 'mankai_api_contacts_consent',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'contacts.language',
		array(
			'label'            => __( 'Language of a person', 'mankai-crm' ),
			'description'      => __( 'The language Mankai writes to someone in, by email, client_id or lead_id (give one): the client\'s own, else the language their inquiry form was shown in, else the studio\'s language for clients. `source` says which. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'properties' => array(
					'email'     => mankai_api_email_schema(),
					'client_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'lead_id'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'locale', 'source' ),
				'properties' => array(
					'locale' => array( 'type' => 'string' ),
					'source' => array(
						'type' => 'string',
						'enum' => array( 'client', 'lead', 'studio' ),
					),
				),
			),
			'execute_callback' => 'mankai_api_contacts_language',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_api_register_suppression_read_abilities();
}
add_action( 'mankai_api_init', 'mankai_api_register_contact_abilities', 5 );

/**
 * Register `contacts.suppression-check` and `contacts.suppression-list` (and then `contacts.unsubscribe-link`).
 *
 * @return void
 */
function mankai_api_register_suppression_read_abilities() {
	mankai_register_ability(
		'contacts.suppression-check',
		array(
			'label'            => __( 'Check addresses before sending', 'mankai-crm' ),
			'description'      => __( 'For each address, whether an email on a stream may go: `marketing` (stopped by any unsubscribe, complaint or bounce) or `service` (stopped only by a hard bounce, an invalid address or staff stopping everything). Up to 1,000 at once. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'required'   => array( 'emails' ),
				'properties' => array(
					'emails' => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 1000,
						'items'    => mankai_api_email_schema(),
					),
					'stream' => array(
						'type'    => 'string',
						'enum'    => array( 'marketing', 'service' ),
						'default' => 'marketing',
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'results' ),
				'properties' => array(
					'results' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'required'   => array( 'email', 'blocked', 'reasons' ),
							'properties' => array(
								'email'   => array( 'type' => 'string' ),
								'blocked' => array( 'type' => 'boolean' ),
								'reasons' => mankai_api_string_list_schema(),
							),
						),
					),
				),
			),
			'execute_callback' => 'mankai_api_contacts_suppression_check',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'contacts.suppression-list',
		array(
			'label'            => __( 'Stopped addresses', 'mankai-crm' ),
			'description'      => __( 'The addresses email is stopped to, one page at a time, newest first: since a time (ISO 8601), on one stream (`marketing` or `all`). Each with why and where it came from. For keeping a sending service\'s own list in step. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'properties' => array_merge(
					array(
						'since'  => array(
							'type'    => 'string',
							'pattern' => mankai_api_iso_pattern(),
						),
						'stream' => array(
							'type'    => 'string',
							'enum'    => array( '', 'marketing', 'all' ),
							'default' => '',
						),
					),
					mankai_api_paging_schema( 1000, 500 )
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'rows', 'total', 'page' ),
				'properties' => array(
					'rows'  => array(
						'type'  => 'array',
						'items' => mankai_api_suppression_row_schema(),
					),
					'total' => array( 'type' => 'integer' ),
					'page'  => array( 'type' => 'integer' ),
				),
			),
			'execute_callback' => 'mankai_api_contacts_suppression_list',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_api_register_unsubscribe_link_ability();
}

/**
 * Register `contacts.unsubscribe-link`.
 *
 * @return void
 */
function mankai_api_register_unsubscribe_link_ability() {
	mankai_register_ability(
		'contacts.unsubscribe-link',
		array(
			'label'            => __( 'Unsubscribe link for an address', 'mankai-crm' ),
			'description'      => __( 'The address\'s own unsubscribe link (it works for as long as Mankai is installed, with no sign-in) and the List-Unsubscribe headers that make mail apps show their one-click unsubscribe. Put both in every marketing email. It changes nothing. A link on stream `all` stops every email, invoices and sign-in codes too, for whoever uses it, so only an app that may change clients (clients.write) gets one, and never an AI assistant.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'required'   => array( 'email' ),
				'properties' => array(
					'email'  => mankai_api_email_schema(),
					'stream' => array(
						'type'    => 'string',
						'enum'    => array( 'marketing', 'all' ),
						'default' => 'marketing',
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'url', 'headers' ),
				'properties' => array(
					'url'     => array( 'type' => 'string' ),
					'headers' => mankai_api_string_list_schema(),
				),
			),
			'execute_callback' => 'mankai_api_contacts_unsubscribe_link',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}

/**
 * An email address input.
 *
 * @return array<string,mixed>
 */
function mankai_api_email_schema() {
	return array(
		'type'      => 'string',
		'format'    => 'email',
		'maxLength' => 191,
	);
}

/**
 * An input that is one email address, required.
 *
 * @return array<string,mixed>
 */
function mankai_api_email_input() {
	return array(
		'required'   => array( 'email' ),
		'properties' => array( 'email' => mankai_api_email_schema() ),
	);
}

/**
 * A list of strings.
 *
 * @return array<string,mixed>
 */
function mankai_api_string_list_schema() {
	return array(
		'type'  => 'array',
		'items' => array( 'type' => 'string' ),
	);
}

/**
 * A suppression row as the API gives it.
 *
 * @return array<string,mixed>
 */
function mankai_api_suppression_row_schema() {
	$text = array( 'type' => 'string' );
	return array(
		'type'       => 'object',
		'required'   => array( 'email', 'stream', 'reason' ),
		'properties' => array(
			'email'      => $text,
			'stream'     => $text,
			'reason'     => $text,
			'source'     => $text,
			'created_at' => $text,
		),
	);
}

/**
 * Someone's marketing consent (mankai_consent_state()'s shape).
 *
 * @return array<string,mixed>
 */
function mankai_api_consent_state_schema() {
	$text = array( 'type' => 'string' );
	return array(
		'type'       => 'object',
		'required'   => array( 'email', 'status', 'suppressed' ),
		'properties' => array(
			'email'           => $text,
			'status'          => array(
				'type' => 'string',
				'enum' => mankai_api_consent_values(),
			),
			'basis'           => $text,
			'source'          => $text,
			'given_at'        => $text,
			'confirmed_at'    => $text,
			'withdrawn_at'    => $text,
			'withdrawn_how'   => $text,
			'wording_version' => $text,
			'optout_offered'  => array( 'type' => 'boolean' ),
			'topics'          => mankai_api_string_list_schema(),
			'country'         => $text,
			'suppressed'      => array( 'type' => 'boolean' ),
			'suppression'     => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'stream'     => $text,
						'reason'     => $text,
						'created_at' => $text,
					),
				),
			),
		),
	);
}

/**
 * `contacts.consent`'s answer: the consent, its history, the person's language, lead and client.
 *
 * @return array<string,mixed>
 */
function mankai_api_contacts_consent_schema() {
	$schema                            = mankai_api_consent_state_schema();
	$schema['required']                = array_merge( $schema['required'], array( 'history', 'language', 'lead_id', 'client_id' ) );
	$schema['properties']['history']   = array(
		'type'  => 'array',
		'items' => array( 'type' => 'object' ),
	);
	$schema['properties']['language']  = array( 'type' => 'string' );
	$schema['properties']['lead_id']   = array( 'type' => 'integer' );
	$schema['properties']['client_id'] = array( 'type' => 'integer' );
	return $schema;
}

/**
 * The answer when the consent log is not on this site.
 *
 * @return WP_Error
 */
function mankai_api_consent_unavailable() {
	return new WP_Error( 'mankai_api_unavailable', __( 'Marketing consent is not available on this site.', 'mankai-crm' ), array( 'status' => 503 ) );
}

/**
 * `contacts.consent`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_consent( array $input ) {
	if ( ! function_exists( 'mankai_consent_state' ) ) {
		return mankai_api_consent_unavailable();
	}
	$email   = (string) $input['email'];
	$person  = mankai_api_person_of_email( $email );
	$state   = mankai_consent_state( $email );
	$history = function_exists( 'mankai_consent_history' ) ? mankai_consent_history( $email, 20 ) : array();
	return array_merge(
		is_array( $state ) ? $state : array(),
		array(
			'history'   => array_values( is_array( $history ) ? $history : array() ),
			'language'  => mankai_api_language_of( $person['client_id'], $person['lead_id'] )['locale'],
			'lead_id'   => $person['lead_id'],
			'client_id' => $person['client_id'],
		)
	);
}

/**
 * The client and lead `contacts.language` asks about, or why not.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array{client_id:int,lead_id:int}|WP_Error
 */
function mankai_api_language_subject( array $input ) {
	if ( isset( $input['client_id'] ) ) {
		$user = get_userdata( (int) $input['client_id'] );
		if ( ! $user instanceof WP_User || ! mankai_api_is_client( $user ) ) {
			return new WP_Error( 'mankai_api_not_found', __( 'There is no client with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
		}
		return array(
			'client_id' => (int) $user->ID,
			'lead_id'   => 0,
		);
	}
	if ( isset( $input['lead_id'] ) ) {
		$lead = (int) $input['lead_id'];
		if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || MANKAI_PORTAL_LEAD_CPT !== get_post_type( $lead ) ) {
			return mankai_api_lead_not_found();
		}
		return array(
			'client_id' => absint( get_post_meta( $lead, 'mankai_client_user_id', true ) ),
			'lead_id'   => $lead,
		);
	}
	if ( isset( $input['email'] ) && '' !== (string) $input['email'] ) {
		return mankai_api_person_of_email( (string) $input['email'] );
	}
	return new WP_Error(
		'mankai_api_invalid',
		__( 'Some of the input is not right.', 'mankai-crm' ),
		array(
			'status' => 400,
			'fields' => array( 'email' => __( 'Give an email, a client_id or a lead_id.', 'mankai-crm' ) ),
		)
	);
}

/**
 * `contacts.language`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_language( array $input, array $context = array() ) {
	$who = mankai_api_language_subject( $input );
	if ( is_wp_error( $who ) ) {
		return $who;
	}
	$hidden = mankai_api_record_hidden_from_ai( $who['client_id'], $context );
	return null !== $hidden ? $hidden : mankai_api_language_of( $who['client_id'], $who['lead_id'] );
}

/**
 * The answer when the suppression list is not on this site.
 *
 * @return WP_Error
 */
function mankai_api_suppression_unavailable() {
	return new WP_Error( 'mankai_api_unavailable', __( 'The list of stopped addresses is not available on this site.', 'mankai-crm' ), array( 'status' => 503 ) );
}

/**
 * `contacts.suppression-check`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_suppression_check( array $input, array $context = array() ) {
	if ( ! function_exists( 'mankai_suppression_check_many' ) ) {
		return mankai_api_suppression_unavailable();
	}
	$emails  = array_values( array_unique( array_filter( array_map( 'strval', (array) $input['emails'] ) ) ) );
	$found   = array_change_key_case( (array) mankai_suppression_check_many( $emails, (string) $input['stream'] ), CASE_LOWER );
	$results = array();
	foreach ( $emails as $email ) {
		$reasons   = array_values( array_map( 'strval', (array) ( $found[ strtolower( $email ) ] ?? array() ) ) );
		$results[] = array(
			'email'   => $email,
			'blocked' => array() !== $reasons,
			'reasons' => $reasons,
		);
	}
	return array( 'results' => mankai_api_drop_kept_addresses( $results, $context ) );
}

/**
 * `contacts.suppression-list`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_suppression_list( array $input, array $context = array() ) {
	if ( ! function_exists( 'mankai_suppression_rows' ) ) {
		return mankai_api_suppression_unavailable();
	}
	$args = array(
		'page'     => (int) $input['page'],
		'per_page' => (int) $input['per_page'],
		'stream'   => (string) $input['stream'],
	);
	if ( isset( $input['since'] ) ) {
		$args['since'] = (string) $input['since'];
	}
	$got  = mankai_suppression_rows( $args );
	$rows = array();
	foreach ( (array) ( $got['rows'] ?? array() ) as $row ) {
		$rows[] = array(
			'email'      => (string) ( $row['email'] ?? '' ),
			'stream'     => (string) ( $row['stream'] ?? '' ),
			'reason'     => (string) ( $row['reason'] ?? '' ),
			'source'     => (string) ( $row['source'] ?? '' ),
			'created_at' => (string) ( $row['created_at'] ?? '' ),
		);
	}
	return array(
		'rows'  => mankai_api_drop_kept_addresses( $rows, $context ),
		'total' => (int) ( $got['total'] ?? 0 ),
		'page'  => (int) $input['page'],
	);
}

/**
 * `contacts.unsubscribe-link`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_unsubscribe_link( array $input, array $context = array() ) {
	if ( ! function_exists( 'mankai_unsubscribe_url' ) || ! function_exists( 'mankai_unsubscribe_headers' ) ) {
		return mankai_api_suppression_unavailable();
	}
	$hidden = mankai_api_address_hidden_from_ai( (string) $input['email'], $context );
	if ( null !== $hidden ) {
		return $hidden;
	}
	$refused = 'all' === (string) $input['stream'] ? mankai_api_unsubscribe_all_refusal( $context ) : null;
	if ( null !== $refused ) {
		return $refused;
	}
	return array(
		'url'     => (string) mankai_unsubscribe_url( (string) $input['email'], (string) $input['stream'] ),
		'headers' => array_values( array_map( 'strval', (array) mankai_unsubscribe_headers( (string) $input['email'], (string) $input['stream'] ) ) ),
	);
}

/**
 * Why a caller may not have a link that stops every email (stream `all`), or null when it may.
 *
 * Whoever POSTs such a link puts the address on stream `all`, which stops service mail too (invoices, booking
 * confirmations, portal sign-in codes), and the link never expires. That is the change contacts.suppress makes on
 * stream `all`, so it needs what that needs (clients.write), and an AI assistant never gets one: a read ability runs
 * without asking first and leaves no activity row.
 *
 * @param array<string,mixed> $context The call's context.
 * @return WP_Error|null
 */
function mankai_api_unsubscribe_all_refusal( array $context ) {
	if ( 'assistant' === ( $context['caller']['kind'] ?? '' ) ) {
		return new WP_Error( 'mankai_api_not_for_assistants', __( 'AI assistants may not get a link that stops every email.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( mankai_api_context_covers( $context, 'clients.write' ) ) {
		return null;
	}
	return new WP_Error(
		'mankai_api_scope_missing',
		/* translators: %s: a permission, such as "Clients and leads: see". */
		sprintf( __( 'This app has not been given this permission: %s.', 'mankai-crm' ), mankai_api_scope_label( 'clients.write' ) ),
		array(
			'status' => 403,
			'scope'  => 'clients.write',
		)
	);
}
