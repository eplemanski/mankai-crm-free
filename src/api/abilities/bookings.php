<?php
/**
 * Abilities: bookings left at Pay (`bookings.abandoned-get`). When an online booking reached Pay and was never paid,
 * Mankai fires booking.abandoned and, while something listens to it, keeps a slim copy of what the person chose for
 * 14 days (the forms' mankai_abandoned_checkout_get()). This reads that copy, for an app that reminds them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the booking abilities.
 *
 * @return void
 */
function mankai_api_register_booking_abilities() {
	$text = array( 'type' => 'string' );
	mankai_register_ability(
		'bookings.abandoned-get',
		array(
			'label'            => __( 'A booking left unpaid', 'mankai-crm' ),
			'description'      => __( 'What someone chose on the booking page before they left at Pay (booking.abandoned names it): who they are, the service, the day and time, when they reached Pay (UTC), and the booking page to send them back to. Kept for 14 days; after that it is not found. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'sessions.read',
			'input_schema'     => array(
				'required'   => array( 'checkout_id' ),
				'properties' => array(
					'checkout_id' => array(
						'type'    => 'string',
						'pattern' => '^[a-f0-9]{8,32}$',
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'checkout_id', 'email', 'client_id', 'session_type', 'started_at', 'booking_url' ),
				'properties' => array(
					'checkout_id'        => $text,
					'email'              => $text,
					'first_name'         => $text,
					'last_name'          => $text,
					'client_id'          => array( 'type' => 'integer' ),
					'session_type'       => $text,
					'session_type_label' => $text,
					'date'               => $text,
					'time'               => $text,
					'started_at'         => $text,
					'booking_url'        => $text,
				),
			),
			'execute_callback' => 'mankai_api_bookings_abandoned_get',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_booking_abilities', 5 );

/**
 * The page to send someone back to for a service: its own booking address, else the booking page.
 *
 * @param string $session_type The service's key.
 * @return string
 */
function mankai_api_booking_url( $session_type ) {
	$url = '' !== $session_type && function_exists( 'mankai_session_type_booking_url' ) ? (string) mankai_session_type_booking_url( $session_type ) : '';
	if ( '' === $url && function_exists( 'mankai_fb_get_booking_page_permalink' ) ) {
		$url = (string) mankai_fb_get_booking_page_permalink();
	}
	return esc_url_raw( $url );
}

/**
 * `bookings.abandoned-get`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_bookings_abandoned_get( array $input ) {
	if ( ! function_exists( 'mankai_abandoned_checkout_get' ) ) {
		return new WP_Error( 'mankai_api_unavailable', __( 'Unpaid bookings are not kept on this site.', 'mankai-crm' ), array( 'status' => 503 ) );
	}
	$id  = (string) $input['checkout_id'];
	$row = mankai_abandoned_checkout_get( $id );
	if ( ! is_array( $row ) ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no unpaid booking with this id, or it is more than 14 days old.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$type = sanitize_key( (string) ( $row['session_type'] ?? '' ) );
	return array(
		'checkout_id'        => $id,
		'email'              => sanitize_email( (string) ( $row['email'] ?? '' ) ),
		'first_name'         => sanitize_text_field( (string) ( $row['first_name'] ?? '' ) ),
		'last_name'          => sanitize_text_field( (string) ( $row['last_name'] ?? '' ) ),
		'client_id'          => absint( $row['user_id'] ?? 0 ),
		'session_type'       => $type,
		'session_type_label' => '' !== $type && function_exists( 'mankai_get_session_type_label' ) ? (string) mankai_get_session_type_label( $type ) : '',
		'date'               => sanitize_text_field( (string) ( $row['date'] ?? '' ) ),
		'time'               => sanitize_text_field( (string) ( $row['time'] ?? '' ) ),
		'started_at'         => mankai_api_utc_time( $row['started_at'] ?? 0 ),
		'booking_url'        => mankai_api_booking_url( $type ),
	);
}
