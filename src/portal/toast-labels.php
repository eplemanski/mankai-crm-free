<?php
/**
 * The fixed words of the toast messages, translated.
 *
 * The script assets/js/cp-portal-toast.js shows a title, a message and a hint for the saves, errors and notices the site itself
 * raises (a saved setting, a payment that failed, a request that did not reach the server). It reads the words from
 * window.mankaiToastLabels, printed just before it, and falls back to the English text when a key is missing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words of the toast script, by the key it asks for.
 *
 * @return array<string, string>
 */
function mankai_portal_toast_labels() {
	return array(
		'saved'                                => __( 'Saved', 'mankai-crm' ),
		'deleted'                              => __( 'Deleted', 'mankai-crm' ),
		'error'                                => __( 'Error', 'mankai-crm' ),
		'sessionSavedSuccessfully'             => __( 'Session saved successfully.', 'mankai-crm' ),
		'settingsSaved'                        => __( 'Settings saved.', 'mankai-crm' ),
		'integrationsSaved'                    => __( 'Integrations saved.', 'mankai-crm' ),
		'sessionTypeSaved'                     => __( 'Session type saved.', 'mankai-crm' ),
		'appointmentSaved'                     => __( 'Appointment saved.', 'mankai-crm' ),
		'paymentPlanPresetsSaved'              => __( 'Payment plan presets saved.', 'mankai-crm' ),
		'homeLocationSaved'                    => __( 'Home location saved.', 'mankai-crm' ),
		'done'                                 => __( 'Done', 'mankai-crm' ),
		'newCalendarLinkMadeGive'              => __( 'New calendar link made. Give it to your calendar app.', 'mankai-crm' ),
		'expenseSaved'                         => __( 'Expense saved.', 'mankai-crm' ),
		'emailEventSettingsSaved'              => __( 'Email event settings saved.', 'mankai-crm' ),
		'documentTemplateSaved'                => __( 'Document template saved.', 'mankai-crm' ),
		'workflowSaved'                        => __( 'Workflow saved.', 'mankai-crm' ),
		'paymentRecorded'                      => __( 'Payment recorded.', 'mankai-crm' ),
		'galleryCreated'                       => __( 'Gallery created.', 'mankai-crm' ),
		'gallerySelectionsDelivered'           => __( 'Gallery selections delivered.', 'mankai-crm' ),
		'emailTemplateSaved'                   => __( 'Email template saved.', 'mankai-crm' ),
		'preferencesSaved'                     => __( 'Preferences saved.', 'mankai-crm' ),
		'communicationSettingsSaved'           => __( 'Communication settings saved.', 'mankai-crm' ),
		'chatSettingsSaved'                    => __( 'Chat settings saved.', 'mankai-crm' ),
		'itemMovedToTrash'                     => __( 'Item moved to trash.', 'mankai-crm' ),
		'expenseMovedToTrash'                  => __( 'Expense moved to trash.', 'mankai-crm' ),
		'documentTemplateDeleted'              => __( 'Document template deleted.', 'mankai-crm' ),
		'workflowDeleted'                      => __( 'Workflow deleted.', 'mankai-crm' ),
		'emailTemplateDeleted'                 => __( 'Email template deleted.', 'mankai-crm' ),
		'formDeleted'                          => __( 'Form deleted.', 'mankai-crm' ),
		'theAmountWasReducedTo'                => __( 'The amount was reduced to the remaining balance because it exceeded what was owed.', 'mankai-crm' ),
		'invalidRecordForPayment'              => __( 'Invalid record for payment.', 'mankai-crm' ),
		'checkTheRecordAndTry'                 => __( 'Check the record and try again.', 'mankai-crm' ),
		'invalidPaymentAmount'                 => __( 'Invalid payment amount.', 'mankai-crm' ),
		'enterAValidAmount'                    => __( 'Enter a valid amount.', 'mankai-crm' ),
		'couldNotCreatePaymentRecord'          => __( 'Could not create payment record.', 'mankai-crm' ),
		'tryAgainOrContactSupport'             => __( 'Try again or contact support.', 'mankai-crm' ),
		'couldNotPostUpdate'                   => __( 'Could not post update.', 'mankai-crm' ),
		'pleaseTryAgain'                       => __( 'Please try again.', 'mankai-crm' ),
		'sessionUpdatePosted'                  => __( 'Session update posted.', 'mankai-crm' ),
		'sessionDetailsUpdated'                => __( 'Session details updated.', 'mankai-crm' ),
		'updateCannotBeEmpty'                  => __( 'Update cannot be empty.', 'mankai-crm' ),
		'writeAMessageAndTry'                  => __( 'Write a message and try again.', 'mankai-crm' ),
		'invalidSession'                       => __( 'Invalid session.', 'mankai-crm' ),
		'goBackAndTryAgain'                    => __( 'Go back and try again.', 'mankai-crm' ),
		'sessionTypeDeleted'                   => __( 'Session type deleted.', 'mankai-crm' ),
		'appointmentError'                     => __( 'Appointment error', 'mankai-crm' ),
		'checkTheFieldsAndTry'                 => __( 'Check the fields and try again.', 'mankai-crm' ),
		'appointmentBookedAndNotificationSent' => __( 'Appointment booked and notification sent.', 'mankai-crm' ),
		'couldNotSaveExpense'                  => __( 'Could not save expense.', 'mankai-crm' ),
		'paymentError'                         => __( 'Payment error', 'mankai-crm' ),
		'couldNotRecordPayment'                => __( 'Could not record payment.', 'mankai-crm' ),
		'pleaseTryAgainOrContact'              => __( 'Please try again or contact support.', 'mankai-crm' ),
		'sessionExpired'                       => __( 'Session expired', 'mankai-crm' ),
		'thisPageWasOpenToo'                   => __( 'This page was open too long, so it needs a reload.', 'mankai-crm' ),
		'reloadThePageAndTry'                  => __( 'Reload the page and try again.', 'mankai-crm' ),
		'notLoggedIn'                          => __( 'Not logged in', 'mankai-crm' ),
		'yourSessionMayHaveEnded'              => __( 'Your session may have ended.', 'mankai-crm' ),
		'logInAgainAndRetry'                   => __( 'Log in again and retry.', 'mankai-crm' ),
		'permissionDenied'                     => __( 'Permission denied', 'mankai-crm' ),
		'youDoNotHaveAccess'                   => __( 'You do not have access to this action.', 'mankai-crm' ),
		'contactAnAdministrator'               => __( 'Contact an administrator.', 'mankai-crm' ),
		'networkError'                         => __( 'Network error', 'mankai-crm' ),
		'couldNotReachTheServer'               => __( 'Could not reach the server.', 'mankai-crm' ),
		'checkYourInternetConnectionAnd'       => __( 'Check your internet connection and try again.', 'mankai-crm' ),
		'serverError'                          => __( 'Server error', 'mankai-crm' ),
		'somethingWentWrongOnThe'              => __( 'Something went wrong on the server.', 'mankai-crm' ),
		'tryAgainInAMoment'                    => __( 'Try again in a moment or contact support.', 'mankai-crm' ),
		'requestTimedOut'                      => __( 'Request timed out', 'mankai-crm' ),
		'theServerTookTooLong'                 => __( 'The server took too long to respond.', 'mankai-crm' ),
		'checkYourInput'                       => __( 'Check your input', 'mankai-crm' ),
		'someFieldsNeedCorrectingBefore'       => __( 'Some fields need correcting before saving.', 'mankai-crm' ),
		'reviewTheHighlightedFieldsAnd'        => __( 'Review the highlighted fields and try again.', 'mankai-crm' ),
		'notFound'                             => __( 'Not found', 'mankai-crm' ),
		'theRequestedItemCouldNot'             => __( 'The requested item could not be found.', 'mankai-crm' ),
		'itMayHaveBeenDeleted'                 => __( 'It may have been deleted. Refresh the page.', 'mankai-crm' ),
		'somethingWentWrong'                   => __( 'Something went wrong.', 'mankai-crm' ),
		'dismiss'                              => __( 'Dismiss', 'mankai-crm' ),
		/* translators: %s: a short reference code support can look up. */
		'ref'                                  => __( '(Ref: %s)', 'mankai-crm' ),
	);
}

/**
 * Hands the toast script its fixed words (the script only looks them up). Runs for the staff pages and the client portal.
 *
 * @return void
 */
function mankai_portal_localize_toast_labels() {
	static $done = false;
	if ( $done || ! wp_script_is( 'mankai-portal-toast', 'enqueued' ) ) {
		return;
	}
	$done = true;
	wp_localize_script( 'mankai-portal-toast', 'mankaiToastLabels', mankai_portal_toast_labels() );
}
add_action( 'admin_enqueue_scripts', 'mankai_portal_localize_toast_labels', 99 );
add_action( 'wp_enqueue_scripts', 'mankai_portal_localize_toast_labels', 99 );
