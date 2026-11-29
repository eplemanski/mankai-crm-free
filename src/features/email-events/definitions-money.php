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
			'label'              => __( 'Installment Paid in Full', 'mankai-crm' ),
			/* translators: {{invoice_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Invoice {{invoice_number}} is paid in full', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'I received your final payment. This invoice is now paid in full.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Invoice', 'mankai-crm' ),
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => __( 'Amount paid', 'mankai-crm' ),
						'value' => '{{paid_amount}}',
					),
					array(
						'label' => __( 'Balance remaining', 'mankai-crm' ),
						'value' => '{{remaining_balance}}',
					),
					array(
						'label' => __( 'Payment date', 'mankai-crm' ),
						'value' => '{{payment_date}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View invoice', 'mankai-crm' ),
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => __( 'If anything looks off, reply to this email and I will take care of it.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'invoice_number', 'paid_amount', 'remaining_balance', 'payment_date', 'portal_url', 'invoice_url', 'support_url' ),
		),

		'upcoming_payment_reminder' => array(
			'label'              => __( 'Upcoming Payment Reminder', 'mankai-crm' ),
			/* translators: {{invoice_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Invoice {{invoice_number}} is due soon', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'This is a friendly reminder that a payment on this invoice is coming up soon.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Invoice', 'mankai-crm' ),
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => __( 'Amount due', 'mankai-crm' ),
						'value' => '{{amount_due}}',
					),
					array(
						'label' => __( 'Due date', 'mankai-crm' ),
						'value' => '{{due_date}}',
					),
					array(
						'label' => __( 'Balance remaining', 'mankai-crm' ),
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View invoice', 'mankai-crm' ),
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => __( 'If you have questions, reply to this email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'invoice_number', 'amount_due', 'remaining_balance', 'due_date', 'portal_url', 'invoice_url', 'support_url' ),
		),
	);
	return array_merge( $defs, mankai_portal_email_events_invoice_overdue_definition(), mankai_portal_email_events_invoice_ready_definition() );
}

/**
 * The email a client gets when an invoice is past its due date.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_invoice_overdue_definition() {
	return array(
		'overdue_payment_reminder' => array(
			'label'              => __( 'Overdue Payment Reminder', 'mankai-crm' ),
			/* translators: {{invoice_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Invoice {{invoice_number}} is overdue', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'This invoice is past its due date. Please take a moment to settle the balance.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Invoice', 'mankai-crm' ),
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => __( 'Amount due', 'mankai-crm' ),
						'value' => '{{amount_due}}',
					),
					array(
						'label' => __( 'Due date', 'mankai-crm' ),
						'value' => '{{due_date}}',
					),
					array(
						'label' => __( 'Balance remaining', 'mankai-crm' ),
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'Make a payment', 'mankai-crm' ),
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => __( 'If you believe this is an error, please reply to this email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'invoice_number', 'amount_due', 'remaining_balance', 'due_date', 'portal_url', 'invoice_url', 'support_url' ),
		),
	);
}

/**
 * The email a client gets when an invoice is first published for them.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_events_invoice_ready_definition() {
	return array(
		'invoice_ready' => array(
			'label'              => __( 'Invoice Ready', 'mankai-crm' ),
			/* translators: {{invoice_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Invoice {{invoice_number}} is ready', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'Your invoice is ready. You can review it and pay from your client portal.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Invoice', 'mankai-crm' ),
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => __( 'Amount due', 'mankai-crm' ),
						'value' => '{{amount_due}}',
					),
					array(
						'label' => __( 'Due date', 'mankai-crm' ),
						'value' => '{{due_date}}',
					),
					array(
						'label' => __( 'Balance remaining', 'mankai-crm' ),
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View invoice', 'mankai-crm' ),
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => __( 'If you have questions, reply to this email.', 'mankai-crm' ),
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
			'label'              => __( 'Gift Card Purchased', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'You received a gift card from {{site_name}}!', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there!', 'mankai-crm' ),
			/* translators: {{buyer_name}}, {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '<strong>{{buyer_name}}</strong> purchased a gift card for you from <strong>{{site_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Gift card code', 'mankai-crm' ),
						'value' => '{{gc_code}}',
					),
					array(
						'label' => __( 'Value', 'mankai-crm' ),
						'value' => '{{gc_value}}',
					),
					// The buyer's own note. A row with an empty value is left out, so a card bought without one shows no row.
					array(
						'label' => __( 'Gift message', 'mankai-crm' ),
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => __( 'Enter the code during checkout or on your billing page to apply it to a booking.', 'mankai-crm' ),
			'cta_label_default'  => '',
			'cta_url_default'    => '',
			'closing_default'    => __( 'Reply to this email if you have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'gc_code', 'gc_value', 'buyer_name', 'message', 'support_url' ),
		),

		'gift_card_balance_update' => array(
			'label'              => __( 'Gift Card Balance Update', 'mankai-crm' ),
			'subject_default'    => __( 'Your gift card balance has been updated', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi,', 'mankai-crm' ),
			'body_default'       => __( 'Your gift card was just used.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Gift card code', 'mankai-crm' ),
						'value' => '{{gc_code}}',
					),
					array(
						'label' => __( 'Remaining balance', 'mankai-crm' ),
						'value' => '{{gc_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => '',
			'cta_url_default'    => '',
			'closing_default'    => __( 'You can use this balance toward future payments on your account.', 'mankai-crm' ),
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
			'label'              => __( 'Quote Sent', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your quote from {{site_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{quote_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'We\'ve prepared a quote for you: <strong>{{quote_title}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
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
			),
			'next_steps_default' => __( 'Please review your quote. To approve or request changes, log in to your account and visit the link below.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View Quote', 'mankai-crm' ),
			'cta_url_default'    => '{{quote_url}}',
			'closing_default'    => __( 'If you have any questions, simply reply to this email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'quote_title', 'quote_total', 'quote_url', 'portal_url', 'support_url' ),
		),

		'quote_changes_requested' => array(
			'label'              => __( 'Quote - Changes Requested (Admin Notification)', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Quote changes requested by {{client_name}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{quote_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '{{client_name}} has requested changes to the quote <strong>{{quote_title}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => _x( 'Quote', 'price quote document', 'mankai-crm' ),
						'value' => '{{quote_title}}',
					),
					array(
						'label' => __( 'Client', 'mankai-crm' ),
						'value' => '{{client_name}} ({{client_email}})',
					),
				)
			),
			'next_steps_default' => __( 'Log in to your admin portal to review the request and update the quote.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Open Quote', 'mankai-crm' ),
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'quote_title', 'quote_total', 'admin_url' ),
		),

		'quote_declined'          => array(
			'label'              => __( 'Quote - Declined by Client (Admin Notification)', 'mankai-crm' ),
			/* translators: {{client_name}}, {{quote_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( '{{client_name}} declined the quote {{quote_title}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{quote_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( '{{client_name}} has declined the quote <strong>{{quote_title}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => _x( 'Quote', 'price quote document', 'mankai-crm' ),
						'value' => '{{quote_title}}',
					),
					array(
						'label' => __( 'Client', 'mankai-crm' ),
						'value' => '{{client_name}} ({{client_email}})',
					),
					array(
						'label' => __( 'Note', 'mankai-crm' ),
						'value' => '{{decline_message}}',
					),
				)
			),
			'next_steps_default' => __( 'The quote status is now Declined in your CRM. Follow up if appropriate.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Open Quote', 'mankai-crm' ),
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
			'label'              => __( 'Payment Receipt', 'mankai-crm' ),
			/* translators: {{payment_receipt_for}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Payment received {{payment_receipt_for}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'We received your payment. Thank you!', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Invoice', 'mankai-crm' ),
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => __( 'Amount paid', 'mankai-crm' ),
						'value' => '{{paid_amount}}',
					),
					array(
						'label' => __( 'Payment date', 'mankai-crm' ),
						'value' => '{{payment_date}}',
					),
					array(
						'label' => __( 'Balance remaining', 'mankai-crm' ),
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View invoice', 'mankai-crm' ),
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => __( 'If you have any questions about this payment, just reply to this email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'invoice_number', 'paid_amount', 'remaining_balance', 'payment_date', 'invoice_url', 'portal_url', 'what', 'payment_receipt_for' ),
		),

		'refund_issued'   => array(
			'label'              => __( 'Refund Issued', 'mankai-crm' ),
			/* translators: {{invoice_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Refund issued on invoice {{invoice_number}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'We issued a refund on this invoice. It can take a few business days to appear on your statement.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Invoice', 'mankai-crm' ),
						'value' => '{{invoice_number}}',
					),
					array(
						'label' => __( 'Refund amount', 'mankai-crm' ),
						'value' => '{{paid_amount}}',
					),
					array(
						'label' => __( 'Refund date', 'mankai-crm' ),
						'value' => '{{payment_date}}',
					),
					array(
						'label' => __( 'Balance remaining', 'mankai-crm' ),
						'value' => '{{remaining_balance}}',
					),
				)
			),
			'next_steps_default' => __( 'Keep this email for your records. The refunded amount should appear on the original payment method within a few business days.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View invoice', 'mankai-crm' ),
			'cta_url_default'    => '{{invoice_url}}',
			'closing_default'    => __( 'If anything looks off, reply to this email and we will take care of it.', 'mankai-crm' ),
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
			'label'              => __( 'Quote Follow-Up Reminder', 'mankai-crm' ),
			/* translators: {{quote_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Following up on your quote: {{quote_title}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'We sent you a quote a few days ago and wanted to check in. Let us know if you have any questions or would like to discuss the details.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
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
			),
			'next_steps_default' => __( 'You can review and approve your quote directly from the link below.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Review Your Quote', 'mankai-crm' ),
			'cta_url_default'    => '{{quote_url}}',
			'closing_default'    => __( 'Looking forward to hearing from you!', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'quote_title', 'quote_total', 'quote_url' ),
		),
	);
}
