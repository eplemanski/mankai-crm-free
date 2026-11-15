<?php
/**
 * Communication Hub - Quick responses (saved email templates).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MANKAI_COMM_QE_OPTION', 'mankai_comm_quick_emails' );

/**
 * Saves the default quick-response templates when none are stored yet.
 *
 * @return void
 */
function mankai_comm_install_default_quick_emails() {
	$existing = get_option( MANKAI_COMM_QE_OPTION, null );
	if ( null !== $existing ) {
		return;
	}

	$defaults = array(
		array(
			'id'    => 'qe_' . wp_generate_password( 8, false ),
			'title' => __( 'Thank You & Confirmation', 'mankai-crm' ),
			'body'  => __( "Hi there!\n\nThank you for reaching out. I've received your message and will get back to you within 24-48 hours.\n\nIf you have anything else to add in the meantime, feel free to reply to this email.\n\nBest regards", 'mankai-crm' ),
		),
		array(
			'id'    => 'qe_' . wp_generate_password( 8, false ),
			'title' => __( 'Follow-Up Reminder', 'mankai-crm' ),
			'body'  => __( "Hi!\n\nI just wanted to follow up on my previous message. I want to make sure everything is going well and see if you have any questions.\n\nPlease let me know when you get a chance - happy to help!\n\nBest regards", 'mankai-crm' ),
		),
		array(
			'id'    => 'qe_' . wp_generate_password( 8, false ),
			'title' => __( 'Session Info Request', 'mankai-crm' ),
			'body'  => __( "Hi!\n\nThank you for your interest in booking a session. I'd love to learn more about what you're looking for!\n\nCould you share a few details:\n- Preferred date/time\n- Location preference\n- Number of people\n- Any specific style or ideas you have in mind\n\nLooking forward to hearing from you!\n\nBest regards", 'mankai-crm' ),
		),
	);

	update_option( MANKAI_COMM_QE_OPTION, $defaults, false );
}

/**
 * The saved templates.
 *
 * @return array<int,array<string,mixed>> Each { id, title, body }; none when the option is missing or malformed.
 */
function mankai_comm_quick_emails_all() {
	$emails = get_option( MANKAI_COMM_QE_OPTION, array() );
	return is_array( $emails ) ? array_values( array_filter( $emails, 'is_array' ) ) : array();
}

/**
 * The templates whose name or message holds some words (case-insensitive); all of them for no words.
 *
 * @param array<int,array<string,mixed>> $emails The templates.
 * @param string                         $search The words.
 * @return array<int,array<string,mixed>>
 */
function mankai_comm_quick_emails_found( array $emails, $search ) {
	$needle = strtolower( (string) $search );
	if ( '' === $needle ) {
		return $emails;
	}
	return array_values(
		array_filter(
			$emails,
			static function ( $qe ) use ( $needle ) {
				return false !== strpos( strtolower( (string) ( $qe['title'] ?? '' ) . ' ' . (string) ( $qe['body'] ?? '' ) ), $needle );
			}
		)
	);
}

/**
 * One page of the templates, as mankai_ap_paginate_items() cuts a list (the page number is clamped to the last page).
 *
 * @param array<int,array<string,mixed>> $emails   The templates to page.
 * @param int                            $paged    The page asked for.
 * @param int                            $per_page Rows per page.
 * @return array{items:array<int,array<string,mixed>>,paged:int,per_page:int,total:int,max_pages:int,page_arg:string}
 */
function mankai_comm_quick_emails_page( array $emails, $paged, $per_page = 20 ) {
	$total     = count( $emails );
	$per_page  = max( 1, (int) $per_page );
	$max_pages = max( 1, (int) ceil( $total / $per_page ) );
	$paged     = min( max( 1, (int) $paged ), $max_pages );
	return array(
		'items'     => array_slice( $emails, ( $paged - 1 ) * $per_page, $per_page ),
		'paged'     => $paged,
		'per_page'  => $per_page,
		'total'     => $total,
		'max_pages' => $max_pages,
		'page_arg'  => 'cp_qe_page',
	);
}

/**
 * The words of a template's message the Preview column shows.
 *
 * @param string $body The message.
 * @return string
 */
function mankai_comm_quick_email_preview( $body ) {
	return wp_trim_words( (string) $body, 28, '…' );
}

