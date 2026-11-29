<?php
/**
 * Stock email text that changed after studios saved their email settings.
 *
 * Saving the email settings stores every email's fields, and a saved field wins over the stock one,
 * so a change to a stock template never reached a studio that had saved once. A saved subject,
 * message, sign-off or set of detail rows that is still exactly the old stock text gets the current
 * stock text, once. Text a studio changed stays as it is.
 *
 * 2026-10: the booking emails say "booking": session type names usually end in "Session", so the
 * stock wording read "Your Senior Portrait Session session has been canceled"
 * (definitions-sessions.php). The gift card email shows the buyer's own note, which was asked for at
 * checkout and kept with the card, and never reached the person it was for (definitions-money.php).
 * The WordPress account emails no longer end "Questions? {{support_email}}" right above a footer
 * that says "Questions? Reply to this email." and shows the same address (mankai-crm-email-events.php).
 * 2026-11: the quote email no longer says "Please review the attached quote.", since it goes out
 * without the PDF when the server can't make one (definitions-money.php). The studio's New booking
 * email gains a Payment row for a booking that took no payment (definitions-studio-activity.php). The
 * contract reminder no longer says the document was sent "a few days ago": a staff reminder can go out
 * minutes after it (definitions-sessions.php). The booking confirmation no longer ends "If you have
 * questions, reply to this email." above a footer that says "Questions? Reply to this email.", and gains
 * Amount due and Due by rows for a booking that still owes something (definitions-sessions.php). The
 * delivered email's button says "View your photos": it opens the gallery now (galleries/client-email.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/stock-text.php';

/**
 * The stock text the emails replaced: settings option => event => saved field => old text (detail
 * rows as their rows).
 *
 * @return array<string, array<string, array<string, string|array<int, array<string, string>>>>>
 */
function mankai_portal_email_events_replaced_stock_text() {
	return array(
		'mankai_portal_email_events_config'    => array(
			'booking_confirmed'       => array(
				'body_text'    => 'Thank you! Your <strong>{{session_type}}</strong> session booking has been confirmed.',
				'closing_text' => 'If you have questions, reply to this email.',
				'data_rows'    => array(
					array(
						'label' => 'Session',
						'value' => '{{session_name}}',
					),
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
				),
			),
			'booking_canceled'        => array(
				'subject'   => 'Your {{session_type}} session has been canceled',
				'body_text' => 'Your <strong>{{session_type}}</strong> session has been canceled.',
			),
			'booking_rescheduled'     => array(
				'subject'   => 'Your {{session_type}} session has a new date',
				'body_text' => 'Your <strong>{{session_type}}</strong> session has been moved to a new date and time.',
			),
			// Stock subjects lost their em dashes.
			'document_signed'         => array(
				'subject' => 'Thank you for signing — {{document_name}}',
			),
			// 2026-11: the delivered email's button opens the gallery itself, not the Deliverables page.
			'gallery_delivered'       => array(
				'subject'   => 'Your photos are ready — {{gallery_title}}',
				'cta_label' => 'View deliverables',
			),
			// 2026-11: the quote goes out without its PDF when the server can't make one.
			'quote_sent'              => array(
				'next_steps' => 'Please review the attached quote. To approve or request changes, log in to your account and visit the link below.',
			),
			'document_sign_reminder'  => array(
				'body_text' => 'We sent you a document to review and sign a few days ago. Just a friendly reminder to take a look when you get a chance.',
			),
			'gift_card_purchased'     => array(
				'data_rows' => array(
					array(
						'label' => 'Gift card code',
						'value' => '{{gc_code}}',
					),
					array(
						'label' => 'Value',
						'value' => '{{gc_value}}',
					),
				),
			),
			// 2026-11: the studio's New booking email names the retainer a booking could not charge because no payment
			// processor is connected (a Payment row, left out for every other booking).
			'booking_studio_received' => array(
				'data_rows' => array(
					array(
						'label' => 'Client',
						'value' => '{{client_name}}',
					),
					array(
						'label' => 'Email',
						'value' => '{{client_email}}',
					),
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
				),
			),
		) + mankai_portal_email_events_conversation_replaced_stock_text(),
		'mankai_portal_wp_email_events_config' => mankai_portal_wp_email_events_replaced_stock_text(),
	);
}

/**
 * The WordPress account emails' replaced stock text (the sign-offs that repeated the footer's question line).
 *
 * @return array<string, array<string, string>> Event => saved field => old text.
 */
