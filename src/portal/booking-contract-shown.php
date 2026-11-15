<?php
/**
 * The agreement a client signs while booking, drawn once by the server and kept exactly as they read it.
 *
 * The booking page used to fill the contract's details in the browser (the type's name, the date, the price
 * before tax), and the booking then filled the same template again against the new session: its title
 * ("Wedding Day Collection - <client>") and its total with tax. The signed copy said something the client
 * never read. Now the page asks the server for the text (mankai_bf_ajax_contract_preview()), shows exactly
 * that, and posts back its fingerprint with the signature; the booking checks the fingerprint against the
 * same text drawn again from the same answers and keeps that text as the signed record
 * (mankai_bf_submit_session_contract(), mankai_portal_doc_sealed_as_shown()). Nothing fills it in again later.
 *
 * The amounts are the ones the booking charges and invoices (mankai_portal_booking_pay_summary()): the total
 * with tax, the deposit due at booking with its tax, and the balance after it. A detail with no value (no
 * deposit) reads $0.00, never an empty gap.
 *
 * A paid checkout finishes later, from a webhook or the retry cron; the text the client signed is kept with
 * the checkout when it starts (mankai_bf_contract_stash()) and read back by that replay only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-request.php';

/**
 * The contract template a booking uses, with its title: the session type's preset template, then the form's
 * contract document, then the form's own contract text (which has no title).
 *
 * @param array<string,mixed>      $settings Form settings.
 * @param array<string,mixed>|null $st_row   Session type row.
 * @return array{title:string,body:string}
 */
function mankai_bf_contract_template( array $settings, $st_row ) {
	$ids = array( is_array( $st_row ) ? (string) ( $st_row['preset_contract_template_id'] ?? '' ) : '', (string) ( $settings['contract_doc_key'] ?? '' ) );
	foreach ( $ids as $id ) {
		$tpl = ( '' !== $id && function_exists( 'mankai_portal_doc_get_template' ) ) ? mankai_portal_doc_get_template( $id ) : null;
		if ( is_array( $tpl ) && '' !== trim( (string) ( $tpl['body'] ?? '' ) ) ) {
			return array(
				'title' => (string) ( $tpl['title'] ?? '' ),
				'body'  => (string) $tpl['body'],
			);
		}
	}
	return array(
		'title' => '',
		'body'  => is_string( $settings['contract_text'] ?? null ) ? $settings['contract_text'] : '',
	);
}

/**
 * The client's answers the contract names, from the booking request: the date and time picked (or the
 * appointment's), and a visitor's name, email and phone.
 *
 * @return array{date:string,time:string,fname:string,lname:string,email:string,phone:string}
 */
function mankai_bf_contract_request_values() {
	$field = static function ( $key ) {
		return mankai_bf_post_field( $key );
	};
	$date  = $field( '_cp_bf_book_date' );
	$time  = $field( '_cp_bf_book_time' );
	return array(
		'date'  => '' !== $date ? $date : $field( 'appt_date' ),
		'time'  => '' !== $time ? $time : $field( 'appt_slot' ),
		'fname' => $field( 'client_fname' ),
		'lname' => $field( 'client_lname' ),
		'email' => sanitize_email( $field( 'client_email' ) ),
		'phone' => $field( 'client_phone' ),
	);
}

/**
 * The money the contract states, as the booking charges and invoices it: the total with tax, the deposit due
 * at booking with its tax (the whole total when it is paid in full), and what is left after it.
 *
 * @param array<string,mixed>      $settings         Form settings (payment_currency).
 * @param array<string,mixed>|null $st_row           Session type row.
 * @param array<string,mixed>|null $addon_validation Validated add-ons (mankai_portal_validate_booking_addon_selection()).
 * @return array<string,string> Merge tag => amount, every one filled.
 */
