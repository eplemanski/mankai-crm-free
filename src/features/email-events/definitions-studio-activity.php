<?php
/**
 * Studio notices when clients book, pay, sign, accept quotes or place print orders.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared client rows for studio activity templates.
 *
 * @return array<int,array<string,string>>
 */
function mankai_portal_studio_activity_client_rows() {
	return array(
		array(
			'label' => __( 'Client', 'mankai-crm' ),
			'value' => '{{client_name}}',
		),
		array(
			'label' => __( 'Email', 'mankai-crm' ),
			'value' => '{{client_email}}',
		),
	);
}

/**
 * Booking and print-order studio notices.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_studio_activity_booking_print_definitions() {
	$client = mankai_portal_studio_activity_client_rows();
	return array(
		'booking_studio_received'   => array(
			'label'              => __( 'Studio Notice - New Booking', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'New booking: {{session_name}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '<strong>{{client_name}}</strong> completed an online booking for <strong>{{session_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => __( 'Session type', 'mankai-crm' ),
							'value' => '{{session_type}}',
						),
						array(
							'label' => __( 'Date', 'mankai-crm' ),
							'value' => '{{session_date}}',
						),
						array(
							'label' => __( 'Time', 'mankai-crm' ),
							'value' => '{{session_time}}',
						),
						// Only for a booking that took no payment because no processor is connected. A row with an empty
						// value is left out, so every other booking shows no row.
						array(
							'label' => __( 'Payment', 'mankai-crm' ),
							'value' => '{{payment_to_collect}}',
						),
					)
				)
			),
			'next_steps_default' => __( 'Open the session in your portal to review details and next steps.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View session', 'mankai-crm' ),
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'session_type', 'session_date', 'session_time', 'admin_url', 'payment_to_collect' ),
			'sends_when'         => __( 'A client books a session online.', 'mankai-crm' ),
			'to_note'            => __( 'Live sends go to the studio email on Settings > General.', 'mankai-crm' ),
		),
		'print_studio_order_placed' => array(
			'label'              => __( 'Studio Notice - Print Order Placed', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Print order from {{client_name}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '<strong>{{client_name}}</strong> placed a print order for <strong>{{gallery_title}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => __( 'Gallery', 'mankai-crm' ),
							'value' => '{{gallery_title}}',
						),
						array(
							'label' => __( 'Amount paid', 'mankai-crm' ),
							'value' => '{{amount_paid}}',
						),
						array(
							'label' => _x( 'Order', 'print order', 'mankai-crm' ),
							'value' => '{{print_order_number}}',
						),
					)
				)
			),
			'next_steps_default' => __( 'Fulfill the order from your portal.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View order', 'mankai-crm' ),
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'amount_paid', 'print_order_number', 'admin_url' ),
			'sends_when'         => __( 'A client places a print order.', 'mankai-crm' ),
			'to_note'            => __( 'Live sends go to the studio email on Settings > General.', 'mankai-crm' ),
		),
	);
}

/**
 * Payment, document and quote studio notices.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_studio_activity_money_doc_quote_definitions() {
	$client = mankai_portal_studio_activity_client_rows();
	return array(
		'payment_studio_received' => array(
			'label'              => __( 'Studio Notice - Payment Received', 'mankai-crm' ),
			/* translators: {{amount_paid}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Payment received: {{amount_paid}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{amount_paid}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '<strong>{{client_name}}</strong> made a payment of <strong>{{amount_paid}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => __( 'Amount', 'mankai-crm' ),
							'value' => '{{amount_paid}}',
						),
						array(
							'label' => __( 'Session', 'mankai-crm' ),
							'value' => '{{session_name}}',
						),
						array(
							'label' => __( 'Transaction', 'mankai-crm' ),
							'value' => '{{transaction_id}}',
						),
					)
				)
			),
			'next_steps_default' => __( 'The payment is recorded in your CRM.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View in portal', 'mankai-crm' ),
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'amount_paid', 'session_name', 'transaction_id', 'admin_url' ),
			'sends_when'         => __( 'A client pays you. Payments you record yourself send nothing.', 'mankai-crm' ),
			'to_note'            => __( 'Live sends go to the studio email on Settings > General. Print-order payments use the print-order notice instead.', 'mankai-crm' ),
		),
		'document_studio_signed'  => array(
			'label'              => __( 'Studio Notice - Document Signed', 'mankai-crm' ),
			/* translators: {{client_name}}, {{document_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( '{{client_name}} signed {{document_name}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{document_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '<strong>{{client_name}}</strong> signed <strong>{{document_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => __( 'Document', 'mankai-crm' ),
							'value' => '{{document_name}}',
						),
						array(
							'label' => __( 'Type', 'mankai-crm' ),
							'value' => '{{document_type}}',
						),
					)
				)
			),
			'next_steps_default' => __( 'Review the signed document in your portal.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View document', 'mankai-crm' ),
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'document_name', 'document_type', 'admin_url' ),
			'sends_when'         => __( 'A client signs a document.', 'mankai-crm' ),
			'to_note'            => __( 'Live sends go to the studio email on Settings > General.', 'mankai-crm' ),
		),
		'quote_studio_accepted'   => array(
			'label'              => __( 'Studio Notice - Quote Accepted', 'mankai-crm' ),
			/* translators: {{quote_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Quote accepted: {{quote_title}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{quote_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '<strong>{{client_name}}</strong> accepted the quote <strong>{{quote_title}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => _x( 'Quote', 'price quote document', 'mankai-crm' ),
							'value' => '{{quote_title}}',
						),
						array(
							'label' => __( 'Total', 'mankai-crm' ),
							'value' => '{{quote_total}}',
						),
					)
				)
			),
			'next_steps_default' => __( 'Follow up from the quote in your portal.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View quote', 'mankai-crm' ),
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'quote_title', 'quote_total', 'admin_url' ),
			'sends_when'         => __( 'A client accepts a quote.', 'mankai-crm' ),
			'to_note'            => __( 'Live sends go to the studio email on Settings > General.', 'mankai-crm' ),
		),
	);
}

/**
 * Internal studio activity emails (Settings > General studio address).
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_events_studio_activity_definitions() {
	return mankai_portal_studio_activity_booking_print_definitions()
		+ mankai_portal_studio_activity_money_doc_quote_definitions();
}
