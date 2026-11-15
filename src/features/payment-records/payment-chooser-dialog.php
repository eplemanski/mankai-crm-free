<?php
/**
 * Record a payment, step by step: the words. The dialog itself (Who paid?, then What is it for?) is drawn by the
 * browser (assets/js/src/app/screens/payment-records/chooser*.js, src/app/resources/payment-chooser.php); what it asks
 * is answered by payment-chooser-ajax.php. Styles: popups/payment-chooser.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words the script shows. A %s is replaced by a name (as text, never as markup).
 *
 * @return array<string,string>
 */
function mankai_portal_payment_chooser_i18n() {
	return array(
		'owingLabel'      => __( 'Owe you the most', 'mankai-crm' ),
		'matchLabel'      => __( 'Matches', 'mankai-crm' ),
		'nobodyOwes'      => __( 'Nobody owes you anything right now. Type a name or email to find a client.', 'mankai-crm' ),
		/* translators: %s: what was typed in the search box */
		'noMatch'         => __( 'No client matches “%s”. Check the spelling, or try their email.', 'mankai-crm' ),
		'searching'       => __( 'Searching…', 'mankai-crm' ),
		/* translators: %s: a client's name */
		'loadingItems'    => __( 'Finding what %s owes…', 'mankai-crm' ),
		/* translators: %s: a client's name */
		'whatLede'        => __( 'Choose what %s paid for. You will enter the amount next.', 'mankai-crm' ),
		/* translators: %s: a client's name */
		'nothingOpen'     => __( '%s has nothing open to pay toward.', 'mankai-crm' ),
		'notForOne'       => __( 'Not for any of these? Payments go on a session or an invoice, so create an invoice first.', 'mankai-crm' ),
		/* translators: %s: a client's name */
		'nothingOpenHelp' => __( 'Payments go on a session or an invoice. Create an invoice for %s first, then record this payment on it.', 'mankai-crm' ),
		/* translators: %s: a client's name */
		'createInvoice'   => __( 'Create an invoice for %s', 'mankai-crm' ),
		'failed'          => __( 'That did not load. Check your connection and try again.', 'mankai-crm' ),
		'tryAgain'        => __( 'Try again', 'mankai-crm' ),
	);
}
