<?php
/**
 * Phone app: a live chat request, in a sheet.
 *
 * A visitor who asks the chat assistant for a person makes a request that waits about a minute
 * (src/features/guided-chat/live-handoff.php). On the phone app it shows in this sheet, on whichever page the person
 * is: who is asking and what they looked at, the seconds left, then Not now and Accept (green). It opens two ways:
 * the shared request poll (assets/js/guided-chat-staff.js) hands this sheet its rows instead of drawing the desktop
 * cards, and a tapped notice about one request (src/phone-app/push/events-guided-chat.php) opens Messages with
 * ?gchat_request=<id>, plus gchat_answer=accept when its Accept button was tapped. Either way the answer goes through
 * the same REST call the desktop card makes, as the signed-in person, and Accept lands in the new conversation's phone
 * thread. A request that is over says so in plain words. The script is assets/js/mobile/chat-request.js, the look
 * assets/css/mobile/mobile-10-chat-request.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_footer', 'mankai_mobile_chat_request_print', 26 );

/** The sheet's element id. */
const MANKAI_MOBILE_CHAT_REQUEST_SHEET = 'cpm-sheet-chat-request';

/**
 * Whether this page gets the sheet: a phone app page where the request poll runs (staff, with the chat assistant,
 * its live chat requests and the chat bubble switched on; src/features/guided-chat/staff-requests.php).
 *
 * @return bool
 */
function mankai_mobile_chat_request_wanted() {
	return function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface()
		&& function_exists( 'mankai_mobile_sheet' ) && wp_script_is( 'mankai-guided-chat-staff', 'enqueued' );
}

/**
 * The words the script puts in the sheet.
 *
 * @return array<string,string>
 */
function mankai_mobile_chat_request_strings() {
	return array(
		'visitor'     => __( 'A website visitor', 'mankai-crm' ),
		'secondsOne'  => __( '1 second left', 'mankai-crm' ),
		/* translators: %d: seconds the visitor will still wait. */
		'secondsMany' => __( '%d seconds left', 'mankai-crm' ),
		'opening'     => __( 'Opening the chat…', 'mankai-crm' ),
		'taken'       => __( 'Someone else answered this chat.', 'mankai-crm' ),
		'ended'       => __( 'This chat request has ended.', 'mankai-crm' ),
		'yours'       => __( 'You answered this chat.', 'mankai-crm' ),
		'error'       => __( 'That did not work. Try again.', 'mankai-crm' ),
	);
}

/**
 * The sheet's body: who is asking, the seconds left, the line that says how it ended, and the two footers (the answers
 * while it waits; Close, with Open chat for a chat this person took, once it is over).
 *
 * @return void
 */
function mankai_mobile_chat_request_body() {
	$sheet = MANKAI_MOBILE_CHAT_REQUEST_SHEET;
	?>
	<div class="cpm-chat-request">
		<div class="cpm-chat-request__who" data-cp-chat-who>
			<span class="cpm-chat-request__avatar" data-cp-chat-initial aria-hidden="true"></span>
			<span class="cpm-chat-request__words">
				<span class="cpm-chat-request__name" data-cp-chat-name></span>
				<span class="cpm-chat-request__summary" data-cp-chat-summary hidden></span>
			</span>
		</div>
		<div class="cpm-chat-request__clock" data-cp-chat-clock>
			<span class="cpm-chat-request__time" data-cp-chat-time></span>
			<span class="cpm-chat-request__bar" aria-hidden="true"><i data-cp-chat-fill></i></span>
		</div>
		<p class="cpm-chat-request__said" role="status" data-cp-chat-said hidden></p>
		<p class="cpm-form-msg" role="alert" data-cp-chat-error hidden></p>
	</div>
	<div class="cpm-sheet-form__actions" data-cp-chat-answers>
		<button type="button" class="cpm-action-secondary" data-cp-chat-answer="decline"><?php mankai_mobile_print_button_inner( __( 'Not now', 'mankai-crm' ) ); ?></button>
		<button type="button" class="cpm-action-primary cpm-action-primary--save" data-cp-chat-answer="accept"><?php mankai_mobile_print_button_inner( __( 'Accept', 'mankai-crm' ), 'check' ); ?></button>
	</div>
	<div class="cpm-sheet-form__actions" data-cp-chat-after hidden>
		<button type="button" class="cpm-action-secondary" data-sheet-close="<?php echo esc_attr( $sheet ); ?>"><?php mankai_mobile_print_button_inner( __( 'Close', 'mankai-crm' ) ); ?></button>
	</div>
	<template data-cp-chat-open>
		<a class="cpm-action-primary" href="#"><?php mankai_mobile_print_button_inner( __( 'Open chat', 'mankai-crm' ), 'message-circle' ); ?></a>
	</template>
	<?php
}

/**
 * Prints the sheet and its script at the end of a phone app page. The script needs the request poll, so it prints
 * after it.
 *
 * @return void
 */
function mankai_mobile_chat_request_print() {
	if ( ! mankai_mobile_chat_request_wanted() ) {
		return;
	}
	mankai_mobile_sheet( MANKAI_MOBILE_CHAT_REQUEST_SHEET, __( 'Someone wants to chat live', 'mankai-crm' ), 'mankai_mobile_chat_request_body' );
	mankai_portal_print_script_file(
		'mankai-mobile-chat-request',
		'assets/js/mobile/chat-request.js',
		array(
			'mankaiMobileChatRequest' => array(
				'sheetId' => MANKAI_MOBILE_CHAT_REQUEST_SHEET,
				'strings' => mankai_mobile_chat_request_strings(),
			),
		),
		array( 'mankai-guided-chat-staff' )
	);
}
