<?php
/**
 * Guided chat wording: the default sentence of every line the assistant says.
 *
 * Every line is a reusable template with placeholders such as {studio} and {date}, so a new session type or a
 * new topic never needs new wording. A studio edits any line on the chat settings page (wording.php); nothing
 * needs editing for the chat to work. One function per group of lines keeps each short.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Groups of lines, in the order the settings page shows them.
 *
 * @return array<string,string> Group key => label.
 */
function mankai_gchat_wording_groups() {
	return array(
		'general'       => __( 'Greeting and topics', 'mankai-crm' ),
		'check_date'    => __( 'Check a date', 'mankai-crm' ),
		'alternatives'  => __( 'When a day is not available', 'mankai-crm' ),
		'hold'          => __( 'Holding a time', 'mankai-crm' ),
		'packages'      => __( 'Packages and prices', 'mankai-crm' ),
		'how'           => __( 'How booking works', 'mankai-crm' ),
		'where'         => __( 'Where we shoot', 'mankai-crm' ),
		'hours'         => __( 'Hours and replies', 'mankai-crm' ),
		'portal'        => __( 'My gallery or order', 'mankai-crm' ),
		'leave_message' => __( 'Leave a message', 'mankai-crm' ),
		'live'          => __( 'Talk to a person', 'mankai-crm' ),
	);
}

/**
 * One line of wording.
 *
 * @param string   $group Key of mankai_gchat_wording_groups().
 * @param string   $label What the studio sees on the settings page (already translated).
 * @param string   $text  The default template (already translated).
 * @param string[] $vars  The placeholders the line understands.
 * @return array{group:string,label:string,text:string,vars:string[]}
 */
function mankai_gchat_line( $group, $label, $text, array $vars = array() ) {
	return array(
		'group' => $group,
		'label' => $label,
		'text'  => $text,
		'vars'  => $vars,
	);
}