function mankai_bf_contract_money_values( array $settings, $st_row, $addon_validation ) {
	if ( function_exists( 'mankai_fb_normalize_settings_payment_currency' ) ) {
		$settings = mankai_fb_normalize_settings_payment_currency( $settings ); // As the submit has it by the time it checks the contract.
	}
	$currency = (string) ( $settings['payment_currency'] ?? '' );
	$currency = '' !== $currency ? $currency : mankai_portal_get_default_currency();
	$money    = static function ( $amount ) use ( $currency ) {
		return mankai_portal_format_money_plain( max( 0.0, (float) $amount ), $currency );
	};
	if ( ! is_array( $st_row ) ) {
		return array( 'retainer_required' => __( 'No', 'mankai-crm' ) );
	}
	$key     = sanitize_key( (string) ( $st_row['key'] ?? '' ) );
	$taxed   = '' !== $key && mankai_portal_session_type_taxes_enabled( $key );
	$mode    = mankai_portal_session_type_get_booking_payment_mode( $st_row );
	$deposit = (float) mankai_portal_session_type_get_deposit_at_booking( $st_row );
	$lines   = is_array( $addon_validation['lines'] ?? null ) ? $addon_validation['lines'] : array();
	$sum     = mankai_portal_booking_pay_summary(
		array(
			'mode'     => $mode,
			'base'     => (float) ( $st_row['base_price'] ?? 0 ),
			'addons'   => array_map( 'floatval', array_column( $lines, 'line_total' ) ),
			'retainer' => max( 0.0, $deposit ),
			'rate'     => $taxed ? (float) mankai_portal_get_sales_tax_rate_percent() : 0.0,
		)
	);
	$due_now = ( 'pay_in_full' === $mode || $deposit > 0 ) ? (float) $sum['original'] : 0.0;
	return array(
		'total'             => $money( $sum['session_total'] ),
		'fee'               => $money( $sum['session_total'] ),
		'session_total'     => $money( $sum['session_total'] ),
		'deposit'           => $money( $due_now ),
		'retainer'          => $money( $due_now ),
		'retainer_amount'   => $money( $due_now ),
		'retainer_required' => $due_now > 0 ? __( 'Yes', 'mankai-crm' ) : __( 'No', 'mankai-crm' ),
		'remaining'         => $money( $sum['balance'] ),
		'session_remaining' => $money( $sum['balance'] ),
	);
}

/**
 * The details the contract names about the booking itself: the client, the session (its type, length with
 * any extra time, place and what is included), the date and time picked, and its status.
 *
 * @param array<string,mixed>|null $st_row           Session type row.
 * @param array<string,mixed>|null $addon_validation Validated add-ons.
 * @param array<string,string>     $in               mankai_bf_contract_request_values().
 * @return array<string,string> Merge tag => text.
 */
function mankai_bf_contract_booking_values( $st_row, $addon_validation, array $in ) {
	$user    = is_user_logged_in() ? wp_get_current_user() : null;
	$values  = $user instanceof WP_User ? mankai_fb_booking_contract_client_values( $user ) : array(
		'client_name'  => trim( $in['fname'] . ' ' . $in['lname'] ),
		'client_email' => $in['email'],
		'client_phone' => $in['phone'],
	);
	$minutes = 0;
	if ( is_array( $st_row ) ) {
		$values  = array_merge( $values, mankai_fb_booking_contract_session_values( $st_row, '' ) );
		$minutes = (int) mankai_portal_booking_effective_duration_minutes( $st_row, is_array( $addon_validation ) ? $addon_validation : array() );
		if ( $minutes > 0 ) {
			$values['session_duration'] = mankai_portal_duration_words( $minutes );
		}
		$values['session_status'] = function_exists( 'mankai_get_session_status_label' ) ? (string) mankai_get_session_status_label( 'booked' ) : '';
	}
	$day = '' !== $in['date'] ? strtotime( $in['date'] ) : false;
	if ( $day ) {
		$values['session_date'] = date_i18n( get_option( 'date_format' ), $day );
	}
	$start = '' !== $in['time'] ? strtotime( $in['time'] ) : false;
	if ( $start ) {
		$format                       = get_option( 'time_format' );
		$values['session_time']       = date_i18n( $format, $start );
		$values['session_time_range'] = $minutes > 0 ? $values['session_time'] . ' - ' . date_i18n( $format, $start + $minutes * 60 ) : $values['session_time'];
	}
	return $values;
}

