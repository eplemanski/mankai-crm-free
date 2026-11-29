<?php
/**
 * Abilities: quotes (`quotes.status`). Where a quote stands with its client (sent, looked at, run out, answered),
 * never what it costs: an app that follows quotes up needs the dates, not the money.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the quote abilities.
 *
 * @return void
 */
function mankai_api_register_quote_abilities() {
	$text = array( 'type' => 'string' );
	$id   = array( 'type' => 'integer' );
	mankai_register_ability(
		'quotes.status',
		array(
			'label'            => __( 'Where a quote stands', 'mankai-crm' ),
			'description'      => __( 'One quote\'s status and dates: sent, first looked at, when it runs out, when it was answered. `status` is draft, sent, viewed, expired, changes_requested, approved, declined or archived. No amounts. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'money.read',
			'input_schema'     => array(
				'required'   => array( 'quote_id' ),
				'properties' => array(
					'quote_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'quote_id', 'status', 'client_id', 'lead_id' ),
				'properties' => array(
					'quote_id'     => $id,
					'status'       => $text,
					'client_id'    => $id,
					'lead_id'      => $id,
					'title'        => $text,
					'sent_at'      => $text,
					'viewed_at'    => $text,
					'expires_at'   => $text,
					'decided_at'   => $text,
					'session_type' => $text,
				),
			),
			'execute_callback' => 'mankai_api_quotes_status',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_quote_abilities', 5 );

/**
 * When a quote runs out: the end of its last valid day, in UTC; '' when it has none.
 *
 * @param array<string,mixed> $quote mankai_quote_get()'s row.
 * @return string
 */
function mankai_api_quote_expires_at( array $quote ) {
	$day = function_exists( 'mankai_quote_valid_until' ) ? (string) mankai_quote_valid_until( $quote ) : '';
	$end = '' !== $day && function_exists( 'mankai_quote_valid_until_end_timestamp' ) ? mankai_quote_valid_until_end_timestamp( $day ) : null;
	return null !== $end ? mankai_api_utc_time( (int) $end ) : '';
}

/**
 * `quotes.status`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_quotes_status( array $input ) {
	$quote = function_exists( 'mankai_quote_get' ) ? mankai_quote_get( (int) $input['quote_id'] ) : null;
	if ( ! is_array( $quote ) ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no quote with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$status  = function_exists( 'mankai_quote_display_status' ) ? (string) mankai_quote_display_status( $quote ) : sanitize_key( (string) ( $quote['quote_status'] ?? 'draft' ) );
	$decided = (string) ( $quote['approved_at'] ?? '' );
	$decided = '' !== trim( $decided ) ? $decided : (string) ( $quote['declined_at'] ?? '' );
	return array(
		'quote_id'     => (int) $quote['id'],
		'status'       => $status,
		'client_id'    => absint( $quote['client_user_id'] ?? 0 ),
		'lead_id'      => absint( $quote['lead_id'] ?? 0 ),
		'title'        => sanitize_text_field( (string) ( $quote['title'] ?? '' ) ),
		'sent_at'      => mankai_api_local_time( $quote['sent_at'] ?? '' ),
		'viewed_at'    => mankai_api_local_time( $quote['viewed_at'] ?? '' ),
		'expires_at'   => mankai_api_quote_expires_at( $quote ),
		'decided_at'   => mankai_api_local_time( $decided ),
		'session_type' => sanitize_key( (string) ( $quote['session_type'] ?? '' ) ),
	);
}
