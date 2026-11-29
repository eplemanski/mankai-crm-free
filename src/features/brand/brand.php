<?php
/**
 * The studio's Brand: three colours, two fonts and the logo, as the website, the emails and printed pieces use them.
 *
 * The Brand is not a store of its own. It is the website design kit (the stored design kit when there is one, else the
 * appearance) and the website identity's logo, read and written through the kit's own functions, so the website and
 * the emails never disagree. The API ability `studio.brand` keeps answering from the same kit, unchanged.
 *
 * Colours: `main` is the kit's primary colour, `accent` its accent and `background` its page background. Fonts are
 * the website's families; an email draws each with the inbox-safe stack mankai_brand_email_stack() maps it to.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Brand's colour names and the kit colour each one is.
 *
 * @return array<string,string> Brand name => kit colour key.
 */
function mankai_brand_colour_keys() {
	return array(
		'main'       => 'primary',
		'accent'     => 'accent',
		'background' => 'background',
	);
}

/**
 * The studio's Brand, read from the website design kit and the website identity.
 *
 * @return array{main:string,accent:string,background:string,heading_font:string,body_font:string,logo_url:string}
 */
function mankai_brand() {
	$defaults = function_exists( 'mankai_website_appearance_defaults' ) ? mankai_website_appearance_defaults() : array(
		'colors' => array(
			'background' => '#FDFCFA',
			'primary'    => '#1A1A1A',
			'accent'     => '#C9A96E',
		),
		'fonts'  => array(
			'heading' => 'Montserrat',
			'body'    => 'Montserrat',
		),
	);
	$kit      = function_exists( 'mankai_website_design_active_source_kit' ) ? mankai_website_design_active_source_kit() : array();
	$colors   = is_array( $kit['colors'] ?? null ) ? $kit['colors'] : array();
	$fonts    = is_array( $kit['fonts'] ?? null ) ? $kit['fonts'] : array();
	$out      = array();
	foreach ( mankai_brand_colour_keys() as $name => $key ) {
		$fallback     = (string) ( $defaults['colors'][ $key ] ?? '#1A1A1A' );
		$out[ $name ] = mankai_brand_hex( $colors[ $key ] ?? '', $fallback );
	}
	$out['heading_font'] = mankai_brand_family( $fonts['heading'] ?? '', (string) ( $defaults['fonts']['heading'] ?? 'Montserrat' ) );
	$out['body_font']    = mankai_brand_family( $fonts['body'] ?? '', (string) ( $defaults['fonts']['body'] ?? 'Montserrat' ) );
	$out['logo_url']     = function_exists( 'mankai_website_identity_logo_url' ) ? (string) mankai_website_identity_logo_url( 'light' ) : '';
	return $out;
}

/**
 * A colour as #RRGGBB in capitals, or the fallback.
 *
 * @param mixed  $raw      Candidate.
 * @param string $fallback Fallback hex.
 * @return string
 */
function mankai_brand_hex( $raw, $fallback ) {
	$hex = is_scalar( $raw ) ? sanitize_hex_color( trim( (string) $raw ) ) : '';
	if ( ! is_string( $hex ) || '' === $hex ) {
		return strtoupper( (string) $fallback );
	}
	if ( 4 === strlen( $hex ) ) {
		$hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
	}
	return strtoupper( $hex );
}

/**
 * A family on the website's list, spelled as the list spells it, or the fallback.
 *
 * @param mixed  $raw      Candidate.
 * @param string $fallback Fallback family.
 * @return string
 */
function mankai_brand_family( $raw, $fallback ) {
	$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
	foreach ( mankai_brand_families() as $family ) {
		if ( 0 === strcasecmp( $family, $raw ) ) {
			return $family;
		}
	}
	return $fallback;
}

/**
 * The font families the Brand may use: the website's own list.
 *
 * @return string[]
 */
function mankai_brand_families() {
	return function_exists( 'mankai_website_allowed_font_families' ) ? array_values( (array) mankai_website_allowed_font_families() ) : array();
}

/**
 * The inbox-safe stack an email draws a website family with (mankai_portal_email_layout_font_stacks()): serif
 * families with Georgia, the rest with Helvetica, and the system stack for a family it does not know.
 *
 * @param string $family A website family.
 * @return string The stack.
 */
function mankai_brand_email_stack( $family ) {
	$stacks = function_exists( 'mankai_portal_email_layout_font_stacks' ) ? mankai_portal_email_layout_font_stacks() : array();
	$serif  = array( 'Playfair Display', 'Cormorant Garamond', 'Fraunces', 'DM Serif Display', 'Great Vibes' );
	$sans   = array( 'Montserrat', 'Inter', 'Manrope', 'Jost', 'Source Sans 3', 'Nunito Sans', 'Oswald', 'Syne', 'DM Sans' );
	$family = (string) $family;
	if ( in_array( $family, $serif, true ) ) {
		return (string) ( $stacks['georgia'] ?? "Georgia,'Times New Roman',serif" );
	}
	if ( in_array( $family, $sans, true ) ) {
		return (string) ( $stacks['helvetica'] ?? 'Helvetica,Arial,sans-serif' );
	}
	return (string) ( $stacks['system'] ?? 'Arial,Helvetica,sans-serif' );
}