/**
 * Every line with its default text.
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_defaults() {
	return array_merge(
		mankai_gchat_wording_defaults_general(),
		mankai_gchat_wording_defaults_dates(),
		mankai_gchat_wording_defaults_hold(),
		mankai_gchat_wording_defaults_info(),
		mankai_gchat_wording_defaults_how(),
		mankai_gchat_wording_defaults_contact()
	);
}

/**
 * The greeting and the button label of each topic.
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_defaults_general() {
	return array(
		'assistant_label' => mankai_gchat_line( 'general', __( 'Name in the chat header', 'mankai-crm' ), __( '{studio} assistant', 'mankai-crm' ), array( 'studio' ) ),
		'greeting'        => mankai_gchat_line( 'general', __( 'Greeting', 'mankai-crm' ), __( 'Hi, I am {assistant}. How can I help?', 'mankai-crm' ), array( 'assistant', 'studio' ) ),
		'greeting_note'   => mankai_gchat_line( 'general', __( 'Line under the greeting', 'mankai-crm' ), __( 'I am an automated assistant. Pick a topic, or ask for a person.', 'mankai-crm' ), array( 'studio' ) ),
		'label_dates'     => mankai_gchat_line( 'general', __( 'Button: check a date', 'mankai-crm' ), __( 'Check a date', 'mankai-crm' ) ),
		'label_packages'  => mankai_gchat_line( 'general', __( 'Button: packages and prices', 'mankai-crm' ), __( 'Packages and prices', 'mankai-crm' ) ),
		'label_how'       => mankai_gchat_line( 'general', __( 'Button: how booking works', 'mankai-crm' ), __( 'How booking works', 'mankai-crm' ) ),
		'label_where'     => mankai_gchat_line( 'general', __( 'Button: where we shoot', 'mankai-crm' ), __( 'Where we shoot', 'mankai-crm' ) ),
		'label_hours'     => mankai_gchat_line( 'general', __( 'Button: hours and replies', 'mankai-crm' ), __( 'Hours and replies', 'mankai-crm' ) ),
		'label_portal'    => mankai_gchat_line( 'general', __( 'Button: my gallery or order', 'mankai-crm' ), __( 'My gallery or order', 'mankai-crm' ) ),
		'label_message'   => mankai_gchat_line( 'general', __( 'Button: leave a message', 'mankai-crm' ), __( 'Something else', 'mankai-crm' ) ),
		'label_live'      => mankai_gchat_line( 'general', __( 'Button: talk to a person', 'mankai-crm' ), __( 'Talk to a person', 'mankai-crm' ) ),
		'anything_else'   => mankai_gchat_line( 'general', __( 'After an answer', 'mankai-crm' ), __( 'Anything else I can help with?', 'mankai-crm' ) ),
		'pick_session'    => mankai_gchat_line( 'general', __( 'Asking which session, after a category', 'mankai-crm' ), __( 'Which session would you like?', 'mankai-crm' ) ),
		'assistant_back'  => mankai_gchat_line( 'general', __( 'The assistant takes over again', 'mankai-crm' ), __( "You're back with {assistant}.", 'mankai-crm' ), array( 'assistant', 'studio' ) ),
	);
}

/**
 * Check a date, and what to say when the day is not available.
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_defaults_dates() {
	return array(
		'date_intro'       => mankai_gchat_line( 'check_date', __( 'Introduction', 'mankai-crm' ), __( 'Pick a day and I will tell you if it is open.', 'mankai-crm' ) ),
		'date_type_prompt' => mankai_gchat_line( 'check_date', __( 'Asking which kind of session', 'mankai-crm' ), __( 'What kind of session is it for?', 'mankai-crm' ) ),
		'date_open'        => mankai_gchat_line( 'check_date', __( 'The day is open', 'mankai-crm' ), __( 'Good news: {date} is open.', 'mankai-crm' ), array( 'date', 'studio' ) ),
		'date_open_types'  => mankai_gchat_line( 'check_date', __( 'Which sessions fit an open day', 'mankai-crm' ), __( 'Pick the kind of session to see times:', 'mankai-crm' ), array( 'date' ) ),
		'date_pick_time'   => mankai_gchat_line( 'check_date', __( 'Offering times', 'mankai-crm' ), __( 'Pick a time and I will hold it for you while you book.', 'mankai-crm' ), array( 'date', 'type' ) ),
		'date_unavailable' => mankai_gchat_line( 'check_date', __( 'The day is not available', 'mankai-crm' ), __( 'Sorry, {date} is not available.', 'mankai-crm' ), array( 'date', 'type' ) ),
		'alt_intro'        => mankai_gchat_line( 'alternatives', __( 'Suggesting other days', 'mankai-crm' ), __( 'These days near {date} are open. Want to try one?', 'mankai-crm' ), array( 'date', 'type' ) ),
		'alt_pick_time'    => mankai_gchat_line( 'alternatives', __( 'After choosing a suggested day', 'mankai-crm' ), __( 'Which time on {date} works for you?', 'mankai-crm' ), array( 'date', 'type' ) ),
		'alt_none'         => mankai_gchat_line( 'alternatives', __( 'No open day nearby', 'mankai-crm' ), __( 'I could not find an open day near {date}. Leave a message and {studio} will look for you.', 'mankai-crm' ), array( 'date', 'studio', 'reply_by' ) ),
	);
}

/**
 * Holding a time while the visitor books.
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_defaults_hold() {
	return array(
		'hold_made'    => mankai_gchat_line( 'hold', __( 'A time is being held', 'mankai-crm' ), __( 'We are holding {date} at {time} for you for {minutes} minutes. Book now to keep it.', 'mankai-crm' ), array( 'date', 'time', 'minutes', 'type', 'studio' ) ),
		'hold_ended'   => mankai_gchat_line( 'hold', __( 'The hold ran out', 'mankai-crm' ), __( 'The hold ended. Pick the time again if you would like me to hold it.', 'mankai-crm' ), array( 'date', 'time' ) ),
		'hold_taken'   => mankai_gchat_line( 'hold', __( 'Someone else took that time', 'mankai-crm' ), __( 'Sorry, that time was just taken. Here are the other times that day.', 'mankai-crm' ), array( 'date', 'time' ) ),
		'hold_limit'   => mankai_gchat_line( 'hold', __( 'Too many holds', 'mankai-crm' ), __( 'I cannot hold another time right now. Please try again in a few minutes, or book from the link.', 'mankai-crm' ), array( 'minutes' ) ),
		'book_no_hold' => mankai_gchat_line( 'hold', __( 'Booking without holding a time', 'mankai-crm' ), __( 'You can book {date} on the booking page. I will not hold it, so book soon.', 'mankai-crm' ), array( 'date', 'type' ) ),
	);
}

/**
 * The topics that read the studio's own setup: packages, place, hours and the client portal.
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_defaults_info() {
	return array(
		'packages_intro' => mankai_gchat_line( 'packages', __( 'Introduction', 'mankai-crm' ), __( 'Here is what {studio} offers.', 'mankai-crm' ), array( 'studio', 'count' ) ),
		'where_intro'    => mankai_gchat_line( 'where', __( 'Introduction', 'mankai-crm' ), __( 'Here is where {studio} shoots.', 'mankai-crm' ), array( 'studio' ) ),
		'hours_intro'    => mankai_gchat_line( 'hours', __( 'Introduction', 'mankai-crm' ), __( '{studio} is generally available on these days.', 'mankai-crm' ), array( 'studio' ) ),
		'hours_reply'    => mankai_gchat_line( 'hours', __( 'How fast we reply', 'mankai-crm' ), __( 'Messages are usually answered by {reply_by}.', 'mankai-crm' ), array( 'reply_by', 'studio' ) ),
		'portal_in'      => mankai_gchat_line( 'portal', __( 'A client who is signed in', 'mankai-crm' ), __( 'Here are the places in your client portal.', 'mankai-crm' ), array( 'studio' ) ),
		'portal_out'     => mankai_gchat_line( 'portal', __( 'A visitor who is not signed in', 'mankai-crm' ), __( 'Sign in to your client portal to see your galleries and orders. You can ask for a sign-in code by email.', 'mankai-crm' ), array( 'studio' ) ),
	);
}

/**
 * How booking works: one line per step, shown only when the studio's setup has that step.
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_defaults_how() {
	return array(
		'how_intro'         => mankai_gchat_line( 'how', __( 'Introduction', 'mankai-crm' ), __( 'Booking with {studio} works like this.', 'mankai-crm' ), array( 'studio' ) ),
		'how_choose'        => mankai_gchat_line( 'how', __( 'Choosing a session', 'mankai-crm' ), __( 'Choose your session and a day on the booking page.', 'mankai-crm' ), array( 'studio' ) ),
		'how_pay_full'      => mankai_gchat_line( 'how', __( 'Paying in full', 'mankai-crm' ), __( 'You pay in full when you book to reserve your day.', 'mankai-crm' ), array( 'type' ) ),
		'how_pay_deposit'   => mankai_gchat_line( 'how', __( 'Paying a deposit', 'mankai-crm' ), __( 'You pay a {amount} deposit when you book to reserve your day.', 'mankai-crm' ), array( 'amount', 'type' ) ),
		'how_contract'      => mankai_gchat_line( 'how', __( 'Contract', 'mankai-crm' ), __( 'You sign a short agreement online.', 'mankai-crm' ), array( 'type' ) ),
		'how_questionnaire' => mankai_gchat_line( 'how', __( 'Questionnaire', 'mankai-crm' ), __( 'You fill in a short questionnaire so we can plan your session.', 'mankai-crm' ), array( 'type' ) ),
		'how_plan'          => mankai_gchat_line( 'how', __( 'Payment plans', 'mankai-crm' ), __( 'Payment plans are available for the balance.', 'mankai-crm' ), array( 'type' ) ),
		'how_notice'        => mankai_gchat_line( 'how', __( 'Advance notice', 'mankai-crm' ), __( 'Please book at least {notice} ahead.', 'mankai-crm' ), array( 'notice', 'type' ) ),
		'how_changes'       => mankai_gchat_line( 'how', __( 'Changing or cancelling', 'mankai-crm' ), __( 'Changing or cancelling: {policy}', 'mankai-crm' ), array( 'policy', 'type' ) ),
		'how_delivery'      => mankai_gchat_line( 'how', __( 'Gallery delivery', 'mankai-crm' ), __( 'Your gallery is usually ready within {delivery}.', 'mankai-crm' ), array( 'delivery', 'type' ) ),
	);
}

/**
 * Leaving a message and talking to a person.
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_defaults_contact() {
	return array(
		'message_intro'   => mankai_gchat_line( 'leave_message', __( 'Introduction', 'mankai-crm' ), __( 'Leave your name, email and question and {studio} will reply.', 'mankai-crm' ), array( 'studio', 'reply_by' ) ),
		'message_thanks'  => mankai_gchat_line( 'leave_message', __( 'After sending', 'mankai-crm' ), __( 'Thanks, {name}. {studio} will reply by {reply_by}.', 'mankai-crm' ), array( 'name', 'studio', 'reply_by', 'email' ) ),
		'message_confirm' => mankai_gchat_line( 'leave_message', __( 'Asking to confirm the email', 'mankai-crm' ), __( 'We sent a 6-digit code to {email}. Type it below so {studio} can reply to you by email.', 'mankai-crm' ), array( 'email', 'studio' ) ),
		'message_auto'    => mankai_gchat_line( 'leave_message', __( 'Automatic reply in the conversation', 'mankai-crm' ), __( 'Thanks for your message. {studio} will reply by {reply_by}.', 'mankai-crm' ), array( 'studio', 'reply_by', 'name' ) ),
		'live_intro'      => mankai_gchat_line( 'live', __( 'Introduction', 'mankai-crm' ), __( 'I will check whether someone is free to chat right now.', 'mankai-crm' ), array( 'studio' ) ),
		'live_waiting'    => mankai_gchat_line( 'live', __( 'While waiting', 'mankai-crm' ), __( 'Asking {studio} now. This can take up to a minute.', 'mankai-crm' ), array( 'studio', 'seconds' ) ),
		'live_accepted'   => mankai_gchat_line( 'live', __( 'Someone said yes', 'mankai-crm' ), __( 'Good news, someone from {studio} is here to chat.', 'mankai-crm' ), array( 'studio', 'staff' ) ),
		'live_joined'     => mankai_gchat_line( 'live', __( 'A person joins the chat', 'mankai-crm' ), __( "You're now chatting with {staff}.", 'mankai-crm' ), array( 'staff', 'studio' ) ),
		'live_left'       => mankai_gchat_line( 'live', __( 'The person leaves the chat', 'mankai-crm' ), __( '{staff} left the chat.', 'mankai-crm' ), array( 'staff', 'studio' ) ),
		'live_declined'   => mankai_gchat_line( 'live', __( 'Not right now', 'mankai-crm' ), __( 'Sorry, nobody can chat right now. I can still help here, or you can leave a message.', 'mankai-crm' ), array( 'studio', 'reply_by' ) ),
		'live_timeout'    => mankai_gchat_line( 'live', __( 'Nobody answered in time', 'mankai-crm' ), __( 'Nobody could join in time. I can still help here, or you can leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ), array( 'studio', 'reply_by' ) ),
		'live_offline'    => mankai_gchat_line( 'live', __( 'Nobody is online', 'mankai-crm' ), __( 'Nobody is online to chat right now. Leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ), array( 'studio', 'reply_by' ) ),
	);
}
