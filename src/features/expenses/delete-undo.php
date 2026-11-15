<?php
/**
 * Deleting an expense, and taking it back (src/shared/undo-delete.php).
 *
 * An expense is moved to the WordPress trash, which keeps the post, its amount, date, category, notes,
 * receipts and account link exactly as they were; the lists, the totals and the bookkeeping reports read
 * live expenses only, so the trashed one leaves them at once. Undo is WordPress's untrash with the status
 * the expense had, and the totals come back with it. It is money, so the user needs what the delete needed:
 * the finances permission and the right to delete this expense.
 *
 * Loaded on every admin request (the Undo request needs the kind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_portal_expense_undo_kinds' );

/**
 * Add the expense kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_expense_undo_kinds( $kinds ) {
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) ) {
		return $kinds;
	}
	$kinds['expense'] = mankai_undo_post_kind(
		array(
			'post_types' => array( MANKAI_PORTAL_EXPENSE_CPT ),
			'can'        => 'mankai_portal_expense_undo_can',
			'after'      => 'clean_post_cache',
			'message'    => __( 'Expense restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * Whether the signed-in user may delete this expense, which is what taking its delete back needs.
 *
 * @param int $expense_id Expense post ID.
 * @return bool
 */
function mankai_portal_expense_undo_can( $expense_id ) {
	return function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() && current_user_can( 'delete_post', (int) $expense_id );
}

/**
 * Move an expense to the trash for staff and offer Undo.
 *
 * @param int $expense_id Expense post ID.
 * @return array<string,string> Query arguments for the redirect: the Undo offer, or the old "deleted" flag when this site keeps no trash.
 */
function mankai_portal_expense_trash_for_staff( $expense_id ) {
	$expense_id = absint( $expense_id );
	$was_live   = 'trash' !== get_post_status( $expense_id );
	wp_trash_post( $expense_id );
	$undo = $was_live ? mankai_undo_register_trashed_posts( 'expense', array( $expense_id ), __( 'Expense deleted', 'mankai-crm' ) ) : null;
	return null !== $undo ? mankai_undo_url_args( $undo ) : array( 'cp_ex_deleted' => '1' );
}

/**
 * The delete form in an expense's detail dialog. Where the delete can be taken back it is one click (the
 * toast offers Undo); on a site that keeps no trash it still asks first, as it always did.
 *
 * @param int $expense_id Expense post ID.
 * @return void
 */
function mankai_portal_expense_delete_form( $expense_id ) {
	$can_undo = mankai_undo_available();
	$confirm  = '';
	if ( ! $can_undo ) {
		$confirm = ' data-cp-confirm="' . esc_attr__( 'Move this expense to trash?', 'mankai-crm' ) . '" data-cp-confirm-title="' . esc_attr__( 'Move to trash', 'mankai-crm' ) . '" data-cp-confirm-danger="1" data-cp-confirm-ok="' . esc_attr__( 'Move to trash', 'mankai-crm' ) . '"';
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $confirm is built from esc_attr__() values.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cp-exp-detail-trash-form"' . $confirm . '>';
	wp_nonce_field( 'mankai_portal_delete_expense_' . $expense_id, 'cp_portal_expense_delete_nonce' );
	echo '<input type="hidden" name="action" value="mankai_portal_delete_expense" />';
	echo '<input type="hidden" name="cp_expense_delete_id" value="' . esc_attr( (string) $expense_id ) . '" />';
	echo '<button type="submit" class="crm-btn crm-btn--danger crm-btn--sm">' . ( $can_undo ? esc_html__( 'Delete', 'mankai-crm' ) : esc_html__( 'Move to trash', 'mankai-crm' ) ) . '</button>';
	echo '</form>';
}
