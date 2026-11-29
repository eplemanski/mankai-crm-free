<?php
/**
 * The events free Mankai fires (events.php fires them; boot.php names the hooks they come from).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Free Mankai's events: name => definition (mankai_register_event()).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_core_events() {
	$rows   = mankai_api_core_event_rows();
	$events = array();
	foreach ( $rows as $name => $row ) {
		$fields = array();
		foreach ( $row[3] as $field => $kind ) {
			$fields[ $field ] = mankai_api_event_field( $kind );
		}
		$events[ $name ] = array(
			'label'       => $row[0],
			'description' => $row[1],
			'scope'       => $row[2],
			'fields'      => $fields,
			'since'       => $row[4] ?? '1.0',
		);
	}
	return $events;
}

/**
 * Free Mankai's events as rows: name => [ label, description, scope, fields (name => kind), since ('1.0' when left
 * out) ].
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>,4?:string}>
 */
function mankai_api_core_event_rows() {
	return array_merge( mankai_api_core_event_rows_sessions(), mankai_api_core_event_rows_money(), mankai_api_core_event_rows_galleries(), mankai_api_core_event_rows_people(), mankai_api_core_event_rows_contacts() );
}

/**
 * Session events.
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>}>
 */
function mankai_api_core_event_rows_sessions() {
	return array(
		'session.created'         => array(
			__( 'Session created', 'mankai-crm' ),
			__( 'Staff made a session, from the calendar, a quote or a session screen. `source` says where.', 'mankai-crm' ),
			'sessions.read',
			array(
				'session_id' => 'id',
				'source'     => 'text',
			),
		),
		'session.booked'          => array(
			__( 'Session booked', 'mankai-crm' ),
			__( 'A client booked a session through the booking page.', 'mankai-crm' ),
			'sessions.read',
			array(
				'session_id' => 'id',
				'client_id'  => 'id',
			),
		),
		'session.rescheduled'     => array(
			__( 'Session moved', 'mankai-crm' ),
			__( 'A session moved to another date or time. Dates are the studio\'s own (Y-m-d), times as stored (H:i). `by` is staff or client.', 'mankai-crm' ),
			'sessions.read',
			array(
				'session_id' => 'id',
				'from_date'  => 'date',
				'from_time'  => 'date',
				'to_date'    => 'date',
				'to_time'    => 'date',
				'by'         => 'text',
			),
		),
		'session.status-changed'  => array(
			__( 'Session status changed', 'mankai-crm' ),
			__( 'A session\'s status changed (cancelled, completed, no-show and the studio\'s own). `status` is the new status\'s key.', 'mankai-crm' ),
			'sessions.read',
			array(
				'session_id' => 'id',
				'status'     => 'text',
			),
		),
		'quote.sent'              => array( __( 'Quote sent', 'mankai-crm' ), __( 'A quote was sent to a client.', 'mankai-crm' ), 'money.read', array( 'quote_id' => 'id' ) ),
		'quote.approved'          => array(
			__( 'Quote approved', 'mankai-crm' ),
			__( 'A client approved a quote. `session_id` is the session it became, when it became one.', 'mankai-crm' ),
			'money.read',
			array(
				'quote_id'   => 'id',
				'session_id' => 'id',
			),
		),
		'quote.declined'          => array( __( 'Quote declined', 'mankai-crm' ), __( 'A client declined a quote. Their reason is not in the event: read the quote.', 'mankai-crm' ), 'money.read', array( 'quote_id' => 'id' ) ),
		'quote.changes-requested' => array( __( 'Quote changes asked for', 'mankai-crm' ), __( 'A client asked for changes to a quote. Their message is not in the event: read the quote.', 'mankai-crm' ), 'money.read', array( 'quote_id' => 'id' ) ),
		'contract.sent'           => array(
			__( 'Contract sent', 'mankai-crm' ),
			__( 'A document to sign was sent for a session.', 'mankai-crm' ),
			'forms.read',
			array(
				'document_id' => 'text',
				'session_id'  => 'id',
			),
		),
		'contract.signed'         => array(
			__( 'Contract signed', 'mankai-crm' ),
			__( 'A client signed a document.', 'mankai-crm' ),
			'forms.read',
			array(
				'document_id' => 'text',
				'session_id'  => 'id',
				'client_id'   => 'id',
			),
		),
	);
}

/**
 * Money events.
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>}>
 */