/**
 * Saves a template: adds it, or changes the one with the given id. The page's save handler and the app's save
 * both call this, so the rules are one.
 *
 * @param string $title   The name.
 * @param string $body    The message.
 * @param string $edit_id The id of the template to change; '' to add one.
 * @return array{status:string,id:string} The status is added, saved, invalid (a name or message is empty) or
 *                                       not_found (no template has that id); the id is the template's.
 */
function mankai_comm_quick_email_save( $title, $body, $edit_id = '' ) {
	$title   = sanitize_text_field( (string) $title );
	$body    = sanitize_textarea_field( (string) $body );
	$edit_id = (string) $edit_id;
	if ( '' === $title || '' === $body ) {
		return array(
			'status' => 'invalid',
			'id'     => $edit_id,
		);
	}
	$emails = mankai_comm_quick_emails_all();
	if ( '' === $edit_id ) {
		$edit_id  = 'qe_' . wp_generate_password( 8, false );
		$emails[] = array(
			'id'    => $edit_id,
			'title' => $title,
			'body'  => $body,
		);
		update_option( MANKAI_COMM_QE_OPTION, $emails, false );
		return array(
			'status' => 'added',
			'id'     => $edit_id,
		);
	}
	foreach ( $emails as $i => $qe ) {
		if ( (string) ( $qe['id'] ?? '' ) === $edit_id ) {
			$emails[ $i ]['title'] = $title;
			$emails[ $i ]['body']  = $body;
			update_option( MANKAI_COMM_QE_OPTION, $emails, false );
			return array(
				'status' => 'saved',
				'id'     => $edit_id,
			);
		}
	}
	return array(
		'status' => 'not_found',
		'id'     => $edit_id,
	);
}

/**
 * Deletes a template. The page's delete handler and the app's delete both call this.
 *
 * @param string $id The template's id.
 * @return string deleted, invalid (no id) or not_found.
 */
function mankai_comm_quick_email_delete( $id ) {
	$id = (string) $id;
	if ( '' === $id ) {
		return 'invalid';
	}
	$emails = mankai_comm_quick_emails_all();
	$kept   = array_values(
		array_filter(
			$emails,
			static function ( $qe ) use ( $id ) {
				return (string) ( $qe['id'] ?? '' ) !== $id;
			}
		)
	);
	if ( count( $kept ) === count( $emails ) ) {
		return 'not_found';
	}
	update_option( MANKAI_COMM_QE_OPTION, $kept, false );
	return 'deleted';
}

// ─── AJAX: Save Quick Email ──────────────────────────────────

/**
 * Saves a new or edited quick-response template and returns JSON.
 *
 * @return void
 */
function mankai_comm_ajax_save_quick_email() {
	check_ajax_referer( 'mankai_comm_quick_emails' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Not allowed.', 'mankai-crm' ) ); }

	$title   = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
	$body    = sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) );
	$edit_id = sanitize_text_field( wp_unslash( $_POST['edit_id'] ?? '' ) );

	$saved = mankai_comm_quick_email_save( $title, $body, $edit_id );
	if ( 'invalid' === $saved['status'] ) {
		wp_send_json_error( __( 'Missing fields.', 'mankai-crm' ) );
	}
	if ( 'not_found' === $saved['status'] ) {
		wp_send_json_error( __( 'Not found.', 'mankai-crm' ) );
	}
	wp_send_json_success( __( 'Saved.', 'mankai-crm' ) );
}

// ─── AJAX: Delete Quick Email ────────────────────────────────

/**
 * Deletes a quick-response template and returns JSON.
 *
 * @return void
 */
function mankai_comm_ajax_delete_quick_email() {
	check_ajax_referer( 'mankai_comm_quick_emails' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Not allowed.', 'mankai-crm' ) ); }

	$deleted = mankai_comm_quick_email_delete( sanitize_text_field( wp_unslash( $_POST['delete_id'] ?? '' ) ) );
	if ( 'invalid' === $deleted ) {
		wp_send_json_error( __( 'Missing ID.', 'mankai-crm' ) );
	}
	if ( 'not_found' === $deleted ) {
		wp_send_json_error( __( 'Not found.', 'mankai-crm' ) );
	}
	wp_send_json_success( __( 'Deleted.', 'mankai-crm' ) );
}
