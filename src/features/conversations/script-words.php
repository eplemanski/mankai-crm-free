<?php
/**
 * The words the conversation scripts show, translated.
 *
 * The script assets/js/cp-conversation-poll.js (the thread: staff and client) and assets/js/cp-conv-staff-workspace.js (the staff
 * Messages page) read them from window.mankaiConversationWords, printed just before the poller; each keeps its English
 * as the fallback when this object is missing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words of the thread and the staff Messages page, by the key the scripts ask for.
 *
 * @return array<string, string>
 */
function mankai_conv_script_words() {
	return array(
		'imageGone'            => __( 'Image unavailable', 'mankai-crm' ),
		'fileGone'             => __( 'File unavailable', 'mankai-crm' ),
		'staff'                => __( 'Staff', 'mankai-crm' ),
		'client'               => __( 'Client', 'mankai-crm' ),
		'system'               => __( 'System', 'mankai-crm' ),
		'noteFlag'             => __( 'Internal note, not visible to the client', 'mankai-crm' ),
		'removeImage'          => __( 'Remove this image? It will show as unavailable.', 'mankai-crm' ),
		'uploading'            => __( 'Uploading…', 'mankai-crm' ),
		'finishing'            => __( 'Finishing…', 'mankai-crm' ),
		'remove'               => _x( 'Remove', 'button: take a picked file off the message', 'mankai-crm' ),
		'attachFail'           => __( 'That file could not be attached.', 'mankai-crm' ),
		'waitUploads'          => __( 'Please wait for the files to finish uploading.', 'mankai-crm' ),
		'sendFail'             => __( 'Could not send that message. Please try again.', 'mankai-crm' ),
		'taskFail'             => __( 'Could not update that task.', 'mankai-crm' ),
		'addNote'              => __( 'Add note', 'mankai-crm' ),
		'sendReply'            => __( 'Send reply', 'mankai-crm' ),
		'replyToken'           => __( 'This reply still contains an unresolved {token}. Resolve or remove it before sending.', 'mankai-crm' ),
		'templateToken'        => __( 'That template still has an unresolved token and was not inserted.', 'mankai-crm' ),
		'nudgeAgain'           => __( 'That action cannot be nudged again yet.', 'mankai-crm' ),
		'nudgeNone'            => __( 'No open action to nudge.', 'mankai-crm' ),
		'milestoneOption'      => __( 'Choose which milestone invoice…', 'mankai-crm' ),
		/* translators: %s: the name of a milestone invoice */
		'milestoneUnavailable' => __( '%s, not available', 'mankai-crm' ),
		'whichInvoice'         => __( 'Which invoice do you want to pay?', 'mankai-crm' ),
		'milestoneChoose'      => __( 'Choose which milestone invoice.', 'mankai-crm' ),
		'milestoneNone'        => __( 'This job has no milestone invoices yet.', 'mankai-crm' ),
		'previewFail'          => __( 'Could not preview this action.', 'mankai-crm' ),
		'destinationUrl'       => __( 'Destination URL', 'mankai-crm' ),
		'whatFor'              => __( 'What is it for?', 'mankai-crm' ),
		'chooseOne'            => __( 'Choose one…', 'mankai-crm' ),
		'customLink'           => __( 'Custom link', 'mankai-crm' ),
		'sendActionFail'       => __( 'Could not send that action.', 'mankai-crm' ),
		'bucketEmpty'          => __( 'No conversations in this bucket.', 'mankai-crm' ),
	);
}

/**
 * Hands the words to the poller just before the page prints its scripts (any page that enqueues it).
 *
 * @return void
 */
function mankai_conv_script_words_print() {
	static $done = false;
	if ( $done || ! wp_script_is( 'mankai-conversation-poll', 'enqueued' ) ) {
		return;
	}
	$done = true;
	wp_localize_script( 'mankai-conversation-poll', 'mankaiConversationWords', mankai_conv_script_words() );
}

add_action( 'wp_print_footer_scripts', 'mankai_conv_script_words_print', 1 );
add_action( 'admin_print_footer_scripts', 'mankai_conv_script_words_print', 1 );
add_action( 'wp_print_scripts', 'mankai_conv_script_words_print', 1 );
add_action( 'admin_print_scripts', 'mankai_conv_script_words_print', 1 );
