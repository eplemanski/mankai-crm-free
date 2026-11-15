<?php
/**
 * What the exporters and erasers do with each kind of record.
 *
 * One entry per unit that is made of posts. The erase mode decides what "delete my data" means:
 *
 *  - delete: the record is the person (an inquiry, a testimonial); it is deleted. An inquiry that
 *    carries a signed agreement (keep_if) is made anonymous instead, by the when_kept rules.
 *  - anonymise: the record is also the studio's own books (a session, an invoice, a quote, a
 *    payment). It stays, with the amounts, dates and line items the studio must keep, and loses
 *    the person: the name, email, notes, locations, shipping address and form answers go.
 *
 * Fields:
 *  - blank:     meta kept but emptied (free text about the person).
 *  - drop:      meta deleted (answers, tokens, IP addresses).
 *  - name_keys: meta that holds the person's name; replaced by the placeholder name.
 *  - email_keys: meta that holds the person's email; emptied.
 *  - title:     take the person's name out of the post title.
 *  - kept:      what the studio is told was kept, and why.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A post type slug, from its constant when the constant is defined.
 *
 * @param string $constant Constant name.
 * @param string $slug     Slug used when the constant is not defined.
 * @return string
 */
function mankai_privacy_cpt( $constant, $slug ) {
	return defined( $constant ) ? (string) constant( $constant ) : $slug;
}

/**
 * The units made of posts, keyed by unit id.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_privacy_post_unit_specs() {
	$by_account_and_email = array(
		'user'  => 'client_user_id',
		'email' => array( 'client_email' ),
	);
	$by_account           = array( 'user' => 'client_user_id' );

	return array(
		'leads'        => array(
			'types'       => array( mankai_privacy_cpt( 'MANKAI_PORTAL_LEAD_CPT', 'mankai_crm_lead' ) ),
			'keys'        => $by_account_and_email,
			'group_label' => __( 'Mankai inquiries and form answers', 'mankai-crm' ),
			'mode'        => 'delete',
			'keep_if'     => 'contract_signed',
			'when_kept'   => array(
				'title'      => true,
				'name_keys'  => array( 'client_name' ),
				'email_keys' => array( 'client_email' ),
				'blank'      => array( 'notes', 'source' ),
				'drop'       => array( 'form_answers' ),
			),
			'removed'     => __( 'Inquiries and the form answers that came with them were deleted.', 'mankai-crm' ),
			'kept'        => __( 'An inquiry that came with a signed agreement was kept, with the name, email address, notes and form answers removed. The signed agreement itself was kept as it was signed.', 'mankai-crm' ),
		),
		'sessions'     => array(
			'types'       => array( mankai_privacy_cpt( 'MANKAI_PORTAL_SESSION_CPT', 'mankai_crm_session' ), 'client-projects' ),
			'keys'        => $by_account,
			'group_label' => __( 'Mankai sessions and bookings', 'mankai-crm' ),
			'mode'        => 'anonymise',
			'title'       => true,
			'blank'       => array( 'session_notes', 'session_location', 'internal_notes', 'portal_status_summary', 'portal_waiting_on', 'project_summary', 'project_scope' ),
			'drop'        => array( '_mankai_questionnaire_answers', '_mankai_questionnaire_token', '_mankai_questionnaire_token_issued', 'asset_submissions' ),
			'kept'        => __( 'Sessions were kept as the studio\'s booking and bookkeeping records. Their dates, types and amounts are unchanged; the name, notes, location and questionnaire answers were removed. Signed agreements were kept as they were signed, with who signed, when, and from which IP address and browser, as the studio\'s legal record.', 'mankai-crm' ),
		),
		'invoices'     => array(
			'types'       => array( mankai_privacy_cpt( 'MANKAI_PORTAL_INVOICE_CPT', 'mankai_crm_invoice' ) ),
			'keys'        => $by_account,
			'group_label' => __( 'Mankai invoices', 'mankai-crm' ),
			'mode'        => 'anonymise',
			'title'       => true,
			'blank'       => array( 'notes', 'mankai_invoice_admin_notes' ),
			'kept'        => __( 'Invoices were kept for the studio\'s tax and accounting records. Their numbers, dates, line items and amounts are unchanged; the name and the notes were removed.', 'mankai-crm' ),
		),
		'quotes'       => array(
			'types'       => array( mankai_privacy_cpt( 'MANKAI_QUOTE_CPT', 'mankai_crm_quote' ) ),
			'keys'        => $by_account_and_email,
			'group_label' => __( 'Mankai quotes', 'mankai-crm' ),
			'mode'        => 'anonymise',
			'title'       => true,
			'name_keys'   => array( 'client_name' ),
			'email_keys'  => array( 'client_email' ),
			'blank'       => array( 'notes', 'internal_note', 'decline_reason' ),
			'kept'        => __( 'Quotes were kept as the studio\'s record of what it offered and agreed. Their dates, line items and amounts are unchanged; the name, email address and notes were removed.', 'mankai-crm' ),
		),
		'payments'     => array(
			'types'       => array( mankai_privacy_cpt( 'MANKAI_PORTAL_PAYMENT_CPT', 'mankai_crm_payment' ) ),
			'keys'        => $by_account,
			'group_label' => __( 'Mankai payments and print orders', 'mankai-crm' ),
			'mode'        => 'anonymise',
			'title'       => true,
			'blank'       => array( 'payment_note', 'print_order_admin_notes', 'print_order_shipping_address', 'print_order_tracking_note', 'print_order_tracking_url' ),
			'kept'        => __( 'Payments and print orders were kept for the studio\'s tax and accounting records. Their dates, amounts and payment service references are unchanged; the name, notes, shipping address and tracking details were removed.', 'mankai-crm' ),
		),
		'testimonials' => array(
			'types'       => array( 'mankai_testimonial' ),
			'keys'        => array( 'user' => '_mankai_client_user_id' ),
			'group_label' => __( 'Mankai testimonials', 'mankai-crm' ),
			'mode'        => 'delete',
			'removed'     => __( 'Testimonials the person left were deleted.', 'mankai-crm' ),
		),
	);
}
