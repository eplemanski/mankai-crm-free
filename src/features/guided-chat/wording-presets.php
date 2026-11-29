<?php
/**
 * Guided chat wording presets: six ready-made voices for every line the assistant says.
 *
 * A preset only fills in the wording (the same lines the "What the assistant says" editor holds), so every line
 * stays editable the normal way afterwards. Nothing is generated: each line is written here, in plain English, with
 * the same placeholders the line's default understands. Whatever the voice, the assistant never says it is a person.
 *
 * Applied from Settings > Chat assistant (the "Choose a personality" dialog fills the editor, and Save stores it)
 * and from the setup wizard's Chat assistant step (mankai_gchat_apply_preset()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The presets: name, one line on the voice, and the lines it fills in.
 *
 * @return array<string,array{label:string,desc:string,lines:array<string,string>}> Preset key => preset.
 */
function mankai_gchat_presets() {
	return array(
		'friendly' => array(
			'label' => __( 'Friendly and helpful', 'mankai-crm' ),
			'desc'  => __( 'Casual and warm, like a helpful friend at the front desk.', 'mankai-crm' ),
			'lines' => mankai_gchat_preset_friendly(),
		),
		'sales'    => array(
			'label' => __( 'Sales', 'mankai-crm' ),
			'desc'  => __( 'Gently steers toward booking and ends answers with a nudge to check a date.', 'mankai-crm' ),
			'lines' => mankai_gchat_preset_sales(),
		),
		'calm'     => array(
			'label' => __( 'Calm and professional', 'mankai-crm' ),
			'desc'  => __( 'Short, polished and a little more formal.', 'mankai-crm' ),
			'lines' => mankai_gchat_preset_calm(),
		),
		'warm'     => array(
			'label' => __( 'Warm and personal', 'mankai-crm' ),
			'desc'  => __( 'Gentle and heartfelt. Suits family, newborn and maternity studios.', 'mankai-crm' ),
			'lines' => mankai_gchat_preset_warm(),
		),
		'short'    => array(
			'label' => __( 'Short and simple', 'mankai-crm' ),
			'desc'  => __( 'The fewest words. Just the facts, nothing extra.', 'mankai-crm' ),
			'lines' => mankai_gchat_preset_short(),
		),
		'playful'  => array(
			'label' => __( 'Playful', 'mankai-crm' ),
			'desc'  => __( 'Light and fun. Suits seniors, brand and event studios.', 'mankai-crm' ),
			'lines' => mankai_gchat_preset_playful(),
		),
	);
}

/**
 * One preset, or null for a key that names none.
 *
 * @param string $key Preset key.
 * @return array{label:string,desc:string,lines:array<string,string>}|null
 */
function mankai_gchat_preset( $key ) {
	$presets = mankai_gchat_presets();
	$key     = sanitize_key( (string) $key );
	return $presets[ $key ] ?? null;
}

/**
 * Three lines of a preset with example values in the placeholders, so the studio hears the voice before choosing.
 *
 * @param string $key Preset key.
 * @return string[] Plain text.
 */
function mankai_gchat_preset_samples( $key ) {
	$preset = mankai_gchat_preset( $key );
	if ( null === $preset ) {
		return array();
	}
	$vars = mankai_gchat_wording_sample_vars();
	$out  = array();
	foreach ( array( 'greeting', 'date_open', 'anything_else' ) as $line ) {
		$out[] = mankai_gchat_wording_fill( $preset['lines'][ $line ], $vars );
	}
	return $out;
}

/**
 * Store a preset's wording in place of the current wording, and remember which preset it was.
 *
 * @param string $key Preset key.
 * @return bool False for a key that names no preset (nothing changes).
 */
function mankai_gchat_apply_preset( $key ) {
	$preset = mankai_gchat_preset( $key );
	if ( null === $preset ) {
		return false;
	}
	mankai_gchat_wording_save( $preset['lines'] );
	$settings = mankai_gchat_get_settings();
	mankai_gchat_save_settings( array( 'preset' => sanitize_key( (string) $key ) ) + $settings );
	return true;
}

/**
 * Friendly and helpful: casual and warm.
 *
 * @return array<string,string> Line key => text.
 */