function mankai_portal_wp_email_events_replaced_stock_text() {
	return array(
		'wp_new_user_notification_email_admin' => array( 'closing_text' => 'Questions? {{support_email}}' ),
		'wp_new_user_notification_email'       => array( 'closing_text' => 'If you did not expect this email, please contact us right away. Questions? {{support_email}}' ),
		'wp_retrieve_password'                 => array( 'closing_text' => 'If you did not request this, you can safely ignore this email. Questions? {{support_email}}' ),
		'wp_password_change_email'             => array( 'closing_text' => 'If you did not make this change, reset your password immediately. Questions? {{support_email}}' ),
		'wp_email_change_email'                => array( 'closing_text' => 'If you did not make this change, please contact us immediately. Questions? {{support_email}}' ),
	);
}

/**
 * The conversation emails' replaced stock text: the rating request's first, shorter sentence, and the chat's confirm email from
 * when it carried a link. The chat's code is typed into the chat now, so the email has no button.
 *
 * @return array<string, array<string, string>> Event => saved field => old text.
 */
function mankai_portal_email_events_conversation_replaced_stock_text() {
	return array(
		'conversation_identify_verify' => array(
			'body_text'  => 'Thanks for reaching out to <strong>{{site_name}}</strong>. Confirm this email address and we will bring your conversation with you, so you can pick it up any time.',
			'next_steps' => 'If you did not start this conversation, you can ignore this email and nothing will happen.',
			'cta_label'  => 'Confirm and open conversation',
			'cta_url'    => '{{conversation_verify_url}}',
		),
		// The real rating email always links to the rating page; the saved empty link only left the
		// preview and test sends without a button.
		'conversation_csat_request'    => array(
			'body_text' => 'Thanks for talking with us. How did we do?',
			'cta_url'   => '',
		),
	);
}

/**
 * Give saved text that is still the replaced stock text the current stock text, once.
 *
 * @return void
 */
function mankai_portal_email_events_upgrade_saved_stock_text() {
	// Raise the version when the table above gains text: the whole table runs again, and text already
	// brought up to date no longer matches its old stock text.
	$done    = 'mankai_portal_email_stock_text_version';
	$version = 9;
	if ( (int) get_option( $done, 0 ) >= $version ) {
		return;
	}
	$stock = array(
		'subject'      => 'subject_default',
		'body_text'    => 'body_default',
		'data_rows'    => 'data_rows_default',
		'next_steps'   => 'next_steps_default',
		'closing_text' => 'closing_default',
		'cta_label'    => 'cta_label_default',
		'cta_url'      => 'cta_url_default',
	);
	foreach ( mankai_portal_email_events_replaced_stock_text() as $opt => $events ) {
		$saved = get_option( $opt, array() );
		if ( ! is_array( $saved ) || ! is_array( $saved['events'] ?? null ) ) {
			continue;
		}
		// The stored text is the source's English: a language other than English reads it back as its own stock text (stock-text.php).
		$build   = static function () use ( $opt ) {
			return 'mankai_portal_wp_email_events_config' === $opt ? mankai_portal_wp_email_events_get_event_definitions() : mankai_portal_email_events_get_event_definitions();
		};
		$defs    = function_exists( 'mankai_i18n_in_english' ) ? mankai_i18n_in_english( $build ) : $build();
		$changed = false;
		foreach ( $events as $key => $fields ) {
			if ( ! isset( $defs[ $key ] ) ) {
				continue;
			}
			foreach ( $fields as $field => $old ) {
				$now = (string) ( $defs[ $key ][ $stock[ $field ] ] ?? '' );
				$was = $saved['events'][ $key ][ $field ] ?? null;
				// Detail rows are saved as JSON: compare the rows, not the spelling.
				$same = 'data_rows' === $field ? ( is_string( $was ) && json_decode( $was, true ) === $old ) : $was === $old;
				// An emptied sign-off is a real change; an emptied subject or message is not.
				if ( $same && ( '' !== $now || 'closing_text' === $field ) ) {
					$saved['events'][ $key ][ $field ] = $now;
					$changed                           = true;
				}
			}
		}
		if ( $changed ) {
			update_option( $opt, $saved );
		}
	}
	update_option( $done, $version );
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'mankai_portal_email_events_upgrade_saved_stock_text', 99 );
}
