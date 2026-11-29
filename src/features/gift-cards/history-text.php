<?php
/**
 * The lines of a gift card's history, in the language of whoever reads them.
 *
 * A card's history keeps one line per use, written in English when the card was spent, refunded or reversed ("Payment
 * toward invoice #12"). The stored line stays; what is shown is matched against the lines the plugin writes
 * (src/shared/stored-text.php). A line nobody here wrote comes back as it was.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lines a card's history is written with: the English format as stored, and its translation.
 *
 * @return array<string,array{0:mixed}>
 */
function mankai_gc_history_formats() {
	return array(
		/* translators: %d: session number */
		'Payment toward session #%d'                  => array( __( 'Payment toward session #%d', 'mankai-crm' ) ),
		/* translators: %d: invoice number */
		'Payment toward invoice #%d'                  => array( __( 'Payment toward invoice #%d', 'mankai-crm' ) ),
		/* translators: %d: inquiry number */
		'Fee for lead #%d'                            => array( __( 'Fee for lead #%d', 'mankai-crm' ) ),
		/* translators: %d: session number */
		'Retainer for session #%d'                    => array( __( 'Retainer for session #%d', 'mankai-crm' ) ),
		/* translators: %d: session number */
		'Session balance for session #%d'             => array( __( 'Session balance for session #%d', 'mankai-crm' ) ),
		'Reversal: payment record could not be saved' => array( __( 'Reversal: payment record could not be saved', 'mankai-crm' ) ),
		/* translators: %s: refund number from the payment provider */
		'Purchase refunded (%s)'                      => array( __( 'Purchase refunded (%s)', 'mankai-crm' ) ),
		/* translators: %s: refund number from the payment provider */
		'Refund reversed (%s)'                        => array( __( 'Refund reversed (%s)', 'mankai-crm' ) ),
		/* translators: %d: testimonial number */
		'incentive:testimonial:%d'                    => array( __( 'Thank-you gift for testimonial #%d', 'mankai-crm' ) ),
	);
}

/**
 * One line of a card's history in the language in force.
 *
 * @param string $description The stored line.
 * @return string The line to show; one nobody here wrote comes back as it was.
 */
function mankai_gc_history_text( $description ) {
	$said = mankai_stored_text_translate( (string) $description, mankai_gc_history_formats() );
	return '' !== $said ? $said : (string) $description;
}
