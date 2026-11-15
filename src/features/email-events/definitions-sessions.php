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
			'label'              => 'New Document Available',
			'subject_default'    => 'A new document is available for {{session_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'A new document is now available for <strong>{{session_name}}</strong>. Please review it at your earliest convenience.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Document',
						'value' => '{{document_name}}',
					),
					array(
						'label' => 'Type',
						'value' => '{{document_type}}',
					),
					array(
						'label' => 'Status',
						'value' => '{{document_status}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'Review document',
			'cta_url_default'    => '{{document_url}}',
			'closing_default'    => 'Reply to this email if you have any questions.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'document_name', 'document_type', 'document_status', 'document_url', 'portal_url', 'session_url', 'support_url' ),
		),

		'document_signed'        => array(
			'label'              => 'Document Signed',
			'subject_default'    => 'Thank you for signing - {{document_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Thank you for signing <strong>{{document_name}}</strong> for <strong>{{session_name}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Document',
						'value' => '{{document_name}}',
					),
					array(
						'label' => 'Type',
						'value' => '{{document_type}}',
					),
					array(
						'label' => 'Signed by',
						'value' => '{{signer_name}}',
					),
					array(
						'label' => 'Date signed',
						'value' => '{{signed_date}}',
					),
					array(
						'label' => 'Status',
						'value' => '{{document_status}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View signed document',
			'cta_url_default'    => '{{document_url}}',
			'closing_default'    => 'Reply to this email if you have any questions.',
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
			'label'              => 'Booking Confirmed',
			'subject_default'    => 'Your {{session_type}} booking is confirmed',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Thank you! Your <strong>{{session_type}}</strong> booking is confirmed.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Type',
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
					// Only for a booking with something still to pay. A row with an empty value is left out.
					array(
						'label' => 'Amount due',
						'value' => '{{booking_balance}}',
					),
					array(
						'label' => 'Due by',
						'value' => '{{booking_due_date}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View your account',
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
			'label'              => 'Booking Canceled',
			'subject_default'    => 'Your {{session_type}} booking has been canceled',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Your <strong>{{session_type}}</strong> booking has been canceled.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
					array(
						'label' => 'Date',
						'value' => '{{session_date}}',
					),
					array(
						'label' => 'Time',
						'value' => '{{session_time}}',
					),
				)
			),
			'next_steps_default' => 'If this was unexpected or you would like to rebook, reply to this email and we will help you find a new time.',
			'cta_label_default'  => 'View your account',
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => 'We hope to see you another time.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'session_type', 'session_date', 'session_time', 'account_url', 'portal_url', 'support_url' ),
		),

		'booking_rescheduled' => array(
			'mode'               => 'photographer',
			'label'              => 'Booking Rescheduled',
			'subject_default'    => 'Your {{session_type}} booking has a new date',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Your <strong>{{session_type}}</strong> booking has moved to a new date and time.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
					array(
						'label' => 'Previous date',
						'value' => '{{previous_session_date}}',
					),
					array(
						'label' => 'Previous time',
						'value' => '{{previous_session_time}}',
					),
					array(
						'label' => 'New date',
						'value' => '{{session_date}}',
					),
					array(
						'label' => 'New time',
						'value' => '{{session_time}}',
					),
				)
			),
			'next_steps_default' => 'Please update your calendar. If the new time does not work, reply to this email as soon as you can.',
			'cta_label_default'  => 'View your account',
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => 'We look forward to seeing you.',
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
			'label'              => 'Photos Ready to Pick',
			'subject_default'    => 'Your gallery is ready to pick from: {{gallery_title}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Your gallery from <strong>{{session_name}}</strong> is ready, with {{gallery_media}}. Open it and heart the ones you love.',
			'data_rows_default'  => '',
			'next_steps_default' => 'When you have picked your favorites, press Submit selections so we can start editing them.',
			'cta_label_default'  => 'Pick your favorites',
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => 'Reply to this email if you have any questions.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'gallery_media', 'session_name', 'galleries_url', 'portal_url', 'support_url' ),
		),

		'gallery_delivered'    => array(
			'mode'               => 'photographer',
			'label'              => 'Gallery Delivered',
			'subject_default'    => 'Your photos are ready - {{gallery_title}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Great news! Your edited photos for <strong>{{gallery_title}}</strong> have been delivered and are ready to download.',
			'data_rows_default'  => '',
			'next_steps_default' => '',
			'cta_label_default'  => 'View your photos', // The button opens the gallery (galleries/client-email.php).
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => 'You can also order prints from the print shop. Reply to this email with any questions.',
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
	return array(
		'print_order_confirmation'     => array(
			'mode'               => 'photographer',
			'label'              => 'Print Order Confirmation',
			'subject_default'    => 'We received your print order {{print_order_number}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Thank you - we received your print order for <strong>{{gallery_title}}</strong>. We will keep you updated as it moves through fulfillment.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Order',
						'value' => '{{print_order_number}}',
					),
					array(
						'label' => 'Gallery',
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
					array(
						'label' => 'Paid',
						'value' => '{{amount_paid}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View print orders',
			'cta_url_default'    => '{{print_shop_url}}',
			'closing_default'    => 'Reply to this email if you have any questions.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'print_order_number', 'gallery_title', 'session_name', 'amount_paid', 'transaction_id', 'print_shop_url', 'portal_url', 'support_url' ),
		),

		'print_order_status_updated'   => array(
			'mode'               => 'photographer',
			'label'              => 'Print Order Status Updated',
			'subject_default'    => 'Update on your print order {{print_order_number}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'The fulfillment status for your print order <strong>{{print_order_number}}</strong> ({{gallery_title}}) has been updated.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Order',
						'value' => '{{print_order_number}}',
					),
					array(
						'label' => 'Gallery',
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => 'Previous status',
						'value' => '{{print_order_previous_status_label}}',
					),
					array(
						'label' => 'Current status',
						'value' => '{{print_order_status_label}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View print orders',
			'cta_url_default'    => '{{print_shop_url}}',
			'closing_default'    => 'Reply to this email if you need anything.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'print_order_number', 'gallery_title', 'session_name', 'print_order_status_label', 'print_order_previous_status_label', 'print_tracking_url', 'print_shop_url', 'portal_url', 'support_url' ),
		),

		'print_order_tracking_updated' => array(
			'mode'               => 'photographer',
			'label'              => 'Print Order Tracking Updated',
			'subject_default'    => 'Tracking link for {{print_order_number}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Tracking is available for your print order <strong>{{print_order_number}}</strong> ({{gallery_title}}).<br><br>{{print_tracking_url}}',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Order',
						'value' => '{{print_order_number}}',
					),
					array(
						'label' => 'Gallery',
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => 'Note',
						'value' => '{{print_tracking_note}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'Open tracking link',
			'cta_url_default'    => '{{print_tracking_url}}',
			'closing_default'    => 'You can open the link above without signing in. Reply to this email if you have questions.',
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
			'label'              => 'Session Reminder',
			'subject_default'    => 'Reminder: {{session_name}} is coming up!',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Just a friendly reminder that your session is coming up soon. We are looking forward to seeing you!',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
					array(
						'label' => 'Date',
						'value' => '{{session_date}}',
					),
					array(
						'label' => 'Time',
						'value' => '{{session_time}}',
					),
					array(
						'label' => 'Type',
						'value' => '{{session_type}}',
					),
				)
			),
			'next_steps_default' => 'Please make sure you have everything ready. If you need to reschedule, reach out as soon as possible.',
			'cta_label_default'  => 'View Your Session',
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => 'See you soon!',
			'merge_tags'         => array( 'site_name', 'client_name', 'session_name', 'session_date', 'session_time', 'session_type', 'account_url' ),
		),

		'session_status_change' => array(
			'mode'               => 'photographer',
			'label'              => 'Session Status Change',
			'subject_default'    => 'Update on your session: {{session_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Your session status has been updated.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
					array(
						'label' => 'Status',
						'value' => '{{status_label}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View Your Session',
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => 'Reply to this email if you have any questions.',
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
			'label'              => 'Document Signing Reminder',
			'subject_default'    => 'Reminder: Please sign {{document_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'We sent you a document to review and sign. Just a friendly reminder to take a look when you get a chance.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Document',
						'value' => '{{document_name}}',
					),
					array(
						'label' => 'For',
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => 'Click below to review and sign the document.',
			'cta_label_default'  => 'Sign Document',
			'cta_url_default'    => '{{document_url}}',
			'closing_default'    => 'If you have any questions, just reply to this email.',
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
			'label'              => 'Gallery Selection Reminder',
			'subject_default'    => 'Your gallery is ready for selections: {{gallery_title}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Your gallery has been ready for a few days. Don\'t forget to make your selections!',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Gallery',
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => 'Browse your photos and pick your favorites from the link below.',
			'cta_label_default'  => 'View Your Gallery',
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => 'Let us know if you need more time or have any questions.',
			'merge_tags'         => array( 'site_name', 'client_name', 'gallery_title', 'session_name', 'galleries_url' ),
		),

		'review_request'             => array(
			'mode'               => 'photographer',
			'label'              => 'Review Request',
			'subject_default'    => 'How was your experience with {{site_name}}?',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Thank you for trusting us with <strong>{{session_name}}</strong>. If you have a moment, we would love a review of your experience.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
					array(
						'label' => 'Gallery',
						'value' => '{{gallery_title}}',
					),
				)
			),
			'next_steps_default' => 'A short review helps other families find us and means a great deal to the studio.',
			'cta_label_default'  => 'Leave a review',
			'cta_url_default'    => '{{review_url}}',
			'closing_default'    => 'Thank you again. We hope to see you soon.',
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
			'label'              => 'Gallery Closing Reminder',
			'subject_default'    => 'Your gallery closes on {{expiry_date}}: {{gallery_title}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'A quick reminder that <strong>{{gallery_title}}</strong> closes on {{expiry_date}}. After that you won\'t be able to download your photos.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Gallery',
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => 'Open until',
						'value' => '{{expiry_date}}',
					),
				)
			),
			'next_steps_default' => 'Download the photos you want to keep before then. Need more time? Reply to this email.',
			'cta_label_default'  => 'Open your gallery',
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => 'Thank you for letting us photograph you.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'gallery_title', 'session_name', 'expiry_date', 'galleries_url', 'portal_url', 'support_url' ),
		),

		'gallery_access_extended' => array(
			'mode'               => 'photographer',
			'label'              => 'Gallery Access Extended',
			'subject_default'    => 'More time with your gallery: {{gallery_title}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Good news: you have more time with <strong>{{gallery_title}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Gallery',
						'value' => '{{gallery_title}}',
					),
					array(
						'label' => 'Open until',
						'value' => '{{expiry_date}}',
					),
				)
			),
			'next_steps_default' => 'Download your photos whenever you are ready.',
			'cta_label_default'  => 'Open your gallery',
			'cta_url_default'    => '{{galleries_url}}',
			'closing_default'    => 'Reply to this email if you have any questions.',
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
			'label'              => 'Questionnaire Sent',
			'subject_default'    => 'Please complete your questionnaire for {{session_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'We\'ve sent you a questionnaire for <strong>{{session_name}}</strong>. Please take a few minutes to fill it out - it helps us prepare everything for you.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => 'Click the button below to open and complete the questionnaire.',
			'cta_label_default'  => 'Open Questionnaire',
			'cta_url_default'    => '{{questionnaire_url}}',
			'closing_default'    => 'If you have any questions, reply to this email.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'questionnaire_url', 'portal_url' ),
		),

		'questionnaire_reminder' => array(
			'label'              => 'Questionnaire Reminder',
			'subject_default'    => 'Reminder: please complete your questionnaire for {{session_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Just a friendly reminder to complete the questionnaire for <strong>{{session_name}}</strong>. It only takes a few minutes and helps us prepare everything for you.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
				)
			),
			'next_steps_default' => 'Click the button below to open and complete the questionnaire.',
			'cta_label_default'  => 'Open Questionnaire',
			'cta_url_default'    => '{{questionnaire_url}}',
			'closing_default'    => 'If you have any questions, reply to this email.',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'session_name', 'questionnaire_url', 'portal_url' ),
		),
	);
}
