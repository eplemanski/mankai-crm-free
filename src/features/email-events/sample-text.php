<?php
/**
 * The sample words and dates an email preview or a test send shows in place of a real client's.
 *
 * A studio previews an email in the language its clients read, so the sample names, session titles, statuses,
 * messages and dates are translatable like the rest of the email, and the dates are written the way a client's
 * language writes them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A fixed sample day as the client's language writes it (the wall clock counts as UTC).
 *
 * @param string $day  The day as YYYY-MM-DD.
 * @param string $kind Kind of date (mankai_portal_client_date_format()).
 * @param string $time Time of day as HH:MM.
 * @return string
 */
function mankai_portal_email_events_sample_day( $day, $kind = 'long', $time = '12:00' ) {
	return mankai_portal_client_date_wall( $kind, (int) strtotime( $day . ' ' . $time . ':00 UTC' ) );
}

/**
 * The sample name of a person in the tags that hold one.
 *
 * @return string
 */
function mankai_portal_email_events_sample_person() {
	/* translators: A typical full name in your language, shown as the sample client in an email preview. */
	return __( 'John Doe', 'mankai-crm' );
}

/**
 * The sample name of a studio team member in the tags that hold one.
 *
 * @return string
 */
function mankai_portal_email_events_sample_staff_person() {
	/* translators: A typical full name in your language, shown as the sample studio team member in an email preview. */
	return __( 'Alex Morgan', 'mankai-crm' );
}

/**
 * Sample names, titles and statuses for the preview merge tags.
 *
 * @return array<string,string>
 */
function mankai_portal_email_events_sample_titles() {
	/* translators: A typical session title in your language, shown as the sample session in an email preview. */
	$session = __( 'Spring Family Session', 'mankai-crm' );
	return array(
		'client_name'                       => mankai_portal_email_events_sample_person(),
		'signer_name'                       => mankai_portal_email_events_sample_person(),
		'buyer_name'                        => mankai_portal_email_events_sample_person(),
		'contact_name'                      => mankai_portal_email_events_sample_person(),
		'user_name'                         => mankai_portal_email_events_sample_staff_person(),
		'sender_name'                       => mankai_portal_email_events_sample_staff_person(),
		/* translators: A type of photo session, shown as the sample session type in an email preview. */
		'session_type'                      => __( 'Senior Portraits', 'mankai-crm' ),
		/* translators: A kind of document, shown as the sample document type in an email preview. */
		'document_type'                     => __( 'Contract', 'mankai-crm' ),
		/* translators: The title of a sample project update, in an email preview. */
		'update_title'                      => __( 'Update', 'mankai-crm' ),
		'amount_paid'                       => '$250.00',
		'transaction_id'                    => 'ch_3P8K2LQ9X',
		'project_name'                      => $session,
		'session_name'                      => $session,
		/* translators: The status of a project that is under way, in an email preview. */
		'status_label'                      => __( 'In progress', 'mankai-crm' ),
		/* translators: The name of a sample contract, in an email preview. */
		'document_name'                     => __( 'Work Contract', 'mankai-crm' ),
		/* translators: The status of a sample document waiting for the client's signature, in an email preview. */
		'document_status'                   => __( 'Needs Signature', 'mankai-crm' ),
		/* translators: The title of a sample task the client is asked to do, in an email preview. */
		'action_item_title'                 => __( 'Upload branding assets', 'mankai-crm' ),
		/* translators: The title of a sample photo gallery, in an email preview. */
		'gallery_title'                     => __( 'Sample Gallery', 'mankai-crm' ),
		/* translators: The title of a sample quote, in an email preview. */
		'quote_title'                       => __( 'Full-Day Wedding Coverage', 'mankai-crm' ),
		/* translators: The title of a sample action card in a conversation, in an email preview. */
		'card_title'                        => __( 'Approve the quote', 'mankai-crm' ),
		/* translators: The status of a print order that has been sent to the client, in an email preview. */
		'print_order_status_label'          => __( 'Shipped', 'mankai-crm' ),
		/* translators: The status a print order had before it was sent to the client, in an email preview. */
		'print_order_previous_status_label' => __( 'Processing', 'mankai-crm' ),
	);
}

