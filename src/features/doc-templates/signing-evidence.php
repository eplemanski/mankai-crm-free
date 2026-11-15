<?php
/**
 * What a signature records besides the typed name: who signed, from where and when (the signer
 * context), and a fingerprint of exactly the content they were shown.
 *
 * The client portal records both the moment a document is signed (mankai_portal_ajax_doc_sign()). A
 * contract signed while booking is recorded when the booking is created, which for a paid booking
 * happens later, from a Stripe or PayPal webhook, the page the client returns to or the retry cron.
 * Its context is therefore taken when the client starts checkout (mankai_portal_doc_signer_stash()) and read
 * back on that replay only (mankai_bf_signer_context(), src/portal/booking-form-records.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The signer's context from the current request: their IP address (mankai_pi_client_ip(), which believes
 * forwarding headers only from a proxy it can vouch for), their browser, and the time in the site's
 * time zone and in UTC.
 *
 * @return array{ip: string, ua: string, at: string, at_gmt: string}
 */
function mankai_portal_doc_signer_request_context() {
	$ip = function_exists( 'mankai_pi_client_ip' ) ? (string) mankai_pi_client_ip() : '';
	if ( '' === $ip && isset( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = (string) filter_var( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), FILTER_VALIDATE_IP );
	}
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	return array(
		'ip'     => $ip,
		'ua'     => mb_substr( $ua, 0, 255 ),
		'at'     => current_time( 'mysql' ),
		'at_gmt' => current_time( 'mysql', true ),
	);
}

/**
 * A paid checkout's stored fields with the client's signer context added under `_cp_signer` when they
 * signed the contract: the request that starts checkout is the client's own, sent the moment they
 * agreed. Whatever was under that key before is replaced, never kept.
 *
 * @param array<string, mixed> $post_data Checkout fields kept for the replay that creates the booking.
 * @return array<string, mixed>
 */
function mankai_portal_doc_signer_stash( array $post_data ) {
	unset( $post_data['_cp_signer'], $post_data['_cp_contract'] );
	$signature = is_scalar( $post_data['signature'] ?? null ) ? trim( (string) $post_data['signature'] ) : '';
	if ( '' !== $signature ) {
		$post_data['_cp_signer'] = mankai_portal_doc_signer_request_context();
		// And the agreement they signed, exactly as their page showed it (src/portal/booking-contract-shown.php).
		$post_data = function_exists( 'mankai_bf_contract_stash' ) ? mankai_bf_contract_stash( $post_data ) : $post_data;
	}
	return $post_data;
}

/**
 * A stashed signer context, checked field by field: null unless both times are MySQL datetimes. An IP
 * address that isn't a valid one is dropped.
 *
 * @param mixed $raw What was stored under `_cp_signer`, unslashed.
 * @return array{ip: string, ua: string, at: string, at_gmt: string}|null
 */
function mankai_portal_doc_signer_from_stash( $raw ) {
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$stamp  = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
	$at     = is_string( $raw['at'] ?? null ) ? $raw['at'] : '';
	$at_gmt = is_string( $raw['at_gmt'] ?? null ) ? $raw['at_gmt'] : '';
	if ( ! preg_match( $stamp, $at ) || ! preg_match( $stamp, $at_gmt ) ) {
		return null;
	}
	return array(
		'ip'     => is_string( $raw['ip'] ?? null ) ? (string) filter_var( $raw['ip'], FILTER_VALIDATE_IP ) : '',
		'ua'     => is_string( $raw['ua'] ?? null ) ? mb_substr( sanitize_text_field( $raw['ua'] ), 0, 255 ) : '',
		'at'     => $at,
		'at_gmt' => $at_gmt,
	);
}

/**
 * The content a signer is shown for one document: its title, and its body with the record's details
 * filled in again, as the client portal's signing view shows it (mankai_portal_render_document_signing_view()
 * formats and prints this body). The signature's fingerprint covers exactly this.
 *
 * A record that carries a fingerprint (signed since fingerprints were kept) is sealed: its body was filled
 * in when it was signed and is returned as stored, never filled in again, so a tag its text holds literally
 * that becomes known later (through the mankai_portal_doc_macro_values filter or a new release) can't change
 * the signed text or break its fingerprint.
 *
 * Details are filled in in the site's language whatever the request's: the portal page runs in the site's
 * language, but the signing request (admin-ajax) runs in the signer's profile language, and dates or
 * translated details must come out the same in both, or a client with another profile language could
 * never sign. The request's own language comes back even when a filter throws.
 *
 * @param int                  $project_id Session the document belongs to.
 * @param array<string, mixed> $instance   Document instance.
 * @return array{title: string, body_html: string}
 */