/**
 * Save the Brand's colours and fonts back into the website design kit, so the website and the emails follow.
 *
 * Every field is checked before anything is written: a colour must be a hex colour and a font a family on the
 * website's list. With a stored design kit the colours go into its custom palette (the kit's colour pickers) and the
 * fonts into the kit's type pairing, which must exist for those two families; without one they go into the
 * appearance, which is then the kit.
 *
 * @param array<string,mixed> $input Any of main, accent, background, heading_font, body_font.
 * @return array<string,string>|WP_Error The Brand after the save, or why nothing was saved.
 */
function mankai_brand_save( array $input ) {
	$checked = mankai_brand_check_input( $input );
	if ( is_wp_error( $checked ) ) {
		return $checked;
	}
	$brand = array_merge( mankai_brand(), $checked );
	$kit   = get_option( 'mankai_canvas_design_kit', null );
	if ( is_array( $kit ) && $kit ) {
		$saved = mankai_brand_save_to_design_kit( $brand, $kit );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
	} else {
		mankai_brand_save_to_appearance( $brand );
	}
	/**
	 * The Brand was saved: the website kit holds the new colours and fonts.
	 *
	 * @param array<string,string> $brand The Brand now.
	 */
	do_action( 'mankai_brand_saved', mankai_brand() );
	return mankai_brand();
}

/**
 * The fields of a Brand save, checked: only the ones sent, each refused when it is not a hex colour or a family on
 * the website's list.
 *
 * @param array<string,mixed> $input Raw fields.
 * @return array<string,string>|WP_Error
 */
function mankai_brand_check_input( array $input ) {
	$out = array();
	foreach ( array_keys( mankai_brand_colour_keys() ) as $name ) {
		if ( ! array_key_exists( $name, $input ) ) {
			continue;
		}
		$hex = is_scalar( $input[ $name ] ) ? sanitize_hex_color( trim( (string) $input[ $name ] ) ) : '';
		if ( ! is_string( $hex ) || '' === $hex ) {
			return new WP_Error( 'brand_colour', __( 'Choose a colour such as #2F3E2C.', 'mankai-crm' ), array( 'field' => $name ) );
		}
		$out[ $name ] = mankai_brand_hex( $hex, $hex );
	}
	foreach ( array( 'heading_font', 'body_font' ) as $name ) {
		if ( ! array_key_exists( $name, $input ) ) {
			continue;
		}
		$family = mankai_brand_family( $input[ $name ], '' );
		if ( '' === $family ) {
			return new WP_Error( 'brand_font', __( 'Choose one of the fonts on the list.', 'mankai-crm' ), array( 'field' => $name ) );
		}
		$out[ $name ] = $family;
	}
	return $out;
}

/**
 * Write the Brand into the appearance (the kit when no design kit is stored), keeping its other colours and motion.
 *
 * @param array<string,string> $brand The Brand to write.
 * @return void
 */
function mankai_brand_save_to_appearance( array $brand ) {
	$appearance = mankai_website_get_appearance();
	foreach ( mankai_brand_colour_keys() as $name => $key ) {
		$appearance['colors'][ $key ] = $brand[ $name ];
	}
	$appearance['fonts']['heading'] = $brand['heading_font'];
	$appearance['fonts']['body']    = $brand['body_font'];
	update_option( 'mankai_canvas_appearance', mankai_website_sanitize_appearance( $appearance ) );
}

/**
 * Write the Brand into a stored design kit: the colours into its custom palette (its other colours kept as the site
 * shows them now), the fonts by choosing the kit's type pairing for those two families.
 *
 * @param array<string,string> $brand The Brand to write.
 * @param array<string,mixed>  $kit   The stored kit.
 * @return true|WP_Error
 */
function mankai_brand_save_to_design_kit( array $brand, array $kit ) {
	$pairing = mankai_brand_typography_for( $brand['heading_font'], $brand['body_font'] );
	if ( '' === $pairing ) {
		return new WP_Error( 'brand_font_pair', __( 'Your website design has no pairing of these two fonts. Choose another pair.', 'mankai-crm' ), array( 'field' => 'heading_font' ) );
	}
	$source = mankai_website_design_active_source_kit();
	$colors = is_array( $source['colors'] ?? null ) ? $source['colors'] : mankai_website_design_get_picker_colors();
	foreach ( mankai_brand_colour_keys() as $name => $key ) {
		$colors[ $key ] = $brand[ $name ];
	}
	$clean = array();
	foreach ( mankai_website_design_picker_color_defaults() as $key => $fallback ) {
		$clean[ $key ] = mankai_website_design_sanitize_picker_hex( $colors[ $key ] ?? $fallback, $fallback );
	}
	update_option( 'mankai_canvas_design_custom_palette', array( 'colors' => $clean ) );
	if ( (string) ( $kit['typography'] ?? '' ) !== $pairing ) {
		$kit['typography'] = $pairing;
		update_option( 'mankai_canvas_design_kit', mankai_website_design_sanitize_kit( $kit ) );
	}
	return true;
}

/**
 * The design kit's type pairing with this heading and body family, or '' when it has none.
 *
 * @param string $heading Heading family.
 * @param string $body    Body family.
 * @return string Pairing id.
 */
function mankai_brand_typography_for( $heading, $body ) {
	$pairings = function_exists( 'mankai_website_design_typographies' ) ? (array) mankai_website_design_typographies() : array();
	foreach ( $pairings as $id => $pairing ) {
		if ( is_array( $pairing ) && (string) ( $pairing['heading'] ?? '' ) === $heading && (string) ( $pairing['body'] ?? '' ) === $body ) {
			return (string) $id;
		}
	}
	return '';
}
