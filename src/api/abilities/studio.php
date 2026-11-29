<?php
/**
 * Abilities: the studio (`studio.briefing`, `studio.brand`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the studio abilities.
 *
 * @return void
 */
function mankai_api_register_studio_abilities() {
	$text = array( 'type' => 'string' );
	mankai_register_ability(
		'studio.briefing',
		array(
			'label'            => __( 'Studio briefing', 'mankai-crm' ),
			'description'      => __( 'Read this first. Who the studio is: its name, contact details, address and hours, its services with prices, durations and booking links, its currency and time zone, and how many sessions are coming up this week. Write to clients in the studio\'s name and with its prices; never invent a service or a price that is not here. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'name', 'services', 'timezone', 'currency' ),
				'properties' => array(
					'name'                 => $text,
					'email'                => $text,
					'phone'                => $text,
					'address'              => $text,
					'hours'                => $text,
					'website_url'          => $text,
					'booking_url'          => $text,
					'timezone'             => $text,
					'currency'             => $text,
					'socials'              => array(
						'type'                 => 'object',
						'additionalProperties' => $text,
					),
					'services'             => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'required'   => array( 'key', 'label' ),
							'properties' => array(
								'key'              => $text,
								'label'            => $text,
								'tagline'          => $text,
								'description'      => $text,
								'price'            => array( 'type' => 'number' ),
								'price_label'      => $text,
								'duration_minutes' => array( 'type' => 'integer' ),
								'booking_url'      => $text,
							),
						),
					),
					'sessions_next_7_days' => array( 'type' => 'integer' ),
				),
			),
			'execute_callback' => 'mankai_api_studio_briefing',
			'stability'        => 'stable',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_studio_abilities', 5 );
add_action( 'mankai_api_init', 'mankai_api_register_brand_ability', 5 );

/**
 * `studio.briefing`.
 *
 * @return array<string,mixed>
 */
function mankai_api_studio_briefing() {
	$identity = function_exists( 'mankai_website_get_identity' ) ? mankai_website_get_identity() : array();
	$email    = function_exists( 'mankai_portal_studio_email' ) ? (string) mankai_portal_studio_email() : '';
	$upcoming = mankai_api_sessions_upcoming(
		array(
			'days'  => 7,
			'limit' => 1,
		)
	);
	return array(
		'name'                 => (string) mankai_portal_get_studio_name(),
		'email'                => '' !== $email ? $email : (string) ( $identity['email'] ?? '' ),
		'phone'                => (string) ( $identity['phone'] ?? '' ),
		'address'              => (string) ( $identity['address'] ?? '' ),
		'hours'                => (string) ( $identity['hours'] ?? '' ),
		'website_url'          => home_url( '/' ),
		'booking_url'          => function_exists( 'mankai_fb_get_booking_page_permalink' ) ? (string) mankai_fb_get_booking_page_permalink() : '',
		'timezone'             => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '',
		'currency'             => function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : 'USD',
		'socials'              => mankai_api_studio_socials( $identity ),
		'services'             => mankai_api_studio_services(),
		'sessions_next_7_days' => (int) $upcoming['total'],
	);
}

/**
 * The studio's social links that are set, by network.
 *
 * @param array<string,mixed> $identity The website identity.
 * @return array<string,string>
 */
function mankai_api_studio_socials( array $identity ) {
	$out = array();
	foreach ( array( 'instagram', 'facebook', 'pinterest', 'tiktok' ) as $network ) {
		$url = (string) ( $identity[ 'social_' . $network ] ?? '' );
		if ( '' !== $url ) {
			$out[ $network ] = $url;
		}
	}
	return $out;
}

/**
 * The session types clients can book now: active, not archived.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_studio_services() {
	$types = mankai_portal_get_session_types_list();
	if ( function_exists( 'mankai_session_types_exclude_archived' ) ) {
		$types = mankai_session_types_exclude_archived( $types );
	}
	$out = array();
	foreach ( $types as $row ) {
		$key = is_array( $row ) ? sanitize_key( (string) ( $row['key'] ?? '' ) ) : '';
		if ( '' === $key || ( array_key_exists( 'active', $row ) && empty( $row['active'] ) ) ) {
			continue;
		}
		$price = (float) ( $row['base_price'] ?? 0 );
		$out[] = array(
			'key'              => $key,
			'label'            => sanitize_text_field( (string) ( $row['label'] ?? $key ) ),
			'tagline'          => sanitize_text_field( (string) ( $row['tagline'] ?? '' ) ),
			'description'      => sanitize_textarea_field( wp_strip_all_tags( (string) ( $row['description'] ?? '' ) ) ),
			'price'            => $price,
			'price_label'      => function_exists( 'mankai_session_type_price_label' ) ? (string) mankai_session_type_price_label( $price ) : '',
			'duration_minutes' => absint( $row['default_duration'] ?? 0 ),
			'booking_url'      => function_exists( 'mankai_session_type_booking_url' ) ? (string) mankai_session_type_booking_url( $key ) : '',
		);
	}
	return $out;
}

/**
 * Register `studio.brand`.
 *
 * @return void
 */
function mankai_api_register_brand_ability() {
	$text  = array( 'type' => 'string' );
	$texts = array(
		'type'                 => 'object',
		'additionalProperties' => $text,
	);
	mankai_register_ability(
		'studio.brand',
		array(
			'label'            => __( 'Studio brand', 'mankai-crm' ),
			'description'      => __( 'How the studio presents itself, for anything made in its name: its name and email, the contact details and Instagram link of its website, its booking link and button label, its logos for light and dark backgrounds, the colors and fonts of its website design (only once the studio has set one up), and the font families the site can draw, each with its stylesheet. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'name', 'email', 'contact', 'booking', 'logos', 'design', 'fonts' ),
				'properties' => array(
					'name'    => $text,
					'email'   => $text,
					'contact' => array(
						'type'       => 'object',
						'properties' => array(
							'email'     => $text,
							'phone'     => $text,
							'instagram' => $text,
						),
					),
					'booking' => array(
						'type'       => 'object',
						'properties' => array(
							'url'   => $text,
							'label' => $text,
						),
					),
					'logos'   => array(
						'type'       => 'object',
						'properties' => array(
							'light' => $text,
							'dark'  => $text,
						),
					),
					'design'  => array(
						'type'       => 'object',
						'properties' => array(
							'set'    => array( 'type' => 'boolean' ),
							'colors' => $texts,
							'fonts'  => $texts,
						),
					),
					'fonts'   => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'family'    => $text,
								'slug'      => $text,
								'sheet_url' => $text,
							),
						),
					),
				),
			),
			'execute_callback' => 'mankai_api_studio_brand',
			'stability'        => 'stable',
		)
	);
}

