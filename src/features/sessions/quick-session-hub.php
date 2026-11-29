<?php
/**
 * Sessions list: Quick New Session modal (photographer) - reuses calendar modal markup + mankai_cal_quick_session AJAX.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modal markup, scoped CSS, quick-schedule script, and boot JS (session-only).
 */
function mankai_portal_sessions_print_quick_session_create_hub() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}

	// QA-002: the hub (modal markup + one JS init path) must exist at most
	// once per document, no matter how many callers request it.
	static $printed = false;
	if ( $printed ) {
		return;
	}
	$printed = true;

	require_once __DIR__ . '/../calendar/partials/quick-add-modal.php';

	$ajax_url = admin_url( 'admin-ajax.php' );
	if ( function_exists( 'wp_make_link_relative' ) ) {
		$rel = wp_make_link_relative( $ajax_url );
		if ( is_string( $rel ) && '' !== $rel && '/' === $rel[0] ) {
			$ajax_url = $rel;
		}
	}
	$nonce     = wp_create_nonce( 'mankai_cal_nonce' );
	$today_ymd = function_exists( 'current_time' ) ? (string) current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );

	$quick_persons = function_exists( 'mankai_cal_collect_quick_person_candidates' ) ? mankai_cal_collect_quick_person_candidates() : array();
	$session_types = function_exists( 'mankai_cal_ajax_session_types_payload' ) ? mankai_cal_ajax_session_types_payload() : array();

	mankai_cal_render_quick_add_modal(
		array(
			'is_ph'               => true,
			'appointment_types'   => array(),
			'extra_modal_classes' => 'cp-cal-quick-modal--sessions-hub',
		)
	);

	?>
	<?php
	// The quick scheduler (the site timezone printed before it) and the quick contact switcher, printed
	// here as their cached files: the hub's script below uses both at once.
	if ( function_exists( 'mankai_cal_register_quick_scripts' ) ) {
		wp_print_scripts( mankai_cal_register_quick_scripts() );
	}
	?>
	<?php
	mankai_portal_print_script_file(
		'mankai-sessions-quick-hub',
		'assets/js/sessions-quick-hub.js',
		array(
			'mankaiQuickSessionHub' => array(
				'ajaxUrl'      => $ajax_url,
				'nonce'        => $nonce,
				'todayYmd'     => $today_ymd,
				'sessionTypes' => array_values( $session_types ),
				'quickPersons' => array_values( $quick_persons ),
				'i18n'         => array(
					'personEmpty'       => __( 'No clients or leads yet. Switch to New client to add one.', 'mankai-crm' ),
					'personNoMatch'     => __( 'No matches. Try a different spelling, or switch to New client.', 'mankai-crm' ),
					'personMore'        => /* translators: %d: number of further matches. */ __( '%d more matches. Keep typing to narrow.', 'mankai-crm' ),
					'personClear'       => __( 'Choose someone else', 'mankai-crm' ),
					'personChange'      => __( 'Change', 'mankai-crm' ),
					'title'             => __( 'New session', 'mankai-crm' ),
					'customSession'     => __( 'Custom session', 'mankai-crm' ),
					'customSessionHint' => __( 'Set the title on the next step', 'mankai-crm' ),
					'titleSeparator'    => __( ' - ', 'mankai-crm' ),
					'qsSelectType'      => __( 'Select a session type to see times.', 'mankai-crm' ),
					'qsNoSlots'         => __( 'No times available for this date.', 'mankai-crm' ),
					'qsPickTime'        => __( 'Available times', 'mankai-crm' ),
					'qsPickSlot'        => __( 'Choose a time slot to continue.', 'mankai-crm' ),
					'qsLoadFailed'      => __( 'Could not load times.', 'mankai-crm' ),
					'qsPrevMonth'       => __( 'Previous month', 'mankai-crm' ),
					'qsNextMonth'       => __( 'Next month', 'mankai-crm' ),
					'validEmail'        => __( 'Enter a valid email address.', 'mankai-crm' ),
					'pickPerson'        => __( 'Select a client or lead from the list.', 'mankai-crm' ),
					'pickType'          => __( 'Choose a session type to continue.', 'mankai-crm' ),
					'pickSlot'          => __( 'Choose a time slot.', 'mankai-crm' ),
					'createFailed'      => __( 'Could not create.', 'mankai-crm' ),
				),
			),
		)
	);
	?>
	<?php
}
