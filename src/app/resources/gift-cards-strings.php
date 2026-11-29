<?php
/**
 * Resource `gift-cards`, its words: everything the Gift cards page, its two dialogs and its script
 * (assets/js/gift-cards.js, whose words came from window.mankaiGiftCards) print that is not in the data, each the same
 * call the page makes. The client picker's words are the shared picker's (src/shell/client-picker.php); the unsaved
 * question is the shared guard's (src/shared/unsaved-guard.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `strings`.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_gift_cards_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'                => __( 'Gift cards', 'mankai-crm' ),
			'search'               => __( 'Search', 'mankai-crm' ),
			'search_label'         => __( 'Search gift cards', 'mankai-crm' ),
			'search_placeholder'   => __( 'Search gift cards…', 'mankai-crm' ),
			'new_long'             => __( 'New gift card', 'mankai-crm' ),
			'new_short'            => __( '+ New', 'mankai-crm' ),
			'col_code'             => __( 'Code', 'mankai-crm' ),
			'col_value'            => __( 'Value', 'mankai-crm' ),
			'col_balance'          => __( 'Balance', 'mankai-crm' ),
			'col_recipient'        => __( 'Recipient', 'mankai-crm' ),
			'col_bound'            => __( 'Bound User', 'mankai-crm' ),
			'col_status'           => __( 'Status', 'mankai-crm' ),
			'col_created'          => __( 'Created', 'mankai-crm' ),
			'col_actions'          => __( 'Actions', 'mankai-crm' ),
			'history'              => __( 'History', 'mankai-crm' ),
			'deactivate'           => __( 'Deactivate', 'mankai-crm' ),
			'empty_filtered_title' => __( 'No gift cards match your filters', 'mankai-crm' ),
			'empty_filtered_text'  => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
			'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
			'empty_title'          => __( 'No gift cards yet', 'mankai-crm' ),
			'empty_text'           => __( 'Issue a code clients can apply toward balances.', 'mankai-crm' ),
			'load_failed'          => __( 'The gift cards could not be loaded.', 'mankai-crm' ),
			'create_title'         => __( 'Create gift card', 'mankai-crm' ),
			'create_lede'          => __( 'Set the amount. Add an email to send the code to the recipient.', 'mankai-crm' ),
			'close'                => __( 'Close', 'mankai-crm' ),
			/* translators: %s: the currency symbol, for example $ */
			'amount_label'         => sprintf( __( 'Amount (%s)', 'mankai-crm' ), mankai_portal_get_currency_symbol() ),
			'email_label'          => __( 'Recipient email (optional)', 'mankai-crm' ),
			'email_placeholder'    => __( 'recipient@email.com', 'mankai-crm' ),
			'email_hint'           => __( 'If provided, the gift card code will be emailed to this address.', 'mankai-crm' ),
			'cancel'               => __( 'Cancel', 'mankai-crm' ),
			'create'               => __( 'Create gift card', 'mankai-crm' ),
			'hist_title'           => __( 'Usage history', 'mankai-crm' ),
			'hist_lede'            => __( 'Where this gift card has been used.', 'mankai-crm' ),
			'hist_balance_after'   => __( 'Balance after', 'mankai-crm' ),
			'hist_empty'           => __( 'No usage recorded yet.', 'mankai-crm' ),
			'done_title'           => __( 'Done', 'mankai-crm' ),
			'error_title'          => __( 'Error', 'mankai-crm' ),
			'amount_gt_zero'       => __( 'Amount must be greater than zero.', 'mankai-crm' ),
			'failed'               => __( 'Failed.', 'mankai-crm' ),
			'deactivated'          => __( 'Deactivated.', 'mankai-crm' ),
			'deactivate_title'     => __( 'Deactivate gift card', 'mankai-crm' ),
			'deactivate_message'   => __( 'Deactivate this gift card? Any remaining balance will become unusable.', 'mankai-crm' ),
			'picker_empty'         => __( 'No clients yet. Add them on the Clients page.', 'mankai-crm' ),
			'picker_no_match'      => __( 'No matches. Try a different spelling.', 'mankai-crm' ),
			/* translators: %d: how many more clients match */
			'picker_more'          => __( '%d more. Keep typing to narrow.', 'mankai-crm' ),
			'picker_change'        => __( 'Change', 'mankai-crm' ),
			'picker_clear'         => __( 'Choose someone else', 'mankai-crm' ),
			'guard_title'          => __( 'Leave without saving?', 'mankai-crm' ),
			'guard_message'        => __( 'You have unsaved changes. If you leave now, they will be lost.', 'mankai-crm' ),
			'guard_leave'          => __( 'Leave', 'mankai-crm' ),
			'guard_stay'           => __( 'Keep editing', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'gift-cards' ) )
	);
}