function mankai_portal_doc_signing_content( $project_id, array $instance ) {
	$body   = is_scalar( $instance['body_html'] ?? null ) ? (string) $instance['body_html'] : '';
	$sealed = is_scalar( $instance['content_sha256'] ?? null ) && '' !== (string) $instance['content_sha256'];
	if ( ! $sealed && function_exists( 'mankai_portal_doc_resolve_macros' ) ) {
		$switched = switch_to_locale( get_locale() );
		try {
			$body = (string) mankai_portal_doc_resolve_macros( $body, absint( $project_id ) );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}
	return array(
		'title'     => sanitize_text_field( is_scalar( $instance['title'] ?? null ) ? (string) $instance['title'] : '' ),
		'body_html' => $body,
	);
}

/**
 * A record sealed for signing: its body filled in (mankai_portal_doc_signing_content()) and kept that way,
 * with the fingerprint of exactly that text, so a signed record's stored body and its fingerprint always
 * agree. Every way of signing seals through here.
 *
 * @param int                  $project_id Session the record belongs to.
 * @param array<string, mixed> $record     Document instance, or the booking's copy shaped as one.
 * @return array<string, mixed> The record with its filled-in body and content_sha256.
 */
function mankai_portal_doc_sealed( $project_id, array $record ) {
	$content                  = mankai_portal_doc_signing_content( $project_id, $record );
	$record['body_html']      = $content['body_html'];
	$record['content_sha256'] = mankai_portal_doc_fingerprint_of( $project_id, $record, $content );
	return $record;
}

/**
 * A record sealed with its title and body exactly as they stand, never filled in again: for text the signer
 * already read in full, such as the agreement signed on the booking page (mankai_bf_contract_shown()). Its
 * fingerprint covers what mankai_portal_doc_signing_content() returns for it from then on.
 *
 * @param int                  $project_id Session the record belongs to.
 * @param array<string, mixed> $record     Document instance, its body already filled in.
 * @return array<string, mixed> The record with its content_sha256.
 */
function mankai_portal_doc_sealed_as_shown( $project_id, array $record ) {
	$record['title']          = sanitize_text_field( is_scalar( $record['title'] ?? null ) ? (string) $record['title'] : '' );
	$record['body_html']      = is_scalar( $record['body_html'] ?? null ) ? (string) $record['body_html'] : '';
	$record['content_sha256'] = mankai_portal_doc_fingerprint_of( $project_id, $record, $record );
	return $record;
}

/**
 * Fingerprint of what a signer is shown: SHA-256 of the canonical JSON {v, instance_id, project_id,
 * title, body_html} (mankai_portal_doc_signing_content()). The signing view hands it to the page, the
 * signing handler recomputes it and refuses a mismatch, and the signed PDF's signing record compares it
 * with the one stored at signing.
 *
 * @param int                  $project_id Session the document belongs to.
 * @param array<string, mixed> $instance   Document instance.
 * @return string 64 lowercase hex characters.
 */
function mankai_portal_doc_content_fingerprint( $project_id, array $instance ) {
	return mankai_portal_doc_fingerprint_of( $project_id, $instance, mankai_portal_doc_signing_content( $project_id, $instance ) );
}

/**
 * SHA-256 of the canonical JSON of a document's content as mankai_portal_doc_signing_content() returns it.
 *
 * @param int                   $project_id Session the document belongs to.
 * @param array<string, mixed>  $instance   Document instance (for its ID).
 * @param array<string, string> $content    Its content: title and body_html.
 * @return string 64 lowercase hex characters.
 */
function mankai_portal_doc_fingerprint_of( $project_id, array $instance, array $content ) {
	$canon = array(
		'v'           => 1,
		'instance_id' => is_scalar( $instance['instance_id'] ?? null ) ? (string) $instance['instance_id'] : '',
		'project_id'  => absint( $project_id ),
		'title'       => (string) ( $content['title'] ?? '' ),
		'body_html'   => (string) ( $content['body_html'] ?? '' ),
	);
	return hash( 'sha256', (string) wp_json_encode( $canon, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) );
}

/**
 * A document instance signed by the current user in the client portal: their typed name, account and
 * email, when (site time and UTC) and from where, and the fingerprint of its content. Refused when the
 * content no longer matches the fingerprint the signing page was given, so a signature always covers
 * exactly what the signer saw. The instance keeps that text as signed, details filled in, so a detail
 * that changes afterwards (a date, a balance, today's date) can't change the signed document.
 *
 * @param int                  $project_id  Session the document belongs to.
 * @param array<string, mixed> $instance    Document instance, not signed yet.
 * @param string               $signer_name Typed name, sanitized.
 * @param WP_User              $user        Signer.
 * @param string               $shown       Fingerprint the signing page was given, posted back.
 * @return array<string, mixed>|WP_Error The signed instance.
 */
function mankai_portal_doc_sign_instance( $project_id, array $instance, $signer_name, $user, $shown ) {
	$sealed = mankai_portal_doc_sealed( $project_id, $instance );
	if ( ! hash_equals( $sealed['content_sha256'], strtolower( trim( (string) $shown ) ) ) ) {
		return new WP_Error( 'cp_doc_changed', __( 'This document changed, please reload.', 'mankai-crm' ) );
	}
	return array_merge( $sealed, mankai_portal_doc_signature_fields( $signer_name, mankai_portal_doc_signer_request_context(), (int) $user->ID, (string) $user->user_email, 'portal' ) );
}

/**
 * The signing evidence of the contract signed while booking, for its read-only instance
 * (mankai_portal_doc_booking_contract_instance()): what the copy recorded when the booking was made (the
 * signer's account and email, UTC time, IP address, browser and the fingerprint), or, for a copy made
 * before it recorded them, the IP address, browser and UTC time the session keeps
 * (mankai_bf_store_contract_signature()).
 *
 * @param int                  $entity_id Session.
 * @param array<string, mixed> $copy      The stored copy (`_mankai_signed_contract`).
 * @return array<string, mixed> Only keys the read-only instance doesn't set itself.
 */
function mankai_portal_doc_booking_copy_evidence( $entity_id, array $copy ) {
	$field = static function ( $key, $session_key = '' ) use ( $entity_id, $copy ) {
		if ( is_scalar( $copy[ $key ] ?? null ) && '' !== (string) $copy[ $key ] ) {
			return (string) $copy[ $key ];
		}
		return '' !== $session_key ? (string) get_post_meta( absint( $entity_id ), $session_key, true ) : '';
	};
	return array(
		'signed_at_gmt'  => $field( 'signed_at_gmt', '_mankai_contract_signed_at_gmt' ),
		'signer_id'      => absint( $copy['signer_id'] ?? 0 ),
		'signer_email'   => $field( 'signer_email' ),
		'signer_ip'      => $field( 'signer_ip', '_mankai_contract_ip' ),
		'signer_ua'      => $field( 'signer_ua', '_mankai_contract_ua' ),
		'signed_via'     => 'booking',
		'content_sha256' => $field( 'content_sha256' ),
	);
}

/**
 * The fields a signature adds to a signed record (a document instance, or the booking's copy of its
 * contract): the typed name, the signer's account and email, when (site time and UTC), from where, and
 * how they signed. Every way of signing sets them here, so the records can't drift apart.
 *
 * @param string                $signature Typed name.
 * @param array<string, string> $signer    Signer context (mankai_portal_doc_signer_request_context()).
 * @param int                   $user_id   Signer's account, 0 when there is none.
 * @param string                $email     Signer's email.
 * @param string                $via       How they signed: portal or booking.
 * @return array<string, mixed>
 */
function mankai_portal_doc_signature_fields( $signature, array $signer, $user_id, $email, $via ) {
	return array(
		'signed_at'     => (string) ( $signer['at'] ?? '' ),
		'signed_at_gmt' => (string) ( $signer['at_gmt'] ?? '' ),
		'signature'     => (string) $signature,
		'signer_id'     => absint( $user_id ),
		'signer_email'  => (string) $email,
		'signer_ip'     => (string) ( $signer['ip'] ?? '' ),
		'signer_ua'     => (string) ( $signer['ua'] ?? '' ),
		'signed_via'    => (string) $via,
	);
}
