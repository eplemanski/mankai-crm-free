<?php
/**
 * The Documents group of the session view's Booking details card, computed apart from its markup: the header row
 * (how many documents, how many are unsigned, the reminder), one row per document (its title, state words, date text,
 * and what it opens), and the line shown when there are none. Every row is a spec for the booking row
 * (booking-row.php); the PHP page prints the group from this data, and a screen that draws the group itself gets the
 * same data (src/app/resources/sessions-parts.php) and draws it with the same row (assets/js/src/app/screens/
 * sessions/view/documents.js).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A date as the pills show it: the session pill date when the sessions code has it, else "Sep 15, 2026".
 *
 * @param mixed $when A timestamp, a date text or a date object.
 * @return string '' when there is no date.
 */
function mankai_portal_session_documents_pill_date( $when ) {
	if ( function_exists( 'mankai_portal_session_booking_pill_date' ) ) {
		return (string) mankai_portal_session_booking_pill_date( $when );
	}
	$raw = trim( is_scalar( $when ) ? (string) $when : '' );
	$ts  = '' === $raw ? false : strtotime( $raw );
	return $ts ? mankai_portal_client_date_wall( 'short_year', $ts ) : '';
}

/**
 * One document's row spec: the title, "Signed Sep 15" or "Not signed yet" with "Sent Sep 5", and what it opens (the
 * preview panel, with the full page as its address for a modified click; a legacy document with no id opens nothing).
 *
 * @param int                 $session_id The session.
 * @param array<string,mixed> $dv         mankai_portal_doc_staff_view_fields().
 * @return array<string,mixed> Booking row spec.
 */
function mankai_portal_session_document_row_spec( $session_id, array $dv ) {
	$sub = '';
	if ( $dv['signed'] ) {
		$on     = $dv['signed_ts'] ? mankai_portal_session_documents_pill_date( (int) $dv['signed_ts'] ) : '';
		$status = '' !== $on
			? sprintf(
				/* translators: %s: date the document was signed. */
				__( 'Signed %s', 'mankai-crm' ),
				$on
			)
			: __( 'Signed', 'mankai-crm' );
	} else {
		$status = __( 'Not signed yet', 'mankai-crm' );
		$sent   = $dv['sent_ts'] ? mankai_portal_session_documents_pill_date( (int) $dv['sent_ts'] ) : '';
		if ( '' !== $sent ) {
			$sub = sprintf(
				/* translators: %s: date the document was sent to the client. */
				__( 'Sent %s', 'mankai-crm' ),
				$sent
			);
		}
	}
	$spec = array(
		'title'        => $dv['title'],
		'sub'          => $sub,
		'status_class' => $dv['signed'] ? 'cp-admin-status--success' : 'cp-admin-status--warning',
		'status_label' => $status,
		'sub_row'      => true,
	);
	if ( '' === $dv['id'] ) {
		// A legacy row with no id cannot be opened; still list it.
		$spec['static'] = true;
		return $spec;
	}
	$url                 = function_exists( 'mankai_portal_doc_get_admin_view_url' )
		? (string) mankai_portal_doc_get_admin_view_url( $session_id, $dv['id'] )
		: '';
	$spec['panel']       = 'document';
	$spec['panel_arg']   = $dv['id'];
	$spec['panel_title'] = $dv['title'];
	$spec['href']        = '' !== $url ? $url : '#';
	return $spec;
}

/**
 * The row for a contract marked signed with no stored copy (the Signed checkbox, an import, or a booking signature
 * whose template was gone). Nothing to open, so the row says why.
 *
 * @param int $session_id The session.
 * @return array<string,mixed> Booking row spec.
 */
function mankai_portal_session_document_mark_spec( $session_id ) {
	$on = mankai_portal_session_documents_pill_date( (string) get_post_meta( $session_id, '_mankai_contract_signed_at', true ) );
	return array(
		'title'        => __( 'Contract', 'mankai-crm' ),
		'status_class' => 'cp-admin-status--success',
		'status_label' => sprintf(
			/* translators: %s: "Signed" or "Signed Sep 15". */
			__( '%s · No copy on file', 'mankai-crm' ),
			'' !== $on
				? sprintf(
					/* translators: %s: date the contract was signed. */
					__( 'Signed %s', 'mankai-crm' ),
					$on
				)
				: __( 'Signed', 'mankai-crm' )
		),
		'sub_row'      => true,
		'static'       => true,
	);
}

/**
 * The header row's spec: the count, the unsigned (or all signed) pill, and the reminder the Actions overlay adds.
 *
 * @param int                               $total_docs How many documents the session has.
 * @param int                               $unsigned   How many of them are not signed.
 * @param bool                              $has_rows   Whether any row is listed.
 * @param bool                              $missing    Whether a required contract is missing.
 * @param array<string,array<string,mixed>> $actions    mankai_portal_session_booking_row_actions().
 * @return array<string,mixed> Booking row spec.
 */
