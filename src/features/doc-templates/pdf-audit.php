<?php
/**
 * The signing record at the end of a signed document's PDF: who signed, when (site time and UTC), from
 * where and how, the document's ID and content fingerprint, and whether the content still matches the
 * fingerprint recorded at signing (for a contract signed while booking: recorded when the booking was
 * made, over the copy saved then).
 *
 * The PDF model (mankai_portal_doc_pdf_model()) adds the `audit` fields (mankai_portal_doc_pdf_audit_fields()),
 * and the letter (mankai_portal_doc_build_pdf_html()) prints the page right after the signing receipt.
 * Dompdf 3: tables and inline styles only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The signing record's fields (`audit`) for a signed document; nothing for an unsigned one. Documents
 * signed before fingerprints were kept have none, and the record says so.
 *
 * @param int                  $project_id Session the document belongs to.
 * @param array<string, mixed> $instance   Document instance (a sent one, or the contract signed while booking).
 * @return array<string, mixed>
 */
function mankai_portal_doc_pdf_audit_fields( $project_id, array $instance ) {
	if ( ! function_exists( 'mankai_portal_doc_is_signed' ) || ! mankai_portal_doc_is_signed( $instance ) ) {
		return array();
	}
	$stored = is_scalar( $instance['content_sha256'] ?? null ) ? strtolower( trim( (string) $instance['content_sha256'] ) ) : '';
	$check  = 'none';
	if ( '' !== $stored ) {
		$check = hash_equals( mankai_portal_doc_content_fingerprint( $project_id, $instance ), $stored ) ? 'match' : 'mismatch';
	}
	return array(
		'audit' => array(
			'document_id' => is_scalar( $instance['instance_id'] ?? null ) ? (string) $instance['instance_id'] : '',
			'signers'     => array( mankai_portal_doc_audit_signer( $instance ) ),
			'fingerprint' => $stored,
			'check'       => $check,
			'via'         => is_scalar( $instance['signed_via'] ?? null ) ? (string) $instance['signed_via'] : '',
		),
	);
}

/**
 * One signer's row on the signing record, from the fields the signature recorded on the document (the
 * contract signed while booking carries them too: mankai_portal_doc_booking_copy_evidence()).
 *
 * @param array<string, mixed> $instance Signed document instance.
 * @return array<string, string>
 */
function mankai_portal_doc_audit_signer( array $instance ) {
	$text = static function ( $key ) use ( $instance ) {
		return is_scalar( $instance[ $key ] ?? null ) ? trim( (string) $instance[ $key ] ) : '';
	};
	$when = mankai_portal_doc_audit_timestamp( $text( 'signed_at' ), $text( 'signed_at_gmt' ) );
	/* translators: Date and time on a signed document's signing record, as a PHP date format. */
	$format = __( 'F j, Y, g:i:s A T', 'mankai-crm' );
	return array(
		'name'   => $text( 'signature' ),
		'email'  => $text( 'signer_email' ),
		'local'  => $when ? wp_date( $format, $when ) : '',
		'utc'    => $when ? wp_date( $format, $when, new DateTimeZone( 'UTC' ) ) : '',
		'ip'     => $text( 'signer_ip' ),
		'ua'     => $text( 'signer_ua' ),
		'method' => mankai_portal_doc_audit_method_label( $text( 'signed_via' ) ),
	);
}

/**
 * When a document was signed, as a Unix timestamp: from the UTC time recorded since signing records
 * began, else from the site-time value read in the site's time zone. 0 when neither can be read.
 *
 * @param string $local Signed time in the site's time zone (Y-m-d H:i:s).
 * @param string $gmt   Signed time in UTC (Y-m-d H:i:s), or ''.
 * @return int
 */
function mankai_portal_doc_audit_timestamp( $local, $gmt ) {
	$when = '' !== $gmt ? date_create_immutable( $gmt, new DateTimeZone( 'UTC' ) ) : false;
	if ( ! $when && '' !== $local ) {
		$when = date_create_immutable( $local, wp_timezone() );
	}
	return $when ? $when->getTimestamp() : 0;
}

/**
 * How the document was signed, in plain words.
 *
 * @param string $via portal, booking, or '' (signed before this was recorded).
 * @return string
 */
