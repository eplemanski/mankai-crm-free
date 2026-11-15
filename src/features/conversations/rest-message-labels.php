<?php
/**
 * Author name and time for a message in the REST payload, worded the way the
 * server-rendered thread words them, so a message that arrives live reads the
 * same as it does after a reload.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fill author_label (when the row has none) and time_label on a REST message.
 *
 * Staff see the staff member's name; clients see the studio name for anything
 * the studio sent, and "You" for their own messages.
 *
 * @param array<string,mixed> $out      Public message payload (by reference).
 * @param string              $audience client|staff.
 * @return void
 */
function mankai_conv_rest_message_labels( array &$out, $audience ) {
	$type = (string) ( $out['author_type'] ?? '' );
	if ( '' === (string) ( $out['author_label'] ?? '' ) ) {
		$user = ( absint( $out['author_user_id'] ?? 0 ) && function_exists( 'get_userdata' ) ) ? get_userdata( absint( $out['author_user_id'] ) ) : false;
		if ( 'client' === $audience ) {
			$studio              = function_exists( 'mankai_conv_portal_studio_name' ) ? mankai_conv_portal_studio_name() : (string) get_bloginfo( 'name' );
			$out['author_label'] = 'client' === $type ? __( 'You', 'mankai-crm' ) : $studio;
		} elseif ( 'client' !== $type && $user ) {
			$out['author_label'] = sanitize_text_field( (string) $user->display_name );
		}
	}
	$ts                = strtotime( (string) ( $out['created_at'] ?? '' ) . ' UTC' );
	$format            = (string) get_option( 'date_format', 'F j, Y' ) . ' ' . (string) get_option( 'time_format', 'g:i a' );
	$out['time_label'] = ( $ts && function_exists( 'wp_date' ) ) ? (string) wp_date( $format, $ts ) : '';
}
