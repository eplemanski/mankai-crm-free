<?php
/**
 * Abilities: what changes a person's email standing (`contacts.consent-record`, `contacts.consent-withdraw`,
 * `contacts.suppress`, `contacts.unsuppress`). They write through src/features/consent/ (mankai_consent_record(),
 * mankai_suppression_add(), mankai_suppression_remove()), which keeps every change and fires the events
 * (client.unsubscribed, email.bounced, email.complained).
 *
 * Mankai fills in who made a change: the app's connection (`via`), the staff member signed in (`by_user`), and for an
 * add-on's form on the person's own visit, their address (kept only as a hash).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the contact abilities that change something.
 *
 * @return void
 */
function mankai_api_register_contact_write_abilities() {
	$state = mankai_api_consent_state_schema();
	mankai_register_ability(
		'contacts.consent-record',
		array(
			'label'            => __( 'Record marketing consent', 'mankai-crm' ),
			'description'      => __( 'Writes down that someone agreed to (or confirmed, or withdrew from) the studio\'s marketing email: on what basis, where, the exact words they saw and their version, whether they were offered a way out, the topics and their country. Every change is kept; nothing is overwritten. It sends nothing.', 'mankai-crm' ),
			'scope'            => 'clients.write',
			'risk'             => 'write',
			'input_schema'     => array(
				'required'   => array( 'email' ),
				'properties' => mankai_api_consent_record_properties(),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'id', 'state' ),
				'properties' => array(
					'id'    => array( 'type' => 'integer' ),
					'state' => $state,
				),
			),
			'execute_callback' => 'mankai_api_contacts_consent_record',
			'dry_run_callback' => 'mankai_api_contacts_consent_record_dry',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'contacts.consent-withdraw',
		array(
			'label'            => __( 'Withdraw marketing consent', 'mankai-crm' ),
			'description'      => __( 'Writes down that someone took back their agreement to marketing email, and how (`how`: where it came from, such as preference-page or staff). To stop email to them as well, use contacts.suppress. It sends nothing.', 'mankai-crm' ),
			'scope'            => 'clients.write',
			'risk'             => 'write',
			'input_schema'     => array(
				'required'   => array( 'email' ),
				'properties' => array(
					'email' => mankai_api_email_schema(),
					'how'   => mankai_api_consent_source_schema(),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'state' ),
				'properties' => array( 'state' => $state ),
			),
			'execute_callback' => 'mankai_api_contacts_consent_withdraw',
			'dry_run_callback' => 'mankai_api_contacts_consent_withdraw_dry',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_api_register_suppression_write_abilities();
}
add_action( 'mankai_api_init', 'mankai_api_register_contact_write_abilities', 5 );

/**
 * Register `contacts.suppress` and `contacts.unsuppress`.
 *
 * @return void
 */
function mankai_api_register_suppression_write_abilities() {
	mankai_register_ability(
		'contacts.suppress',
		array(
			'label'            => __( 'Stop email to an address', 'mankai-crm' ),
			'description'      => __( 'Stops email to an address: `unsubscribed` and `complained` stop marketing email, `bounced` (a hard bounce) and `invalid` stop every email, service mail too; `manual` stops marketing unless `stream` says all. Mankai\'s own mail honours it at once. Doing it twice changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.write',
			'risk'             => 'write',
			'input_schema'     => array(
				'required'   => array( 'email', 'reason' ),
				'properties' => array(
					'email'  => mankai_api_email_schema(),
					'reason' => array(
						'type' => 'string',
						'enum' => array( 'unsubscribed', 'complained', 'bounced', 'manual', 'invalid' ),
					),
					'stream' => array(
						'type' => 'string',
						'enum' => array( 'marketing', 'all' ),
					),
					'detail' => array(
						'type'      => 'string',
						'maxLength' => 191,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'email', 'stream', 'reason', 'added' ),
				'properties' => array(
					'email'  => array( 'type' => 'string' ),
					'stream' => array( 'type' => 'string' ),
					'reason' => array( 'type' => 'string' ),
					'added'  => array( 'type' => 'boolean' ),
				),
			),
			'execute_callback' => 'mankai_api_contacts_suppress',
			'dry_run_callback' => 'mankai_api_contacts_suppress_dry',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'contacts.unsuppress',
		array(
			'label'            => __( 'Let email go to an address again', 'mankai-crm' ),
			'description'      => __( 'Takes an address off the stopped list, on one stream (`marketing` or `all`) or every stream (left out). Only when the person asked for it: an unsubscribe must be honoured.', 'mankai-crm' ),
			'scope'            => 'clients.write',
			'risk'             => 'write',
			'input_schema'     => array(
				'required'   => array( 'email' ),
				'properties' => array(
					'email'  => mankai_api_email_schema(),
					'stream' => array(
						'type'    => 'string',
						'enum'    => array( '', 'marketing', 'all' ),
						'default' => '',
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'removed' ),
				'properties' => array( 'removed' => array( 'type' => 'integer' ) ),
			),
			'execute_callback' => 'mankai_api_contacts_unsuppress',
			'dry_run_callback' => 'mankai_api_contacts_unsuppress_dry',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}

/**
 * Where a consent change came from.
 *
 * @return array<string,mixed>
 */
function mankai_api_consent_source_schema() {
	return array(
		'type'    => 'string',
		'enum'    => array( 'inquiry-form', 'booking-form', 'signup-form', 'import', 'staff', 'preference-page', 'unsubscribe-link', 'one-click', 'sending-service', 'api' ),
		'default' => 'api',
	);
}

/**
 * `contacts.consent-record`'s input: mankai_consent_record()'s, less what Mankai fills in itself.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_consent_record_properties() {
	$id = array(
		'type'    => 'integer',
		'minimum' => 1,
	);
	return array(
		'email'           => mankai_api_email_schema(),
		'action'          => array(
			'type'    => 'string',
			'enum'    => array( 'given', 'confirmed', 'withdrawn' ),
			'default' => 'given',
		),
		'basis'           => array(
			'type'    => 'string',
			'enum'    => array( '', 'express', 'soft-opt-in', 'implied-purchase', 'implied-inquiry', 'business' ),
			'default' => '',
		),
		'source'          => mankai_api_consent_source_schema(),
		'wording'         => array(
			'type'      => 'string',
			'format'    => 'textarea-field',
			'maxLength' => 2000,
		),
		'wording_version' => array(
			'type'      => 'string',
			'maxLength' => 40,
		),
		'first_name'      => array(
			'type'      => 'string',
			'maxLength' => 100,
		),
		'optout_offered'  => array( 'type' => 'boolean' ),
		'topics'          => array(
			'type'     => 'array',
			'maxItems' => 20,
			'items'    => array(
				'type'    => 'string',
				'pattern' => '^[a-z0-9][a-z0-9_-]{0,39}$',
			),
		),
		'country'         => array(
			'type'    => 'string',
			'pattern' => '^([A-Za-z]{2})?$',
		),
		'lead_id'         => $id,
		'user_id'         => $id,
		'contact_id'      => $id,
	);
}

/**
 * Who made a change, as the consent log keeps it: `via`, `by_user` and `ip`.
 *
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>
 */
function mankai_api_consent_actor( array $context ) {
	return array(
		'via'     => mankai_api_call_via( $context ),
		'by_user' => mankai_api_call_staff(),
		'ip'      => mankai_api_call_ip( $context ),
	);
}

/**
 * Why a consent or suppression change cannot be made: the consent log is not on this site, or (for an AI assistant)
 * the address is a client kept away from AI. Null when it can.
 *
 * @param string              $email   The address.
 * @param array<string,mixed> $context The call's context.
 * @param bool                $ready   Whether the consent functions the change needs are there.
 * @return WP_Error|null
 */
function mankai_api_contact_change_refusal( $email, array $context, $ready ) {
	if ( ! $ready ) {
		return mankai_api_consent_unavailable();
	}
	return mankai_api_address_hidden_from_ai( (string) $email, $context );
}

/**
 * `contacts.consent-record`: what it would write.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_consent_record_dry( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_consent_record' ) && function_exists( 'mankai_consent_state' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	return array(
		/* translators: 1: what is recorded (given, confirmed or withdrawn), 2: an email address. */
		'summary' => sprintf( __( 'Would record marketing consent %1$s for %2$s.', 'mankai-crm' ), (string) $input['action'], (string) $input['email'] ),
		'changes' => array_values( array_filter( array( (string) $input['basis'], (string) $input['source'] ) ) ),
	);
}

/**
 * `contacts.consent-record`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_consent_record( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_consent_record' ) && function_exists( 'mankai_consent_state' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	if ( isset( $input['country'] ) ) {
		$input['country'] = mankai_api_country( $input['country'] );
	}
	$id = mankai_consent_record( array_merge( $input, mankai_api_consent_actor( $context ) ) );
	if ( is_wp_error( $id ) ) {
		return new WP_Error( 'mankai_api_invalid', $id->get_error_message(), array( 'status' => 400 ) );
	}
	return array(
		'id'    => (int) $id,
		'state' => (array) mankai_consent_state( (string) $input['email'] ),
	);
}

/**
 * `contacts.consent-withdraw`: what it would write.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_consent_withdraw_dry( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_consent_record' ) && function_exists( 'mankai_consent_state' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	return array(
		/* translators: %s: an email address. */
		'summary' => sprintf( __( 'Would record that %s withdrew their marketing consent.', 'mankai-crm' ), (string) $input['email'] ),
		'changes' => array( (string) $input['how'] ),
	);
}

/**
 * `contacts.consent-withdraw`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_consent_withdraw( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_consent_record' ) && function_exists( 'mankai_consent_state' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	$args = array(
		'email'  => (string) $input['email'],
		'action' => 'withdrawn',
		'source' => (string) $input['how'],
	);
	$id   = mankai_consent_record( array_merge( $args, mankai_api_consent_actor( $context ) ) );
	if ( is_wp_error( $id ) ) {
		return new WP_Error( 'mankai_api_invalid', $id->get_error_message(), array( 'status' => 400 ) );
	}
	return array( 'state' => (array) mankai_consent_state( (string) $input['email'] ) );
}

/**
 * The stream a suppression goes on: the one asked for, else the reason's own (section 1.1 of the Phase 0 contract).
 *
 * @param array<string,mixed> $input Clean input.
 * @return string `marketing` or `all`.
 */
function mankai_api_suppress_stream( array $input ) {
	if ( isset( $input['stream'] ) && '' !== (string) $input['stream'] ) {
		return (string) $input['stream'];
	}
	return in_array( (string) $input['reason'], array( 'bounced', 'invalid' ), true ) ? 'all' : 'marketing';
}

/**
 * `contacts.suppress`: what it would stop.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_suppress_dry( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_suppression_add' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	$all = 'all' === mankai_api_suppress_stream( $input );
	return array(
		'summary' => $all
			/* translators: 1: an email address, 2: why, such as "bounced". */
			? sprintf( __( 'Would stop every email to %1$s (%2$s).', 'mankai-crm' ), (string) $input['email'], (string) $input['reason'] )
			/* translators: 1: an email address, 2: why, such as "unsubscribed". */
			: sprintf( __( 'Would stop marketing email to %1$s (%2$s).', 'mankai-crm' ), (string) $input['email'], (string) $input['reason'] ),
		'changes' => array(),
	);
}

/**
 * `contacts.suppress`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_suppress( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_suppression_add' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	$stream = mankai_api_suppress_stream( $input );
	$actor  = mankai_api_consent_actor( $context );
	$from   = in_array( (string) $input['reason'], array( 'bounced', 'complained', 'invalid' ), true ) ? 'sending-service' : 'api';
	$added  = mankai_suppression_add(
		(string) $input['email'],
		(string) $input['reason'],
		array(
			'stream'  => $stream,
			'source'  => $from,
			'detail'  => (string) ( $input['detail'] ?? '' ),
			'via'     => $actor['via'],
			'by_user' => $actor['by_user'],
		)
	);
	return array(
		'email'  => (string) $input['email'],
		'stream' => $stream,
		'reason' => (string) $input['reason'],
		'added'  => (bool) $added,
	);
}

/**
 * `contacts.unsuppress`: what it would let through.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_unsuppress_dry( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_suppression_remove' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	return array(
		/* translators: %s: an email address. */
		'summary' => sprintf( __( 'Would let email go to %s again.', 'mankai-crm' ), (string) $input['email'] ),
		'changes' => array_values( array_filter( array( (string) $input['stream'] ) ) ),
	);
}

/**
 * `contacts.unsuppress`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_contacts_unsuppress( array $input, array $context = array() ) {
	$refused = mankai_api_contact_change_refusal( (string) $input['email'], $context, function_exists( 'mankai_suppression_remove' ) );
	if ( null !== $refused ) {
		return $refused;
	}
	return array( 'removed' => (int) mankai_suppression_remove( (string) $input['email'], (string) $input['stream'] ) );
}