function mankai_portal_session_documents_head_spec( $total_docs, $unsigned, $has_rows, $missing, array $actions ) {
	$head = array(
		'icon'         => 'dashicons-portfolio',
		'icon_mod'     => 'cp-sv-bd-row__icon--documents',
		'title'        => __( 'Documents', 'mankai-crm' ),
		'count'        => $total_docs > 0 ? $total_docs : null,
		'status_class' => 'cp-admin-status--success',
		'status_label' => '',
		'static'       => true,
		'role'         => '',
	);
	if ( $unsigned > 0 ) {
		$head['status_class'] = 'cp-admin-status--warning';
		$head['status_label'] = sprintf(
			/* translators: %d: unsigned document count */
			_n( '%d unsigned', '%d unsigned', $unsigned, 'mankai-crm' ),
			$unsigned
		);
	} elseif ( $has_rows ) {
		$head['status_label'] = __( 'All signed', 'mankai-crm' );
	}
	$head = mankai_portal_session_booking_row_with_action( $actions, 'documents', $head );
	if ( $missing ) {
		$head['status_class'] = 'cp-admin-status--warning';
		$head['status_label'] = __( 'Contract required', 'mankai-crm' );
	}
	return $head;
}

/**
 * The Documents group's data: the header row, one row per document, and the line shown when there are none.
 *
 * Every document is its own row, including the contract signed during booking (stored apart from the session's
 * documents). The header is informational (no chevron, not a trigger).
 *
 * @param int                 $session_id The session.
 * @param array<string,mixed> $ctx        documents (the documents the view already holds), contract_required (bool),
 *                                        contract_signed (bool), contract_signed_meta (the stored flag, or null to
 *                                        read it), actions (mankai_portal_session_booking_row_actions()).
 * @return array{label:string,head:array<string,mixed>,rows:array<int,array<string,mixed>>,empty:string} Rows are mankai_portal_session_booking_row_data().
 */
function mankai_portal_session_documents_data( $session_id, array $ctx ) {
	$held            = isset( $ctx['documents'] ) && is_array( $ctx['documents'] ) ? $ctx['documents'] : array();
	$docs            = function_exists( 'mankai_portal_doc_get_session_documents' ) ? mankai_portal_doc_get_session_documents( $session_id ) : $held;
	$rows            = array();
	$unsigned        = 0;
	$has_contract    = false;
	$signed_contract = false;
	foreach ( $docs as $doc ) {
		if ( ! is_array( $doc ) || ! function_exists( 'mankai_portal_doc_staff_view_fields' ) ) {
			continue;
		}
		$dv = mankai_portal_doc_staff_view_fields( $session_id, $doc );
		if ( ! $dv['signed'] ) {
			++$unsigned;
		}
		if ( $dv['is_contract'] ) {
			$has_contract    = true;
			$signed_contract = $signed_contract || $dv['signed'];
		}
		$rows[] = mankai_portal_session_document_row_spec( $session_id, $dv );
	}

	$meta = isset( $ctx['contract_signed_meta'] ) ? $ctx['contract_signed_meta'] : get_post_meta( $session_id, 'mankai_contract_signed', true );
	$sig  = trim( (string) get_post_meta( $session_id, '_mankai_contract_signature', true ) );
	if ( ! $signed_contract && ( ( $meta && '0' !== (string) $meta ) || '' !== $sig ) ) {
		$rows[] = mankai_portal_session_document_mark_spec( $session_id );
	}

	$missing = ! empty( $ctx['contract_required'] ) && empty( $ctx['contract_signed'] ) && ! $has_contract;
	$empty   = '';
	if ( array() === $rows ) {
		$empty = __( 'No documents sent yet.', 'mankai-crm' );
		if ( $missing ) {
			$empty .= ' ' . __( 'A signed contract is required for this session.', 'mankai-crm' );
		}
	}
	$actions = isset( $ctx['actions'] ) && is_array( $ctx['actions'] ) ? $ctx['actions'] : array();
	return array(
		'label' => __( 'Documents', 'mankai-crm' ),
		'head'  => mankai_portal_session_booking_row_data( mankai_portal_session_documents_head_spec( count( $docs ), $unsigned, array() !== $rows, $missing, $actions ) ),
		'rows'  => array_map( 'mankai_portal_session_booking_row_data', $rows ),
		'empty' => $empty,
	);
}

/**
 * The Documents group's markup.
 *
 * @param array<string,mixed> $data mankai_portal_session_documents_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_documents_group( array $data ) {
	$html  = '<div class="cp-sv-bd-group cp-sv-bd-group--documents" role="group" aria-label="' . esc_attr( $data['label'] ) . '">';
	$html .= mankai_portal_session_render_booking_row( $data['head'] );
	$html .= '<div class="cp-sv-bd-subrows">';
	foreach ( $data['rows'] as $row ) {
		$html .= mankai_portal_session_render_booking_row( $row );
	}
	if ( '' !== $data['empty'] ) {
		$html .= '<p class="cp-sv-bd-empty">' . esc_html( $data['empty'] ) . '</p>';
	}
	return $html . '</div></div>';
}
