<?php
/**
 * Abilities: leads (`leads.list`, `leads.get`, `leads.stage`). A lead is an inquiry: someone who wrote through the
 * contact form or a booking form that takes inquiries, or whom staff added. It is read through the forms' own
 * functions (mankai_fb_get_lead(), mankai_fb_update_lead()), so a stage changed here is the same change staff make.
 *
 * A lead linked to a client kept away from AI is hidden from AI assistants like the client (it carries `client_id`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the lead abilities.
 *
 * @return void
 */
function mankai_api_register_lead_abilities() {
	$lead_id  = array(
		'type'    => 'integer',
		'minimum' => 1,
	);
	$statuses = mankai_api_lead_statuses();
	mankai_register_ability(
		'leads.list',
		array(
			'label'            => __( 'List leads', 'mankai-crm' ),
			'description'      => __( 'Inquiries, newest first, one page at a time: by stage, by the day they came in (`since` and `until`, the studio\'s days), or gone quiet (`quiet_days`: the lead untouched for at least that many days). Each with its contact details, service, a short excerpt of the message, language, consent and quotes. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'properties' => array_merge(
					array(
						'status'     => array(
							'type'    => 'string',
							'enum'    => array_merge( array( '' ), $statuses ),
							'default' => '',
						),
						'since'      => mankai_api_day_schema(),
						'until'      => mankai_api_day_schema(),
						'quiet_days' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 3650,
							'default' => 0,
						),
					),
					mankai_api_paging_schema( 200, 50 )
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'leads', 'total', 'page' ),
				'properties' => array(
					'leads' => array(
						'type'  => 'array',
						'items' => mankai_api_lead_schema(),
					),
					'total' => array( 'type' => 'integer' ),
					'page'  => array( 'type' => 'integer' ),
				),
			),
			'execute_callback' => 'mankai_api_leads_list',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'leads.get',
		array(
			'label'            => __( 'One lead', 'mankai-crm' ),
			'description'      => __( 'One inquiry by id: contact details, stage, service, a short excerpt of the message, language, consent and quotes. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'required'   => array( 'lead_id' ),
				'properties' => array( 'lead_id' => $lead_id ),
			),
			'output_schema'    => mankai_api_lead_schema(),
			'execute_callback' => 'mankai_api_leads_get',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'leads.stage',
		array(
			'label'            => __( 'Move a lead to a stage', 'mankai-crm' ),
			'description'      => __( 'Sets an inquiry\'s stage (new, contacted, qualified, quoted, converted or archived), as staff do on the lead. It sends nothing and makes no session: converted only marks it.', 'mankai-crm' ),
			'scope'            => 'clients.write',
			'risk'             => 'write',
			'input_schema'     => array(
				'required'   => array( 'lead_id', 'status' ),
				'properties' => array(
					'lead_id' => $lead_id,
					'status'  => array(
						'type' => 'string',
						'enum' => $statuses,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'lead_id', 'status', 'summary' ),
				'properties' => array(
					'lead_id' => array( 'type' => 'integer' ),
					'status'  => array( 'type' => 'string' ),
					'summary' => array( 'type' => 'string' ),
				),
			),
			'execute_callback' => 'mankai_api_leads_stage',
			'dry_run_callback' => 'mankai_api_leads_stage_dry',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_lead_abilities', 5 );

/**
 * The stages a lead can be at.
 *
 * @return string[]
 */
function mankai_api_lead_statuses() {
	return array( 'new', 'contacted', 'qualified', 'quoted', 'converted', 'archived' );
}

/**
 * A day input (`Y-m-d`).
 *
 * @return array<string,mixed>
 */
function mankai_api_day_schema() {
	return array(
		'type'    => 'string',
		'pattern' => '^\d{4}-\d{2}-\d{2}$',
	);
}

/**
 * A lead, as the lead abilities answer it.
 *
 * @return array<string,mixed>
 */
function mankai_api_lead_schema() {
	$text = array( 'type' => 'string' );
	return array(
		'type'       => 'object',
		'required'   => array( 'id', 'name', 'email', 'status', 'created', 'client_id', 'consent', 'suppressed' ),
		'properties' => array(
			'id'                  => array( 'type' => 'integer' ),
			'name'                => $text,
			'first_name'          => $text,
			'last_name'           => $text,
			'email'               => $text,
			'phone'               => $text,
			'status'              => $text,
			'service'             => $text,
			'source'              => $text,
			'message_excerpt'     => array(
				'type'      => 'string',
				'maxLength' => 300,
			),
			'created'             => $text,
			'updated'             => $text,
			'last_activity'       => $text,
			'last_staff_reply_at' => $text,
			'language'            => $text,
			'country'             => $text,
			'client_id'           => array( 'type' => 'integer' ),
			'quote_ids'           => array(
				'type'  => 'array',
				'items' => array( 'type' => 'integer' ),
			),
			'consent'             => array(
				'type' => 'string',
				'enum' => mankai_api_consent_values(),
			),
			'suppressed'          => array( 'type' => 'boolean' ),
		),
	);
}

/**
 * The first answer of a lead's form that is filled, of those named.
 *
 * @param array<string,mixed> $answers The lead's form answers.
 * @param string[]            $keys    Field ids, in order.
 * @return string
 */
function mankai_api_lead_answer( array $answers, array $keys ) {
	foreach ( $keys as $key ) {
		$value = $answers[ $key ] ?? '';
		$value = is_array( $value ) ? implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : (string) $value;
		$value = sanitize_text_field( $value );
		if ( '' !== $value ) {
			return $value;
		}
	}
	return '';
}

/**
 * The conversation a lead's messages are in (the contact form's), or an empty array.
 *
 * @param int $lead_id The lead.
 * @return array<string,mixed>
 */
function mankai_api_lead_conversation( $lead_id ) {
	$id   = absint( get_post_meta( (int) $lead_id, '_mankai_conversation_id', true ) );
	$conv = $id && function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $id ) : null;
	return is_array( $conv ) ? $conv : array();
}

/**
 * The quotes made for each of some leads: lead id => quote ids, oldest first.
 *
 * @param int[] $lead_ids The leads.
 * @return array<int,int[]>
 */
function mankai_api_lead_quote_ids( array $lead_ids ) {
	$lead_ids = array_values( array_filter( array_map( 'absint', $lead_ids ) ) );
	$out      = array_fill_keys( $lead_ids, array() );
	if ( ! $lead_ids || ! defined( 'MANKAI_QUOTE_CPT' ) ) {
		return $out;
	}
	$quotes = get_posts(
		array(
			'post_type'      => MANKAI_QUOTE_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the quotes of one page of leads.
				array(
					'key'     => 'mankai_lead_id',
					'value'   => $lead_ids,
					'compare' => 'IN',
				),
			),
		)
	);
	foreach ( $quotes as $quote ) {
		$lead = $quote instanceof WP_Post ? absint( get_post_meta( $quote->ID, 'mankai_lead_id', true ) ) : 0;
		if ( isset( $out[ $lead ] ) ) {
			$out[ $lead ][] = (int) $quote->ID;
		}
	}
	return $out;
}

/**
 * A lead as the lead abilities answer it, or null when there is no lead with this id.
 *
 * @param int        $lead_id   The lead.
 * @param int[]|null $quote_ids Its quotes when already read (a list), else null.
 * @return array<string,mixed>|null
 */
function mankai_api_lead_card( $lead_id, $quote_ids = null ) {
	$lead = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( (int) $lead_id ) : null;
	$post = get_post( (int) $lead_id );
	if ( ! is_array( $lead ) || ! $post instanceof WP_Post ) {
		return null;
	}
	$answers = is_array( $lead['form_answers'] ?? null ) ? $lead['form_answers'] : array();
	$client  = absint( $lead['client_user_id'] ?? 0 );
	$email   = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
	$name    = sanitize_text_field( (string) ( $lead['client_name'] ?? '' ) );
	$name    = '' !== $name ? $name : sanitize_text_field( (string) $post->post_title );
	$parts   = mankai_api_name_parts( $name );
	$brief   = mankai_api_consent_brief( $email );
	$conv    = mankai_api_lead_conversation( (int) $lead_id );
	$updated = mankai_api_utc_time( (string) ( $post->post_modified_gmt ?? '' ) );
	$talked  = mankai_api_utc_time( (string) ( $conv['last_message_at'] ?? '' ) );
	$status  = sanitize_key( (string) ( $lead['lead_status'] ?? '' ) );
	$phone   = mankai_api_lead_answer( $answers, array( 'cf_phone', 'phone' ) );
	$message = mankai_api_lead_answer( $answers, array( 'cf_message' ) );
	return array(
		'id'                  => (int) $lead_id,
		'name'                => $name,
		'first_name'          => $parts[0],
		'last_name'           => $parts[1],
		'email'               => $email,
		'phone'               => '' !== $phone ? $phone : sanitize_text_field( (string) get_post_meta( (int) $lead_id, 'mankai_phone', true ) ),
		'status'              => in_array( $status, mankai_api_lead_statuses(), true ) ? $status : 'new',
		'service'             => mankai_api_lead_answer( $answers, array( 'cf_event_type', 'cf_project_type' ) ),
		'source'              => sanitize_text_field( (string) ( $lead['source'] ?? '' ) ),
		'message_excerpt'     => mankai_api_excerpt( '' !== $message ? $message : ( $lead['notes'] ?? '' ), 300 ),
		'created'             => mankai_api_utc_time( (string) ( $post->post_date_gmt ?? '' ) ),
		'updated'             => $updated,
		'last_activity'       => max( $updated, $talked ),
		'last_staff_reply_at' => mankai_api_utc_time( (string) ( $conv['last_staff_at'] ?? '' ) ),
		'language'            => mankai_api_language_of( $client, (int) $lead_id )['locale'],
		'country'             => $brief['country'],
		'client_id'           => $client,
		'quote_ids'           => is_array( $quote_ids ) ? array_values( array_map( 'intval', $quote_ids ) ) : ( mankai_api_lead_quote_ids( array( (int) $lead_id ) )[ (int) $lead_id ] ?? array() ),
		'consent'             => $brief['consent'],
		'suppressed'          => $brief['suppressed'],
	);
}

/**
 * The ids of the leads a `leads.list` input asks for, newest first.
 *
 * @param array<string,mixed> $input Clean input.
 * @return int[]
 */
function mankai_api_lead_ids( array $input ) {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return array();
	}
	$args  = array(
		'post_type'      => MANKAI_PORTAL_LEAD_CPT,
		'post_status'    => 'publish',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'orderby'        => 'ID',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	);
	$dates = array();
	if ( '' !== (string) ( $input['status'] ?? '' ) ) {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- leads at one stage, ids only.
			array(
				'key'   => 'mankai_lead_status',
				'value' => (string) $input['status'],
			),
		);
	}
	if ( isset( $input['since'] ) ) {
		$dates[] = array(
			'column'    => 'post_date',
			'after'     => (string) $input['since'] . ' 00:00:00',
			'inclusive' => true,
		);
	}
	if ( isset( $input['until'] ) ) {
		$dates[] = array(
			'column'    => 'post_date',
			'before'    => (string) $input['until'] . ' 23:59:59',
			'inclusive' => true,
		);
	}
	if ( (int) ( $input['quiet_days'] ?? 0 ) > 0 ) {
		$dates[] = array(
			'column'    => 'post_modified_gmt',
			'before'    => gmdate( 'Y-m-d H:i:s', time() - (int) $input['quiet_days'] * DAY_IN_SECONDS ),
			'inclusive' => true,
		);
	}
	if ( $dates ) {
		$args['date_query'] = $dates;
	}
	return array_map( 'intval', (array) get_posts( $args ) );
}