/**
 * The fingerprint of an agreement as shown: SHA-256 of the canonical JSON {v, title, body_html}.
 *
 * @param string $title     Title as shown.
 * @param string $body_html Body as shown, before paragraphs are added.
 * @return string 64 lowercase hex characters.
 */
function mankai_bf_contract_fingerprint( $title, $body_html ) {
	$canon = array(
		'v'         => 1,
		'title'     => (string) $title,
		'body_html' => (string) $body_html,
	);
	return hash( 'sha256', (string) wp_json_encode( $canon, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) );
}

/**
 * The agreement for one booking, filled in from its answers: what the booking page shows, the text a
 * signature covers, and what the signed record keeps. Filled in in the site's language, as the portal's
 * signing view is (mankai_portal_doc_signing_content()).
 *
 * @param array<string,mixed>      $settings         Form settings.
 * @param array<string,mixed>|null $st_row           Session type row.
 * @param array<string,mixed>|null $addon_validation Validated add-ons.
 * @param array<string,string>     $in               mankai_bf_contract_request_values().
 * @return array{title:string,body_html:string,html:string,shown:string}|null Null when the booking has no contract text.
 */
function mankai_bf_contract_shown( array $settings, $st_row, $addon_validation, array $in ) {
	$tpl = mankai_bf_contract_template( $settings, $st_row );
	if ( '' === trim( $tpl['body'] ) ) {
		return null;
	}
	$values   = array_merge( mankai_bf_contract_booking_values( $st_row, $addon_validation, $in ), mankai_bf_contract_money_values( $settings, $st_row, $addon_validation ) );
	$switched = switch_to_locale( get_locale() );
	try {
		$body  = (string) mankai_portal_doc_resolve_macros( $tpl['body'], 0, $values );
		$title = sanitize_text_field( (string) mankai_portal_doc_resolve_macros( $tpl['title'], 0, $values ) );
	} finally {
		if ( $switched ) {
			restore_previous_locale();
		}
	}
	return array(
		'title'     => $title,
		'body_html' => $body,
		'html'      => mankai_portal_doc_format_body_html( $body ),
		'shown'     => mankai_bf_contract_fingerprint( $title, $body ),
	);
}

/**
 * The agreement for the booking this request is for (its form, session type and add-ons read the way the
 * submit reads them), or null when that booking has no contract step. Refuses the request, as the submit
 * would, when the form or its add-ons are not valid.
 *
 * @return array{title:string,body_html:string,html:string,shown:string}|null
 */
function mankai_bf_contract_shown_for_request() {
	list( 'mode' => $mode, 'session_type_key' => $type_key, 'form_post_id' => $form_post_id ) = mankai_bf_submit_request_fields();
	$form     = mankai_bf_submit_load_form( $type_key, $form_post_id );
	$settings = mankai_bf_submit_form_settings( $form, $mode )['settings'];
	$pricing  = mankai_bf_submit_session_type_pricing( $settings, $mode, $type_key );
	$tpl      = mankai_bf_contract_template( $pricing['settings'], $pricing['bf_submit_st_row'] );
	if ( ! mankai_fb_booking_contract_at_checkout( $pricing['bf_submit_st_row'], $pricing['settings'], array( 'raw' => $tpl['body'] ) ) ) {
		return null;
	}
	return mankai_bf_contract_shown( $pricing['settings'], $pricing['bf_submit_st_row'], $pricing['addon_validation'], mankai_bf_contract_request_values() );
}

/**
 * AJAX (visitors and clients): the agreement for the booking being filled in, exactly as it will be kept
 * once signed, with its fingerprint. The booking page shows this text on its contract step.
 *
 * @return void
 */
function mankai_bf_ajax_contract_preview() {
	mankai_bf_ajax_output_guard();
	if ( ! mankai_bf_request_nonce_valid( 'nonce' ) ) {
		mankai_bf_send_nonce_error();
	}
	if ( is_wp_error( mankai_pi_rate_limit( 'bf_contract_ip', array( mankai_pi_client_ip() ), 120, 600 ) ) ) {
		wp_send_json_error( array( 'message' => __( 'Please wait a moment, then try again.', 'mankai-crm' ) ), 429 );
	}
	// No contract text at all (a type whose template was emptied): nothing to read, so nothing to fingerprint.
	$shown = mankai_bf_contract_shown_for_request();
	wp_send_json_success(
		array(
			'title' => $shown['title'] ?? '',
			'html'  => $shown['html'] ?? '',
			'shown' => $shown['shown'] ?? '',
		)
	);
}

