<?php
/**
 * The lines of a print order's history, in the language of whoever reads them.
 *
 * Each line was stored as text when it happened ("Paid to Processing", "Marked rush"). The stored line stays; what is
 * shown is matched against the lines the plugin writes (stored-text.php), with the stage names read through
 * mankai_get_print_order_status_label(). What a person typed (a problem note) is shown as typed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fixed lines the history holds, as stored and as shown.
 *
 * @return array<string,array{0:string}>
 */
function mankai_workspace_porders_history_lines() {
	return array(
		'Marked rush'          => array( __( 'Marked rush', 'mankai-crm' ) ),
		'Marked as rush'       => array( __( 'Marked as rush', 'mankai-crm' ) ),
		'Rush cleared'         => array( __( 'Rush cleared', 'mankai-crm' ) ),
		'Flagged as problem'   => array( __( 'Flagged as problem', 'mankai-crm' ) ),
		'Marked as problem'    => array( __( 'Marked as problem', 'mankai-crm' ) ),
		'Problem resolved'     => array( __( 'Problem resolved', 'mankai-crm' ) ),
		'Problem note updated' => array( __( 'Problem note updated', 'mankai-crm' ) ),
		'Archived'             => array( __( 'Archived', 'mankai-crm' ) ),
		'Unarchived'           => array( __( 'Unarchived', 'mankai-crm' ) ),
		'Tracking added'       => array( __( 'Tracking added', 'mankai-crm' ) ),
		'Tracking removed'     => array( __( 'Tracking removed', 'mankai-crm' ) ),
		'Notes updated'        => array( __( 'Notes updated', 'mankai-crm' ) ),
	);
}

/**
 * A stage change line ("Paid to Processing", "Status: Paid → Printing") or an order's first line ("Order placed — Paid"),
 * with its stage names in the language in force.
 *
 * @param string $detail The stored line.
 * @return string '' when it is none of those.
 */
function mankai_workspace_porders_history_stage_line( $detail ) {
	$known = static function ( $word ) {
		return '' !== mankai_stored_text_word_slug( 'print_status', $word );
	};
	$word  = static function ( $value ) {
		return mankai_stored_text_word( 'print_status', $value );
	};
	if ( 1 === preg_match( '/^Order placed — (.+)$/su', $detail, $m ) && $known( $m[1] ) ) {
		/* translators: %s: the order's first stage, e.g. "Paid" */
		return sprintf( __( 'Order placed — %s', 'mankai-crm' ), $word( $m[1] ) );
	}
	$arrow = 1 === preg_match( '/^Status: (.+) → (.+)$/su', $detail, $m );
	if ( $arrow && $known( $m[1] ) && $known( $m[2] ) ) {
		/* translators: 1: previous stage, 2: new stage */
		return sprintf( __( 'Status: %1$s → %2$s', 'mankai-crm' ), $word( $m[1] ), $word( $m[2] ) );
	}
	// A stage can have " to " in its own name ("Ready to ship"), so every " to " is tried until both sides are stages.
	$at = -1;
	while ( false !== ( $at = strpos( $detail, ' to ', $at + 1 ) ) ) {
		$from = substr( $detail, 0, $at );
		$to   = substr( $detail, $at + 4 );
		if ( $known( $from ) && $known( $to ) ) {
			/* translators: 1: previous status label, 2: new status label */
			return sprintf( _x( '%1$s to %2$s', 'a status changed from one status to another', 'mankai-crm' ), $word( $from ), $word( $to ) );
		}
	}
	return '';
}

/**
 * One history line in the language in force.
 *
 * @param string $key    The line's kind (status, tracking, problem, rush, archived, note).
 * @param string $detail The stored line.
 * @return string The line to show; what a person typed comes back as it was.
 */
function mankai_workspace_porders_history_text( $key, $detail ) {
	$detail = (string) $detail;
	if ( '' === $detail ) {
		return $detail;
	}
	$said = mankai_stored_text_translate( $detail, mankai_workspace_porders_history_lines() );
	if ( '' === $said && 'status' === sanitize_key( (string) $key ) ) {
		$said = mankai_workspace_porders_history_stage_line( $detail );
	}
	return '' !== $said ? $said : $detail;
}
