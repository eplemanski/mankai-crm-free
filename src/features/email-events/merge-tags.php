<?php
/**
 * The merge tags a studio email may use, in the order the catalog has always listed them.
 *
 * The joined list is built by mankai_portal_email_events_get_all_merge_tags() (mankai-crm-email-events.php),
 * which adds the account links the client-import notice sends. A tag missing from the joined list is
 * not substituted, so each list keeps its tags and their order exactly.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The merge tags for the studio, the client, the money emails, documents and action items.
 *
 * @return string[] Merge tag keys, without braces.
 */
function mankai_portal_email_events_merge_tags_account_and_billing() {
	return array(
		'site_name',
		// A4-06: lead_auto_reply's default CTA is {{site_url}} and the
		// questionnaire template's is {{questionnaire_url}}. The merge map is a
		// hard allowlist built from this list, so a tag missing here survives
		// substitution as a literal and esc_url() turns it into
		// http://site_url. Both tags are supplied by real callers.
		'site_url',
		'support_email',
		'client_name',
		'client_email',
		// EMV-02: {{project_name}} and {{project_url}} keep resolving forever.
		// The stock templates now use {{session_name}} / {{session_url}}, but a
		// studio may have typed the old names into a customised template, and
		// dropping a tag people have used breaks their mail silently. Both pairs
		// resolve to the same values.
		'project_name',
		'project_status',
		'status_label',
		'amount_due',
		'remaining_balance',
		'paid_amount',
		'due_date',
		'payment_date',
		// EMV2-01: the money templates are invoice correspondence, so they need
		// the invoice's own identity. {{invoice_number}} prints the same string
		// as the invoice document and its PDF (src/features/invoices/document.php
		// numbers them), and {{invoice_url}} is the billing route for that
		// record - which is where a "Make a payment" button has to land.
		'invoice_number',
		'invoice_url',
		'update_title',
		'update_summary',
		'document_name',
		'document_type',
		'document_status',
		'document_url',
		'signer_name',
		'signed_date',
		'action_item_title',
		'action_item_description',
		'action_item_due',
		'action_item_reopen_reason',
		'portal_url',
		'project_url',
		'support_url',
	);
}

/**
 * The merge tags for bookings, galleries, gift cards and quotes.
 *
 * @return string[] Merge tag keys, without braces.
 */
function mankai_portal_email_events_merge_tags_booking_and_quote() {
	return array(
		// booking / gallery / gift card
		'session_name',
		'session_url',
		'session_date',
		'session_time',
		'session_type',
		'previous_session_date',
		'previous_session_time',
		'account_url',
		'gallery_title',
		'galleries_url',
		// The older name of {{galleries_url}}: a studio may have saved an email that uses it (it once opened the
		// Deliverables page), so it keeps resolving to the same link (mankai_portal_email_events_with_older_gallery_tag()).
		'deliverables_url',
		'print_shop_url',
		'gc_code',
		'gc_value',
		'gc_balance',
		'buyer_name',
		// quotes
		'quote_title',
		'quote_total',
		'quote_url',
		'admin_url',
		'decline_message',
		// The studio's New booking email: what a booking could not charge because no payment processor is connected.
		'payment_to_collect',
		// The client's booking confirmation: what is still owed on the booking's invoice, and by when.
		'booking_balance',
		'booking_due_date',
	);
}

/**
 * The merge tags for lead appointments, licences and print orders.
 *
 * @return string[] Merge tag keys, without braces.
 */
function mankai_portal_email_events_merge_tags_appointment_and_print() {
	return array(
		// Lead calendar appointment
		'appointment_date',
		'appointment_time',
		'appointment_duration',
		'appointment_notes',
		'customer_name',
		'product_name',
		'license_key',
		'expiry_date',
		'amount_paid',
		'transaction_id',
		'plugins_page_url',
		'package_label',
		'user_name',
		// print orders
		'print_order_number',
		'print_order_status_label',
		'print_order_previous_status_label',
		'print_tracking_url',
		'print_tracking_note',
	);
}

/**
 * The merge tags for questionnaires, reviews, opt-out links and conversations.
 *
 * @return string[] Merge tag keys, without braces.
 */
function mankai_portal_email_events_merge_tags_questionnaire_and_conversation() {
	return array(
		// A4-06 / A4-09: supplied by real triggers but previously dropped here.
		'questionnaire_url',
		'review_url',
		'message',
		// A4-11: opt-out link for the notification-class events. Empty for
		// transactional events, which must never carry one.
		'unsubscribe_url',
		// A4-05: the three conversation templates advertise these tags in the
		// Customizer. They resolve to '' until a conversation send is routed
		// through send_event(); an empty CTA suppresses the button, which is
		// correct, where a missing tag rendered http://conversation_url.
		'contact_name',
		'contact_email',
		'conversation_url',
		'conversation_verify_url',
		// The six-digit code a chat visitor types back to confirm their email (it replaced the confirm link).
		'conversation_code',
		'card_title',
		'sender_name',
	);
}
/**
 * Gives the older {{deliverables_url}} tag the same link as {{galleries_url}}, whichever of the two a caller filled.
 *
 * A saved email, or a button link, that still says {{deliverables_url}} then opens the gallery instead of nothing.
 *
 * @param array<string, mixed> $values Merge values keyed by tag.
 * @return array<string, mixed>
 */
function mankai_portal_email_events_with_older_gallery_tag( $values ) {
	$values = (array) $values;

	$link = (string) ( $values['galleries_url'] ?? '' );
	if ( '' === $link ) {
		$link = (string) ( $values['deliverables_url'] ?? '' );
	}
	$values['galleries_url']    = $link;
	$values['deliverables_url'] = $link;
	return $values;
}

// Both the real values and the sample values behind a test send and the preview get the older tag too.
add_filter( 'mankai_portal_email_events_live_merge_data', 'mankai_portal_email_events_with_older_gallery_tag' );
add_filter( 'mankai_portal_email_events_test_data', 'mankai_portal_email_events_with_older_gallery_tag' );
