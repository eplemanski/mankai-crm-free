<?php
/**
 * The workflow trigger registry's data: which events, schedules and stored labels exist.
 *
 * The registry in engine.php, mankai_portal_automation_get_trigger_types(), assembles these in
 * order and runs the `mankai_portal_automation_trigger_types` filter over the result.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event triggers for sessions, payments, documents and galleries.
 *
 * @return array<string, array<string, mixed>> Trigger key to label, scope and hook.
 */
function mankai_portal_automation_event_triggers_sessions() {
	return array(
		'session_created'        => array(
			'label' => __( 'Session booked (staff, quote, or online)', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_session_created',
		),
		'session_status_changed' => array(
			'label' => __( 'Session Status Changed', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_session_status_changed',
		),
		'session_booked'         => array(
			'label' => __( 'Session Booked (Client)', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_booking_submitted',
		),
		'payment_received'       => array(
			'label' => __( 'Payment Received', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_payment_recorded',
		),
		'contract_sent'          => array(
			'label' => __( 'Contract Sent', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_document_sent',
		),
		'contract_signed'        => array(
			'label' => __( 'Contract Signed', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_document_signed',
		),
		'gallery_created'        => array(
			'label' => __( 'Gallery Created', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_gallery_created',
		),
		'gallery_published'      => array(
			'label' => __( 'Gallery Published', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_gallery_published',
		),
		'gallery_delivered'      => array(
			'label' => __( 'Gallery Delivered', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_gallery_delivered',
		),
	);
}

/**
 * Event triggers for lead forms, action requests, gallery selections and Messages.
 *
 * `comm_thread_created` / `comm_reply_received` keep the keys saved workflows
 * store, but fire from Messages now (messages-triggers.php).
 *
 * @return array<string, array<string, mixed>> Trigger key to label, scope and hook.
 */
function mankai_portal_automation_event_triggers_requests() {
	return array(
		'lead_submitted'        => array(
			'label' => __( 'Lead Form Submitted', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_lead_created',
		),
		'action_item_completed' => array(
			'label' => __( 'Action Request Completed', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_conv_card_completed',
		),
		'form_completed'        => array(
			'label' => __( 'Gallery Selections Submitted', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_gallery_selections_submitted',
		),
		'comm_thread_created'   => array(
			'label' => __( 'Conversation Started by Client (Messages)', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_conversation_client_message',
		),
		'comm_reply_received'   => array(
			'label' => __( 'Client Message Received (Messages)', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_conversation_client_message',
		),
	);
}

/**
 * Event triggers for quotes, contact forms, leads, questionnaires, updates and intake forms.
 *
 * @return array<string, array<string, mixed>> Trigger key to label, scope and hook.
 */
function mankai_portal_automation_event_triggers_quotes() {
	return array(
		'quote_sent'                 => array(
			'label' => __( 'Quote Sent', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_quote_sent',
		),
		'quote_approved'             => array(
			'label' => __( 'Quote Approved', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_quote_approved',
		),
		'quote_changes_requested'    => array(
			'label' => __( 'Quote Changes Requested', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_quote_changes_requested',
		),
		'quote_declined'             => array(
			'label' => __( 'Quote Declined by Client', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_quote_declined',
		),
		'contact_form_submitted'     => array(
			'label' => __( 'Contact Form Submitted', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_contact_form_submitted',
		),
		'lead_appointment_scheduled' => array(
			'label' => __( 'Lead Appointment Scheduled', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_lead_appointment_scheduled',
		),
		'lead_converted'             => array(
			'label' => __( 'Lead Converted to Client', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_lead_converted',
		),
		'questionnaire_completed'    => array(
			'label' => __( 'Questionnaire Completed', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_questionnaire_completed',
		),
		'project_update_added'       => array(
			'label' => __( 'Update Added', 'mankai-crm' ),
			'scope' => 'session',
			'hook'  => 'mankai_portal_project_update_added',
		),
		'intake_submitted'           => array(
			'label' => __( 'Intake Form Submitted', 'mankai-crm' ),
			'scope' => 'both',
			'hook'  => 'mankai_portal_intake_submitted',
		),
	);
}

/**
 * Scheduled triggers: the ones the cron scan evaluates.
 *
 * @return array<string, array<string, mixed>> Trigger key to label, scope and config keys.
 */
function mankai_portal_automation_scheduled_triggers() {
	return array(
		'days_before_session' => array(
			'label'  => __( 'Days Before Session', 'mankai-crm' ),
			'scope'  => 'session',
			'config' => array( 'days', 'date_field' ),
		),
		'days_after_delivery' => array(
			'label'  => __( 'Days After Delivery', 'mankai-crm' ),
			'scope'  => 'both',
			'config' => array( 'days' ),
		),
		'days_after_booking'  => array(
			'label'  => __( 'Days After Booking', 'mankai-crm' ),
			'scope'  => 'session',
			'config' => array( 'days' ),
		),
	);
}

/**
 * Stored trigger.type values of system email workflows (not selectable; labels match the Email Customizer).
 *
 * @return array<string, string> Trigger type to label.
 */
function mankai_portal_automation_trigger_label_aliases() {
	return array(
		'document_attached'        => __( 'New Document Available', 'mankai-crm' ),
		'document_signed'          => __( 'Document Signed', 'mankai-crm' ),
		'payment_reminder'         => __( 'Upcoming Payment Reminder', 'mankai-crm' ),
		'payment_overdue'          => __( 'Overdue Payment Reminder', 'mankai-crm' ),
		'project_update_published' => __( 'Manual Project Update Published', 'mankai-crm' ),
		'action_item_created'      => __( 'New To-Do Item Assigned', 'mankai-crm' ),
		'revision_requested'       => __( 'Revision Requested', 'mankai-crm' ),
		'gift_card_purchased'      => __( 'Gift Card Purchased', 'mankai-crm' ),
		'gift_card_used'           => __( 'Gift Card Balance Update', 'mankai-crm' ),
	);
}
