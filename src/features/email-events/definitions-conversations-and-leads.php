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
			'label'              => __( 'Conversation - Confirm Your Email', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Confirm your email to continue your conversation with {{site_name}}', 'mankai-crm' ),
			/* translators: {{contact_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hi {{contact_name}},', 'mankai-crm' ),
			/* translators: {{site_name}}, {{conversation_code}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'Thanks for reaching out to <strong>{{site_name}}</strong>. Here is your code to confirm this email address in the chat: <strong>{{conversation_code}}</strong>. Type it into the chat on our website and we will bring your conversation with you.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Your email', 'mankai-crm' ),
						'value' => '{{contact_email}}',
					),
				)
			),
			'next_steps_default' => __( 'The code works once, for the next 15 minutes. If you did not start this conversation, you can ignore this email: nobody can join it without the code.', 'mankai-crm' ),
			// No button: the code is typed into the chat. A link that confirmed on a click handed the chat to whoever typed the address.
			'cta_label_default'  => '',
			'cta_url_default'    => '',
			'closing_default'    => __( 'Talk soon.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'contact_name', 'contact_email', 'conversation_code', 'portal_url', 'support_url' ),
		),

		'conversation_action_card'     => array(
			'label'              => __( 'Conversation - Action Card', 'mankai-crm' ),
			/* translators: {{card_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Action needed: {{card_title}}', 'mankai-crm' ),
			/* translators: {{contact_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hi {{contact_name}},', 'mankai-crm' ),
			/* translators: {{site_name}}, {{card_title}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'You have an action waiting in your conversation with <strong>{{site_name}}</strong>: <strong>{{card_title}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Details', 'mankai-crm' ),
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => __( 'Open the conversation to review and complete it. This email will not sign, pay, or approve anything on its own.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Open conversation', 'mankai-crm' ),
			'cta_url_default'    => '{{conversation_url}}',
			'closing_default'    => __( 'If you were not expecting this, you can mute the conversation from the link in the email.', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'contact_name', 'contact_email', 'card_title', 'conversation_url', 'portal_url', 'support_url' ),
		),

		'conversation_missed_messages' => array(
			'label'              => __( 'Conversation - New Messages', 'mankai-crm' ),
			/* translators: {{sender_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'New message from {{sender_name}}', 'mankai-crm' ),
			/* translators: {{contact_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hi {{contact_name}},', 'mankai-crm' ),
			/* translators: {{sender_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'You have a new message from <strong>{{sender_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Message', 'mankai-crm' ),
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'Open conversation', 'mankai-crm' ),
			'cta_url_default'    => '{{conversation_url}}',
			'closing_default'    => __( 'You can mute this conversation from the link in the email.', 'mankai-crm' ),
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
			'label'              => __( 'Lead - Appointment Scheduled', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'Your appointment with {{site_name}}', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'Your appointment is confirmed. Here are the details we have on file:', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Date', 'mankai-crm' ),
						'value' => '{{appointment_date}}',
					),
					array(
						'label' => __( 'Time', 'mankai-crm' ),
						'value' => '{{appointment_time}}',
					),
					array(
						'label' => __( 'Duration', 'mankai-crm' ),
						'value' => '{{appointment_duration}}',
					),
				)
			),
			'next_steps_default' => '',
			'cta_label_default'  => __( 'View your account', 'mankai-crm' ),
			'cta_url_default'    => '{{account_url}}',
			'closing_default'    => __( 'Need to reschedule? Reply to this email or contact us.', 'mankai-crm' ),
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
			'label'              => __( 'Contact Form - New Submission (Admin Notification)', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'    => __( 'New contact form submission from {{client_name}}', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi there,', 'mankai-crm' ),
			/* translators: {{client_name}}, {{client_email}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'       => __( 'You have a new contact form submission from <strong>{{client_name}}</strong> ({{client_email}}).', 'mankai-crm' ),
			'data_rows_default'  => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Name', 'mankai-crm' ),
						'value' => '{{client_name}}',
					),
					array(
						'label' => __( 'Email', 'mankai-crm' ),
						'value' => '{{client_email}}',
					),
					array(
						'label' => __( 'Message', 'mankai-crm' ),
						'value' => '{{message}}',
					),
				)
			),
			'next_steps_default' => __( 'This submission has been saved as a new lead in your CRM. You can view and respond from the admin portal.', 'mankai-crm' ),
			'cta_label_default'  => __( 'View in Portal', 'mankai-crm' ),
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
			'label'              => __( 'Inquiry Received Confirmation', 'mankai-crm' ),
			'subject_default'    => __( 'We received your inquiry!', 'mankai-crm' ),
			/* translators: {{client_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'   => __( 'Hey {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'Thank you for reaching out! We received your inquiry and will get back to you within 24 to 48 hours.', 'mankai-crm' ),
			'data_rows_default'  => '',
			'next_steps_default' => __( 'In the meantime, feel free to browse our website for more information.', 'mankai-crm' ),
			'cta_label_default'  => __( 'Visit Our Website', 'mankai-crm' ),
			'cta_url_default'    => '{{site_url}}',
			'closing_default'    => __( 'We look forward to connecting with you!', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'client_name', 'client_email' ),
			'to_note'            => __( 'Sent to the person who submitted the inquiry form.', 'mankai-crm' ),
		),
	);
}
