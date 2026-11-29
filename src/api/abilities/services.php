<?php
/**
 * Abilities: the studio's services, its session types (`services.list`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the service abilities.
 *
 * @return void
 */
function mankai_api_register_service_abilities() {
	$text = array( 'type' => 'string' );
	mankai_register_ability(
		'services.list',
		array(
			'label'            => __( 'Services clients can book', 'mankai-crm' ),
			'description'      => __( 'The session types a client can book now, as the booking page offers them, in the studio\'s own order: the name, the price and how long it runs (each also in words, as the studio shows them), what it includes, its category, its photos (the featured photo first) and its booking link. Text is as the studio wrote it and may hold simple formatting. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'services' ),
				'properties' => array(
					'services' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'required'   => array( 'key', 'label', 'price', 'duration_minutes' ),
							'properties' => array(
								'key'              => $text,
								'label'            => $text,
								'default_label'    => $text,
								'tagline'          => $text,
								'description'      => $text,
								'price'            => array( 'type' => 'number' ),
								'price_label'      => $text,
								'duration_minutes' => array( 'type' => 'integer' ),
								'duration_label'   => $text,
								'includes'         => array(
									'type'  => 'array',
									'items' => $text,
								),
								'category'         => array(
									'type'       => 'object',
									'properties' => array(
										'key'  => $text,
										'name' => $text,
									),
								),
								'image_ids'        => array(
									'type'  => 'array',
									'items' => array( 'type' => 'integer' ),
								),
								'booking_url'      => $text,
							),
						),
					),
				),
			),
			'execute_callback' => 'mankai_api_services_list',
			'stability'        => 'stable',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_service_abilities', 5 );

/**
 * `services.list`.
 *
 * @return array{services:array<int,array<string,mixed>>}
 */
function mankai_api_services_list() {
	$out = array();
	foreach ( mankai_api_services_bookable() as $row ) {
		$out[] = mankai_api_service_row( $row );
	}
	return array( 'services' => $out );
}

/**
 * The session type rows a client could book now: not archived, not switched off, with a key, in the studio's order.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_services_bookable() {
	$types = function_exists( 'mankai_portal_get_session_types_list' ) ? mankai_portal_get_session_types_list() : array();
	$out   = array();
	foreach ( is_array( $types ) ? $types : array() as $row ) {
		if ( ! is_array( $row ) || '' === sanitize_key( (string) ( $row['key'] ?? '' ) ) ) {
			continue;
		}
		$bookable = function_exists( 'mankai_fb_booking_picker_type_is_active' )
			? mankai_fb_booking_picker_type_is_active( $row )
			: ( empty( $row['archived'] ) && ( ! isset( $row['active'] ) || ! empty( $row['active'] ) ) );
		if ( $bookable ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * One bookable session type as services.list lists it.
 *
 * @param array<string,mixed> $row Session type row.
 * @return array<string,mixed>
 */
function mankai_api_service_row( array $row ) {
	$key     = sanitize_key( (string) $row['key'] );
	$price   = is_numeric( $row['base_price'] ?? '' ) ? max( 0, (float) $row['base_price'] ) : 0;
	$minutes = max( 0, absint( $row['default_duration'] ?? 0 ) );
	return array(
		'key'              => $key,
		'label'            => (string) ( $row['label'] ?? '' ),
		'default_label'    => function_exists( 'mankai_session_type_human_label' ) ? (string) mankai_session_type_human_label( $key ) : $key,
		'tagline'          => (string) ( $row['tagline'] ?? '' ),
		'description'      => (string) ( $row['description'] ?? '' ),
		'price'            => (float) $price,
		'price_label'      => $price > 0 && function_exists( 'mankai_session_type_price_label' ) ? (string) mankai_session_type_price_label( $price ) : '',
		'duration_minutes' => $minutes,
		'duration_label'   => $minutes > 0 && function_exists( 'mankai_portal_st_duration_label' ) ? (string) mankai_portal_st_duration_label( $minutes ) : '',
		'includes'         => function_exists( 'mankai_session_type_inclusion_lines' ) ? array_values( array_map( 'strval', (array) mankai_session_type_inclusion_lines( $row ) ) ) : array(),
		'category'         => mankai_api_service_category( (string) ( $row['category'] ?? '' ) ),
		'image_ids'        => mankai_api_service_image_ids( $row ),
		'booking_url'      => function_exists( 'mankai_session_type_booking_url' ) ? (string) mankai_session_type_booking_url( $key ) : '',
	);
}

/**
 * A session type's category: its key and name ('' each when it has none).
 *
 * @param string $key The category's key.
 * @return array{key:string,name:string}
 */
function mankai_api_service_category( $key ) {
	$found = '' !== $key && function_exists( 'mankai_session_type_category' ) ? mankai_session_type_category( $key ) : null;
	return array(
		'key'  => is_array( $found ) ? $key : '',
		'name' => is_array( $found ) ? (string) ( $found['name'] ?? '' ) : '',
	);
}

/**
 * The attachment ids of a session type's photos: the featured photo first, then the extra ones.
 *
 * @param array<string,mixed> $row Session type row.
 * @return array<int,int>
 */
function mankai_api_service_image_ids( array $row ) {
	$ids = array( absint( $row['featured_image'] ?? 0 ) );
	foreach ( function_exists( 'mankai_portal_session_type_extra_image_ids' ) ? (array) mankai_portal_session_type_extra_image_ids( $row ) : array() as $id ) {
		$ids[] = absint( $id );
	}
	return array_values( array_filter( $ids ) );
}
