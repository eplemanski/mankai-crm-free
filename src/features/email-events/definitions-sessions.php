<?php
/**
 * Built-in lifecycle email events: bookings and sessions, documents and questionnaires, galleries and prints.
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
 * Document emails: a new document to review, and the thank-you once it is signed.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_document_definitions() {
	return array(
		// EMV-01: 'manual_project_update_published' and 'project_status_change'
		// were removed here. Both were fired only by
		// mankai_portal_email_events_watch_project_meta_changes() /
		// cp_portal_email_events_on_project_update_added() (both since deleted),
		// which returned early unless the post was a client project. Projects are gone, no
		// code path creates one, and sessions already have
		// 'session_status_change'. See docs/implementation/email-vocabulary-audit/NOTES.md.

		'new_document_available' => array(
			'label'              => __( 'New Document Available', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'A new document is available for {{session_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'A new document is now available for <strong>{{session_name}}</strong>. Please review it at your earliest convenience.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Document', 'mankai-crm' ),
						'value' => '{{document_name}}',
					),
					array(
						'label' => __( 'Type', 'mankai-crm' ),
						'value' => '{{document_type}}',
					),
					array(
						'label' => __( 'Status', 'mankai-crm' ),
						'value' => '{{document_status}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'Review document', 'mankai-crm' ),
			'cta_url_default'    => '{{document_url}}',
			'closing_default'    => __( 'Reply to this email if you have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'document_name', 'document_type', 'document_status', 'document_url', 'portal_url', 'session_url', 'support_url' ),
		),

		'document_signed'        => array(
			'label'              => __( 'Document Signed', 'mankai-crm' ),
			/* translators: {{document_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Thank you for signing - {{document_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{document_name}}, {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Thank you for signing <strong>{{document_name}}</strong> for <strong>{{session_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Document', 'mankai-crm' ),
						'value' => '{{document_name}}',
					),
					array(
						'label' => __( 'Type', 'mankai-crm' ),
						'value' => '{{document_type}}',
					),
					array(
						'label' => __( 'Signed by', 'mankai-crm' ),
						'value' => '{{signer_name}}',
					),
					array(
						'label' => __( 'Date signed', 'mankai-crm' ),
						'value' => '{{signed_date}}',
					),
					array(
						'label' => __( 'Status', 'mankai-crm' ),
						'value' => '{{document_status}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View signed document', 'mankai-crm' ),
			'cta_url_default'    => '{{document_url}}',
			'closing_default'    => __( 'Reply to this email if you have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'document_name', 'document_type', 'document_status', 'document_url', 'signer_name', 'signed_date', 'portal_url', 'session_url', 'support_url' ),
		),

		// EMV-01: 'revision_requested_client' and 'revision_requested_admin' were
		// removed here. Their only handler, cp_portal_handle_request_revision(),
		// was deleted by audit B4-06 (see src/shell/actions.php), nothing in the
		// product produces {{revision_number}} / {{revision_reason}} /
		// {{revision_changes}}, and the 'revision_requested' workflow trigger is
		// never dispatched. Revisions were a Projects-only concept (tags removed too).
	);
}

/**
 * The booking confirmation email.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_booking_confirmation_definitions() {
	return array(
		'booking_confirmed' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Booking Confirmed', 'mankai-crm' ),
			/* translators: {{session_type}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your {{session_type}} booking is confirmed', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_type}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Thank you! Your <strong>{{session_type}}</strong> booking is confirmed.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Type', 'mankai-crm' ),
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
					// Only for a booking with something still to pay. A row with an empty value is left out.
					array(
						'label' => __( 'Amount due', 'mankai-crm' ),
						'value' => '{{booking_balance}}',
					),
					array(
						'label' => __( 'Due by', 'mankai-crm' ),
						'value' => '{{booking_due_date}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View your account', 'mankai-crm' ),
			'cta_url_default'    => '{{account_url}}',
			// The footer of every email already says "Questions? Reply to this email."
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'session_type', 'session_date', 'session_time', 'booking_balance', 'booking_due_date', 'account_url', 'portal_url', 'support_url' ),
		),
	);
}

/**
 * Booking change emails: a canceled session, and a rescheduled one.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_booking_change_definitions() {
	return array(
		'booking_canceled'    => array(
			'mode'               => 'photographer',
			'label'              => __( 'Booking Canceled', 'mankai-crm' ),
			/* translators: {{session_type}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your {{session_type}} booking has been canceled', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_type}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Your <strong>{{session_type}}</strong> booking has been canceled.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
					array(
						'label' => __( 'Date', 'mankai-crm' ),
						'value' => '{{session_date}}',
					),
					array(
						'label' => __( 'Time', 'mankai-crm' ),
						'value' => '{{session_time}}',
					),
				)
			),
			'next_steps_default' => __( 'If this was unexpected or you would like to rebook, reply to this email and we will help you find a new time.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View your account', 'mankai-crm' ),
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => __( 'We hope to see you another time.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'session_type', 'session_date', 'session_time', 'account_url', 'portal_url', 'support_url' ),
		),

		'booking_rescheduled' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Booking Rescheduled', 'mankai-crm' ),
			/* translators: {{session_type}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your {{session_type}} booking has a new date', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_type}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Your <strong>{{session_type}}</strong> booking has moved to a new date and time.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
					array(
						'label' => __( 'Previous date', 'mankai-crm' ),
						'value' => '{{previous_session_date}}',
					),
					array(
						'label' => __( 'Previous time', 'mankai-crm' ),
						'value' => '{{previous_session_time}}',
					),
					array(
						'label' => __( 'New date', 'mankai-crm' ),
						'value' => '{{session_date}}',
					),
					array(
						'label' => __( 'New time', 'mankai-crm' ),
						'value' => '{{session_time}}',
					),
				)
			),
			'next_steps_default' => __( 'Please update your calendar. If the new time does not work, reply to this email as soon as you can.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View your account', 'mankai-crm' ),
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => __( 'We look forward to seeing you.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'session_type', 'session_date', 'session_time', 'previous_session_date', 'previous_session_time', 'account_url', 'portal_url', 'support_url' ),
		),
	);
}

/**
 * The emails that tell a client their gallery is ready: photos to pick (sent on publish by
 * src/features/galleries/proofs-ready.php), then the finished gallery delivered.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_gallery_delivery_definitions() {
	return array(
		'gallery_proofs_ready' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Photos Ready to Pick', 'mankai-crm' ),
			/* translators: {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your gallery is ready to pick from: {{gallery_title}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_name}}, {{gallery_media}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Your gallery from <strong>{{session_name}}</strong> is ready, with {{gallery_media}}. Open it and heart the ones you love.', 'mankai-crm' ),
			'data_rows_default'  => '',
			'next_steps_default' => __( 'When you have picked your favorites, press Submit selections so we can start editing them.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Pick your favorites', 'mankai-crm' ),
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => __( 'Reply to this email if you have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'gallery_media', 'session_name', 'galleries_url', 'portal_url', 'support_url' ),
		),

		'gallery_delivered'    => array(
			'mode'               => 'photographer',
			'label'              => __( 'Gallery Delivered', 'mankai-crm' ),
			/* translators: {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your photos are ready - {{gallery_title}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Great news! Your edited photos for <strong>{{gallery_title}}</strong> have been delivered and are ready to download.', 'mankai-crm' ),
			'data_rows_default'  => '',
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View your photos', 'mankai-crm' ), // The button opens the gallery (galleries/client-email.php).
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => __( 'You can also order prints from the print shop. Reply to this email with any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'session_name', 'galleries_url', 'print_shop_url', 'portal_url', 'support_url' ),
		),
	);
}

/**
 * Print order emails: the order confirmation, a status change, and a tracking link.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_print_order_definitions() {
	$defs = array(
		'print_order_confirmation'   => array(
			'mode'               => 'photographer',
			'label'              => __( 'Print Order Confirmation', 'mankai-crm' ),
			/* translators: {{print_order_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'We received your print order {{print_order_number}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Thank you - we received your print order for <strong>{{gallery_title}}</strong>. We will keep you updated as it moves through fulfillment.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => _x( 'Order', 'print order', 'mankai-crm' ),
						'value' => '{{print_order_number}}',
					),
					array(
						'label' => __( 'Gallery', 'mankai-crm' ),
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
					array(
						'label' => __( 'Paid', 'mankai-crm' ),
						'value' => '{{amount_paid}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View print orders', 'mankai-crm' ),
			'cta_url_default'    => '{{print_shop_url}}',
			'closing_default'    => __( 'Reply to this email if you have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'print_order_number', 'gallery_title', 'session_name', 'amount_paid', 'transaction_id', 'print_shop_url', 'portal_url', 'support_url' ),
		),

		'print_order_status_updated' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Print Order Status Updated', 'mankai-crm' ),
			/* translators: {{print_order_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Update on your print order {{print_order_number}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{print_order_number}}, {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'The fulfillment status for your print order <strong>{{print_order_number}}</strong> ({{gallery_title}}) has been updated.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => _x( 'Order', 'print order', 'mankai-crm' ),
						'value' => '{{print_order_number}}',
					),
					array(
						'label' => __( 'Gallery', 'mankai-crm' ),
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => __( 'Previous status', 'mankai-crm' ),
						'value' => '{{print_order_previous_status_label}}',
					),
					array(
						'label' => __( 'Current status', 'mankai-crm' ),
						'value' => '{{print_order_status_label}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View print orders', 'mankai-crm' ),
			'cta_url_default'    => '{{print_shop_url}}',
			'closing_default'    => __( 'Reply to this email if you need anything.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'print_order_number', 'gallery_title', 'session_name', 'print_order_status_label', 'print_order_previous_status_label', 'print_tracking_url', 'print_shop_url', 'portal_url', 'support_url' ),
		),
	);
	return array_merge( $defs, mankai_portal_email_events_print_order_tracking_definition() );
}

/**
 * The print order tracking link email.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_print_order_tracking_definition() {
	return array(
		'print_order_tracking_updated' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Print Order Tracking Updated', 'mankai-crm' ),
			/* translators: {{print_order_number}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Tracking link for {{print_order_number}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{print_order_number}}, {{gallery_title}}, {{print_tracking_url}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Tracking is available for your print order <strong>{{print_order_number}}</strong> ({{gallery_title}}).<br><br>{{print_tracking_url}}', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => _x( 'Order', 'print order', 'mankai-crm' ),
						'value' => '{{print_order_number}}',
					),
					array(
						'label' => __( 'Gallery', 'mankai-crm' ),
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => __( 'Note', 'mankai-crm' ),
						'value' => '{{print_tracking_note}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'Open tracking link', 'mankai-crm' ),
			'cta_url_default'    => '{{print_tracking_url}}',
			'closing_default'    => __( 'You can open the link above without signing in. Reply to this email if you have questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'print_order_number', 'gallery_title', 'session_name', 'print_tracking_url', 'print_tracking_note', 'print_shop_url', 'portal_url', 'support_url' ),
		),
	);
}

/**
 * Session emails: the reminder before a session, and a session status change.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_session_definitions() {
	return array(
		'session_reminder'      => array(
			'mode'               => 'photographer',
			'label'              => __( 'Session Reminder', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Reminder: {{session_name}} is coming up!', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'Just a friendly reminder that your session is coming up soon. We are looking forward to seeing you!', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
					array(
						'label' => __( 'Date', 'mankai-crm' ),
						'value' => '{{session_date}}',
					),
					array(
						'label' => __( 'Time', 'mankai-crm' ),
						'value' => '{{session_time}}',
					),
					array(
						'label' => __( 'Type', 'mankai-crm' ),
						'value' => '{{session_type}}',
					),
				)
			),
			'next_steps_default' => __( 'Please make sure you have everything ready. If you need to reschedule, reach out as soon as possible.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View Your Session', 'mankai-crm' ),
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => __( 'See you soon!', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'session_name', 'session_date', 'session_time', 'session_type', 'account_url' ),
		),

		'session_status_change' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Session Status Change', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Update on your session: {{session_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'Your session status has been updated.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
					array(
						'label' => __( 'Status', 'mankai-crm' ),
						'value' => '{{status_label}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View Your Session', 'mankai-crm' ),
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => __( 'Reply to this email if you have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'session_name', 'status_label', 'account_url' ),
		),
	);
}

/**
 * The reminder to sign a document that is still unsigned.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_document_reminder_definitions() {
	return array(
		'document_sign_reminder' => array(
			'label'              => __( 'Document Signing Reminder', 'mankai-crm' ),
			/* translators: {{document_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Reminder: Please sign {{document_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'We sent you a document to review and sign. Just a friendly reminder to take a look when you get a chance.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Document', 'mankai-crm' ),
						'value' => '{{document_name}}',
					),
					array(
						'label' => __( 'For', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => __( 'Click below to review and sign the document.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Sign Document', 'mankai-crm' ),
			'cta_url_default'    => '{{document_url}}',
			'closing_default'    => __( 'If you have any questions, just reply to this email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'document_name', 'document_url', 'session_name', 'user_name' ),
		),

		// EMV-01: 'project_completed' was removed here. It was sent only from
		// inside cp_portal_email_events_maybe_send_status_change_email(), which
		// was itself reachable only through the client-project meta watcher
		// (since deleted). Sessions signal completion through 'session_status_change'.
	);
}

/**
 * Gallery follow-up emails: the reminder to make selections, the review request, then the emails
 * about a gallery's closing date (mankai_portal_email_events_gallery_expiry_definitions()).
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_gallery_follow_up_definitions() {
	return array(
		'gallery_selection_reminder' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Gallery Selection Reminder', 'mankai-crm' ),
			/* translators: {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your gallery is ready for selections: {{gallery_title}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'Your gallery has been ready for a few days. Don\'t forget to make your selections!', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Gallery', 'mankai-crm' ),
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => __( 'Browse your photos and pick your favorites from the link below.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View Your Gallery', 'mankai-crm' ),
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => __( 'Let us know if you need more time or have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'gallery_title', 'session_name', 'galleries_url' ),
		),

		'review_request'             => array(
			'mode'               => 'photographer',
			'label'              => __( 'Review Request', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'How was your experience with {{site_name}}?', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Thank you for trusting us with <strong>{{session_name}}</strong>. If you have a moment, we would love a review of your experience.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
					array(
						'label' => __( 'Gallery', 'mankai-crm' ),
						'value' => '{{gallery_title}}',
					),
				)
			),
			'next_steps_default' => __( 'A short review helps other families find us and means a great deal to the studio.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Leave a review', 'mankai-crm' ),
			'cta_url_default'    => '{{review_url}}',
			'closing_default'    => __( 'Thank you again. We hope to see you soon.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'gallery_title', 'review_url', 'portal_url', 'support_url' ),
		),
	) + mankai_portal_email_events_gallery_expiry_definitions();
}

/**
 * The emails about a gallery's closing date: the reminder before it closes
 * (src/features/galleries/expiry-cron.php) and more time given (expiry-hooks.php). Listed with the
 * gallery follow-ups.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_gallery_expiry_definitions() {
	return array(
		'gallery_expiry_reminder' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Gallery Closing Reminder', 'mankai-crm' ),
			/* translators: {{expiry_date}}, {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your gallery closes on {{expiry_date}}: {{gallery_title}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{gallery_title}}, {{expiry_date}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'A quick reminder that <strong>{{gallery_title}}</strong> closes on {{expiry_date}}. After that you won\'t be able to download your photos.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Gallery', 'mankai-crm' ),
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => __( 'Open until', 'mankai-crm' ),
						'value' => '{{expiry_date}}',
					),
				)
			),
			'next_steps_default' => __( 'Download the photos you want to keep before then. Need more time? Reply to this email.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Open your gallery', 'mankai-crm' ),
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => __( 'Thank you for letting us photograph you.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'session_name', 'expiry_date', 'galleries_url', 'portal_url', 'support_url' ),
		),

		'gallery_access_extended' => array(
			'mode'               => 'photographer',
			'label'              => __( 'Gallery Access Extended', 'mankai-crm' ),
			/* translators: {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'More time with your gallery: {{gallery_title}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{gallery_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Good news: you have more time with <strong>{{gallery_title}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Gallery', 'mankai-crm' ),
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => __( 'Open until', 'mankai-crm' ),
						'value' => '{{expiry_date}}',
					),
				)
			),
			'next_steps_default' => __( 'Download your photos whenever you are ready.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Open your gallery', 'mankai-crm' ),
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => __( 'Reply to this email if you have any questions.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'session_name', 'expiry_date', 'galleries_url', 'portal_url', 'support_url' ),
		),
	);
}

/**
 * Questionnaire emails: the questionnaire sent to a client, and its reminder.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_questionnaire_definitions() {
	return array(
		'questionnaire_sent'     => array(
			'label'              => __( 'Questionnaire Sent', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Please complete your questionnaire for {{session_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'We\'ve sent you a questionnaire for <strong>{{session_name}}</strong>. Please take a few minutes to fill it out - it helps us prepare everything for you.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => __( 'Click the button below to open and complete the questionnaire.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Open Questionnaire', 'mankai-crm' ),
			'cta_url_default'    => '{{questionnaire_url}}',
			'closing_default'    => __( 'If you have any questions, reply to this email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'questionnaire_url', 'portal_url' ),
		),

		'questionnaire_reminder' => array(
			'label'              => __( 'Questionnaire Reminder', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Reminder: please complete your questionnaire for {{session_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			/* translators: {{session_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Just a friendly reminder to complete the questionnaire for <strong>{{session_name}}</strong>. It only takes a few minutes and helps us prepare everything for you.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Session', 'mankai-crm' ),
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => __( 'Click the button below to open and complete the questionnaire.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Open Questionnaire', 'mankai-crm' ),
			'cta_url_default'    => '{{questionnaire_url}}',
			'closing_default'    => __( 'If you have any questions, reply to this email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'questionnaire_url', 'portal_url' ),
		),
	);
}
