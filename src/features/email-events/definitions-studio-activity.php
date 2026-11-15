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
			'label' => 'Client',
			'value' => '{{client_name}}',
		),
		array(
			'label' => 'Email',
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
			'label'              => 'Studio Notice - New Booking',
			'subject_default'    => 'New booking: {{session_name}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => '<strong>{{client_name}}</strong> completed an online booking for <strong>{{session_name}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => 'Session type',
							'value' => '{{session_type}}',
						),
						array(
							'label' => 'Date',
							'value' => '{{session_date}}',
						),
						array(
							'label' => 'Time',
							'value' => '{{session_time}}',
						),
						// Only for a booking that took no payment because no processor is connected. A row with an empty
						// value is left out, so every other booking shows no row.
						array(
							'label' => 'Payment',
							'value' => '{{payment_to_collect}}',
						),
					)
				)
			),
			'next_steps_default' => 'Open the session in your portal to review details and next steps.',
			'cta_label_default'  => 'View session',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'session_type', 'session_date', 'session_time', 'admin_url', 'payment_to_collect' ),
			'sends_when'         => __( 'A client books a session online.', 'mankai-crm' ),
			'to_note'            => 'Live sends go to the studio email on Settings > General.',
		),
		'print_studio_order_placed' => array(
			'label'              => 'Studio Notice - Print Order Placed',
			'subject_default'    => 'Print order from {{client_name}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => '<strong>{{client_name}}</strong> placed a print order for <strong>{{gallery_title}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => 'Gallery',
							'value' => '{{gallery_title}}',
						),
						array(
							'label' => 'Amount paid',
							'value' => '{{amount_paid}}',
						),
						array(
							'label' => 'Order',
							'value' => '{{print_order_number}}',
						),
					)
				)
			),
			'next_steps_default' => 'Fulfill the order from your portal.',
			'cta_label_default'  => 'View order',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'amount_paid', 'print_order_number', 'admin_url' ),
			'sends_when'         => __( 'A client places a print order.', 'mankai-crm' ),
			'to_note'            => 'Live sends go to the studio email on Settings > General.',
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
			'label'              => 'Studio Notice - Payment Received',
			'subject_default'    => 'Payment received: {{amount_paid}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => '<strong>{{client_name}}</strong> made a payment of <strong>{{amount_paid}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => 'Amount',
							'value' => '{{amount_paid}}',
						),
						array(
							'label' => 'Session',
							'value' => '{{session_name}}',
						),
						array(
							'label' => 'Transaction',
							'value' => '{{transaction_id}}',
						),
					)
				)
			),
			'next_steps_default' => 'The payment is recorded in your CRM.',
			'cta_label_default'  => 'View in portal',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'amount_paid', 'session_name', 'transaction_id', 'admin_url' ),
			'sends_when'         => __( 'A client pays you. Payments you record yourself send nothing.', 'mankai-crm' ),
			'to_note'            => 'Live sends go to the studio email on Settings > General. Print-order payments use the print-order notice instead.',
		),
		'document_studio_signed'  => array(
			'label'              => 'Studio Notice - Document Signed',
			'subject_default'    => '{{client_name}} signed {{document_name}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => '<strong>{{client_name}}</strong> signed <strong>{{document_name}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => 'Document',
							'value' => '{{document_name}}',
						),
						array(
							'label' => 'Type',
							'value' => '{{document_type}}',
						),
					)
				)
			),
			'next_steps_default' => 'Review the signed document in your portal.',
			'cta_label_default'  => 'View document',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'document_name', 'document_type', 'admin_url' ),
			'sends_when'         => __( 'A client signs a document.', 'mankai-crm' ),
			'to_note'            => 'Live sends go to the studio email on Settings > General.',
		),
		'quote_studio_accepted'   => array(
			'label'              => 'Studio Notice - Quote Accepted',
			'subject_default'    => 'Quote accepted: {{quote_title}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => '<strong>{{client_name}}</strong> accepted the quote <strong>{{quote_title}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array_merge(
					$client,
					array(
						array(
							'label' => 'Quote',
							'value' => '{{quote_title}}',
						),
						array(
							'label' => 'Total',
							'value' => '{{quote_total}}',
						),
					)
				)
			),
			'next_steps_default' => 'Follow up from the quote in your portal.',
			'cta_label_default'  => 'View quote',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'quote_title', 'quote_total', 'admin_url' ),
			'sends_when'         => __( 'A client accepts a quote.', 'mankai-crm' ),
			'to_note'            => 'Live sends go to the studio email on Settings > General.',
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
