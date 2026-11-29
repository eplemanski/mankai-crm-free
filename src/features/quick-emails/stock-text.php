<?php
/**
 * The shipped quick-response templates follow the language of whoever reads them.
 *
 * A new site is given three templates (Thank You & Confirmation, Follow-Up Reminder, Session Info Request), stored in
 * English. A name or message that is still exactly the shipped English one reads as the shipped text of the language now
 * in force; one the studio changed is never touched, and nothing is written back (mankai_i18n_stock_text()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shipped templates: for each, a function whose body is the translatable name and one for the message.
 *
 * @return array<int,array{title:callable,body:callable}>
 */
function mankai_comm_quick_email_stock_set() {
	return array(
		array(
			'title' => static fn() => __( 'Thank You & Confirmation', 'mankai-crm' ),
			'body'  => static fn() => __( "Hi there!\n\nThank you for reaching out. I've received your message and will get back to you within 24-48 hours.\n\nIf you have anything else to add in the meantime, feel free to reply to this email.\n\nBest regards", 'mankai-crm' ),
		),
		array(
			'title' => static fn() => __( 'Follow-Up Reminder', 'mankai-crm' ),
			'body'  => static fn() => __( "Hi!\n\nI just wanted to follow up on my previous message. I want to make sure everything is going well and see if you have any questions.\n\nPlease let me know when you get a chance - happy to help!\n\nBest regards", 'mankai-crm' ),
		),
		array(
			'title' => static fn() => __( 'Session Info Request', 'mankai-crm' ),
			'body'  => static fn() => __( "Hi!\n\nThank you for your interest in booking a session. I'd love to learn more about what you're looking for!\n\nCould you share a few details:\n- Preferred date/time\n- Location preference\n- Number of people\n- Any specific style or ideas you have in mind\n\nLooking forward to hearing from you!\n\nBest regards", 'mankai-crm' ),
		),
	);
}

/**
 * One saved text read in the current language when it is still a shipped one.
 *
 * @param mixed  $saved The saved name or message.
 * @param string $field title or body.
 * @return mixed
 */
function mankai_comm_quick_email_follow_text( $saved, $field ) {
	foreach ( mankai_comm_quick_email_stock_set() as $stock ) {
		$read = mankai_i18n_stock_text( $saved, $stock[ $field ] );
		if ( $read !== $saved ) {
			return $read;
		}
	}
	return $saved;
}

/**
 * Saved templates with the shipped names and messages the studio never changed read in the current language.
 *
 * For showing only: a save or delete reads the stored list itself (mankai_comm_quick_emails_all()).
 *
 * @param array<int,array<string,mixed>> $emails The saved templates.
 * @return array<int,array<string,mixed>>
 */
function mankai_comm_quick_emails_follow_stock( array $emails ) {
	foreach ( $emails as $i => $qe ) {
		if ( ! is_array( $qe ) ) {
			continue;
		}
		foreach ( array( 'title', 'body' ) as $field ) {
			if ( isset( $qe[ $field ] ) ) {
				$emails[ $i ][ $field ] = mankai_comm_quick_email_follow_text( $qe[ $field ], $field );
			}
		}
	}
	return $emails;
}