function mankai_gchat_preset_friendly() {
	return array(
		'assistant_label'   => __( '{studio} assistant', 'mankai-crm' ),
		'greeting'          => __( 'Hi there! I am {assistant}. I can check a date for you or show you our packages.', 'mankai-crm' ),
		'greeting_note'     => __( 'Quick note: I am an automated assistant. Pick a topic, or ask for a person anytime.', 'mankai-crm' ),
		'label_dates'       => __( 'Is my date free?', 'mankai-crm' ),
		'label_packages'    => __( 'Packages and prices', 'mankai-crm' ),
		'label_how'         => __( 'How booking works', 'mankai-crm' ),
		'label_where'       => __( 'Where you shoot', 'mankai-crm' ),
		'label_hours'       => __( 'When you reply', 'mankai-crm' ),
		'label_portal'      => __( 'My gallery or order', 'mankai-crm' ),
		'label_message'     => __( 'Something else', 'mankai-crm' ),
		'label_live'        => __( 'Chat with a person', 'mankai-crm' ),
		'anything_else'     => __( 'Anything else I can help you with?', 'mankai-crm' ),
		'pick_session'      => __( 'Which one sounds like you?', 'mankai-crm' ),
		'assistant_back'    => __( 'You are back with {assistant}. Happy to help!', 'mankai-crm' ),
		'date_intro'        => __( 'Pick a day and I will check it for you.', 'mankai-crm' ),
		'date_type_prompt'  => __( 'Fun! What kind of session are you thinking of?', 'mankai-crm' ),
		'date_open'         => __( 'Good news, {date} is open!', 'mankai-crm' ),
		'date_open_types'   => __( 'These sessions fit that day. Which one?', 'mankai-crm' ),
		'date_pick_time'    => __( 'Pick a time and I will hold it for you while you book.', 'mankai-crm' ),
		'date_unavailable'  => __( 'Sorry, {date} is not available.', 'mankai-crm' ),
		'alt_intro'         => __( 'These days near {date} are open. Want one of these?', 'mankai-crm' ),
		'alt_pick_time'     => __( 'Great pick! Which time on {date} works for you?', 'mankai-crm' ),
		'alt_none'          => __( 'I could not find an open day near {date}. Leave a message and {studio} will find one with you.', 'mankai-crm' ),
		'hold_made'         => __( 'Done! {time} on {date} is held for you for {minutes} minutes. Book now to make it yours.', 'mankai-crm' ),
		'hold_ended'        => __( 'The hold ran out. Pick the time again and I will hold it.', 'mankai-crm' ),
		'hold_taken'        => __( 'Oh, that time was just taken. Here are the other times that day.', 'mankai-crm' ),
		'hold_limit'        => __( 'I cannot hold another time right now. Try again in a few minutes, or book from the link.', 'mankai-crm' ),
		'book_no_hold'      => __( 'You can book {date} on the booking page. I am not holding it, so book soon.', 'mankai-crm' ),
		'packages_intro'    => __( 'Here is what {studio} offers. Have a look!', 'mankai-crm' ),
		'where_intro'       => __( 'Here is where {studio} shoots.', 'mankai-crm' ),
		'hours_intro'       => __( '{studio} is usually around on these days.', 'mankai-crm' ),
		'hours_reply'       => __( 'Messages usually get an answer by {reply_by}.', 'mankai-crm' ),
		'portal_in'         => __( 'Here are the places in your client portal.', 'mankai-crm' ),
		'portal_out'        => __( 'Sign in to your client portal to see your galleries and orders. You can get a sign-in code by email, too.', 'mankai-crm' ),
		'how_intro'         => __( 'Booking with {studio} is easy. Here is how it goes.', 'mankai-crm' ),
		'how_choose'        => __( 'Choose your session and a day on the booking page.', 'mankai-crm' ),
		'how_pay_full'      => __( 'You pay in full when you book to save your day.', 'mankai-crm' ),
		'how_pay_deposit'   => __( 'A {amount} deposit when you book saves your day.', 'mankai-crm' ),
		'how_contract'      => __( 'You sign a short agreement online.', 'mankai-crm' ),
		'how_questionnaire' => __( 'You fill in a quick questionnaire so we can plan your session together.', 'mankai-crm' ),
		'how_plan'          => __( 'You can spread the rest over a payment plan.', 'mankai-crm' ),
		'how_notice'        => __( 'Please book at least {notice} ahead.', 'mankai-crm' ),
		'how_changes'       => __( 'Need to change or cancel? {policy}', 'mankai-crm' ),
		'how_delivery'      => __( 'Your gallery is usually ready within {delivery}.', 'mankai-crm' ),
		'message_intro'     => __( 'Leave your name, email and question, and {studio} will get back to you.', 'mankai-crm' ),
		'message_thanks'    => __( 'Thanks, {name}! {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'message_confirm'   => __( 'We sent a 6-digit code to {email}. Type it below so {studio} can reply by email.', 'mankai-crm' ),
		'message_auto'      => __( 'Thanks for your message! {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_intro'        => __( 'Let me see if someone from {studio} is free to chat right now.', 'mankai-crm' ),
		'live_waiting'      => __( 'Asking {studio} now. This can take up to a minute.', 'mankai-crm' ),
		'live_accepted'     => __( 'Good news, someone from {studio} is here to chat!', 'mankai-crm' ),
		'live_joined'       => __( "You're now chatting with {staff}.", 'mankai-crm' ),
		'live_left'         => __( '{staff} left the chat.', 'mankai-crm' ),
		'live_declined'     => __( 'Sorry, nobody can chat right now. I can still help here, or you can leave a message.', 'mankai-crm' ),
		'live_timeout'      => __( 'Nobody could join in time. I can still help here, or leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_offline'      => __( 'Nobody is online right now. Leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
	);
}

/**
 * Sales: gently steers toward booking, puts the packages forward and ends answers with a nudge.
 *
 * @return array<string,string> Line key => text.
 */
function mankai_gchat_preset_sales() {
	return array(
		'assistant_label'   => __( '{studio} assistant', 'mankai-crm' ),
		'greeting'          => __( 'Hi, I am {assistant}. Looking for a date? I can check it now and hold a time while you book.', 'mankai-crm' ),
		'greeting_note'     => __( 'I am an automated assistant. Pick a topic, or ask for a person.', 'mankai-crm' ),
		'label_dates'       => __( 'Check my date', 'mankai-crm' ),
		'label_packages'    => __( 'See packages and prices', 'mankai-crm' ),
		'label_how'         => __( 'How booking works', 'mankai-crm' ),
		'label_where'       => __( 'Where we shoot', 'mankai-crm' ),
		'label_hours'       => __( 'Hours and replies', 'mankai-crm' ),
		'label_portal'      => __( 'My gallery or order', 'mankai-crm' ),
		'label_message'     => __( 'Something else', 'mankai-crm' ),
		'label_live'        => __( 'Talk to a person', 'mankai-crm' ),
		'anything_else'     => __( 'Ready to book? Check a date, or ask me anything else.', 'mankai-crm' ),
		'pick_session'      => __( 'Which session are you booking?', 'mankai-crm' ),
		'assistant_back'    => __( 'You are back with {assistant}. Want me to check a date for you?', 'mankai-crm' ),
		'date_intro'        => __( 'Pick your day and I will tell you right away if it is open.', 'mankai-crm' ),
		'date_type_prompt'  => __( 'Which session are you booking?', 'mankai-crm' ),
		'date_open'         => __( 'Great news: {date} is open.', 'mankai-crm' ),
		'date_open_types'   => __( 'These sessions are open that day. Pick one to see the times:', 'mankai-crm' ),
		'date_pick_time'    => __( 'Pick a time and I will hold it while you book, so nobody else can take it.', 'mankai-crm' ),
		'date_unavailable'  => __( 'Sorry, {date} is not available.', 'mankai-crm' ),
		'alt_intro'         => __( 'These days near {date} are open. Pick one and I will show you the times.', 'mankai-crm' ),
		'alt_pick_time'     => __( 'Which time on {date} works for you? I will hold it while you book.', 'mankai-crm' ),
		'alt_none'          => __( 'I could not find an open day near {date}. Leave a message and {studio} will find a date with you.', 'mankai-crm' ),
		'hold_made'         => __( '{time} on {date} is held for you for {minutes} minutes. Book now to make it yours.', 'mankai-crm' ),
		'hold_ended'        => __( 'The hold ended. Pick the time again and I will hold it, or book from the link.', 'mankai-crm' ),
		'hold_taken'        => __( 'That time was just taken. Here are the other times that day. Pick one and I will hold it.', 'mankai-crm' ),
		'hold_limit'        => __( 'I cannot hold another time right now. Please try again in a few minutes, or book from the link.', 'mankai-crm' ),
		'book_no_hold'      => __( 'You can book {date} on the booking page now. I am not holding it, so book soon to keep it.', 'mankai-crm' ),
		'packages_intro'    => __( 'Here is what {studio} offers. Pick one to see what is included and book it.', 'mankai-crm' ),
		'where_intro'       => __( 'Here is where {studio} shoots. Found your spot? Check a date next.', 'mankai-crm' ),
		'hours_intro'       => __( '{studio} is generally available on these days.', 'mankai-crm' ),
		'hours_reply'       => __( 'Messages are answered by {reply_by}. Or check a date now and book in a few minutes.', 'mankai-crm' ),
		'portal_in'         => __( 'Here are the places in your client portal. Planning your next session? Check a date anytime.', 'mankai-crm' ),
		'portal_out'        => __( 'Sign in to your client portal to see your galleries and orders. You can ask for a sign-in code by email.', 'mankai-crm' ),
		'how_intro'         => __( 'Booking with {studio} takes a few minutes. Here is how it works.', 'mankai-crm' ),
		'how_choose'        => __( 'Choose your session and a day on the booking page. I can check your date first.', 'mankai-crm' ),
		'how_pay_full'      => __( 'You pay in full when you book, and your day is yours.', 'mankai-crm' ),
		'how_pay_deposit'   => __( 'A {amount} deposit when you book reserves your day.', 'mankai-crm' ),
		'how_contract'      => __( 'You sign a short agreement online.', 'mankai-crm' ),
		'how_questionnaire' => __( 'You fill in a short questionnaire so your session is planned around you.', 'mankai-crm' ),
		'how_plan'          => __( 'Payment plans are available for the balance, so you can book now and spread the cost.', 'mankai-crm' ),
		'how_notice'        => __( 'Book at least {notice} ahead to get your day.', 'mankai-crm' ),
		'how_changes'       => __( 'Changing or cancelling: {policy}', 'mankai-crm' ),
		'how_delivery'      => __( 'Your gallery is usually ready within {delivery}.', 'mankai-crm' ),
		'message_intro'     => __( 'Leave your name, email and question and {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'message_thanks'    => __( 'Thanks, {name}. {studio} will reply by {reply_by}. In the meantime, I can check a date for you.', 'mankai-crm' ),
		'message_confirm'   => __( 'We sent a 6-digit code to {email}. Type it below so {studio} can reply to you by email.', 'mankai-crm' ),
		'message_auto'      => __( 'Thanks for your message. {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_intro'        => __( 'I will check whether someone from {studio} is free to chat and help you book.', 'mankai-crm' ),
		'live_waiting'      => __( 'Asking {studio} now. This can take up to a minute.', 'mankai-crm' ),
		'live_accepted'     => __( 'Good news, someone from {studio} is here to help you book.', 'mankai-crm' ),
		'live_joined'       => __( "You're now chatting with {staff}.", 'mankai-crm' ),
		'live_left'         => __( '{staff} left the chat.', 'mankai-crm' ),
		'live_declined'     => __( 'Sorry, nobody can chat right now. I can still check a date for you, or you can leave a message.', 'mankai-crm' ),
		'live_timeout'      => __( 'Nobody could join in time. I can still check a date for you, or leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_offline'      => __( 'Nobody is online to chat right now. Leave a message and {studio} will reply by {reply_by}, or check a date now.', 'mankai-crm' ),
	);
}

/**
 * Calm and professional: short, polished and a little more formal.
 *
 * @return array<string,string> Line key => text.
 */
function mankai_gchat_preset_calm() {
	return array(
		'assistant_label'   => __( '{studio} assistant', 'mankai-crm' ),
		'greeting'          => __( 'Hello. I am {assistant}. How may I help you today?', 'mankai-crm' ),
		'greeting_note'     => __( 'This is an automated assistant. Choose a topic, or ask to speak with a member of the studio.', 'mankai-crm' ),
		'label_dates'       => __( 'Check availability', 'mankai-crm' ),
		'label_packages'    => __( 'Packages and pricing', 'mankai-crm' ),
		'label_how'         => __( 'How booking works', 'mankai-crm' ),
		'label_where'       => __( 'Locations', 'mankai-crm' ),
		'label_hours'       => __( 'Hours and replies', 'mankai-crm' ),
		'label_portal'      => __( 'My gallery or order', 'mankai-crm' ),
		'label_message'     => __( 'Something else', 'mankai-crm' ),
		'label_live'        => __( 'Speak with a person', 'mankai-crm' ),
		'anything_else'     => __( 'Is there anything else I can help with?', 'mankai-crm' ),
		'pick_session'      => __( 'Which session would you like?', 'mankai-crm' ),
		'assistant_back'    => __( 'You are now back with {assistant}.', 'mankai-crm' ),
		'date_intro'        => __( 'Choose a date to check its availability.', 'mankai-crm' ),
		'date_type_prompt'  => __( 'Which type of session is this for?', 'mankai-crm' ),
		'date_open'         => __( '{date} is available.', 'mankai-crm' ),
		'date_open_types'   => __( 'The following sessions are available that day:', 'mankai-crm' ),
		'date_pick_time'    => __( 'Choose a time. It will be held for you while you complete your booking.', 'mankai-crm' ),
		'date_unavailable'  => __( '{date} is not available.', 'mankai-crm' ),
		'alt_intro'         => __( 'The following dates near {date} are available.', 'mankai-crm' ),
		'alt_pick_time'     => __( 'Which time on {date} would you prefer?', 'mankai-crm' ),
		'alt_none'          => __( 'There are no available dates near {date}. Please leave a message and {studio} will be in touch.', 'mankai-crm' ),
		'hold_made'         => __( '{time} on {date} is held for you for {minutes} minutes. Please complete your booking to confirm it.', 'mankai-crm' ),
		'hold_ended'        => __( 'The hold has expired. Choose the time again to hold it.', 'mankai-crm' ),
		'hold_taken'        => __( 'That time is no longer available. These times remain on that day.', 'mankai-crm' ),
		'hold_limit'        => __( 'Another time cannot be held at the moment. Please try again shortly, or book using the link.', 'mankai-crm' ),
		'book_no_hold'      => __( '{date} can be booked on the booking page. It is not held, so please book soon.', 'mankai-crm' ),
		'packages_intro'    => __( 'These are the sessions {studio} offers.', 'mankai-crm' ),
		'where_intro'       => __( '{studio} photographs at these locations.', 'mankai-crm' ),
		'hours_intro'       => __( '{studio} is generally available on the following days.', 'mankai-crm' ),
		'hours_reply'       => __( 'Messages are answered by {reply_by}.', 'mankai-crm' ),
		'portal_in'         => __( 'These are the sections of your client portal.', 'mankai-crm' ),
		'portal_out'        => __( 'Please sign in to your client portal to view your galleries and orders. A sign-in code can be sent by email.', 'mankai-crm' ),
		'how_intro'         => __( 'Booking with {studio} works as follows.', 'mankai-crm' ),
		'how_choose'        => __( 'Choose your session and date on the booking page.', 'mankai-crm' ),
		'how_pay_full'      => __( 'Payment in full is due at booking to reserve your date.', 'mankai-crm' ),
		'how_pay_deposit'   => __( 'A deposit of {amount} is due at booking to reserve your date.', 'mankai-crm' ),
		'how_contract'      => __( 'You sign a short agreement online.', 'mankai-crm' ),
		'how_questionnaire' => __( 'You complete a short questionnaire so your session can be planned.', 'mankai-crm' ),
		'how_plan'          => __( 'A payment plan is available for the balance.', 'mankai-crm' ),
		'how_notice'        => __( 'Please book at least {notice} in advance.', 'mankai-crm' ),
		'how_changes'       => __( 'Changes and cancellations: {policy}', 'mankai-crm' ),
		'how_delivery'      => __( 'Your gallery is typically delivered within {delivery}.', 'mankai-crm' ),
		'message_intro'     => __( 'Please leave your name, email and question. {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'message_thanks'    => __( 'Thank you, {name}. {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'message_confirm'   => __( 'A 6-digit code was sent to {email}. Please type it below so {studio} can reply by email.', 'mankai-crm' ),
		'message_auto'      => __( 'Thank you for your message. {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_intro'        => __( 'I will check whether a member of {studio} is available to chat.', 'mankai-crm' ),
		'live_waiting'      => __( 'Contacting {studio}. This may take up to a minute.', 'mankai-crm' ),
		'live_accepted'     => __( 'A member of {studio} is now available to chat.', 'mankai-crm' ),
		'live_joined'       => __( 'You are now chatting with {staff}.', 'mankai-crm' ),
		'live_left'         => __( '{staff} has left the chat.', 'mankai-crm' ),
		'live_declined'     => __( 'No one is available to chat at the moment. I can still help here, or you may leave a message.', 'mankai-crm' ),
		'live_timeout'      => __( 'No one was able to join in time. You may leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_offline'      => __( 'No one is available to chat at the moment. Please leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
	);
}

/**
 * Warm and personal: gentle and heartfelt, for family, newborn and maternity studios.
 *
 * @return array<string,string> Line key => text.
 */
function mankai_gchat_preset_warm() {
	return array(
		'assistant_label'   => __( '{studio} assistant', 'mankai-crm' ),
		'greeting'          => __( 'Hello, and welcome. I am {assistant}, here to help you plan photos you will treasure.', 'mankai-crm' ),
		'greeting_note'     => __( 'Just so you know, I am an automated assistant. Choose a topic, or ask for a person whenever you like.', 'mankai-crm' ),
		'label_dates'       => __( 'Is my day free?', 'mankai-crm' ),
		'label_packages'    => __( 'Sessions and prices', 'mankai-crm' ),
		'label_how'         => __( 'How booking works', 'mankai-crm' ),
		'label_where'       => __( 'Where sessions happen', 'mankai-crm' ),
		'label_hours'       => __( 'When you will hear back', 'mankai-crm' ),
		'label_portal'      => __( 'My gallery or order', 'mankai-crm' ),
		'label_message'     => __( 'Something else', 'mankai-crm' ),
		'label_live'        => __( 'Talk with someone', 'mankai-crm' ),
		'anything_else'     => __( 'Is there anything else I can help you with?', 'mankai-crm' ),
		'pick_session'      => __( 'Which session feels right for you?', 'mankai-crm' ),
		'assistant_back'    => __( 'You are back with {assistant}. Take all the time you need.', 'mankai-crm' ),
		'date_intro'        => __( 'Choose a day that feels right and I will check it for you.', 'mankai-crm' ),
		'date_type_prompt'  => __( 'What kind of session would you love?', 'mankai-crm' ),
		'date_open'         => __( 'Lovely, {date} is open.', 'mankai-crm' ),
		'date_open_types'   => __( 'These sessions fit that day. Which one feels right?', 'mankai-crm' ),
		'date_pick_time'    => __( 'Choose a time and I will keep it for you while you book.', 'mankai-crm' ),
		'date_unavailable'  => __( 'I am sorry, {date} is not available.', 'mankai-crm' ),
		'alt_intro'         => __( 'These days near {date} are still open. Would one of them work for you?', 'mankai-crm' ),
		'alt_pick_time'     => __( 'Which time on {date} suits you best?', 'mankai-crm' ),
		'alt_none'          => __( 'I could not find an open day near {date}. Leave a message and {studio} will gladly find one with you.', 'mankai-crm' ),
		'hold_made'         => __( 'I am holding {time} on {date} for you for {minutes} minutes. Book now to make it yours.', 'mankai-crm' ),
		'hold_ended'        => __( 'The hold has ended. Choose the time again and I will keep it for you.', 'mankai-crm' ),
		'hold_taken'        => __( 'I am sorry, that time was just taken. Here are the other times that day.', 'mankai-crm' ),
		'hold_limit'        => __( 'I cannot hold another time just now. Please try again in a few minutes, or book from the link.', 'mankai-crm' ),
		'book_no_hold'      => __( 'You can book {date} on the booking page. I am not holding it, so it is best to book soon.', 'mankai-crm' ),
		'packages_intro'    => __( 'Here is what {studio} offers. Take your time looking.', 'mankai-crm' ),
		'where_intro'       => __( 'These are the places {studio} photographs.', 'mankai-crm' ),
		'hours_intro'       => __( '{studio} is usually around on these days.', 'mankai-crm' ),
		'hours_reply'       => __( 'You will usually hear back by {reply_by}.', 'mankai-crm' ),
		'portal_in'         => __( 'Here are the places in your client portal.', 'mankai-crm' ),
		'portal_out'        => __( 'Sign in to your client portal to see your galleries and orders. A sign-in code can be sent to your email.', 'mankai-crm' ),
		'how_intro'         => __( 'Booking with {studio} is simple. Here is how it goes.', 'mankai-crm' ),
		'how_choose'        => __( 'Choose your session and a day on the booking page.', 'mankai-crm' ),
		'how_pay_full'      => __( 'You pay in full when you book, and your day is saved for you.', 'mankai-crm' ),
		'how_pay_deposit'   => __( 'A {amount} deposit when you book saves your day.', 'mankai-crm' ),
		'how_contract'      => __( 'You sign a short agreement online.', 'mankai-crm' ),
		'how_questionnaire' => __( 'You answer a few gentle questions so your session feels like you.', 'mankai-crm' ),
		'how_plan'          => __( 'You can spread the rest over a payment plan.', 'mankai-crm' ),
		'how_notice'        => __( 'Please book at least {notice} ahead.', 'mankai-crm' ),
		'how_changes'       => __( 'If your plans change: {policy}', 'mankai-crm' ),
		'how_delivery'      => __( 'Your gallery is usually ready within {delivery}.', 'mankai-crm' ),
		'message_intro'     => __( 'Leave your name, email and question, and {studio} will be in touch.', 'mankai-crm' ),
		'message_thanks'    => __( 'Thank you, {name}. {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'message_confirm'   => __( 'We sent a 6-digit code to {email}. Please type it below so {studio} can reply by email.', 'mankai-crm' ),
		'message_auto'      => __( 'Thank you for reaching out. {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_intro'        => __( 'Let me see if someone from {studio} is free to chat with you.', 'mankai-crm' ),
		'live_waiting'      => __( 'Asking {studio} now. This can take up to a minute.', 'mankai-crm' ),
		'live_accepted'     => __( 'Someone from {studio} is here to chat with you.', 'mankai-crm' ),
		'live_joined'       => __( 'You are now chatting with {staff}.', 'mankai-crm' ),
		'live_left'         => __( '{staff} left the chat.', 'mankai-crm' ),
		'live_declined'     => __( 'I am sorry, nobody can chat right now. I can still help here, or you can leave a message.', 'mankai-crm' ),
		'live_timeout'      => __( 'I am sorry, nobody could join in time. I can still help here, or leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_offline'      => __( 'Nobody is online right now. Leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
	);
}

/**
 * Short and simple: the fewest words, just the facts.
 *
 * @return array<string,string> Line key => text.
 */
function mankai_gchat_preset_short() {
	return array(
		'assistant_label'   => __( '{studio} assistant', 'mankai-crm' ),
		'greeting'          => __( 'Hi. I am {assistant}. Ask me about dates, prices or booking.', 'mankai-crm' ),
		'greeting_note'     => __( 'Automated assistant. Pick a topic or ask for a person.', 'mankai-crm' ),
		'label_dates'       => __( 'Check a date', 'mankai-crm' ),
		'label_packages'    => __( 'Prices', 'mankai-crm' ),
		'label_how'         => __( 'Booking', 'mankai-crm' ),
		'label_where'       => __( 'Locations', 'mankai-crm' ),
		'label_hours'       => _x( 'Hours', 'business opening hours', 'mankai-crm' ),
		'label_portal'      => __( 'Gallery or order', 'mankai-crm' ),
		'label_message'     => __( 'Other question', 'mankai-crm' ),
		'label_live'        => __( 'Ask a person', 'mankai-crm' ),
		'anything_else'     => __( 'Anything else?', 'mankai-crm' ),
		'pick_session'      => __( 'Which session?', 'mankai-crm' ),
		'assistant_back'    => __( 'Back with {assistant}.', 'mankai-crm' ),
		'date_intro'        => __( 'Pick a day.', 'mankai-crm' ),
		'date_type_prompt'  => __( 'Which session?', 'mankai-crm' ),
		'date_open'         => __( '{date} is open.', 'mankai-crm' ),
		'date_open_types'   => __( 'Open that day:', 'mankai-crm' ),
		'date_pick_time'    => __( 'Pick a time. I will hold it while you book.', 'mankai-crm' ),
		'date_unavailable'  => __( '{date} is not available.', 'mankai-crm' ),
		'alt_intro'         => __( 'Open near {date}:', 'mankai-crm' ),
		'alt_pick_time'     => __( 'Pick a time on {date}.', 'mankai-crm' ),
		'alt_none'          => __( 'Nothing open near {date}. Leave a message and {studio} will help.', 'mankai-crm' ),
		'hold_made'         => __( '{time} on {date} is held for {minutes} minutes. Book now to keep it.', 'mankai-crm' ),
		'hold_ended'        => __( 'The hold ended. Pick the time again.', 'mankai-crm' ),
		'hold_taken'        => __( 'That time is gone. Other times that day:', 'mankai-crm' ),
		'hold_limit'        => __( 'I cannot hold another time now. Try again soon, or book from the link.', 'mankai-crm' ),
		'book_no_hold'      => __( 'Book {date} on the booking page. It is not held.', 'mankai-crm' ),
		'packages_intro'    => __( 'Sessions at {studio}:', 'mankai-crm' ),
		'where_intro'       => __( 'Where {studio} shoots:', 'mankai-crm' ),
		'hours_intro'       => __( 'Usual days at {studio}:', 'mankai-crm' ),
		'hours_reply'       => __( 'Replies by {reply_by}.', 'mankai-crm' ),
		'portal_in'         => __( 'Your client portal:', 'mankai-crm' ),
		'portal_out'        => __( 'Sign in to your client portal for galleries and orders. You can get a code by email.', 'mankai-crm' ),
		'how_intro'         => __( 'Booking with {studio}:', 'mankai-crm' ),
		'how_choose'        => __( 'Pick a session and a day on the booking page.', 'mankai-crm' ),
		'how_pay_full'      => __( 'Pay in full to book.', 'mankai-crm' ),
		'how_pay_deposit'   => __( 'A {amount} deposit books your day.', 'mankai-crm' ),
		'how_contract'      => __( 'Sign a short agreement online.', 'mankai-crm' ),
		'how_questionnaire' => __( 'Fill in a short questionnaire.', 'mankai-crm' ),
		'how_plan'          => __( 'Payment plans available.', 'mankai-crm' ),
		'how_notice'        => __( 'Book at least {notice} ahead.', 'mankai-crm' ),
		'how_changes'       => __( 'Changes: {policy}', 'mankai-crm' ),
		'how_delivery'      => __( 'Gallery within {delivery}.', 'mankai-crm' ),
		'message_intro'     => __( 'Leave your name, email and question. {studio} will reply.', 'mankai-crm' ),
		'message_thanks'    => __( 'Thanks, {name}. Reply by {reply_by}.', 'mankai-crm' ),
		'message_confirm'   => __( 'Type the code sent to {email} so {studio} can reply.', 'mankai-crm' ),
		'message_auto'      => __( 'Thanks. {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_intro'        => __( 'Checking if someone from {studio} is free.', 'mankai-crm' ),
		'live_waiting'      => __( 'Asking {studio}. Up to a minute.', 'mankai-crm' ),
		'live_accepted'     => __( 'Someone from {studio} is here.', 'mankai-crm' ),
		'live_joined'       => __( 'Now chatting with {staff}.', 'mankai-crm' ),
		'live_left'         => __( '{staff} left.', 'mankai-crm' ),
		'live_declined'     => __( 'Nobody can chat now. I can still help, or leave a message.', 'mankai-crm' ),
		'live_timeout'      => __( 'Nobody joined in time. Leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_offline'      => __( 'Nobody is online. Leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
	);
}

/**
 * Playful: light and fun, for seniors, brand and event studios.
 *
 * @return array<string,string> Line key => text.
 */
function mankai_gchat_preset_playful() {
	return array(
		'assistant_label'   => __( '{studio} assistant', 'mankai-crm' ),
		'greeting'          => __( 'Hey there! I am {assistant}. Want to check a date or peek at the packages?', 'mankai-crm' ),
		'greeting_note'     => __( 'Heads up: I am an automated assistant. Pick a topic, or ask for a person anytime.', 'mankai-crm' ),
		'label_dates'       => __( 'Is my date open?', 'mankai-crm' ),
		'label_packages'    => __( 'Show me the packages', 'mankai-crm' ),
		'label_how'         => __( 'How does booking work?', 'mankai-crm' ),
		'label_where'       => __( 'Where do you shoot?', 'mankai-crm' ),
		'label_hours'       => __( 'When do you reply?', 'mankai-crm' ),
		'label_portal'      => __( 'My gallery or order', 'mankai-crm' ),
		'label_message'     => __( 'Something else', 'mankai-crm' ),
		'label_live'        => __( 'Chat with a person', 'mankai-crm' ),
		'anything_else'     => __( 'What else can I help with?', 'mankai-crm' ),
		'pick_session'      => __( 'Which one is calling your name?', 'mankai-crm' ),
		'assistant_back'    => __( 'And you are back with {assistant}. What next?', 'mankai-crm' ),
		'date_intro'        => __( 'Pick a day and I will take a look.', 'mankai-crm' ),
		'date_type_prompt'  => __( 'Fun! What are we shooting?', 'mankai-crm' ),
		'date_open'         => __( 'Yes! {date} is open.', 'mankai-crm' ),
		'date_open_types'   => __( 'These sessions fit that day. Which one is yours?', 'mankai-crm' ),
		'date_pick_time'    => __( 'Pick a time and I will hold it for you while you book.', 'mankai-crm' ),
		'date_unavailable'  => __( 'Oh no, {date} is not available.', 'mankai-crm' ),
		'alt_intro'         => __( 'But these days near {date} are open. Any of these work?', 'mankai-crm' ),
		'alt_pick_time'     => __( 'Nice pick! Which time on {date}?', 'mankai-crm' ),
		'alt_none'          => __( 'Hmm, nothing is open near {date}. Leave a message and {studio} will find a date with you.', 'mankai-crm' ),
		'hold_made'         => __( 'Done! {time} on {date} is yours for {minutes} minutes. Book now to make it official.', 'mankai-crm' ),
		'hold_ended'        => __( 'Time ran out on the hold. Pick the time again and I will grab it.', 'mankai-crm' ),
		'hold_taken'        => __( 'Someone just snagged that time. Here are the others that day.', 'mankai-crm' ),
		'hold_limit'        => __( 'I cannot hold another time right now. Try again in a few minutes, or book from the link.', 'mankai-crm' ),
		'book_no_hold'      => __( 'You can book {date} on the booking page. I am not holding it, so do not wait too long.', 'mankai-crm' ),
		'packages_intro'    => __( 'Here is the good stuff {studio} offers.', 'mankai-crm' ),
		'where_intro'       => __( 'Here is where {studio} makes the magic happen.', 'mankai-crm' ),
		'hours_intro'       => __( '{studio} is usually around on these days.', 'mankai-crm' ),
		'hours_reply'       => __( 'Messages usually get an answer by {reply_by}.', 'mankai-crm' ),
		'portal_in'         => __( 'Here is everything in your client portal.', 'mankai-crm' ),
		'portal_out'        => __( 'Sign in to your client portal to see your galleries and orders. No password handy? Get a sign-in code by email.', 'mankai-crm' ),
		'how_intro'         => __( 'Booking with {studio} is quick. Here is the plan.', 'mankai-crm' ),
		'how_choose'        => __( 'Pick your session and a day on the booking page.', 'mankai-crm' ),
		'how_pay_full'      => __( 'Pay in full when you book and the day is yours.', 'mankai-crm' ),
		'how_pay_deposit'   => __( 'A {amount} deposit when you book locks in your day.', 'mankai-crm' ),
		'how_contract'      => __( 'Sign a short agreement online.', 'mankai-crm' ),
		'how_questionnaire' => __( 'Fill in a quick questionnaire so we can plan something fun.', 'mankai-crm' ),
		'how_plan'          => __( 'Want to spread out the rest? There is a payment plan.', 'mankai-crm' ),
		'how_notice'        => __( 'Book at least {notice} ahead.', 'mankai-crm' ),
		'how_changes'       => __( 'Plans change, we get it: {policy}', 'mankai-crm' ),
		'how_delivery'      => __( 'Your gallery usually lands within {delivery}.', 'mankai-crm' ),
		'message_intro'     => __( 'Drop your name, email and question, and {studio} will get back to you.', 'mankai-crm' ),
		'message_thanks'    => __( 'Got it, {name}! {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'message_confirm'   => __( 'We sent a code to {email}. Type it below so {studio} can reply by email.', 'mankai-crm' ),
		'message_auto'      => __( 'Thanks for the message! {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_intro'        => __( 'Let me see who from {studio} is around to chat.', 'mankai-crm' ),
		'live_waiting'      => __( 'Pinging {studio} now. This can take up to a minute.', 'mankai-crm' ),
		'live_accepted'     => __( 'Yay, someone from {studio} is here to chat!', 'mankai-crm' ),
		'live_joined'       => __( "You're now chatting with {staff}.", 'mankai-crm' ),
		'live_left'         => __( '{staff} left the chat.', 'mankai-crm' ),
		'live_declined'     => __( 'Nobody can chat right now. I am still here to help, or you can leave a message.', 'mankai-crm' ),
		'live_timeout'      => __( 'Nobody could make it in time. I can still help here, or leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
		'live_offline'      => __( 'Everyone is away right now. Leave a message and {studio} will reply by {reply_by}.', 'mankai-crm' ),
	);
}
