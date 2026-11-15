<?php
/**
 * The invoice editor's words for the browser-drawn editor (resource `invoice-editor`, `strings`): the words the PHP
 * page prints (src/features/invoices/editor.php, editor-panes.php) and the ones its script shows
 * (mankai_portal_invoice_editor_script_data()). Words that carry a number or a setting come with the editor's data.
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
function mankai_app_invoice_editor_strings() {
	return array(
		'close'             => __( 'Close', 'mankai-crm' ),
		'save'              => __( 'Save', 'mankai-crm' ),
		'saving'            => __( 'Saving…', 'mankai-crm' ),
		'saved_title'       => __( 'Saved', 'mankai-crm' ),
		'failed_title'      => __( 'Not saved', 'mankai-crm' ),
		'failed'            => __( 'The invoice could not be saved. Check your connection and try again.', 'mankai-crm' ),
		'need_client'       => __( 'Choose a client, or keep the invoice as a draft.', 'mankai-crm' ),
		'open_title'        => __( 'Open this invoice?', 'mankai-crm' ),
		/* translators: %s: the client's name */
		'open_message'      => __( 'This emails %s the invoice.', 'mankai-crm' ),
		'open_confirm'      => __( 'Open and email', 'mankai-crm' ),
		'cancel'            => __( 'Cancel', 'mankai-crm' ),
		'updating'          => __( 'Updating…', 'mankai-crm' ),
		'preview_failed'    => __( 'The preview could not update. Your changes are still here.', 'mankai-crm' ),
		'fields'            => __( 'Invoice fields', 'mankai-crm' ),
		'sections'          => __( 'Invoice sections', 'mankai-crm' ),
		'tab_items'         => __( 'Items', 'mankai-crm' ),
		'tab_details'       => __( 'Details', 'mankai-crm' ),
		'tab_payment'       => __( 'Payment', 'mankai-crm' ),
		'tab_notes'         => __( 'Notes', 'mankai-crm' ),
		'tab_preview'       => __( 'Preview', 'mankai-crm' ),
		'locked_title'      => __( 'This invoice has payments, so its charges are locked.', 'mankai-crm' ),
		'locked_text'       => __( 'Record a change as a payment or a refund instead.', 'mankai-crm' ),
		'preview_label'     => __( 'Invoice preview', 'mankai-crm' ),
		'preview_title'     => __( 'Preview: what your client sees', 'mankai-crm' ),
		'description'       => __( 'Description', 'mankai-crm' ),
		'remove_line'       => __( 'Remove this line', 'mankai-crm' ),
		'qty'               => __( 'Qty', 'mankai-crm' ),
		'unit_price'        => __( 'Unit price', 'mankai-crm' ),
		'line_note'         => __( 'Note on this line', 'mankai-crm' ),
		'line_note_hint'    => __( 'Shown under this line on the invoice', 'mankai-crm' ),
		'add_line'          => __( 'Add line', 'mankai-crm' ),
		'items_hint'        => __( 'Each line’s total shows on the preview. A line with no price is left off the invoice.', 'mankai-crm' ),
		'client'            => __( 'Client', 'mankai-crm' ),
		'client_search'     => __( 'Search your clients', 'mankai-crm' ),
		'clear'             => __( 'Clear', 'mankai-crm' ),
		'clients'           => __( 'Clients', 'mankai-crm' ),
		'no_client'         => __( 'No client matches that.', 'mankai-crm' ),
		'due_date'          => __( 'Due date', 'mankai-crm' ),
		'use_default'       => __( 'Use default', 'mankai-crm' ),
		'change_default'    => __( 'Change the default', 'mankai-crm' ),
		'status'            => __( 'Status', 'mankai-crm' ),
		'draft'             => __( 'Draft', 'mankai-crm' ),
		'draft_sub'         => __( 'Only your team sees it. Save as often as you like.', 'mankai-crm' ),
		'open'              => __( 'Open', 'mankai-crm' ),
		'open_note'         => __( 'Your client can see this invoice in their portal and pay it.', 'mankai-crm' ),
		'invoice_title'     => __( 'Invoice title', 'mankai-crm' ),
		'title_placeholder' => __( 'e.g. Wedding photography', 'mankai-crm' ),
		'print_hint'        => __( 'This invoice is for a print order, so it stays in the print order billing category.', 'mankai-crm' ),
		'how_pays'          => __( 'How your client pays', 'mankai-crm' ),
		'pay_in_full'       => __( 'Pay in full', 'mankai-crm' ),
		'pay_in_full_sub'   => __( 'One payment for the whole invoice.', 'mankai-crm' ),
		'plan'              => __( 'Deposit + plan', 'mankai-crm' ),
		'plan_sub'          => __( 'A deposit first, then the rest in monthly payments.', 'mankai-crm' ),
		'payment_plan'      => __( 'Payment plan', 'mankai-crm' ),
		'custom_plan'       => __( 'Custom plan', 'mankai-crm' ),
		'preset_hint'       => __( 'A preset fills in the numbers below. Change any of them for a custom plan.', 'mankai-crm' ),
		'presets_hint'      => __( 'Save plans you use often as presets in Settings.', 'mankai-crm' ),
		'presets_link'      => __( 'Set up presets', 'mankai-crm' ),
		'deposit'           => __( 'Deposit %', 'mankai-crm' ),
		'months'            => __( 'Monthly payments', 'mankai-crm' ),
		'fee'               => __( 'Plan fee %', 'mankai-crm' ),
		'due_day'           => __( 'Due day of the month', 'mankai-crm' ),
		'start'             => __( 'Payments start', 'mankai-crm' ),
		'plan_hint'         => __( 'The deposit is due on the invoice’s due date. Monthly payments then fall on the due day, from the start date.', 'mankai-crm' ),
		'tax'               => __( 'Tax', 'mankai-crm' ),
		'tax_zero'          => __( 'Your rate is 0%, so no tax is added yet.', 'mankai-crm' ),
		'tax_set_rate'      => __( 'Set your rate', 'mankai-crm' ),
		'private_title'     => __( 'Only your team sees these notes.', 'mankai-crm' ),
		'private_text'      => __( 'They never appear on the invoice, in emails or in the client portal.', 'mankai-crm' ),
		'notes'             => __( 'Internal notes', 'mankai-crm' ),
		'notes_placeholder' => __( 'Payment context, agreements, follow-up details…', 'mankai-crm' ),
		'unavailable'       => __( 'This invoice is not available.', 'mankai-crm' ),
		'back_to_list'      => __( 'Back to invoices', 'mankai-crm' ),
	);
}
