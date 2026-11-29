<?php
/**
 * The booking form's contract text, split out of mankai_fb_prepare_booking_contract_body() (booking-form.php): which
 * template the contract comes from, and the values filled into its macros.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The agreement drawn by the server, as the client reads it and as it is kept once signed.
require_once __DIR__ . '/booking-contract-shown.php';

/**
 * Returns the contract template text for a booking.
 *
 * Reads the session type's preset template first, then the form's contract document, then the form's own
 * contract text. Empty when none of them holds text.
 *
 * @param array<string,mixed>      $settings          Form settings.
 * @param array<string,mixed>|null $session_type_data Session type row.
 * @return mixed The template body, empty when there is none.
 */
function mankai_fb_booking_contract_template_body( array $settings, $session_type_data ) {
	return mankai_bf_contract_template( $settings, $session_type_data )['body'];
}

/**
 * Returns the macro values that come from the signed-in client.
 *
 * @param WP_User|null $current_user Logged-in client, if any.
 * @return array<string,string> Macro values, empty for a visitor.
 */
function mankai_fb_booking_contract_client_values( $current_user ) {
	$contract_extra = array();
	if ( $current_user instanceof WP_User ) {
		$contract_extra['client_name']  = $current_user->display_name;
		$contract_extra['client_email'] = $current_user->user_email;
		if ( function_exists( 'mankai_portal_doc_get_client_phone' ) ) {
			$contract_extra['client_phone'] = mankai_portal_doc_get_client_phone( $current_user->ID );
		}
		if ( function_exists( 'mankai_portal_doc_get_client_address' ) ) {
			$contract_extra['client_address'] = mankai_portal_doc_get_client_address( $current_user->ID );
		}
	}
	return $contract_extra;
}

/**
 * Returns the macro values that describe the session type: name, length, location and deliverables.
 *
 * @param array<string,mixed> $session_type_data Session type row.
 * @param string              $context_label     Display label for the session type.
 * @return array<string,string> Macro values, only those the session type fills in.
 */
function mankai_fb_booking_contract_session_values( array $session_type_data, $context_label ) {
	$contract_extra = array();
	$bf_type_label  = trim( (string) ( $context_label ? $context_label : ( $session_type_data['label'] ?? '' ) ) );
	if ( '' !== $bf_type_label ) {
		$contract_extra['session_name'] = $bf_type_label;
		$contract_extra['session_type'] = $bf_type_label;
	}

	$bf_dur = absint( $session_type_data['default_duration'] ?? 0 );
	if ( $bf_dur > 0 ) {
		$contract_extra['session_duration'] = mankai_portal_duration_words( $bf_dur );
	}

	// The place in a few words (the same words the signed copy prints), never the type's whole location note.
	$bf_loc = function_exists( 'mankai_portal_doc_type_place' ) ? mankai_portal_doc_type_place( $session_type_data ) : '';
	if ( '' !== $bf_loc ) {
		$contract_extra['session_location'] = $bf_loc;
	}

	$bf_deliver = trim( (string) ( $session_type_data['deliverables_included'] ?? '' ) );
	if ( '' !== $bf_deliver ) {
		$contract_extra['deliverables'] = $bf_deliver;
	}
	return $contract_extra;
}

/**
 * Returns the macro values for the deposit due at booking.
 *
 * @param array<string,mixed> $session_type_data Session type row.
 * @param string              $currency          Currency code the amounts are written in.
 * @return array<string,string> Deposit and retainer macro values.
 */
function mankai_fb_booking_contract_deposit_values( array $session_type_data, $currency ) {
	$contract_extra = array();
	$bf_base        = (float) ( $session_type_data['base_price'] ?? 0 );
	$bf_dep         = mankai_portal_session_type_get_deposit_at_booking( $session_type_data );
	if ( $bf_dep < 0 ) {
		$bf_dep = $bf_base;
	}
	if ( $bf_dep > 0 ) {
		$bf_dep_fmt                          = mankai_portal_money_text( $bf_dep, strtoupper( (string) $currency ), 2 );
		$contract_extra['deposit']           = $bf_dep_fmt;
		$contract_extra['retainer']          = $bf_dep_fmt;
		$contract_extra['retainer_amount']   = $bf_dep_fmt;
		$contract_extra['retainer_required'] = __( 'Yes', 'mankai-crm' );
	} else {
		$contract_extra['retainer_required'] = __( 'No', 'mankai-crm' );
	}
	return $contract_extra;
}
