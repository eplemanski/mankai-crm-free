<?php
/**
 * Built-in lifecycle email events: quotes, invoice payments, receipts and gift cards.
 *
 * Each function returns one group of the built-in catalog, as event definitions
 * keyed by event key. mankai_portal_email_events_get_event_definitions()
 * (mankai-crm-email-events.php) joins the groups in the catalog's order, then
 * adds the default recipient note, the studio's custom events and the
 * mankai_portal_email_events_definitions filter.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invoice payment emails: paid in full, a payment due soon, and a payment overdue.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_invoice_payment_definitions() {
	$defs = array(
		'installment_paid_in_full'  => array(
			'label'              => 'Installment Paid in Full',
			'subject_default'    => 'Invoice {{invoice_number}} is paid in full',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'I received your final payment. This invoice is now paid in full.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Invoice',
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => 'Amount paid',
						'value' => '{{paid_amount}}',
					),
					array(
						'label' => 'Balance remaining',
						'value' => '{{remaining_balance}}',
					),
					array(
						'label' => 'Payment date',
						'value' => '{{payment_date}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View invoice',
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => 'If anything looks off, reply to this email and I will take care of it.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'invoice_number', 'paid_amount', 'remaining_balance', 'payment_date', 'portal_url', 'invoice_url', 'support_url' ),
		),

		'upcoming_payment_reminder' => array(
			'label'              => 'Upcoming Payment Reminder',
			'subject_default'    => 'Invoice {{invoice_number}} is due soon',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'This is a friendly reminder that a payment on this invoice is coming up soon.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Invoice',
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => 'Amount due',
						'value' => '{{amount_due}}',
					),
					array(
						'label' => 'Due date',
						'value' => '{{due_date}}',
					),
					array(
						'label' => 'Balance remaining',
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View invoice',
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => 'If you have questions, reply to this email.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'invoice_number', 'amount_due', 'remaining_balance', 'due_date', 'portal_url', 'invoice_url', 'support_url' ),
		),

		'overdue_payment_reminder'  => array(
			'label'              => 'Overdue Payment Reminder',
			'subject_default'    => 'Invoice {{invoice_number}} is overdue',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'This invoice is past its due date. Please take a moment to settle the balance.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Invoice',
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => 'Amount due',
						'value' => '{{amount_due}}',
					),
					array(
						'label' => 'Due date',
						'value' => '{{due_date}}',
					),
					array(
						'label' => 'Balance remaining',
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'Make a payment',
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => 'If you believe this is an error, please reply to this email.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'invoice_number', 'amount_due', 'remaining_balance', 'due_date', 'portal_url', 'invoice_url', 'support_url' ),
		),
	);
	return array_merge( $defs, mankai_portal_email_events_invoice_ready_definition() );
}

/**
 * The email a client gets when an invoice is first published for them.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_events_invoice_ready_definition() {
	return array(
		'invoice_ready' => array(
			'label'              => 'Invoice Ready',
			'subject_default'    => 'Invoice {{invoice_number}} is ready',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Your invoice is ready. You can review it and pay from your client portal.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Invoice',
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => 'Amount due',
						'value' => '{{amount_due}}',
					),
					array(
						'label' => 'Due date',
						'value' => '{{due_date}}',
					),
					array(
						'label' => 'Balance remaining',
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View invoice',
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => 'If you have questions, reply to this email.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'invoice_number', 'amount_due', 'remaining_balance', 'due_date', 'portal_url', 'invoice_url', 'support_url' ),
		),
	);
}

/**
 * Gift card emails: a gift card received, and its balance after it is used.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_gift_card_definitions() {
	return array(
		'gift_card_purchased'      => array(
			'label'              => 'Gift Card Purchased',
			'subject_default'    => 'You received a gift card from {{site_name}}!',
			'greeting_default'   => 'Hi there!',
			'body_default'       => '<strong>{{buyer_name}}</strong> purchased a gift card for you from <strong>{{site_name}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Gift card code',
						'value' => '{{gc_code}}',
					),
					array(
						'label' => 'Value',
						'value' => '{{gc_value}}',
					),
					// The buyer's own note. A row with an empty value is left out, so a card bought without one shows no row.
					array(
						'label' => 'Gift message',
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => 'Enter the code during checkout or on your billing page to apply it to a booking.',
			'cta_label_default'  => '',
			'cta_url_default'    => '',
			'closing_default'    => 'Reply to this email if you have any questions.',
			'merge_tags'         => array( 'site_name', 'gc_code', 'gc_value', 'buyer_name', 'message', 'support_url' ),
		),

		'gift_card_balance_update' => array(
			'label'              => 'Gift Card Balance Update',
			'subject_default'    => 'Your gift card balance has been updated',
			'greeting_default'   => 'Hi,',
			'body_default'       => 'Your gift card was just used.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Gift card code',
						'value' => '{{gc_code}}',
					),
					array(
						'label' => 'Remaining balance',
						'value' => '{{gc_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => '',
			'cta_url_default'    => '',
			'closing_default'    => 'You can use this balance toward future payments on your account.',
			'merge_tags'         => array( 'site_name', 'gc_code', 'gc_balance', 'support_url' ),
		),
	);
}

/**
 * Quote emails: the quote sent to a client, and the studio's notices when the client asks for changes or declines.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_quote_definitions() {
	return array(
		'quote_sent'              => array(
			'label'              => 'Quote Sent',
			'subject_default'    => 'Your quote from {{site_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'We\'ve prepared a quote for you: <strong>{{quote_title}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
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
			),
			'next_steps_default' => 'Please review your quote. To approve or request changes, log in to your account and visit the link below.',
			'cta_label_default'  => 'View Quote',
			'cta_url_default'    => '{{quote_url}}',
			'closing_default'    => 'If you have any questions, simply reply to this email.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'quote_title', 'quote_total', 'quote_url', 'portal_url', 'support_url' ),
		),

		'quote_changes_requested' => array(
			'label'              => 'Quote - Changes Requested (Admin Notification)',
			'subject_default'    => 'Quote changes requested by {{client_name}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => '{{client_name}} has requested changes to the quote <strong>{{quote_title}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Quote',
						'value' => '{{quote_title}}',
					),
					array(
						'label' => 'Client',
						'value' => '{{client_name}} ({{client_email}})',
					),
				)
			),
			'next_steps_default' => 'Log in to your admin portal to review the request and update the quote.',
			'cta_label_default'  => 'Open Quote',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'quote_title', 'quote_total', 'admin_url' ),
		),

		'quote_declined'          => array(
			'label'              => 'Quote - Declined by Client (Admin Notification)',
			'subject_default'    => '{{client_name}} declined the quote {{quote_title}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => '{{client_name}} has declined the quote <strong>{{quote_title}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Quote',
						'value' => '{{quote_title}}',
					),
					array(
						'label' => 'Client',
						'value' => '{{client_name}} ({{client_email}})',
					),
					array(
						'label' => 'Note',
						'value' => '{{decline_message}}',
					),
				)
			),
			'next_steps_default' => 'The quote status is now Declined in your CRM. Follow up if appropriate.',
			'cta_label_default'  => 'Open Quote',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'quote_title', 'quote_total', 'admin_url', 'decline_message' ),
		),
	);
}

/**
 * Payment receipt emails: a payment received, and a refund issued.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_payment_receipt_definitions() {
	return array(
		'payment_receipt' => array(
			'label'              => 'Payment Receipt',
			'subject_default'    => 'Payment received {{payment_receipt_for}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'We received your payment. Thank you!',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Invoice',
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => 'Amount paid',
						'value' => '{{paid_amount}}',
					),
					array(
						'label' => 'Payment date',
						'value' => '{{payment_date}}',
					),
					array(
						'label' => 'Balance remaining',
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View invoice',
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => 'If you have any questions about this payment, just reply to this email.',
			'merge_tags'         => array( 'site_name', 'client_name', 'invoice_number', 'paid_amount', 'remaining_balance', 'payment_date', 'invoice_url', 'portal_url', 'what', 'payment_receipt_for' ),
		),

		'refund_issued'   => array(
			'label'              => 'Refund Issued',
			'subject_default'    => 'Refund issued on invoice {{invoice_number}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'We issued a refund on this invoice. It can take a few business days to appear on your statement.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Invoice',
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => 'Refund amount',
						'value' => '{{paid_amount}}',
					),
					array(
						'label' => 'Refund date',
						'value' => '{{payment_date}}',
					),
					array(
						'label' => 'Balance remaining',
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => 'Keep this email for your records. The refunded amount should appear on the original payment method within a few business days.',
			'cta_label_default'  => 'View invoice',
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => 'If anything looks off, reply to this email and we will take care of it.',
			'merge_tags'         => array( 'site_name', 'client_name', 'invoice_number', 'paid_amount', 'remaining_balance', 'payment_date', 'invoice_url', 'portal_url' ),
		),
	);
}

/**
 * The follow-up reminder for a quote the client has not answered.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_quote_follow_up_definitions() {
	return array(
		'quote_follow_up' => array(
			'label'              => 'Quote Follow-Up Reminder',
			'subject_default'    => 'Following up on your quote: {{quote_title}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'We sent you a quote a few days ago and wanted to check in. Let us know if you have any questions or would like to discuss the details.',
			'data_rows_default'  => mankai_portal_ee_rows(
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
			),
			'next_steps_default' => 'You can review and approve your quote directly from the link below.',
			'cta_label_default'  => 'Review Your Quote',
			'cta_url_default'    => '{{quote_url}}',
			'closing_default'    => 'Looking forward to hearing from you!',
			'merge_tags'         => array( 'site_name', 'client_name', 'quote_title', 'quote_total', 'quote_url' ),
		),
	);
}
