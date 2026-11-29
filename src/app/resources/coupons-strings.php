<?php
/**
 * Resource `coupons`, its words: everything the Coupons page, its dialog and its script (assets/js/coupons.js, whose
 * words came from window.mankaiCoupons) print that is not in the data, each the same call the page makes. The unsaved
 * question is the shared guard's (src/shared/unsaved-guard.php, mankai_portal_unsaved_guard_labels()).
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
function mankai_app_coupons_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'                => __( 'Coupons', 'mankai-crm' ),
			'search'               => __( 'Search', 'mankai-crm' ),
			'search_label'         => __( 'Search coupons', 'mankai-crm' ),
			'search_placeholder'   => __( 'Search coupons…', 'mankai-crm' ),
			'new_long'             => __( 'New coupon', 'mankai-crm' ),
			'new_short'            => __( '+ New', 'mankai-crm' ),
			'col_code'             => __( 'Code', 'mankai-crm' ),
			'col_discount'         => __( 'Discount', 'mankai-crm' ),
			'col_applies'          => __( 'Applies To', 'mankai-crm' ),
			'col_usage'            => __( 'Usage', 'mankai-crm' ),
			'col_user'             => __( 'Assigned User', 'mankai-crm' ),
			'col_status'           => __( 'Status', 'mankai-crm' ),
			'col_actions'          => __( 'Actions', 'mankai-crm' ),
			'edit'                 => __( 'Edit', 'mankai-crm' ),
			'delete'               => __( 'Delete', 'mankai-crm' ),
			'empty_filtered_title' => __( 'No coupons match your filters', 'mankai-crm' ),
			'empty_filtered_text'  => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
			'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
			'empty_title'          => __( 'No coupons yet', 'mankai-crm' ),
			'empty_text'           => __( 'Add codes clients can use when booking.', 'mankai-crm' ),
			'load_failed'          => __( 'The coupons could not be loaded.', 'mankai-crm' ),
			'new_title'            => __( 'New coupon', 'mankai-crm' ),
			'edit_title'           => __( 'Edit coupon', 'mankai-crm' ),
			'lede'                 => __( 'Set the code and the discount. Clients enter the code when they book.', 'mankai-crm' ),
			'close'                => __( 'Close', 'mankai-crm' ),
			'code_label'           => __( 'Coupon code', 'mankai-crm' ),
			'code_placeholder'     => __( 'e.g. SPRING25', 'mankai-crm' ),
			'code_hint'            => __( 'Letters, numbers, dashes, underscores only.', 'mankai-crm' ),
			'pct_label'            => __( 'Discount (%)', 'mankai-crm' ),
			'applies_label'        => __( 'Applies to', 'mankai-crm' ),
			'applies_retainer'     => __( 'Retainer only', 'mankai-crm' ),
			'applies_session'      => __( 'Session price only', 'mankai-crm' ),
			'applies_both'         => __( 'Both (retainer and session)', 'mankai-crm' ),
			'max_label'            => __( 'Max uses', 'mankai-crm' ),
			'max_hint'             => __( '0 = unlimited', 'mankai-crm' ),
			'user_label'           => __( 'Assigned user', 'mankai-crm' ),
			'anyone'               => __( 'Anyone', 'mankai-crm' ),
			'user_hint_title'      => __( 'Restrict to a specific user, or leave as Anyone.', 'mankai-crm' ),
			'user_hint'            => __( 'Optional. Limits the coupon to one client account.', 'mankai-crm' ),
			'active_title'         => __( 'This coupon is active', 'mankai-crm' ),
			'active_hint'          => __( 'When turned off, clients cannot apply this code at checkout.', 'mankai-crm' ),
			'cancel'               => __( 'Cancel', 'mankai-crm' ),
			'create'               => __( 'Create coupon', 'mankai-crm' ),
			'save_changes'         => __( 'Save changes', 'mankai-crm' ),
			'done_title'           => __( 'Done', 'mankai-crm' ),
			'error_title'          => __( 'Error', 'mankai-crm' ),
			'save_failed'          => __( 'Save failed.', 'mankai-crm' ),
			'delete_failed'        => __( 'Delete failed.', 'mankai-crm' ),
			'deleted'              => __( 'Coupon deleted.', 'mankai-crm' ),
			'delete_title'         => __( 'Delete coupon', 'mankai-crm' ),
			'delete_message'       => __( 'Delete this coupon? This cannot be undone.', 'mankai-crm' ),
			'guard_title'          => __( 'Leave without saving?', 'mankai-crm' ),
			'guard_message'        => __( 'You have unsaved changes. If you leave now, they will be lost.', 'mankai-crm' ),
			'guard_leave'          => __( 'Leave', 'mankai-crm' ),
			'guard_stay'           => __( 'Keep editing', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'coupons' ) )
	);
}
