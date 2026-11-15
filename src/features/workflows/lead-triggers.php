<?php
/**
 * Workflow triggers fired by leads: Lead Form Submitted, Lead Appointment
 * Scheduled, Intake Form Submitted and Lead Converted to Client.
 *
 * The first three run against the lead (entity type `lead`, with `lead_id` in
 * the context). A workflow the builder saved (scope `session`) runs on them
 * (dispatch-scope.php), and its session-only steps skip the lead.
 *
 * Lead Converted to Client runs against the session the lead became, with the
 * lead in the context: mankai_portal_lead_converted passes ( lead ID, session ID )
 * (mankai_fb_convert_lead_to_session()). Given no session, it runs on the lead.
 *
 * Workflows on these triggers that were saved but never ran, and Lead
 * Converted to Client ones with scope `both` (which ran on the lead), are
 * listed once on the Workflows page: lead-workflows-notice.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/lead-workflows-notice.php';

add_action( 'mankai_portal_lead_created', 'mankai_portal_wf_on_lead_created', 20, 2 );
add_action( 'mankai_portal_lead_appointment_scheduled', 'mankai_portal_wf_on_lead_appointment_scheduled', 25, 2 );
add_action( 'mankai_portal_intake_submitted', 'mankai_portal_wf_on_intake_submitted', 20, 1 );
add_action( 'mankai_portal_lead_converted', 'mankai_portal_wf_on_lead_converted', 20, 2 );

/**
 * Dispatch a lead trigger against the lead.
 *
 * @param string              $event   Trigger key.
 * @param int                 $lead_id Lead post ID.
 * @param array<string,mixed> $extra   More context; the lead's keys win.
 * @return void
 */
function mankai_portal_wf_dispatch_lead( $event, $lead_id, array $extra = array() ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id ) {
		return;
	}
	mankai_portal_automation_dispatch(
		$event,
		array_merge(
			$extra,
			array(
				'entity_id'   => $lead_id,
				'entity_type' => 'lead',
				'lead_id'     => $lead_id,
			)
		)
	);
}

/**
 * Lead Form Submitted: a lead form made a lead.
 *
 * @param int                 $lead_id Lead post ID.
 * @param array<string,mixed> $data    The lead's fields (not used).
 * @return void
 */
function mankai_portal_wf_on_lead_created( $lead_id, $data = array() ) {
	unset( $data );
	mankai_portal_wf_dispatch_lead( 'lead_submitted', $lead_id );
}

/**
 * Lead Appointment Scheduled: after the appointment email was tried. The
 * email's context (date, time, client) rides along.
 *
 * @param int                 $lead_id       Lead post ID.
 * @param array<string,mixed> $email_context The appointment email's context.
 * @return void
 */
function mankai_portal_wf_on_lead_appointment_scheduled( $lead_id, $email_context = array() ) {
	mankai_portal_wf_dispatch_lead( 'lead_appointment_scheduled', $lead_id, is_array( $email_context ) ? $email_context : array() );
}

/**
 * Intake Form Submitted.
 *
 * @param int $lead_id Lead post ID.
 * @return void
 */
function mankai_portal_wf_on_intake_submitted( $lead_id ) {
	mankai_portal_wf_dispatch_lead( 'intake_submitted', $lead_id );
}

/**
 * Lead Converted to Client: runs on the new session, the lead in the context.
 *
 * @param int $lead_id    Lead post ID.
 * @param int $session_id The session the lead became.
 * @return void
 */
function mankai_portal_wf_on_lead_converted( $lead_id, $session_id = 0 ) {
	$lead_id     = absint( $lead_id );
	$session_id  = absint( $session_id );
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( ! $lead_id ) {
		return;
	}
	if ( ! $session_id || get_post_type( $session_id ) !== $session_cpt ) {
		mankai_portal_wf_dispatch_lead( 'lead_converted', $lead_id );
		return;
	}
	mankai_portal_automation_dispatch(
		'lead_converted',
		array(
			'entity_id'   => $session_id,
			'entity_type' => 'session',
			'session_id'  => $session_id,
			'lead_id'     => $lead_id,
			'user_id'     => absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) ),
		)
	);
}
