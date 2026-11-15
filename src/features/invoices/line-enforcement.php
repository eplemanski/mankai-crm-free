<?php
/**
 * Invoice line editor policy by entity type (FB-PHASE D).
 *
 * - Sessions: appointment sync line + optional retainer line only (no arbitrary extras).
 *   Photographer retainer/session billing is unchanged.
 * - Everything else (general invoices): full line editor.
 *
 * External appointment CPT sync writes only to the linked session post.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/appointment-fee-target.php';

/**
 * Editor mode for admin invoice line panel + validation.
 *
 * @param int $post_id Session ID.
 * @return string session_limited|custom
 */
function mankai_portal_invoice_line_items_editor_policy( $post_id ) {
	$post_id = absint( $post_id );
	$pt      = $post_id ? get_post_type( $post_id ) : '';

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		return 'session_limited';
	}

	return 'custom';
}

/**
 * Whether retainer may appear as an invoice line for this session.
 *
 * @param int $post_id Session ID.
 * @return bool
 */
function mankai_portal_invoice_line_session_retainer_eligible( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $post_id ) ) {
		return false;
	}
	$ra  = mankai_portal_to_float( get_post_meta( $post_id, 'mankai_retainer_amount', true ) );
	$req = (bool) get_post_meta( $post_id, 'mankai_retainer_required', true );
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	return $req || $ra > $tol;
}

/**
 * Non-protected line ids permitted for limited policies (appointment ids are protected; the row filter keeps the expected one).
 *
 * @param int $post_id Post ID.
 * @return string[]
 */
function mankai_portal_invoice_line_items_allowed_non_protected_ids( $post_id ) {
	$post_id = absint( $post_id );
	$policy  = mankai_portal_invoice_line_items_editor_policy( $post_id );
	$ids     = array();

	if ( 'session_limited' === $policy && defined( 'MANKAI_PORTAL_RETAINER_INVOICE_LINE_ID_SESSION' ) ) {
		if ( mankai_portal_invoice_line_session_retainer_eligible( $post_id ) ) {
			$ids[] = MANKAI_PORTAL_RETAINER_INVOICE_LINE_ID_SESSION;
		}
	}

	return $ids;
}

/**
 * Allowed line ids for limited policies (appointment id for this CPT + optional retainer).
 *
 * @param int $post_id Post ID.
 * @return string[]
 */
function mankai_portal_invoice_line_items_allowed_ids_for_entity( $post_id ) {
	$post_id = absint( $post_id );
	$allowed = array();
	$appt    = mankai_portal_invoice_line_expected_appointment_line_id( $post_id );
	if ( $appt ) {
		$allowed[] = $appt;
	}
	foreach ( mankai_portal_invoice_line_items_allowed_non_protected_ids( $post_id ) as $nid ) {
		$nid = sanitize_key( (string) $nid );
		if ( $nid && ! in_array( $nid, $allowed, true ) ) {
			$allowed[] = $nid;
		}
	}
	/**
	 * Filters the invoice line ids allowed for an entity.
	 *
	 * @param string[] $allowed Line ids allowed for this entity under limited policy.
	 * @param int      $post_id Post ID.
	 */
	return apply_filters( 'mankai_portal_invoice_line_items_allowed_ids_for_entity', $allowed, $post_id );
}

/**
 * Appointment line id expected for this entity (sessions only).
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_invoice_line_expected_appointment_line_id( $post_id ) {
	$post_id = absint( $post_id );
	$pt      = $post_id ? get_post_type( $post_id ) : '';
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt && defined( 'MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION' ) ) {
		return MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION;
	}
	return '';
}

/**
 * Strip invoice line rows that are not allowed under the current policy (limited modes).
 *
 * @param array $rows    Normalized or raw rows.
 * @param int   $post_id Post ID.
 * @return array
 */
function mankai_portal_invoice_line_items_filter_rows_by_policy( $rows, $post_id ) {
	$policy = mankai_portal_invoice_line_items_editor_policy( $post_id );
	if ( 'session_limited' !== $policy ) {
		return $rows;
	}

	$expected_appt = mankai_portal_invoice_line_expected_appointment_line_id( $post_id );
	$allowed       = mankai_portal_invoice_line_items_allowed_ids_for_entity( $post_id );
	$out           = array();
	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$rid = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		if ( ! $rid ) {
			continue;
		}
		// Session booking add-ons are stored as separate invoice lines (see mankai_portal_session_invoice_split_package_and_addon_lines).
		// They are not appointment/retainer ids; allow them so billable totals and the portal invoice include add-on dollars.
		$src = isset( $row['source'] ) ? sanitize_key( (string) $row['source'] ) : '';
		if ( 'booking_addon' === $src && 0 === strpos( $rid, 'booking_addon_' ) ) {
			$out[] = $row;
			continue;
		}
		if ( mankai_portal_invoice_line_item_id_is_protected( $rid ) ) {
			if ( $expected_appt && $rid === $expected_appt ) {
				$out[] = $row;
			}
			continue;
		}
		if ( in_array( $rid, $allowed, true ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * Filters displayed invoice line items through the current line policy.
 *
 * @param array $items   Normalized invoice line rows.
 * @param int   $post_id Post ID.
 * @return array
 */
function mankai_portal_invoice_line_items_enforcement_filter_display( $items, $post_id ) {
	return mankai_portal_invoice_line_items_filter_rows_by_policy( $items, $post_id );
}

add_filter( 'mankai_portal_invoice_line_items', 'mankai_portal_invoice_line_items_enforcement_filter_display', 25, 2 );
