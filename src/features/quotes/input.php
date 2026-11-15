<?php
/**
 * The quote editor's fields, read once for both the live preview
 * (sheet-input.php) and the save (editor-ajax.php), so the preview shows
 * exactly what saving stores.
 *
 * Field names (editor-panes.php): cp_quote_title, cp_quote_client ("u:<user
 * id>" or "l:<lead id>"), mankai_quote_valid_until, cp_quote_rows[n][id,
 * description, qty, unit_price, note, optional, default_on],
 * cp_quote_discount_type, cp_quote_discount_value, cp_quote_session_type,
 * cp_quote_session_date, cp_quote_session_time, cp_quote_session_duration,
 * cp_quote_session_location, cp_quote_retainer, cp_quote_notes,
 * cp_quote_internal_note.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One posted value, unslashed ('' when missing or not a scalar).
 *
 * @param array<string,mixed> $post Posted fields (slashed, as WordPress delivers them).
 * @param string              $key  Field name.
 * @return string
 */
function mankai_quote_input_value( array $post, $key ) {
	return isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ? (string) wp_unslash( $post[ $key ] ) : '';
}

/**
 * Who the quote is for, from the client field: a client account ("u:55") or
 * a lead ("l:12"), with their name and email.
 *
 * @param string $raw Field value.
 * @return array{client_user_id:int,lead_id:int,client_email:string,client_name:string}
 */
function mankai_quote_input_client( $raw ) {
	$out = array(
		'client_user_id' => 0,
		'lead_id'        => 0,
		'client_email'   => '',
		'client_name'    => '',
	);
	if ( ! preg_match( '/^([ul]):(\d+)$/', trim( (string) $raw ), $m ) ) {
		return $out;
	}
	if ( 'u' === $m[1] ) {
		$user = get_userdata( absint( $m[2] ) );
		if ( $user ) {
			$out['client_user_id'] = (int) $user->ID;
			$out['client_email']   = sanitize_email( (string) $user->user_email );
			$out['client_name']    = sanitize_text_field( (string) $user->display_name );
		}
		return $out;
	}
	$lead = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( absint( $m[2] ) ) : null;
	if ( $lead ) {
		$out['lead_id']        = absint( $m[2] );
		$out['client_user_id'] = absint( $lead['client_user_id'] ?? 0 );
		$out['client_email']   = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
		$out['client_name']    = sanitize_text_field( ! empty( $lead['client_name'] ) ? (string) $lead['client_name'] : (string) ( $lead['post_title'] ?? '' ) );
	}
	return $out;
}

/**
 * Every editor field, cleaned, as the data mankai_quote_create() / mankai_quote_update() store.
 *
 * @param array<string,mixed> $post Posted fields (slashed, as WordPress delivers them).
 * @return array<string,mixed>
 */
function mankai_quote_input_fields( array $post ) {
	$v = static function ( $key ) use ( $post ) {
		return mankai_quote_input_value( $post, $key );
	};

	return array_merge(
		mankai_quote_input_client( $v( 'cp_quote_client' ) ),
		array(
			'title'            => sanitize_text_field( $v( 'cp_quote_title' ) ),
			'valid_until'      => mankai_quote_clean_ymd( $v( 'mankai_quote_valid_until' ) ),
			'line_items'       => mankai_quote_lines_from_request( $post['cp_quote_rows'] ?? array() ),
			'discount_type'    => sanitize_key( $v( 'cp_quote_discount_type' ) ),
			'discount_value'   => $v( 'cp_quote_discount_value' ),
			'session_type'     => sanitize_key( $v( 'cp_quote_session_type' ) ),
			'session_date'     => mankai_quote_clean_ymd( $v( 'cp_quote_session_date' ) ),
			'session_time'     => preg_match( '/^\d{1,2}:\d{2}$/', $v( 'cp_quote_session_time' ) ) ? $v( 'cp_quote_session_time' ) : '',
			'session_duration' => absint( $v( 'cp_quote_session_duration' ) ),
			'session_location' => sanitize_text_field( $v( 'cp_quote_session_location' ) ),
			'retainer_amount'  => $v( 'cp_quote_retainer' ),
			'notes'            => sanitize_textarea_field( $v( 'cp_quote_notes' ) ),
			'internal_note'    => sanitize_textarea_field( $v( 'cp_quote_internal_note' ) ),
		),
		// Priced by the studio's tax rule from this save on, with or without a session type (totals.php).
		array( 'mankai_quote_studio_tax' => 1 )
	);
}
