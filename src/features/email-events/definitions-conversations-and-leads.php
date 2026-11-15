<?php
/**
 * Built-in lifecycle email events: conversations and leads.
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
 * Conversation emails: the website-chat email check, an action card waiting in a conversation, and new messages.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_conversation_definitions() {
	return array(
		// Conversations: the ONE identification/verification email a website-chat
		// visitor receives (ARCHITECTURE_DECISIONS.md Correction 6). Defined here
		// so the Email Customizer can style it.
		//
		// A4-05: conversation sends keep their own copy (preview, attachments,
		// mute) and go through mankai_conv_send_client_mail(), which wraps the
		// fragment in this branded shell. The templates below still drive
		// Customizer previews and test sends; live conversation mail uses the
		// same card, logo, and accent.
		'conversation_identify_verify' => array(
			'label'              => 'Conversation - Confirm Your Email',
			'subject_default'    => 'Confirm your email to continue your conversation with {{site_name}}',
			'greeting_default'   => 'Hi {{contact_name}},',
			'body_default'       => 'Thanks for reaching out to <strong>{{site_name}}</strong>. Here is your code to confirm this email address in the chat: <strong>{{conversation_code}}</strong>. Type it into the chat on our website and we will bring your conversation with you.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Your email',
						'value' => '{{contact_email}}',
					),
				)
			),
			'next_steps_default' => 'The code works once, for the next 15 minutes. If you did not start this conversation, you can ignore this email: nobody can join it without the code.',
			// No button: the code is typed into the chat. A link that confirmed on a click handed the chat to whoever typed the address.
			'cta_label_default'  => '',
			'cta_url_default'    => '',
			'closing_default'    => 'Talk soon.',
			'merge_tags'         => array( 'site_name', 'contact_name', 'contact_email', 'conversation_code', 'portal_url', 'support_url' ),
		),

		'conversation_action_card'     => array(
			'label'              => 'Conversation - Action Card',
			'subject_default'    => 'Action needed: {{card_title}}',
			'greeting_default'   => 'Hi {{contact_name}},',
			'body_default'       => 'You have an action waiting in your conversation with <strong>{{site_name}}</strong>: <strong>{{card_title}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Details',
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => 'Open the conversation to review and complete it. This email will not sign, pay, or approve anything on its own.',
			'cta_label_default'  => 'Open conversation',
			'cta_url_default'    => '{{conversation_url}}',
			'closing_default'    => 'If you were not expecting this, you can mute the conversation from the link in the email.',
			'merge_tags'         => array( 'site_name', 'contact_name', 'contact_email', 'card_title', 'conversation_url', 'portal_url', 'support_url' ),
		),

		'conversation_missed_messages' => array(
			'label'              => 'Conversation - New Messages',
			'subject_default'    => 'New message from {{sender_name}}',
			'greeting_default'   => 'Hi {{contact_name}},',
			'body_default'       => 'You have a new message from <strong>{{sender_name}}</strong>.',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Message',
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'Open conversation',
			'cta_url_default'    => '{{conversation_url}}',
			'closing_default'    => 'You can mute this conversation from the link in the email.',
			'merge_tags'         => array( 'site_name', 'contact_name', 'contact_email', 'sender_name', 'conversation_url', 'portal_url', 'support_url' ),
		),
	);
}

/**
 * Lead emails: a lead's appointment, and the studio's notice of a new contact form submission.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_lead_definitions() {
	return array(
		'lead_appointment_scheduled' => array(
			'label'              => 'Lead - Appointment Scheduled',
			'subject_default'    => 'Your appointment with {{site_name}}',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Your appointment is confirmed. Here are the details we have on file:',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Date',
						'value' => '{{appointment_date}}',
					),
					array(
						'label' => 'Time',
						'value' => '{{appointment_time}}',
					),
					array(
						'label' => 'Duration',
						'value' => '{{appointment_duration}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => 'View your account',
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => 'Need to reschedule? Reply to this email or contact us.',
			'merge_tags'         => array(
				'site_name',
				'client_name',
				'client_email',
				'appointment_date',
				'appointment_time',
				'appointment_duration',
				'appointment_notes',
				'account_url',
				'portal_url',
				'support_url',
			),
		),

		'contact_form_received'      => array(
			'label'              => 'Contact Form - New Submission (Admin Notification)',
			'subject_default'    => 'New contact form submission from {{client_name}}',
			'greeting_default'   => 'Hi there,',
			'body_default'       => 'You have a new contact form submission from <strong>{{client_name}}</strong> ({{client_email}}).',
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Name',
						'value' => '{{client_name}}',
					),
					array(
						'label' => 'Email',
						'value' => '{{client_email}}',
					),
					array(
						'label' => 'Message',
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => 'This submission has been saved as a new lead in your CRM. You can view and respond from the admin portal.',
			'cta_label_default'  => 'View in Portal',
			'cta_url_default'    => '{{admin_url}}',
			'closing_default'    => '',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email', 'message', 'admin_url' ),
		),
	);
}

/**
 * The automatic reply to someone who submitted the inquiry form.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_inquiry_reply_definitions() {
	return array(
		'lead_auto_reply' => array(
			'label'              => 'Inquiry Received Confirmation',
			'subject_default'    => 'We received your inquiry!',
			'greeting_default'   => 'Hey {{client_name}},',
			'body_default'       => 'Thank you for reaching out! We received your inquiry and will get back to you within 24 to 48 hours.',
			'data_rows_default'  => '',
			'next_steps_default' => 'In the meantime, feel free to browse our website for more information.',
			'cta_label_default'  => 'Visit Our Website',
			'cta_url_default'    => '{{site_url}}',
			'closing_default'    => 'We look forward to connecting with you!',
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email' ),
			'to_note'            => 'Sent to the person who submitted the inquiry form.',
		),
	);
}