/**
 * Sample sentences for the preview merge tags.
 *
 * @return array<string,string>
 */
function mankai_portal_email_events_sample_sentences() {
	return array(
		'update_summary'            => __( 'Your update has been posted.', 'mankai-crm' ),
		'action_item_description'   => '<p>' . __( 'Please upload your logo files and brand guidelines.', 'mankai-crm' ) . '</p>',
		'action_item_reopen_reason' => __( 'We need one more approval on the revised mockups before we can close this out.', 'mankai-crm' ),
		'decline_message'           => __( 'Thank you for this. We have decided to go with a smaller package.', 'mankai-crm' ),
		'appointment_notes'         => __( 'Please arrive 10 minutes early.', 'mankai-crm' ),
		'appointment_duration'      => mankai_portal_duration_words( 60 ),
		/* translators: %s: a sample carrier tracking reference. */
		'print_tracking_note'       => sprintf( __( 'Carrier reference: %s', 'mankai-crm' ), '1Z999' ),
		'message'                   => __( 'Hi - we are getting married next June and would love a quote for full-day coverage.', 'mankai-crm' ) . "\n\n" . __( 'Thanks!', 'mankai-crm' ),
		/* translators: %s: retainer amount such as $50.00. */
		'payment_to_collect'        => sprintf( __( 'Not collected: the %s retainer. No payment processor is connected, so nothing was charged at booking. Collect it from the client and record the payment on the session.', 'mankai-crm' ), '$50.00' ),
	);
}

/**
 * Sample dates for the preview merge tags, written the way the client's language writes them.
 *
 * @return array<string,string>
 */
function mankai_portal_email_events_sample_dates() {
	return array(
		'due_date'              => mankai_portal_email_events_sample_day( '2026-03-20', 'long_fixed' ),
		'action_item_due'       => '<p><strong>' . __( 'Due:', 'mankai-crm' ) . '</strong> ' . mankai_portal_email_events_sample_day( '2026-03-25', 'long_fixed' ) . '</p>',
		'session_time'          => mankai_portal_email_events_sample_day( '2026-03-20', 'time_fixed', '14:00' ),
		'previous_session_time' => mankai_portal_email_events_sample_day( '2026-03-20', 'time_fixed', '10:00' ),
		'appointment_time'      => mankai_portal_email_events_sample_day( '2026-03-20', 'time_fixed', '10:00' ),
	);
}

/**
 * The sample words, names and dates of an email preview or test send.
 *
 * @param string $event_key Template being sent, for the few samples that differ by email.
 * @return array<string,string> Sample text keyed by merge tag.
 */
function mankai_portal_email_events_sample_text( $event_key = '' ) {
	$text = array_merge(
		mankai_portal_email_events_sample_titles(),
		mankai_portal_email_events_sample_sentences(),
		mankai_portal_email_events_sample_dates()
	);
	// The gift card email prints {{message}} as the buyer's note to the recipient.
	if ( 'gift_card_purchased' === $event_key ) {
		/* translators: A sample note a buyer writes to the person receiving a gift card, in an email preview. */
		$text['message'] = __( 'Happy birthday, Sam! Enjoy a family session on us. Love, Mom and Dad', 'mankai-crm' );
	}
	return $text;
}

/**
 * The sample message a conversation email preview shows: who wrote it, when, and the file it carried.
 *
 * @return array{sender:string,timestamp:string,attachment:string}
 */
function mankai_portal_email_events_sample_conversation_message() {
	/* translators: A typical full name in your language, shown as the sender of the sample chat message in an email preview. */
	$sender = __( 'Avery Chen', 'mankai-crm' );
	/* translators: A sample file name for a PDF the studio attached to a chat message, in an email preview. */
	$file = __( 'session-guide.pdf', 'mankai-crm' );
	return array(
		'sender'     => $sender,
		'timestamp'  => mankai_portal_email_events_sample_day( '2026-03-14', 'long_fixed' ),
		/* translators: 1: attachment file name, 2: its size such as 240 KB. */
		'attachment' => sprintf( _x( '%1$s · %2$s', 'attachment file name and its size', 'mankai-crm' ), $file, size_format( 240 * KB_IN_BYTES ) ),
	);
}
