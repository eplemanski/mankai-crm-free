<?php
/**
 * The ready-made prompts free Mankai offers (abilities/prompts.php says what a prompt is).
 *
 * Each one reads only, and says so: until the studio can approve drafts in Mankai, the assistant writes them in its
 * answer and the studio sends them itself.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The line every ready-made prompt ends with.
 *
 * @return string
 */
function mankai_api_prompt_rules() {
	return __( 'Rules: change nothing and send nothing. Write every message as a draft in your answer, in the studio\'s voice and with its prices from studio.briefing, for the studio to read and send itself. Never invent a price, a date or a client detail; if something is missing, say so.', 'mankai-crm' );
}

/**
 * Register the built-in prompts.
 *
 * @return void
 */
function mankai_api_register_builtin_prompts() {
	$rules = mankai_api_prompt_rules();
	mankai_register_prompt(
		'weekly-marketing-plan',
		array(
			'label'       => __( 'Weekly marketing plan', 'mankai-crm' ),
			'description' => __( 'A plan for the coming week\'s posts and emails, built on the studio\'s services, its week and its brand.', 'mankai-crm' ),
			'uses'        => array( 'studio.briefing', 'studio.brand', 'reports.week', 'services.list' ),
			'arguments'   => array(
				'focus' => array(
					'type'        => 'string',
					'maxLength'   => 200,
					'default'     => 'whatever needs it most',
					'description' => __( 'What to push this week, such as a service or a season.', 'mankai-crm' ),
				),
			),
			'text'        => __( 'Make this week\'s marketing plan for the studio. Focus: {focus}.', 'mankai-crm' ) . "\n\n"
				. __( '1. Read studio.briefing and studio.brand for who the studio is, what it offers and how it sounds.', 'mankai-crm' ) . "\n"
				. __( '2. Read reports.week to see how busy the week is, and services.list for what can be booked.', 'mankai-crm' ) . "\n"
				. __( '3. Suggest three to five posts and one email for the week: the day, the channel, the words and which service and booking link each one points to. Favour services with free time this week.', 'mankai-crm' ) . "\n"
				. __( '4. Name no client in anything public.', 'mankai-crm' ) . "\n\n"
				. $rules,
		)
	);
	mankai_register_prompt(
		'chase-unpaid-invoices',
		array(
			'label'       => __( 'Chase unpaid invoices', 'mankai-crm' ),
			'description' => __( 'Who owes money, and a friendly reminder for each, past due first.', 'mankai-crm' ),
			'uses'        => array( 'money.outstanding', 'studio.briefing' ),
			'arguments'   => array(
				'past_due_only' => array(
					'type'    => 'boolean',
					'default' => true,
				),
			),
			'text'        => __( 'Help the studio get paid. Past due only: {past_due_only}.', 'mankai-crm' ) . "\n\n"
				. __( '1. Read money.outstanding (with past_due_only as above) for who owes what, and studio.briefing for the studio\'s name and voice.', 'mankai-crm' ) . "\n"
				. __( '2. List the clients, most past due first, with what they owe and since when.', 'mankai-crm' ) . "\n"
				. __( '3. Draft a short, kind reminder for each, naming the invoice, the amount left in its own currency and its due date. Firmer for long past due, never rude.', 'mankai-crm' ) . "\n\n"
				. $rules,
		)
	);
	mankai_register_prompt(
		'prepare-tomorrows-sessions',
		array(
			'label'       => __( 'Prepare tomorrow\'s sessions', 'mankai-crm' ),
			'description' => __( 'What is on tomorrow, what each session needs, and a reminder for each client.', 'mankai-crm' ),
			'uses'        => array( 'sessions.upcoming', 'sessions.get', 'clients.get', 'studio.briefing' ),
			'text'        => __( 'Prepare the studio for tomorrow.', 'mankai-crm' ) . "\n\n"
				. __( '1. Read sessions.upcoming with days 2 and keep tomorrow\'s sessions. If there are none, say so and stop.', 'mankai-crm' ) . "\n"
				. __( '2. For each, read sessions.get and the client with clients.get: the time, the place, the session type and how to reach the client.', 'mankai-crm' ) . "\n"
				. __( '3. Give the studio a short run sheet for the day, in time order, with what to bring or check.', 'mankai-crm' ) . "\n"
				. __( '4. Draft a friendly reminder for each client with the time and place.', 'mankai-crm' ) . "\n\n"
				. $rules,
		)
	);
	mankai_register_prompt(
		'follow-up-new-leads',
		array(
			'label'       => __( 'Follow up on new leads', 'mankai-crm' ),
			'description' => __( 'New inquiries and leads going cold, with a reply for each.', 'mankai-crm' ),
			'uses'        => array( 'studio.attention', 'clients.get', 'services.list', 'studio.briefing' ),
			'text'        => __( 'Help the studio answer its leads.', 'mankai-crm' ) . "\n\n"
				. __( '1. Read studio.attention and keep the new inquiries and the leads going cold.', 'mankai-crm' ) . "\n"
				. __( '2. For each, read the client with clients.get, and services.list for what fits what they asked.', 'mankai-crm' ) . "\n"
				. __( '3. Draft a reply for each: thank them, answer what they asked, suggest the service that fits with its price and booking link, and ask one question that moves it forward. Shorter and lighter for a lead that has gone quiet.', 'mankai-crm' ) . "\n\n"
				. $rules,
		)
	);
	mankai_register_prompt(
		'ask-for-reviews',
		array(
			'label'       => __( 'Ask happy clients for reviews', 'mankai-crm' ),
			'description' => __( 'Clients whose photos were delivered lately, with a short review request for each.', 'mankai-crm' ),
			'uses'        => array( 'sessions.recent', 'clients.get', 'studio.briefing' ),
			'arguments'   => array(
				'days' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 180,
					'default' => 30,
				),
			),
			'text'        => __( 'Help the studio collect reviews from the last {days} days.', 'mankai-crm' ) . "\n\n"
				. __( '1. Read sessions.recent with days {days} and delivered_only true.', 'mankai-crm' ) . "\n"
				. __( '2. Read each client with clients.get for their name and email, and list them for the studio to strike out anyone it would rather not ask.', 'mankai-crm' ) . "\n"
				. __( '3. Draft a short, personal thank-you for each that asks for a review, mentioning their session, with [review link] where the studio puts its own.', 'mankai-crm' ) . "\n\n"
				. $rules,
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_builtin_prompts', 5 );