function mankai_api_core_event_rows_money() {
	return array(
		'payment.received'   => array(
			__( 'Payment received', 'mankai-crm' ),
			__( 'A payment was recorded, online or by staff. Read it with payments.get for the amount.', 'mankai-crm' ),
			'money.read',
			array(
				'payment_id' => 'id',
				'session_id' => 'id',
				'client_id'  => 'id',
			),
		),
		'payment.refunded'   => array(
			__( 'Payment refunded', 'mankai-crm' ),
			__( 'A payment was refunded through Stripe or PayPal. `amount` is in the studio\'s currency.', 'mankai-crm' ),
			'money.read',
			array(
				'payment_id' => 'id',
				'session_id' => 'id',
				'amount'     => 'number',
				'gateway'    => 'text',
			),
		),
		'invoice.overdue'    => array(
			__( 'Invoice overdue', 'mankai-crm' ),
			__( 'A session\'s balance is due now or late. `stage` is now, or late_N for N days late.', 'mankai-crm' ),
			'money.read',
			array(
				'session_id' => 'id',
				'stage'      => 'text',
			),
		),
		'print-order.placed' => array(
			__( 'Print order placed', 'mankai-crm' ),
			__( 'A client ordered prints from a gallery.', 'mankai-crm' ),
			'galleries.read',
			array(
				'payment_id' => 'id',
				'gallery_id' => 'id',
				'client_id'  => 'id',
			),
		),
	);
}

/**
 * Gallery events.
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>}>
 */
function mankai_api_core_event_rows_galleries() {
	return array(
		'gallery.created'             => array( __( 'Gallery created', 'mankai-crm' ), __( 'Staff made a gallery.', 'mankai-crm' ), 'galleries.read', array( 'gallery_id' => 'id' ) ),
		'gallery.published'           => array( __( 'Gallery published', 'mankai-crm' ), __( 'A gallery was published, so its client can open it.', 'mankai-crm' ), 'galleries.read', array( 'gallery_id' => 'id' ) ),
		'gallery.delivered'           => array(
			__( 'Gallery delivered', 'mankai-crm' ),
			__( 'A gallery was delivered to its client.', 'mankai-crm' ),
			'galleries.read',
			array(
				'gallery_id' => 'id',
				'session_id' => 'id',
				'client_id'  => 'id',
			),
		),
		'gallery.viewed'              => array(
			__( 'Gallery viewed', 'mankai-crm' ),
			__( 'Someone opened a gallery. `viewer_id` is 0 for a visitor who is not signed in.', 'mankai-crm' ),
			'galleries.read',
			array(
				'gallery_id' => 'id',
				'viewer_id'  => 'id',
			),
		),
		'gallery.favorites-submitted' => array(
			__( 'Favorites sent', 'mankai-crm' ),
			__( 'A client sent their favorite photos from a gallery.', 'mankai-crm' ),
			'galleries.read',
			array(
				'gallery_id' => 'id',
				'client_id'  => 'id',
			),
		),
		'gallery.expiring'            => array(
			__( 'Gallery expiring', 'mankai-crm' ),
			__( 'A gallery closes soon. `expires` is its closing date, `days_left` the days until then.', 'mankai-crm' ),
			'galleries.read',
			array(
				'gallery_id' => 'id',
				'expires'    => 'date',
				'days_left'  => 'integer',
			),
		),
	);
}

/**
 * Lead, form and message events.
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>}>
 */
function mankai_api_core_event_rows_people() {
	return array(
		'lead.created'     => array( __( 'Lead created', 'mankai-crm' ), __( 'Someone sent an inquiry, or staff added a lead.', 'mankai-crm' ), 'clients.read', array( 'lead_id' => 'id' ) ),
		'lead.converted'   => array(
			__( 'Lead converted', 'mankai-crm' ),
			__( 'A lead became a client with a session.', 'mankai-crm' ),
			'clients.read',
			array(
				'lead_id'    => 'id',
				'session_id' => 'id',
			),
		),
		'form.completed'   => array(
			__( 'Questionnaire completed', 'mankai-crm' ),
			__( 'A client finished a questionnaire. Their answers are not in the event: read the questionnaire.', 'mankai-crm' ),
			'forms.read',
			array(
				'questionnaire_id' => 'id',
				'client_id'        => 'id',
			),
		),
		'message.received' => array(
			__( 'Message received', 'mankai-crm' ),
			__( 'A client sent a message in Messages. The text is not in the event: read the conversation. `client_id` and `lead_id` (since 1.1) are the account and the lead of the person who wrote, 0 when Mankai does not know one (a website visitor nobody identified). `identity_proven` (added in Mankai 1.2.0) is false when the writer was only named by an address someone typed in a form or chat: the lead may not be the person who wrote.', 'mankai-crm' ),
			'messages.read',
			array(
				'conversation_id' => 'id',
				'message_id'      => 'id',
				'client_id'       => 'id',
				'lead_id'         => 'id',
				'identity_proven' => 'boolean',
			),
		),
	);
}

/**
 * Events added in 1.1: clients made, inquiries and their stages, quotes looked at or run out, unpaid bookings, and
 * what happens to the studio's email (unsubscribes, bounces, complaints).
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>,4:string}>
 */
function mankai_api_core_event_rows_contacts() {
	$rows = array_merge( mankai_api_core_event_rows_inquiries(), mankai_api_core_event_rows_email() );
	foreach ( $rows as $name => $row ) {
		$rows[ $name ][4] = '1.1';
	}
	return $rows;
}

/**
 * Client, inquiry, quote and booking events (1.1).
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>}>
 */