/**
 * `leads.list`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>
 */
function mankai_api_leads_list( array $input ) {
	$ids  = mankai_api_lead_ids( $input );
	$page = mankai_api_page_of( $ids, $input );
	if ( $page && function_exists( 'update_meta_cache' ) ) {
		update_meta_cache( 'post', $page ); // The page's leads' fields in one query.
	}
	$quotes = mankai_api_lead_quote_ids( $page );
	$leads  = array();
	foreach ( $page as $id ) {
		$card = mankai_api_lead_card( $id, $quotes[ $id ] ?? array() );
		if ( null !== $card ) {
			$leads[] = $card;
		}
	}
	return array(
		'leads' => $leads,
		'total' => count( $ids ),
		'page'  => (int) $input['page'],
	);
}

/**
 * The answer when there is no lead with an id.
 *
 * @return WP_Error
 */
function mankai_api_lead_not_found() {
	return new WP_Error( 'mankai_api_not_found', __( 'There is no lead with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
}

/**
 * `leads.get`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_leads_get( array $input ) {
	$card = mankai_api_lead_card( (int) $input['lead_id'] );
	return null !== $card ? $card : mankai_api_lead_not_found();
}

/**
 * The lead `leads.stage` changes, or why not (not a lead; for an AI assistant, a client kept away from AI).
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error mankai_api_lead_card().
 */
function mankai_api_lead_to_stage( array $input, array $context ) {
	$card = mankai_api_lead_card( (int) $input['lead_id'], array() );
	if ( null === $card ) {
		return mankai_api_lead_not_found();
	}
	$hidden = mankai_api_record_hidden_from_ai( (int) $card['client_id'], $context );
	return null !== $hidden ? $hidden : $card;
}

/**
 * A stage in words.
 *
 * @param string $status Its key.
 * @return string
 */
function mankai_api_lead_status_label( $status ) {
	$labels = function_exists( 'mankai_fb_lead_status_labels' ) ? (array) mankai_fb_lead_status_labels() : array();
	return isset( $labels[ $status ] ) ? (string) $labels[ $status ] : ucfirst( (string) $status );
}

/**
 * `leads.stage`: what it would change.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_leads_stage_dry( array $input, array $context = array() ) {
	$card = mankai_api_lead_to_stage( $input, $context );
	if ( is_wp_error( $card ) ) {
		return $card;
	}
	$to = (string) $input['status'];
	if ( $card['status'] === $to ) {
		return array(
			/* translators: 1: the lead's name, 2: a lead stage, such as "Contacted". */
			'summary' => sprintf( __( '%1$s is already at %2$s: nothing would change.', 'mankai-crm' ), $card['name'], mankai_api_lead_status_label( $to ) ),
			'changes' => array(),
		);
	}
	return array(
		/* translators: 1: the lead's name, 2: the stage it is at, 3: the stage it would move to. */
		'summary' => sprintf( __( 'Would move %1$s from %2$s to %3$s.', 'mankai-crm' ), $card['name'], mankai_api_lead_status_label( $card['status'] ), mankai_api_lead_status_label( $to ) ),
		'changes' => array( $card['status'] . ' -> ' . $to ),
	);
}

/**
 * `leads.stage`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_leads_stage( array $input, array $context = array() ) {
	$card = mankai_api_lead_to_stage( $input, $context );
	if ( is_wp_error( $card ) ) {
		return $card;
	}
	$to   = (string) $input['status'];
	$done = $card['status'] === $to ? true : mankai_fb_update_lead( (int) $card['id'], array( 'lead_status' => $to ) );
	if ( is_wp_error( $done ) ) {
		return new WP_Error( 'mankai_api_refused', $done->get_error_message(), array( 'status' => 409 ) );
	}
	return array(
		'lead_id' => (int) $card['id'],
		'status'  => $to,
		/* translators: 1: the lead's name, 2: a lead stage, such as "Contacted". */
		'summary' => sprintf( __( '%1$s is now at %2$s.', 'mankai-crm' ), $card['name'], mankai_api_lead_status_label( $to ) ),
	);
}
