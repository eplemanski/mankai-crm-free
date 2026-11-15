<?php
/**
 * The quote editor's words for the browser-drawn editor (resource `quote-editor`, `strings`): the words the PHP page
 * prints (src/features/quotes/editor*.php) and the ones its script shows (mankai_quote_editor_script_data()). Words
 * that carry a number, a setting or a status come with the editor's data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words, by key.
 *
 * @return array<string,string>
 */
function mankai_app_quote_editor_strings() {
	return array(
		'close'             => __( 'Close', 'mankai-crm' ),
		'save'              => __( 'Save', 'mankai-crm' ),
		'saving'            => __( 'Saving…', 'mankai-crm' ),
		'sending'           => __( 'Sending…', 'mankai-crm' ),
		'resend'            => __( 'Save & resend', 'mankai-crm' ),
		'saved_title'       => __( 'Saved', 'mankai-crm' ),
		'sent_title'        => __( 'Sent', 'mankai-crm' ),
		'failed_title'      => __( 'Not saved', 'mankai-crm' ),
		'not_sent_title'    => __( 'Saved, not sent', 'mankai-crm' ),
		'failed'            => __( 'The quote could not be saved. Check your connection and try again.', 'mankai-crm' ),
		'need_client'       => __( 'Choose who the quote is for before you send it.', 'mankai-crm' ),
		'send_title'        => __( 'Send this quote?', 'mankai-crm' ),
		'resend_message'    => __( 'The client gets the new version by email.', 'mankai-crm' ),
		'send_confirm'      => __( 'Send', 'mankai-crm' ),
		'cancel'            => __( 'Cancel', 'mankai-crm' ),
		'updating'          => __( 'Updating…', 'mankai-crm' ),
		'preview_failed'    => __( 'The preview could not update. Your changes are still here.', 'mankai-crm' ),
		'type_line_title'   => __( 'Add the session type as a line?', 'mankai-crm' ),
		/* translators: 1: session type name, 2: its price, e.g. $250.00 */
		'type_line_ask'     => __( '%1$s costs %2$s. Your quote already has priced lines: add it only if they don\'t already cover the session.', 'mankai-crm' ),
		'type_line_add'     => __( 'Add the line', 'mankai-crm' ),
		'type_line_skip'    => __( 'Don\'t add', 'mankai-crm' ),
		'type_line_done'    => __( 'Line added', 'mankai-crm' ),
		/* translators: 1: session type name, 2: its price, e.g. $250.00 */
		'type_line_added'   => __( '%1$s (%2$s) is now a line on Items. Remove it there if the quote should not charge it.', 'mankai-crm' ),
		'fields'            => __( 'Quote fields', 'mankai-crm' ),
		'sections'          => __( 'Quote sections', 'mankai-crm' ),
		'tab_items'         => __( 'Items', 'mankai-crm' ),
		'tab_details'       => __( 'Details', 'mankai-crm' ),
		'tab_session'       => __( 'Session', 'mankai-crm' ),
		'tab_notes'         => __( 'Notes', 'mankai-crm' ),
		'tab_preview'       => __( 'Preview', 'mankai-crm' ),
		'locked_text'       => __( 'It is the record of what was offered.', 'mankai-crm' ),
		'copy'              => __( 'Start a new quote from a copy', 'mankai-crm' ),
		'preview_label'     => __( 'Quote preview', 'mankai-crm' ),
		'preview_title'     => __( 'Preview: what your client sees', 'mankai-crm' ),
		'items'             => __( 'Items', 'mankai-crm' ),
		'description'       => __( 'Description', 'mankai-crm' ),
		'description_hint'  => __( 'What it is, e.g. Two-hour portrait session', 'mankai-crm' ),
		'remove_line'       => __( 'Remove this line', 'mankai-crm' ),
		'qty'               => __( 'Qty', 'mankai-crm' ),
		'unit_price'        => __( 'Unit price', 'mankai-crm' ),
		'line_note'         => __( 'Note on this line', 'mankai-crm' ),
		'line_note_hint'    => __( 'Shown under this line on the quote', 'mankai-crm' ),
		'addon'             => __( 'Add-on', 'mankai-crm' ),
		'addon_sub'         => __( 'The client chooses whether to include it.', 'mankai-crm' ),
		'addon_default'     => __( 'Included to start with', 'mankai-crm' ),
		'addon_default_sub' => __( 'Ticked on their quote until they untick it.', 'mankai-crm' ),
		'add_line'          => __( 'Add line', 'mankai-crm' ),
		'items_hint'        => __( 'Each line’s total shows on the preview. Turn on Add-on to let the client choose a line.', 'mankai-crm' ),
		'discount'          => __( 'Discount', 'mankai-crm' ),
		'take_off'          => __( 'Take off', 'mankai-crm' ),
		'discount_hint'     => __( 'An amount or a percent of the items, taken off before tax. Leave it empty for no discount.', 'mankai-crm' ),
		'quote_title'       => __( 'Quote title', 'mankai-crm' ),
		'title_placeholder' => __( 'e.g. Family session in the park', 'mankai-crm' ),
		'title_hint'        => __( 'Your client sees it on the quote.', 'mankai-crm' ),
		'client'            => __( 'Client', 'mankai-crm' ),
		'client_search'     => __( 'Search your clients and leads', 'mankai-crm' ),
		'clear'             => __( 'Clear', 'mankai-crm' ),
		'clients'           => __( 'Clients and leads', 'mankai-crm' ),
		'no_client'         => __( 'No client or lead matches that.', 'mankai-crm' ),
		'lead_hint'         => __( 'A lead gets a client account when you send the quote, so they can accept it in their portal.', 'mankai-crm' ),
		'valid_until'       => __( 'Valid until', 'mankai-crm' ),
		'use_default'       => __( 'Use default', 'mankai-crm' ),
		'change_default'    => __( 'Change the default', 'mankai-crm' ),
		'session_type'      => __( 'Session type', 'mankai-crm' ),
		'none'              => __( 'None', 'mankai-crm' ),
		'type_hint'         => __( 'The session this quote books when the client accepts. Choosing a type fills in its length and deposit when they are empty, and adds its price as a line on Items (when the quote already has priced lines, you are asked first). Sales tax is added at your studio\'s rate, as on an invoice.', 'mankai-crm' ),
		'when_where'        => __( 'When and where', 'mankai-crm' ),
		'date'              => __( 'Date', 'mankai-crm' ),
		'start_time'        => __( 'Start time', 'mankai-crm' ),
		'length'            => __( 'Length (minutes)', 'mankai-crm' ),
		'length_hint'       => __( 'e.g. 60', 'mankai-crm' ),
		'location'          => __( 'Location', 'mankai-crm' ),
		'location_hint'     => __( 'e.g. Riverside Park', 'mankai-crm' ),
		'deposit'           => __( 'Deposit to book', 'mankai-crm' ),
		'deposit_hint'      => __( 'Due when the client accepts; the rest follows your balance rule before the session. Leave it empty for no deposit.', 'mankai-crm' ),
		'note_client'       => __( 'Note to the client', 'mankai-crm' ),
		'note_client_tag'   => __( 'On the quote', 'mankai-crm' ),
		'note_client_hint'  => __( 'What is included, what happens next, anything they should know…', 'mankai-crm' ),
		'note_client_sub'   => __( 'Shown under the items, on the quote and on the client’s quote page.', 'mankai-crm' ),
		'note_team'         => __( 'Internal note', 'mankai-crm' ),
		'note_team_tag'     => __( 'Only your team', 'mankai-crm' ),
		'note_team_hint'    => __( 'Budget, how they found you, what to follow up on…', 'mankai-crm' ),
		'note_team_sub'     => __( 'Never on the quote, in emails or in the client portal.', 'mankai-crm' ),
		'unavailable'       => __( 'This quote is not available.', 'mankai-crm' ),
		'back_to_list'      => __( 'Back to quotes', 'mankai-crm' ),
	);
}
