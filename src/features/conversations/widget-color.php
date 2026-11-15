<?php
/**
 * The chat bubble's colour: the studio's one choice (Settings > Chat assistant) and what the launcher works out from it.
 *
 * The choice is `widget_color` inside the `mankai_conv_settings` option; empty means the charcoal default. The bubble
 * is free, so nothing here asks about a licence. The launcher needs four solid colours, worked out here and handed to
 * it as page data (widget.php), which sets them as custom properties on its host: the disc, the disc on hover, the
 * icon and words, and a thin edge for a colour so light it would vanish on the white ring.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The colour the bubble has when the studio has not chosen one.
 *
 * @return string
 */
function mankai_conv_widget_color_default() {
	return '#333333';
}

/**
 * A posted or stored colour as it is kept: a six-digit hex in lower case, or '' for "the default" (nothing chosen, an
 * invalid value, or the default itself).
 *
 * @param mixed $value Raw value.
 * @return string
 */
function mankai_conv_widget_color_clean( $value ) {
	$hex = is_scalar( $value ) ? sanitize_hex_color( trim( (string) $value ) ) : null;
	if ( ! is_string( $hex ) || '' === $hex ) {
		return '';
	}
	if ( 4 === strlen( $hex ) ) {
		$hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
	}
	$hex = strtolower( $hex );
	return mankai_conv_widget_color_default() === $hex ? '' : $hex;
}

/**
 * The bubble's colour in force: the studio's choice, or the default.
 *
 * @param array<string,mixed>|null $settings The chat settings; read from the option when omitted.
 * @return string Six-digit hex.
 */
function mankai_conv_widget_color( $settings = null ) {
	if ( null === $settings ) {
		$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	}
	$chosen = mankai_conv_widget_color_clean( $settings['widget_color'] ?? '' );
	return '' !== $chosen ? $chosen : mankai_conv_widget_color_default();
}

/**
 * A hex colour as red, green and blue (0 to 255).
 *
 * @param string $hex Six-digit hex.
 * @return int[]
 */
function mankai_conv_widget_color_rgb( $hex ) {
	return array(
		(int) hexdec( substr( $hex, 1, 2 ) ),
		(int) hexdec( substr( $hex, 3, 2 ) ),
		(int) hexdec( substr( $hex, 5, 2 ) ),
	);
}

/**
 * WCAG relative luminance of a hex colour (0 black to 1 white).
 *
 * @param string $hex Six-digit hex.
 * @return float
 */
function mankai_conv_widget_color_luminance( $hex ) {
	$lin = array();
	foreach ( mankai_conv_widget_color_rgb( $hex ) as $channel ) {
		$c     = $channel / 255;
		$lin[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

/**
 * WCAG contrast ratio of two hex colours.
 *
 * @param string $a Six-digit hex.
 * @param string $b Six-digit hex.
 * @return float
 */
function mankai_conv_widget_color_contrast( $a, $b ) {
	$la = mankai_conv_widget_color_luminance( $a );
	$lb = mankai_conv_widget_color_luminance( $b );
	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

/**
 * A colour mixed with another: a real, solid hex.
 *
 * @param string $from   Six-digit hex.
 * @param string $to     Six-digit hex.
 * @param float  $amount Share of $to, 0 to 1.
 * @return string Six-digit hex.
 */
function mankai_conv_widget_color_mix( $from, $to, $amount ) {
	$a   = mankai_conv_widget_color_rgb( $from );
	$b   = mankai_conv_widget_color_rgb( $to );
	$out = '#';
	for ( $i = 0; $i < 3; $i++ ) {
		$out .= sprintf( '%02x', (int) round( $a[ $i ] + ( $b[ $i ] - $a[ $i ] ) * $amount ) );
	}
	return $out;
}

/**
 * What the launcher needs from one chosen colour.
 *
 * `hover` is one step lighter for a dark choice and one step darker for a light one. `ink` (icon and words) is white or
 * near-black, whichever has the higher contrast on the colour. `edge` is a solid darker line for a colour that would
 * disappear on the white ring (very light), and `transparent` otherwise.
 *
 * @param string $hex Six-digit hex (a value that is not one falls back to the default).
 * @return array<string,string> bubble, hover, ink, edge.
 */
function mankai_conv_widget_color_parts( $hex ) {
	$hex = mankai_conv_widget_color( array( 'widget_color' => $hex ) );
	$ink = mankai_conv_widget_color_contrast( $hex, '#ffffff' ) >= mankai_conv_widget_color_contrast( $hex, '#111111' ) ? '#ffffff' : '#111111';
	return array(
		'bubble' => $hex,
		'hover'  => '#ffffff' === $ink ? mankai_conv_widget_color_mix( $hex, '#ffffff', 0.14 ) : mankai_conv_widget_color_mix( $hex, '#000000', 0.1 ),
		'ink'    => $ink,
		'edge'   => mankai_conv_widget_color_contrast( $hex, '#ffffff' ) < 1.6 ? mankai_conv_widget_color_mix( $hex, '#000000', 0.25 ) : 'transparent',
	);
}
