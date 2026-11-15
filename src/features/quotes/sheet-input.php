<?php
/**
 * The quote sheet's model from the quote editor's unsaved fields, for its live
 * preview. The fields are read by mankai_quote_input_fields() (input.php), the
 * reader the save uses too, and priced by mankai_quote_totals(), so the preview
 * is what the saved quote will show.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sheet model of the editor's fields. The caller checks the nonce and the
 * permission.
 *
 * @param array<string,mixed> $post     Posted fields (slashed, as WordPress delivers them).
 * @param int                 $quote_id The quote being edited, 0 for a new one.
 * @return array<string,mixed>
 */
function mankai_quote_sheet_model_from_input( array $post, $quote_id = 0 ) {
	$quote_id = absint( $quote_id );
	$stored   = $quote_id ? mankai_quote_get( $quote_id ) : null;
	$base     = is_array( $stored ) ? $stored : array(
		'id'           => 0,
		'quote_status' => 'draft',
		'date'         => current_time( 'mysql' ),
		'currency'     => mankai_portal_get_default_currency(),
	);

	return mankai_quote_sheet_model_from_quote( array_merge( $base, mankai_quote_input_fields( $post ) ), true );
}
