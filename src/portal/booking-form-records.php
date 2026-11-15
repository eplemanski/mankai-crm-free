<?php
/**
 * What a completed booking stores on its session: the client's questionnaire answers and the
 * contract they signed, with when and from where they signed it.
 *
 * These values arrive unslashed, and update_post_meta() strips one level of slashes from whatever
 * it stores, so every text value is slashed on the way in; otherwise a backslash the client typed
 * (in an answer, or in their signature) is lost. Split out of booking-form.php, which is over the
 * size limit.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-request.php';

/**
 * Who signed the booking contract, from where and when.
 *
 * A paid checkout is finished later by replaying its stored payload (mankai_bf_run_internal_submit(), run
 * by a Stripe or PayPal webhook, the page the client returns to, or the retry cron), and that request
 * is not the client's. The context stashed when the client started checkout (mankai_portal_doc_signer_stash(),
 * in both the Stripe and the PayPal checkout) is used then. Only that replay can supply it: it raises
 * the mankai_bf_internal_*_complete flags, which no request can set, so a `_cp_signer` a client posts on a
 * direct submit is ignored and their own request is recorded. A replay without a valid stash (a
 * checkout started before stashing existed) records the live request, as before.
 *
 * @return array{ip: string, ua: string, at: string, at_gmt: string}
 */
function mankai_bf_signer_context() {
	$stash_raw = mankai_bf_replay_value( '_cp_signer' );
	$stashed   = null !== $stash_raw ? mankai_portal_doc_signer_from_stash( $stash_raw ) : null;
	return is_array( $stashed ) ? $stashed : mankai_portal_doc_signer_request_context();
}

/**
 * Store the questionnaire the client answered while booking.
 *
 * A type with no questionnaire books through a stand-in form with no questions (mankai_fb_default_form()),
 * and a type that requires one with none attached books the same way: there was nothing to answer, so
 * nothing is stored and the session never claims a questionnaire it does not have.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $values     Answers, unslashed.
 * @param string               $form_id    Questionnaire form ID.
 * @param array|null           $form       The form the client booked through (null: not known, stored as before).
 * @return void
 */
function mankai_bf_store_booking_answers( $session_id, $values, $form_id, $form = null ) {
	if ( is_array( $form ) && function_exists( 'mankai_fb_form_fillable_field_count' ) && mankai_fb_form_fillable_field_count( $form ) < 1 ) {
		return;
	}
	update_post_meta( $session_id, 'mankai_questionnaire_completed', 1 );
	update_post_meta( $session_id, 'mankai_questionnaire_portal_completed', 0 );
	update_post_meta( $session_id, 'mankai_booking_questionnaire_embedded', 1 );
	update_post_meta( $session_id, '_mankai_questionnaire_answers', wp_slash( $values ) );
	update_post_meta( $session_id, '_mankai_questionnaire_form_id', $form_id );
}

/**
 * Store the contract signature the client typed while booking, and when and from where they signed.
 *
 * @param int                   $session_id Session ID.
 * @param string                $signature  Typed signature, unslashed.
 * @param array<string, string> $signer     Signer context (mankai_bf_signer_context()); resolved here when empty.
 * @return void
 */
function mankai_bf_store_contract_signature( $session_id, $signature, array $signer = array() ) {
	$signer = $signer ? $signer : mankai_bf_signer_context();
	update_post_meta( $session_id, 'mankai_contract_signed', 1 );
	update_post_meta( $session_id, '_mankai_contract_signature', wp_slash( $signature ) );
	update_post_meta( $session_id, '_mankai_contract_signed_at', $signer['at'] );
	update_post_meta( $session_id, '_mankai_contract_signed_at_gmt', $signer['at_gmt'] );
	update_post_meta( $session_id, '_mankai_contract_ip', $signer['ip'] );
	update_post_meta( $session_id, '_mankai_contract_ua', wp_slash( $signer['ua'] ) );
}

/**
 * The contract's document instance marked signed by the client while booking: the fields every signed
 * record carries (mankai_portal_doc_signature_fields(), with the client's account and its email), sealed with
 * the fingerprint of its content as it stands (mankai_portal_doc_sealed_as_shown(): the text the booking page
 * showed, never filled in again), as a document signed in the client portal records them
 * (mankai_portal_doc_sign_instance()). It is the one record of the signing: bookings once stored a second copy
 * under `_mankai_signed_contract`, which staff lists still read (mankai_portal_doc_booking_contract_instance()).
 *
 * @param int                   $session_id Session ID (its client is already saved).
 * @param array<string, mixed>  $instance   Instance carrying the agreement as shown (mankai_bf_submit_session_contract()).
 * @param string                $signature  Typed signature, unslashed.
 * @param array<string, string> $signer     Signer context (mankai_bf_signer_context()).
 * @return array<string, mixed>
 */
function mankai_bf_signed_contract_instance( $session_id, array $instance, $signature, array $signer ) {
	$client_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$client    = $client_id ? get_userdata( $client_id ) : false;
	$instance  = array_merge( $instance, mankai_portal_doc_signature_fields( $signature, $signer, $client_id, $client ? (string) apply_filters( 'mankai_portal_doc_client_email', $client->user_email, $client_id ) : '', 'booking' ) );
	return mankai_portal_doc_sealed_as_shown( $session_id, $instance );
}
