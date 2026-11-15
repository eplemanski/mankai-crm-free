<?php
/**
 * Phone app: the receipt field and the script of the two expense sheets (Log expense on a session's page,
 * Add expense on the Expenses page).
 *
 * The field is one "Add receipt photo" button. Each photo or PDF picked uploads at once and shows as a row
 * (a thumbnail, its name, whether it is still uploading) with a remove button, and joins the form as
 * cp_expense_receipt_ids[]. A failed upload shows one plain line under the button. The script is
 * assets/js/mobile/expense-sheet.js; the look is "CPM EXPENSE SHEET" in assets/css/mobile/mobile.css.
 *
 * Loaded from bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the receipt field inside an expense sheet's form, then the sheet script the first time on a page.
 *
 * @param array<string,string> $args {
 *     The field.
 *
 *     @type string $id    Prefix of the field's ids. Default 'cpm-ex-receipt'.
 *     @type string $nonce The receipt upload nonce (mankai_portal_expense_receipt_upload).
 * }
 * @return void
 */
function mankai_mobile_receipt_field( array $args ) {
	$id    = sanitize_html_class( (string) ( $args['id'] ?? 'cpm-ex-receipt' ) );
	$nonce = (string) ( $args['nonce'] ?? '' );
	?>
	<div class="cpm-field cpm-receipt" data-cpm-receipts>
		<span class="cpm-label"><?php esc_html_e( 'Receipt', 'mankai-crm' ); ?></span>
		<ul class="cpm-receipt__list" data-cpm-receipt-list aria-live="polite"></ul>
		<label class="cpm-action-secondary cpm-receipt__add" for="<?php echo esc_attr( $id ); ?>-file">
			<?php mankai_mobile_print_button_inner( __( 'Add receipt photo', 'mankai-crm' ), 'camera' ); ?>
		</label>
		<input class="cpm-receipt__file" type="file" id="<?php echo esc_attr( $id ); ?>-file" accept="image/*,application/pdf" multiple data-cpm-receipt-file />
		<p class="cpm-help"><?php esc_html_e( 'A photo or a PDF. You can add more than one.', 'mankai-crm' ); ?></p>
		<p class="cpm-error" role="alert" data-cpm-receipt-error hidden></p>
		<template data-cpm-receipt-template>
			<li class="cpm-receipt__item">
				<span class="cpm-receipt__thumb"><?php mankai_mobile_print_icon( 'file-text', 22 ); ?></span>
				<span class="cpm-receipt__text">
					<span class="cpm-receipt__name" data-cpm-receipt-name></span>
					<span class="cpm-receipt__state" data-cpm-receipt-state></span>
				</span>
				<button type="button" class="cpm-receipt__remove" data-cpm-receipt-remove aria-label="<?php esc_attr_e( 'Remove', 'mankai-crm' ); ?>">
					<?php mankai_mobile_print_icon( 'x', 16 ); ?>
				</button>
			</li>
		</template>
	</div>
	<?php
	mankai_portal_print_script_file(
		'mankai-mobile-expense-sheet',
		'assets/js/mobile/expense-sheet.js',
		array(
			'mankaiMobileExpenseSheet' => array(
				'ajaxUrl' => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'nonce'   => $nonce,
				'i18n'    => array(
					'uploading'    => __( 'Uploading…', 'mankai-crm' ),
					'attached'     => __( 'Attached', 'mankai-crm' ),
					/* translators: %s: file name */
					'removeNamed'  => __( 'Remove %s', 'mankai-crm' ),
					'uploadFailed' => __( 'Upload failed.', 'mankai-crm' ),
					/* translators: 1: file name, 2: why it was refused, e.g. That file type is not allowed. */
					'fileFailed'   => __( '%1$s: %2$s', 'mankai-crm' ),
					'needAmount'   => __( 'Enter an amount greater than zero.', 'mankai-crm' ),
					'needAccount'  => __( 'Choose an invoice account.', 'mankai-crm' ),
					'saving'       => __( 'Saving…', 'mankai-crm' ),
				),
			),
		)
	);
}