function mankai_portal_doc_audit_method_label( $via ) {
	if ( 'portal' === $via ) {
		return __( 'Typed their full name and agreed to the terms in the client portal', 'mankai-crm' );
	}
	if ( 'booking' === $via ) {
		return __( 'Typed their full name and agreed to the terms while booking', 'mankai-crm' );
	}
	return __( 'Typed their full name', 'mankai-crm' );
}

/**
 * The signing record page, on a new page after the signing receipt. Every value is escaped here: the
 * signer's name and browser come from the signer.
 *
 * @param array<string, mixed> $model PDF model (mankai_portal_doc_pdf_model()); nothing prints without `audit`.
 * @return string
 */
function mankai_portal_doc_pdf_audit_html( $model ) {
	$audit = ( is_array( $model ) && is_array( $model['audit'] ?? null ) ) ? $model['audit'] : array();
	if ( empty( $audit['signers'] ) || ! is_array( $audit['signers'] ) ) {
		return '';
	}
	$html  = '<div style="page-break-before:always;padding-top:48px;">';
	$html .= '<div style="font-size:10px;font-weight:bold;color:#047857;">' . esc_html__( 'Signing record', 'mankai-crm' ) . '</div>';
	$html .= '<div style="font-size:20px;font-weight:bold;letter-spacing:-.02em;color:#191919;margin-top:4px;">' . esc_html( (string) ( $model['title'] ?? '' ) ) . '</div>';
	$html .= '<div style="font-size:11px;color:#525252;margin-top:6px;">' . esc_html( mankai_portal_doc_pdf_audit_intro( $audit ) ) . '</div>';
	foreach ( $audit['signers'] as $signer ) {
		$html .= mankai_portal_doc_pdf_audit_table( __( 'Signer', 'mankai-crm' ), mankai_portal_doc_pdf_audit_signer_rows( is_array( $signer ) ? $signer : array() ) );
	}
	$html .= mankai_portal_doc_pdf_audit_table( __( 'Document', 'mankai-crm' ), mankai_portal_doc_pdf_audit_document_rows( $audit ) );
	return $html . '</div>';
}

/**
 * The signer's rows: label (plain text) and value (escaped HTML).
 *
 * @param array<string, mixed> $signer Signer row (mankai_portal_doc_audit_signer()).
 * @return array<int, array{0: string, 1: string}>
 */
function mankai_portal_doc_pdf_audit_signer_rows( array $signer ) {
	require_once dirname( __DIR__, 2 ) . '/shared/pdf-fonts.php';
	$value = static function ( $key ) use ( $signer ) {
		$raw = is_scalar( $signer[ $key ] ?? null ) ? trim( (string) $signer[ $key ] ) : '';
		return '' !== $raw ? esc_html( $raw ) : esc_html__( 'Not recorded', 'mankai-crm' );
	};
	$when  = $value( 'local' );
	if ( ! empty( $signer['utc'] ) && is_scalar( $signer['utc'] ) ) {
		$when .= '<br>' . esc_html( (string) $signer['utc'] );
	}
	$rows = array(
		array( __( 'Signed by', 'mankai-crm' ), $value( 'name' ) ),
		array( __( 'Email', 'mankai-crm' ), $value( 'email' ) ),
		array( __( 'Signed on', 'mankai-crm' ), $when ),
		array( __( 'IP address', 'mankai-crm' ), $value( 'ip' ) ),
		array( __( 'Browser', 'mankai-crm' ), $value( 'ua' ) ),
		array( __( 'Method', 'mankai-crm' ), $value( 'method' ) ),
	);
	if ( ! empty( $signer['name'] ) && is_scalar( $signer['name'] ) ) {
		$rows[] = array( __( 'Signature', 'mankai-crm' ), '<span style="font-family:' . mankai_pdf_font_stack( 'serif' ) . ';font-style:italic;font-size:20px;color:#191919;">' . esc_html( (string) $signer['name'] ) . '</span>' );
	}
	return $rows;
}

