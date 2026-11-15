<?php
/**
 * The Expenses page's Add expense sheet: the same fields as Log expense on a session (sheet-log-expense.php)
 * plus the invoice account to file the expense under. Posts to the existing admin-post handler. The receipt
 * field and the sheet's script: src/mobile/expense-receipt-field.php.
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_expense_nonce        Nonce for mankai_portal_save_expense.
 * @var array  $mankai_account_choices      Invoice account ID => label.
 * @var string $mankai_expense_return_url   The Expenses page, where the save returns.
 * @var array  $mankai_category_options     List of array( value, label ).
 * @var string $mankai_default_expense_date Today, Y-m-d.
 * @var string $mankai_sheet_id             Sheet DOM id (for the Cancel button).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_sheet_id = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-add_expense';

if ( empty( $mankai_account_choices ) ) {
	?>
	<p class="cpm-form-intro"><?php esc_html_e( 'Add an invoice account on desktop before recording expenses.', 'mankai-crm' ); ?></p>
	<div class="cpm-sheet-form__actions">
		<button type="button" class="cpm-action-secondary" data-sheet-close="<?php echo esc_attr( $mankai_sheet_id ); ?>"><?php mankai_mobile_print_button_inner( __( 'Close', 'mankai-crm' ) ); ?></button>
	</div>
	<?php
	return;
}
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpm-sheet-form" id="cpm-expense-quick-form" data-cpm-expense-form novalidate>
	<input type="hidden" name="action" value="mankai_portal_save_expense" />
	<input type="hidden" name="cp_portal_expense_nonce" value="<?php echo esc_attr( (string) $mankai_expense_nonce ); ?>" />
	<input type="hidden" name="cp_expense_id" value="0" />
	<input type="hidden" name="cp_expense_context" value="entity_panel" />
	<input type="hidden" name="cp_expense_return_url" value="<?php echo esc_attr( (string) $mankai_expense_return_url ); ?>" />

	<?php
	/*
	 * B5-22: the quick-add sheet used to omit Title and Notes, so a field-logged expense arrived with an
	 * auto-generated title (mankai_portal_admin_expenses_build_title) and no description. Field set and order
	 * mirror the desktop expense form in src/features/expenses/renderer.php: title, invoice account*,
	 * amount*, date, category, notes, receipts. Only the account and the amount are required there, so
	 * Title and Notes are optional here too.
	 */
	?>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ex-title"><?php esc_html_e( 'Title', 'mankai-crm' ); ?></label>
		<input class="cpm-input" type="text" id="cpm-ex-title" name="cp_expense_title" maxlength="120" autocomplete="off"
			placeholder="<?php esc_attr_e( 'e.g. Flight to client site', 'mankai-crm' ); ?>" />
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ex-account"><?php esc_html_e( 'Invoice account', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
		<select class="cpm-input" id="cpm-ex-account" name="cp_expense_invoice_account_id" required>
			<option value=""><?php esc_html_e( 'Choose an account', 'mankai-crm' ); ?></option>
			<?php foreach ( $mankai_account_choices as $mankai_account_id => $mankai_account_label ) : ?>
				<option value="<?php echo esc_attr( (string) $mankai_account_id ); ?>"><?php echo esc_html( $mankai_account_label . ' #' . $mankai_account_id ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="cpm-error" role="alert" hidden></p>
	</div>
	<div class="cpm-field-row">
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-ex-amount"><?php esc_html_e( 'Amount', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
			<input class="cpm-input" type="number" id="cpm-ex-amount" name="cp_expense_amount" min="0.01" step="0.01" required
				placeholder="<?php esc_attr_e( '0.00', 'mankai-crm' ); ?>" inputmode="decimal" autocomplete="off" />
			<p class="cpm-error" role="alert" hidden></p>
		</div>
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-ex-date"><?php esc_html_e( 'Date', 'mankai-crm' ); ?></label>
			<input class="cpm-input" type="date" id="cpm-ex-date" name="cp_expense_date" value="<?php echo esc_attr( (string) $mankai_default_expense_date ); ?>" />
		</div>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ex-cat"><?php esc_html_e( 'Category', 'mankai-crm' ); ?></label>
		<select class="cpm-input" id="cpm-ex-cat" name="cp_expense_category">
			<option value=""><?php esc_html_e( 'Choose a category', 'mankai-crm' ); ?></option>
			<?php foreach ( $mankai_category_options as $mankai_option ) : ?>
				<option value="<?php echo esc_attr( (string) ( $mankai_option['value'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $mankai_option['label'] ?? '' ) ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ex-notes"><?php esc_html_e( 'Notes', 'mankai-crm' ); ?></label>
		<textarea class="cpm-input" id="cpm-ex-notes" name="cp_expense_notes" rows="2"
			placeholder="<?php esc_attr_e( 'Optional. Vendor, receipt details, etc.', 'mankai-crm' ); ?>"></textarea>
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
			'label'    => __( 'Save expense', 'mankai-crm' ),
		)
	);
	?>
</form>
