<?php
/**
 * Session-consumed job view helpers extracted from projects-page.php (SPW-02).
 *
 * Public names and signatures stay unchanged, including names that contain
 * `project`. Bootstrap loads this file independently of Project page code.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_admin_format_phone_for_display' ) ) {
	/**
	 * Format a phone number for display (US-style when 10 or 11 digits).
	 *
	 * @param string $raw Raw phone from user meta.
	 * @return string
	 */
	function mankai_portal_admin_format_phone_for_display( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( strlen( $digits ) === 10 ) {
			return sprintf( '(%s) %s-%s', substr( $digits, 0, 3 ), substr( $digits, 3, 3 ), substr( $digits, 6, 4 ) );
		}
		if ( strlen( $digits ) === 11 && '1' === $digits[0] ) {
			return sprintf( '(%s) %s-%s', substr( $digits, 1, 3 ), substr( $digits, 4, 3 ), substr( $digits, 7, 4 ) );
		}
		return $raw;
	}
}

if ( ! function_exists( 'mankai_portal_admin_parse_preview_client_display' ) ) {
	/**
	 * Split "Name (email@site.com)" from client combobox text for preview panels.
	 *
	 * @param string $combined Raw display string.
	 * @return array{name:string,email:string}
	 */
	function mankai_portal_admin_parse_preview_client_display( $combined ) {
		$combined = trim( (string) $combined );
		$out      = array(
			'name'  => '',
			'email' => '',
		);
		if ( '' === $combined ) {
			return $out;
		}
		if ( preg_match( '/^(.+?)\s*\(\s*([^)]+@[^)]+)\s*\)\s*$/u', $combined, $m ) ) {
			$out['name']  = trim( $m[1] );
			$out['email'] = trim( $m[2] );
			return $out;
		}
		$out['name'] = $combined;
		return $out;
	}
}
