<?php
/**
 * Native mobile sheet body: Log an expense (uses existing admin-post handler). The receipt field and the
 * sheet's script: src/mobile/expense-receipt-field.php.
 *
 * @package Mankai_CRM
 *
 * @var int    $mankai_entity_id  Project or session post ID (invoice account).
 * @var string $mankai_return_url Mobile detail URL to redirect back to.
 * @var string $mankai_sheet_id   Sheet DOM id (for close buttons).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_entity_id  = isset( $mankai_entity_id ) ? absint( $mankai_entity_id ) : 0;
$mankai_return_url = isset( $mankai_return_url ) ? (string) $mankai_return_url : '';
$mankai_sheet_id   = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-log-expense';
$mankai_form_id    = 'cpm-log-expense-form';

if ( ! $mankai_entity_id ) {
	return;
}

// Must match the desktop slugs, or a mobile-logged expense lands in a category
// the Expenses list cannot filter on.
$mankai_categories = function_exists( 'mankai_portal_admin_expenses_category_labels' )
	? mankai_portal_admin_expenses_category_labels()
	: array( 'other' => __( 'Other', 'mankai-crm' ) );
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" method="post"
	action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpm-sheet-form" data-cpm-expense-form novalidate>
	<?php wp_nonce_field( 'mankai_portal_save_expense', 'cp_portal_expense_nonce' ); ?>
	<input type="hidden" name="action" value="mankai_portal_save_expense" />
	<input type="hidden" name="cp_expense_invoice_account_id" value="<?php echo esc_attr( (string) $mankai_entity_id ); ?>" />
	<input type="hidden" name="cp_expense_context" value="entity_panel" />
	<?php if ( $mankai_return_url ) : ?>
		<input type="hidden" name="cp_expense_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
	<?php endif; ?>

	<?php
	/*
	 * B5-22: Title mirrors the desktop expense form
	 * (src/features/expenses/renderer.php). Without it the handler falls back
	 * to mankai_portal_admin_expenses_build_title(), so every field-logged expense
	 * reads the same in the list. Optional, exactly as on desktop.
	 */
	?>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ex-title"><?php esc_html_e( 'Title', 'mankai-crm' ); ?></label>
		<input class="cpm-input" type="text" id="cpm-ex-title" name="cp_expense_title" maxlength="120" autocomplete="off"
			placeholder="<?php echo esc_attr__( 'e.g. Flight to client site', 'mankai-crm' ); ?>" />
	</div>
	<div class="cpm-field-row">
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-ex-amount"><?php esc_html_e( 'Amount', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
			<input class="cpm-input" type="number" id="cpm-ex-amount" name="cp_expense_amount" min="0.01" step="0.01" required
				placeholder="<?php echo esc_attr__( '0.00', 'mankai-crm' ); ?>" inputmode="decimal" aria-describedby="cpm-ex-amount-error" />
			<p class="cpm-error" id="cpm-ex-amount-error" role="alert" hidden></p>
		</div>
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-ex-date"><?php esc_html_e( 'Date', 'mankai-crm' ); ?></label>
			<input class="cpm-input" type="date" id="cpm-ex-date" name="cp_expense_date"
				value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" />
		</div>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ex-cat"><?php esc_html_e( 'Category', 'mankai-crm' ); ?></label>
		<select class="cpm-input" id="cpm-ex-cat" name="cp_expense_category">
			<option value=""><?php esc_html_e( 'Choose a category', 'mankai-crm' ); ?></option>
			<?php foreach ( $mankai_categories as $mankai_val => $mankai_lbl ) : ?>
				<option value="<?php echo esc_attr( $mankai_val ); ?>"><?php echo esc_html( $mankai_lbl ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ex-desc"><?php esc_html_e( 'Notes', 'mankai-crm' ); ?></label>
		<textarea class="cpm-input" id="cpm-ex-desc" name="cp_expense_notes" rows="2"
			placeholder="<?php echo esc_attr__( 'What was this expense for?', 'mankai-crm' ); ?>"></textarea>
	</div>

	<?php
	mankai_mobile_receipt_field(
		array(
			'id'    => 'cpm-ex-receipt',
			'nonce' => wp_create_nonce( 'mankai_portal_expense_receipt_upload' ),
		)
	);
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'label'    => __( 'Log expense', 'mankai-crm' ),
		)
	);
	?>
</form>