function mankai_api_core_event_rows_inquiries() {
	return array(
		'client.created'         => array(
			__( 'Client account made', 'mankai-crm' ),
			__( 'Mankai made a client account. `source` says where: staff, booking, import, quote, lead or claim (a booking\'s held account claimed by its owner). `lead_id` is the lead it came from, 0 when none.', 'mankai-crm' ),
			'clients.read',
			array(
				'client_id' => 'id',
				'lead_id'   => 'id',
				'source'    => 'text',
			),
		),
		'quote.viewed'           => array( __( 'Quote viewed', 'mankai-crm' ), __( 'A client opened a quote for the first time.', 'mankai-crm' ), 'money.read', array( 'quote_id' => 'id' ) ),
		'quote.expired'          => array(
			__( 'Quote expired', 'mankai-crm' ),
			__( 'A sent quote\'s last valid day passed with no answer. Once per quote; nothing about the quote changes.', 'mankai-crm' ),
			'money.read',
			array(
				'quote_id'  => 'id',
				'lead_id'   => 'id',
				'client_id' => 'id',
			),
		),
		'contact-form.submitted' => array(
			__( 'Contact form sent', 'mankai-crm' ),
			__( 'Someone sent the contact form: a new inquiry, or another message from an address the studio knows (lead.created fires only for a new lead). `form` is the form\'s kind. The message is not in the event: read the lead.', 'mankai-crm' ),
			'clients.read',
			array(
				'lead_id' => 'id',
				'form'    => 'text',
			),
		),
		'intake.submitted'       => array(
			__( 'Inquiry form sent', 'mankai-crm' ),
			__( 'Someone sent a booking form that takes inquiries. Their answers are not in the event: read the lead.', 'mankai-crm' ),
			'forms.read',
			array(
				'lead_id'   => 'id',
				'client_id' => 'id',
			),
		),
		'booking.abandoned'      => array(
			__( 'Booking left unpaid', 'mankai-crm' ),
			__( 'Someone reached Pay on the booking page and never paid. Once per checkout. `session_type` is the service\'s key, `started_at` when they reached Pay (UTC). Read the rest with bookings.abandoned-get for 14 days.', 'mankai-crm' ),
			'sessions.read',
			array(
				'checkout_id'  => 'text',
				'client_id'    => 'id',
				'session_type' => 'text',
				'started_at'   => 'date',
			),
		),
		'lead.status-changed'    => array(
			__( 'Lead status changed', 'mankai-crm' ),
			__( 'A lead moved to another stage. `from` and `to` are status keys (new, contacted, qualified, quoted, converted, archived); `by` is staff, client or system.', 'mankai-crm' ),
			'clients.read',
			array(
				'lead_id' => 'id',
				'from'    => 'text',
				'to'      => 'text',
				'by'      => 'text',
			),
		),
	);
}

/**
 * What happens to the studio's email (1.1): unsubscribes, bounces, complaints. src/features/consent/ fires them when it
 * stops an address (mankai_suppression_add()).
 *
 * @return array<string,array{0:string,1:string,2:string,3:array<string,string>}>
 */
function mankai_api_core_event_rows_email() {
	$hash = __( '`email_hash` names the person when no id does (a sign-up, an address two leads share) without the address, which is never in the event: the sha256 of the lower-cased, trimmed address (64 hex characters), the email_hash of the consent log and the suppression list. contacts.list keys a subscriber by `s` and its first 12 characters.', 'mankai-crm' );
	return array(
		'client.unsubscribed' => array(
			__( 'Unsubscribed', 'mankai-crm' ),
			__( 'Someone stopped the studio\'s marketing email (or, for `stream` all, every email): an unsubscribe link, a spam complaint, staff or an app. `source` says how. `client_id` and `lead_id` are 0 when the address is neither.', 'mankai-crm' ) . ' ' . $hash,
			'clients.read',
			array(
				'client_id'  => 'id',
				'lead_id'    => 'id',
				'email_hash' => 'text',
				'stream'     => 'text',
				'source'     => 'text',
			),
		),
		'email.bounced'       => array(
			__( 'Email bounced', 'mankai-crm' ),
			__( 'An email to this person bounced. A hard bounce stops every email to the address. `kind` is hard or soft, `source` who said so.', 'mankai-crm' ) . ' ' . $hash,
			'clients.read',
			array(
				'client_id'  => 'id',
				'lead_id'    => 'id',
				'email_hash' => 'text',
				'kind'       => 'text',
				'source'     => 'text',
			),
		),
		'email.complained'    => array(
			__( 'Marked as spam', 'mankai-crm' ),
			__( 'Someone marked the studio\'s email as spam, which stops marketing email to them. `source` says who reported it.', 'mankai-crm' ) . ' ' . $hash,
			'clients.read',
			array(
				'client_id'  => 'id',
				'lead_id'    => 'id',
				'email_hash' => 'text',
				'source'     => 'text',
			),
		),
	);
}
