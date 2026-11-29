<?php
/**
 * Entity-level domain reads that outlive the Projects product.
 *
 * Reminder scripts and a class-list sanitiser. All moved
 * verbatim from src/features/projects/, where Bookkeeping, Clients, Invoices,
 * Doc Templates and the Shell were reaching in to reach them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * ---------------------------------------------------------------------------
 * Moved verbatim out of src/features/projects/ in Phase 08 so that nothing
 * outside that folder depends on it. Names are unchanged; every caller
 * resolves here without an edit.
 * ---------------------------------------------------------------------------
 */

/**
 * Sanitizes a space-separated list of HTML classes.
 *
 * @param string $classes Raw class attribute value.
 * @return string Unique sanitized classes, or an empty string.
 */
function mankai_portal_sanitize_class_list( $classes ) {
	$classes = is_string( $classes ) ? $classes : '';
	if ( '' === trim( $classes ) ) {
		return '';
	}

	$tokens = preg_split( '/\s+/', trim( $classes ) );
	$safe   = array();
	foreach ( (array) $tokens as $token ) {
		$token = sanitize_html_class( (string) $token );
		if ( '' !== $token ) {
			$safe[] = $token;
		}
	}

	$safe = array_values( array_unique( $safe ) );
	return implode( ' ', $safe );
}

// Removed (audit A6-48): cp_portal_project_is_contract_required() - no references (sessions use mankai_portal_session_is_contract_required() in shared/crm-ux.php).

/**
 * Unified booking-detail reminder handler (questionnaire, contract, payment).
 *
 * Posts to Messages + emails via obligation facade; reloads row state on success.
 *
 * @return void
 */
function mankai_portal_admin_print_session_booking_reminder_script() {
	mankai_portal_print_script_file(
		'mankai-session-booking-reminders',
		'assets/js/session-booking-reminders.js',
		array(
			'mankaiSessionReminders' => array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'copiedTitle' => __( 'Copied', 'mankai-crm' ),
					'copiedMsg'   => __( 'Signing link copied to clipboard.', 'mankai-crm' ),
					'errTitle'    => __( 'Error', 'mankai-crm' ),
					'errSend'     => __( 'Could not send reminder.', 'mankai-crm' ),
					'sentTitle'   => __( 'Sent', 'mankai-crm' ),
					'sentMsg'     => __( 'Reminder posted in Messages and emailed to the client.', 'mankai-crm' ),
				),
			),
		)
	);
}