/**
 * Refuses the request when the agreement the client signed is not the one this booking would keep: the
 * studio changed the template, a price or the tax rate after the page drew it, or the page never drew it.
 *
 * @param array<string,mixed> $shown  The agreement as it stands (mankai_bf_contract_shown()).
 * @param string              $posted Fingerprint the page posted with the signature.
 * @return void
 */
function mankai_bf_contract_require_shown( array $shown, $posted ) {
	if ( '' !== $posted && hash_equals( (string) $shown['shown'], $posted ) ) {
		return;
	}
	wp_send_json_error(
		array(
			'code'    => 'cp_bf_contract_changed',
			'message' => __( 'The agreement changed since you read it. Please go back to the agreement, read it again and sign.', 'mankai-crm' ),
		)
	);
}

/**
 * The fingerprint the page posted with the signature.
 *
 * @return string
 */
function mankai_bf_contract_posted_fingerprint() {
	$raw = mankai_bf_post_field( 'contract_shown' );
	return preg_match( '/^[a-f0-9]{64}$/', $raw ) ? $raw : '';
}

/**
 * The agreement a booking keeps as signed: the text stashed when a paid checkout started (read back only by
 * the server's own replay, as the signer context is), or the text drawn again from this request's answers.
 * Either must match the fingerprint the client's page posted, or the booking is refused before anything is
 * charged or saved. Null when the contract has no text at all: there was nothing to read.
 *
 * @param array<string,mixed>      $settings         Form settings.
 * @param array<string,mixed>|null $st_row           Session type row.
 * @param array<string,mixed>|null $addon_validation Validated add-ons.
 * @return array{title:string,body_html:string,html:string,shown:string}|null
 */
function mankai_bf_contract_signed_shown( array $settings, $st_row, $addon_validation ) {
	$posted = mankai_bf_contract_posted_fingerprint();
	$stash  = mankai_bf_replay_value( '_cp_contract' );
	$stash  = is_array( $stash ) ? $stash : null;
	if ( is_array( $stash ) && is_string( $stash['title'] ?? null ) && is_string( $stash['body_html'] ?? null ) ) {
		$kept = array(
			'title'     => $stash['title'],
			'body_html' => $stash['body_html'],
			'html'      => mankai_portal_doc_format_body_html( $stash['body_html'] ),
			'shown'     => mankai_bf_contract_fingerprint( $stash['title'], $stash['body_html'] ),
		);
		if ( '' !== $posted && hash_equals( $kept['shown'], $posted ) ) {
			return $kept;
		}
	}
	$shown = mankai_bf_contract_shown( $settings, $st_row, $addon_validation, mankai_bf_contract_request_values() );
	if ( null !== $shown ) {
		mankai_bf_contract_require_shown( $shown, $posted );
	}
	return $shown;
}

/**
 * A paid checkout's stored fields with the agreement the client signed added under `_cp_contract`, so the
 * replay that creates the booking after the payment keeps that text even if the studio edits the template in
 * between. Runs in the client's own request that starts checkout; refuses it (before any charge) when the
 * agreement changed since the page drew it.
 *
 * @param array<string,mixed> $post_data Checkout fields kept for the replay.
 * @return array<string,mixed>
 */
function mankai_bf_contract_stash( array $post_data ) {
	unset( $post_data['_cp_contract'] );
	$shown = mankai_bf_contract_shown_for_request();
	if ( null === $shown ) {
		return $post_data;
	}
	mankai_bf_contract_require_shown( $shown, mankai_bf_contract_posted_fingerprint() );
	$post_data['_cp_contract'] = array(
		'title'     => $shown['title'],
		'body_html' => $shown['body_html'],
	);
	return $post_data;
}
