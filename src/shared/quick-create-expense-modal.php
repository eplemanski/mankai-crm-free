<?php
/**
 * Shell-global "New expense" quick-create modal (centered, AJAX stay + toast).
 *
 * Opened from the header New menu via a `[data-cp-open-quick-expense]` trigger on
 * any route. Saves through `wp_ajax_mankai_portal_quick_save_expense` and stays on the
 * current page with a toast. The full Expenses page keeps its own (richer) modal.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Echo the global quick-create expense modal once per request.
 */
function mankai_render_quick_create_expense_modal() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) ) {
		return;
	}
	if ( ! mankai_portal_print_once( 'quick-create-expense' ) ) {
		return;
	}

	$account_posts  = function_exists( 'mankai_portal_admin_expenses_query_invoice_accounts' )
		? mankai_portal_admin_expenses_query_invoice_accounts( -1, array( 'fields' => 'all' ) )
		: array();
	$account_labels = function_exists( 'mankai_portal_admin_expenses_account_choice_labels_from_posts' )
		? mankai_portal_admin_expenses_account_choice_labels_from_posts( $account_posts )
		: array();

	// General/Overhead is the default anchor for expenses not tied to a client or job.
	$default_account_id = function_exists( 'mankai_portal_expense_get_general_account_id' )
		? mankai_portal_expense_get_general_account_id()
		: 0;

	$categories = array(
		'travel'     => __( 'Travel', 'mankai-crm' ),
		'gear'       => __( 'Gear', 'mankai-crm' ),
		'software'   => __( 'Software', 'mankai-crm' ),
		'mileage'    => __( 'Mileage paid to others', 'mankai-crm' ),
		'meals'      => __( 'Meals', 'mankai-crm' ),
		'contractor' => __( 'Contractor', 'mankai-crm' ),
		'other'      => __( 'Other', 'mankai-crm' ),
	);

	$today = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	$nonce = wp_create_nonce( 'mankai_portal_quick_expense' );
	?>
	<div class="cp-qc-overlay cp-shell-overlay" id="cp-qc-expense-overlay" data-cp-quick-create aria-hidden="true"<?php mankai_portal_print_attrs( mankai_portal_unsaved_guard_panel_attrs( '[data-cp-qc-close]', '#cp-qc-expense-overlay' ) ); ?>>
		<div class="cp-qc-modal cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-qc-expense-title">
			<div class="cp-qc-modal__hdr cp-shell-popup__header">
				<h2 class="cp-qc-modal__title cp-shell-popup__title" id="cp-qc-expense-title"><?php esc_html_e( 'New expense', 'mankai-crm' ); ?></h2>
				<button type="button" class="cp-qc-modal__close cp-shell-popup__close" data-cp-qc-close aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>">&times;</button>
			</div>
			<div class="cp-qc-modal__body cp-shell-popup__body">
				<div class="cp-qc-error" id="cp-qc-expense-error" role="alert" hidden></div>
				<form id="cp-qc-expense-form">
					<div class="cp-qc-field">
						<label class="cp-qc-field__label" for="cp-qc-expense-account"><?php esc_html_e( 'Account', 'mankai-crm' ); ?> <span class="cp-qc-field__req" aria-hidden="true">*</span></label>
						<select class="cp-qc-input" id="cp-qc-expense-account" name="cp_expense_invoice_account_id" required>
							<?php if ( ! $default_account_id ) : ?>
								<option value=""><?php esc_html_e( 'Select an account…', 'mankai-crm' ); ?></option>
							<?php endif; ?>
							<?php foreach ( $account_labels as $acc_id => $acc_label ) : ?>
								<option value="<?php echo esc_attr( (string) $acc_id ); ?>"<?php selected( $default_account_id, (int) $acc_id ); ?>><?php echo esc_html( $acc_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="cp-qc-field__hint" style="margin:6px 0 0;font-size:12px;color:var(--cp-muted-62,#6b7280);"><?php esc_html_e( 'Not tied to a client or job? Leave this on General / Overhead.', 'mankai-crm' ); ?></p>
					</div>
					<div class="cp-qc-field">
						<label class="cp-qc-field__label" for="cp-qc-expense-title-in"><?php esc_html_e( 'Title', 'mankai-crm' ); ?></label>
						<input class="cp-qc-input" type="text" id="cp-qc-expense-title-in" name="cp_expense_title" maxlength="120" placeholder="<?php echo esc_attr__( 'e.g. Flight to client site', 'mankai-crm' ); ?>" />
					</div>
					<div class="cp-qc-field--row">
						<div class="cp-qc-field">
							<label class="cp-qc-field__label" for="cp-qc-expense-amount"><?php esc_html_e( 'Amount', 'mankai-crm' ); ?> <span class="cp-qc-field__req" aria-hidden="true">*</span></label>
							<input class="cp-qc-input" type="number" step="0.01" min="0" id="cp-qc-expense-amount" name="cp_expense_amount" required placeholder="0.00" />
						</div>
						<div class="cp-qc-field">
							<label class="cp-qc-field__label" for="cp-qc-expense-date"><?php esc_html_e( 'Date', 'mankai-crm' ); ?></label>
							<input class="cp-qc-input" type="date" id="cp-qc-expense-date" name="cp_expense_date" value="<?php echo esc_attr( $today ); ?>" />
						</div>
					</div>
					<div class="cp-qc-field">
						<label class="cp-qc-field__label" for="cp-qc-expense-category"><?php esc_html_e( 'Category', 'mankai-crm' ); ?></label>
						<select class="cp-qc-input" id="cp-qc-expense-category" name="cp_expense_category">
							<?php foreach ( $categories as $cat_slug => $cat_label ) : ?>
								<option value="<?php echo esc_attr( $cat_slug ); ?>"<?php selected( 'other', $cat_slug ); ?>><?php echo esc_html( $cat_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="cp-qc-field">
						<label class="cp-qc-field__label" for="cp-qc-expense-notes"><?php esc_html_e( 'Notes', 'mankai-crm' ); ?></label>
						<textarea class="cp-qc-input" id="cp-qc-expense-notes" name="cp_expense_notes" rows="2" placeholder="<?php echo esc_attr__( 'Optional - vendor, receipt details, etc.', 'mankai-crm' ); ?>"></textarea>
					</div>
				</form>
			</div>
			<div class="cp-qc-modal__ft cp-shell-popup__footer">
				<button type="button" class="crm-btn crm-btn--secondary" data-cp-qc-close><?php esc_html_e( 'Cancel', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--success" id="cp-qc-expense-submit"><?php esc_html_e( 'Add expense', 'mankai-crm' ); ?></button>
			</div>
		</div>
	</div>
	<?php
	mankai_portal_print_script_file(
		'mankai-quick-create-expense',
		'assets/js/quick-create-expense.js',
		array(
			'mankaiQcExpense' => array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => $nonce,
				'today'       => $today,
				'hasAccounts' => ! empty( $account_labels ),
				'i18n'        => array(
					'titleDone'     => __( 'Done', 'mankai-crm' ),
					'titleError'    => __( 'Error', 'mankai-crm' ),
					'added'         => __( 'Expense added.', 'mankai-crm' ),
					'needAccount'   => __( 'Please choose an account.', 'mankai-crm' ),
					'needAmount'    => __( 'Please enter an amount greater than zero.', 'mankai-crm' ),
					'noAccounts'    => __( 'No billable accounts exist yet. Create a session or invoice first.', 'mankai-crm' ),
					'requestFailed' => __( 'Request failed.', 'mankai-crm' ),
				),
			),
		)
	);
}