/**
 * `studio.brand`.
 *
 * @return array<string,mixed>
 */
function mankai_api_studio_brand() {
	$identity = function_exists( 'mankai_website_get_identity' ) ? (array) mankai_website_get_identity() : array();
	$book     = function_exists( 'mankai_website_identity_primary_cta_url' ) ? (string) mankai_website_identity_primary_cta_url() : '';
	if ( '' === $book && function_exists( 'mankai_fb_get_booking_page_permalink' ) ) {
		$book = (string) mankai_fb_get_booking_page_permalink();
	}
	$logos = array();
	foreach ( array( 'light', 'dark' ) as $mode ) {
		$logos[ $mode ] = function_exists( 'mankai_website_identity_logo_url' ) ? (string) mankai_website_identity_logo_url( $mode ) : '';
	}
	return array(
		'name'    => function_exists( 'mankai_portal_get_studio_name' ) ? (string) mankai_portal_get_studio_name() : (string) get_bloginfo( 'name' ),
		'email'   => function_exists( 'mankai_portal_studio_email' ) ? (string) mankai_portal_studio_email() : '',
		'contact' => array(
			'email'     => (string) ( $identity['email'] ?? '' ),
			'phone'     => (string) ( $identity['phone'] ?? '' ),
			'instagram' => (string) ( $identity['social_instagram'] ?? '' ),
		),
		'booking' => array(
			'url'   => $book,
			'label' => (string) ( $identity['primary_cta_label'] ?? '' ),
		),
		'logos'   => $logos,
		'design'  => mankai_api_studio_design(),
		'fonts'   => mankai_api_studio_fonts(),
	);
}

/**
 * The website design's colors and fonts, once the studio has set one up (its design kit or its appearance).
 *
 * @return array{set:bool,colors:array<string,string>,fonts:array<string,string>}
 */
function mankai_api_studio_design() {
	$set = false;
	foreach ( array( 'mankai_canvas_design_kit', 'mankai_canvas_appearance' ) as $option ) {
		$stored = get_option( $option, null );
		$set    = $set || ( is_array( $stored ) && $stored );
	}
	$out = array(
		'set'    => $set,
		'colors' => array(),
		'fonts'  => array(),
	);
	if ( ! $set || ! function_exists( 'mankai_website_design_resolve_tokens' ) ) {
		return $out;
	}
	$tokens = mankai_website_design_resolve_tokens();
	$prim   = is_array( $tokens['primitives'] ?? null ) ? $tokens['primitives'] : array();
	$names  = array(
		'bg'      => '--mk-c-bg',
		'surface' => '--mk-c-bg-2',
		'text'    => '--mk-c-fg',
		'muted'   => '--mk-c-fg-2',
		'accent'  => '--mk-c-accent',
	);
	foreach ( $names as $key => $var ) {
		$hex = sanitize_hex_color( (string) ( $prim[ $var ] ?? '' ) );
		if ( $hex ) {
			$out['colors'][ $key ] = strtoupper( $hex );
		}
	}
	$kit   = function_exists( 'mankai_website_design_active_source_kit' ) ? mankai_website_design_active_source_kit() : array();
	$fonts = is_array( $kit['fonts'] ?? null ) ? $kit['fonts'] : array();
	foreach ( array( 'heading', 'body' ) as $role ) {
		if ( isset( $fonts[ $role ] ) && is_scalar( $fonts[ $role ] ) ) {
			$out['fonts'][ $role ] = (string) $fonts[ $role ];
		}
	}
	return $out;
}

/**
 * The font families the site can draw, in the site's order, each with its stylesheet ('' when the sheet is missing).
 *
 * @return array<int,array{family:string,slug:string,sheet_url:string}>
 */
function mankai_api_studio_fonts() {
	$out = array();
	if ( ! function_exists( 'mankai_website_appearance_font_slugs' ) ) {
		return $out;
	}
	foreach ( (array) mankai_website_appearance_font_slugs() as $family => $slug ) {
		$rel   = 'assets/css/foundation/fonts-' . sanitize_key( (string) $slug ) . '.css';
		$out[] = array(
			'family'    => (string) $family,
			'slug'      => (string) $slug,
			'sheet_url' => defined( 'MANKAI_PORTAL_DIR' ) && defined( 'MANKAI_PORTAL_URL' ) && is_readable( trailingslashit( MANKAI_PORTAL_DIR ) . $rel ) ? trailingslashit( MANKAI_PORTAL_URL ) . $rel : '',
		);
	}
	return $out;
}
