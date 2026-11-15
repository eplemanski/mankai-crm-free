<?php
/**
 * One signing, one row: how staff's list of a session's documents reads a contract signed while booking.
 *
 * A contract signed while booking used to be stored twice by the same request: as the booking's copy
 * (`_mankai_signed_contract`, which staff lists show as the read-only `booking_contract` document) and as a signed
 * document on the session (`project_documents`, the record the client portal and every counter read). Staff
 * saw one signing as two documents. The booking now stores the document only. A session booked while it
 * stored both keeps the copy (a signed record is a legal record and is never rewritten or removed), and the
 * list reads the two as one when they are the same signing (mankai_portal_doc_is_same_signing()). Only the
 * booking's copy is ever left out of the list, and only for the document it duplicates: a sent document is
 * never hidden or merged. What only the copy recorded of the signing is read through to the document when it
 * is shown (mankai_portal_doc_with_booking_evidence()), so no signature detail goes missing from view.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether two signed records are one signing: the same contract, signed by the same name at the same moment.
 *
 * Never by title: the copy is titled "Contract (Signed)" and the document "Contract", and a second contract
 * sent later can share its title with the first. A document the client signed in their portal is always its own
 * signing, and an unsigned one has not been signed at all, so neither counts.
 *
 * @param array<string, mixed> $record A signed record (a document instance, or the booking's copy shaped as one).
 * @param array<string, mixed> $other  Another one.
 * @return bool
 */
function mankai_portal_doc_is_same_signing( array $record, array $other ) {
	foreach ( array( $record, $other ) as $one ) {
		if ( ! mankai_portal_doc_is_signed( $one ) || 'portal' === ( $one['signed_via'] ?? '' ) ) {
			return false;
		}
	}
	return mankai_portal_doc_same_contract( $record, $other )
		&& mankai_portal_doc_same_signer_name( $record, $other )
		&& mankai_portal_doc_same_signed_moment( $record, $other );
}

/**
 * Whether two records came from the same contract: the same template or, when either one doesn't say which
 * template it came from (an older booking copy), the same text.
 *
 * @param array<string, mixed> $record A document instance, or the booking's copy shaped as one.
 * @param array<string, mixed> $other  Another one.
 * @return bool
 */
function mankai_portal_doc_same_contract( array $record, array $other ) {
	$template = static function ( array $one ) {
		return sanitize_key( is_scalar( $one['template_id'] ?? null ) ? (string) $one['template_id'] : '' );
	};
	if ( '' !== $template( $record ) && '' !== $template( $other ) ) {
		return $template( $record ) === $template( $other );
	}
	$text = static function ( array $one ) {
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( is_scalar( $one['body_html'] ?? null ) ? (string) $one['body_html'] : '' ) ) );
	};
	return '' !== $text( $record ) && $text( $record ) === $text( $other );
}

/**
 * Whether two records carry the same typed signature (ignoring case and the spaces around it). Nothing typed
 * on either side is nothing to compare, so it never matches.
 *
 * @param array<string, mixed> $record A document instance, or the booking's copy shaped as one.
 * @param array<string, mixed> $other  Another one.
 * @return bool
 */
function mankai_portal_doc_same_signer_name( array $record, array $other ) {
	$name = static function ( array $one ) {
		return mb_strtolower( trim( is_scalar( $one['signature'] ?? null ) ? (string) $one['signature'] : '' ) );
	};
	return '' !== $name( $record ) && $name( $record ) === $name( $other );
}

/**
 * Whether two records were signed at the same moment. The two records of one booking carry the same UTC
 * time, so when both have one it must be equal. Without it the site times are compared: within ten seconds
 * when both have a time of day (an older booking read the clock once for each record), and on the same day
 * when either kept only the day it was signed.
 *
 * @param array<string, mixed> $record A document instance, or the booking's copy shaped as one.
 * @param array<string, mixed> $other  Another one.
 * @return bool
 */
function mankai_portal_doc_same_signed_moment( array $record, array $other ) {
	$utc = static function ( array $one ) {
		$at = is_scalar( $one['signed_at_gmt'] ?? null ) ? trim( (string) $one['signed_at_gmt'] ) : '';
		return '' !== $at ? (int) strtotime( $at . ' UTC' ) : 0;
	};
	if ( $utc( $record ) && $utc( $other ) ) {
		return $utc( $record ) === $utc( $other );
	}

	$site = static function ( array $one ) {
		$at = is_scalar( $one['signed_at'] ?? null ) ? trim( (string) $one['signed_at'] ) : '';
		return array( (int) strtotime( $at ), 1 === preg_match( '/\d:\d\d/', $at ) );
	};

	list( $when_a, $timed_a ) = $site( $record );
	list( $when_b, $timed_b ) = $site( $other );
	if ( ! $when_a || ! $when_b ) {
		return false;
	}
	if ( $timed_a && $timed_b ) {
		return abs( $when_a - $when_b ) <= 10;
	}
	return gmdate( 'Y-m-d', $when_a ) === gmdate( 'Y-m-d', $when_b );
}

/**
 * Whether the booking's copy of a contract is already one of the documents on the session.
 *
 * @param array<string, mixed>             $copy      The booking's copy, shaped as a document (mankai_portal_doc_booking_contract_instance()).
 * @param array<int, array<string, mixed>> $documents The session's sent documents.
 * @return bool
 */
function mankai_portal_doc_booking_copy_is_listed( array $copy, array $documents ) {
	foreach ( $documents as $document ) {
		if ( mankai_portal_doc_is_same_signing( $copy, $document ) ) {
			return true;
		}
	}
	return false;
}

/**
 * A signed document with the signing evidence its booking copy holds and it lacks, for display only.
 *
 * Bookings made before a document carried its own signing record (2026-09-20 to 09-28) kept the signer's IP
 * address and browser only on the session, which the booking's copy reads, and the copy alone says the
 * contract was signed while booking. The list shows the document and not its copy, so whatever shows a
 * document's signing details (the staff panel and page, the PDF's signing record, the client's receipt) reads
 * it through here, and nothing the copy recorded goes missing from view. The document comes back as a new
 * array and only when its copy is the same signing (mankai_portal_doc_is_same_signing()); nothing is stored or
 * merged, and a value the document has itself is never replaced.
 *
 * The fingerprint is not carried over: it covers the copy's own title and ID, so it cannot vouch for the
 * document, and every booking that fingerprinted its copy fingerprinted its document too.
 *
 * @param int                  $session_id Session the document belongs to.
 * @param array<string, mixed> $document   A document instance.
 * @return array<string, mixed> The document, with the copy's value for each evidence field it lacks.
 */
function mankai_portal_doc_with_booking_evidence( $session_id, array $document ) {
	$missing = array();
	foreach ( array( 'signer_email', 'signed_at_gmt', 'signer_ip', 'signer_ua', 'signed_via' ) as $key ) {
		if ( empty( $document[ $key ] ) ) {
			$missing[] = $key;
		}
	}
	if ( ! $missing || ! mankai_portal_doc_is_signed( $document ) || mankai_portal_doc_booking_contract_id() === ( $document['instance_id'] ?? '' ) ) {
		return $document;
	}
	$copy = mankai_portal_doc_booking_contract_instance( $session_id );
	if ( ! $copy || ! mankai_portal_doc_is_same_signing( $copy, $document ) ) {
		return $document;
	}
	foreach ( $missing as $key ) {
		if ( ! empty( $copy[ $key ] ) ) {
			$document[ $key ] = $copy[ $key ];
		}
	}
	return $document;
}
