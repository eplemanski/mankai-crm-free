<?php
/**
 * Calendar settings that Settings saves: the weekly hours (Booking > Availability) and the home location
 * (Booking > Golden hour). Each handler checks its nonce and permission, then calls the function here; the
 * browser-drawn Settings pages call the same functions after the door's own checks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves the weekly hours a request carries and answers with the stored rows or why it could not.
 *
 * The caller has checked the nonce and manage_options.
 *
 * @param array<int,mixed> $days The seven weekday rows (day_of_week, start_time, end_time, is_available).
 * @return array{ok:bool,message:string,detail:string,status:int,availability:array<int,array<string,mixed>>}
 */
function mankai_cal_save_availability_request( array $days ) {
	$fail = static function ( $message, $status, $detail = '' ) {
		return array(
			'ok'           => false,
			'message'      => $message,
			'detail'       => $detail,
			'status'       => $status,
			'availability' => array(),
		);
	};
	if ( 7 !== count( $days ) ) {
		return $fail( __( 'Invalid availability information.', 'mankai-crm' ), 400 );
	}
	mankai_cal_maybe_create_tables();
	try {
		mankai_cal_save_availability( $days );
	} catch ( Throwable $e ) {
		global $wpdb;
		$detail = trim( html_entity_decode( $e->getMessage(), ENT_QUOTES ) ); // Thrown esc_html()'d; the toast shows it with textContent.
		if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->last_error ) ) {
			$detail .= ( '' !== $detail ? ' | ' : '' ) . 'DB: ' . $wpdb->last_error;
		}
		$detail = wp_strip_all_tags( $detail );
		$detail = function_exists( 'mb_substr' ) ? mb_substr( $detail, 0, 500 ) : substr( $detail, 0, 500 );
		return $fail( __( 'Could not save availability. Check the database or PHP error log.', 'mankai-crm' ), 500, $detail );
	}
	return array(
		'ok'           => true,
		'message'      => __( 'Availability saved.', 'mankai-crm' ),
		'detail'       => '',
		'status'       => 200,
		'availability' => mankai_cal_get_availability(),
	);
}

/**
 * Saves the studio's home location (name, address, coordinates) from posted values.
 *
 * The address is looked up (mankai_cal_geocode_address()) whenever one is given and address lookups are on, and the looked-up coordinates win
 * over typed ones. Coordinates outside the globe are not stored; both boxes empty clear them. The caller has checked
 * the nonce and manage_options.
 *
 * @param array<string,mixed> $posted Unslashed form values: mankai_cal_home_label, _address, _lat, _lng.
 * @return void
 */
function mankai_cal_save_home_location( array $posted ) {
	$label = sanitize_text_field( (string) ( $posted['mankai_cal_home_label'] ?? '' ) );
	if ( '' === $label ) {
		delete_option( 'mankai_cal_home_label' );
	} else {
		update_option( 'mankai_cal_home_label', $label, false );
	}

	$address = sanitize_text_field( (string) ( $posted['mankai_cal_home_address'] ?? '' ) );
	update_option( 'mankai_cal_home_address', $address, false );

	// The form posts the coordinates as cp_cal_home_lat and cp_cal_home_lng; the mankai_ names are still accepted.
	$lat_in = str_replace( ',', '.', sanitize_text_field( (string) ( $posted['cp_cal_home_lat'] ?? $posted['mankai_cal_home_lat'] ?? '' ) ) );
	$lng_in = str_replace( ',', '.', sanitize_text_field( (string) ( $posted['cp_cal_home_lng'] ?? $posted['mankai_cal_home_lng'] ?? '' ) ) );
	$lat    = is_numeric( $lat_in ) ? (float) $lat_in : null;
	$lng    = is_numeric( $lng_in ) ? (float) $lng_in : null;

	// The address is looked up whenever one is present and address lookups are on (mankai_cal_geocode_address()
	// answers null while they are off). An empty address skips it: nothing to look up.
	if ( '' !== $address && function_exists( 'mankai_cal_geocode_address' ) ) {
		$g = mankai_cal_geocode_address( $address );
		if ( $g ) {
			$lat = $g['lat'];
			$lng = $g['lng'];
		}
	}

	if ( null !== $lat && null !== $lng && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 ) {
		update_option( 'mankai_cal_home_lat', $lat, false );
		update_option( 'mankai_cal_home_lng', $lng, false );
	} elseif ( '' === trim( (string) $lat_in ) && '' === trim( (string) $lng_in ) ) {
		delete_option( 'mankai_cal_home_lat' );
		delete_option( 'mankai_cal_home_lng' );
	}
}