/**
 * The document's rows: its ID, the fingerprint recorded at signing, and whether the content still
 * matches it.
 *
 * @param array<string, mixed> $audit Signing record fields (mankai_portal_doc_pdf_audit_fields()).
 * @return array<int, array{0: string, 1: string}>
 */
function mankai_portal_doc_pdf_audit_document_rows( array $audit ) {
	$id   = is_scalar( $audit['document_id'] ?? null ) ? (string) $audit['document_id'] : '';
	$sha  = is_scalar( $audit['fingerprint'] ?? null ) ? (string) $audit['fingerprint'] : '';
	$rows = array( array( __( 'Document ID', 'mankai-crm' ), '' !== $id ? esc_html( $id ) : esc_html__( 'Not recorded', 'mankai-crm' ) ) );
	if ( '' === $sha ) {
		$rows[] = array( __( 'Fingerprint', 'mankai-crm' ), esc_html__( 'Fingerprint not recorded', 'mankai-crm' ) );
		return $rows;
	}
	$rows[]  = array( __( 'Fingerprint', 'mankai-crm' ), '<span style="font-family:DejaVu Sans Mono,monospace;font-size:10px;">SHA-256 ' . esc_html( implode( ' ', str_split( $sha, 16 ) ) ) . '</span>' );
	$booking = 'booking' === ( $audit['via'] ?? '' );
	if ( 'match' === ( $audit['check'] ?? '' ) ) {
		$note   = $booking ? __( 'Content matches the fingerprint recorded when the booking was made.', 'mankai-crm' ) : __( 'Content matches the fingerprint recorded at signing.', 'mankai-crm' );
		$rows[] = array( __( 'Content', 'mankai-crm' ), '<b style="color:#047857;">' . esc_html( $note ) . '</b>' );
		return $rows;
	}
	$note   = $booking ? __( 'Warning: the content no longer matches the fingerprint recorded when the booking was made.', 'mankai-crm' ) : __( 'Warning: the content no longer matches the fingerprint recorded at signing.', 'mankai-crm' );
	$rows[] = array( __( 'Content', 'mankai-crm' ), '<b style="color:#b91c1c;">' . esc_html( $note ) . '</b>' );
	return $rows;
}

/**
 * The line under the signing record's title. A contract signed while booking is fingerprinted as the
 * copy saved when the booking was made (the booking form showed it before the session existed), so its
 * record says that rather than "the exact text they signed".
 *
 * @param array<string, mixed> $audit Signing record fields (mankai_portal_doc_pdf_audit_fields()).
 * @return string Plain text.
 */
function mankai_portal_doc_pdf_audit_intro( array $audit ) {
	if ( empty( $audit['fingerprint'] ) ) {
		return __( 'Who signed this document, when and from where.', 'mankai-crm' );
	}
	if ( 'booking' === ( $audit['via'] ?? '' ) ) {
		return __( 'Who signed this contract while booking, when and from where, and a fingerprint of the copy saved when the booking was made.', 'mankai-crm' );
	}
	return __( 'Who signed this document, when and from where, and a fingerprint of the exact text they signed.', 'mankai-crm' );
}

/**
 * One bordered table of the signing record: a heading row, then label and value rows.
 *
 * @param string                                  $heading Heading, plain text.
 * @param array<int, array{0: string, 1: string}> $rows    Label (plain text) and value (escaped HTML).
 * @return string
 */
function mankai_portal_doc_pdf_audit_table( $heading, array $rows ) {
	$html = '<table style="width:100%;border-collapse:collapse;margin-top:22px;border:1px solid #e5e5e5;page-break-inside:avoid;">'
		. '<tr><td colspan="2" style="padding:10px 14px;background:#f5f5f5;font-size:10px;font-weight:bold;color:#191919;">' . esc_html( $heading ) . '</td></tr>';
	foreach ( $rows as $row ) {
		$html .= '<tr><td style="width:28%;padding:9px 14px;border-top:1px solid #e5e5e5;vertical-align:top;font-size:10px;color:#737373;">' . esc_html( $row[0] ) . '</td>'
			. '<td style="padding:9px 14px;border-top:1px solid #e5e5e5;vertical-align:top;font-size:12px;color:#191919;">' . $row[1] . '</td></tr>';
	}
	return $html . '</table>';
}
