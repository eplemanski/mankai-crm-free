<?php
/**
 * The expense add/edit form (mankai_portal_admin_expenses_render_form()), section by section: its field values
 * and choices, its frame and form tag, the fields of each layout (the session panel and the list's modal),
 * the receipts drop zone, the Save footer and the receipts script. Moved
 * unchanged out of mankai_portal_admin_expenses_render_form() (sweep 5), which now calls these in order.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form's field values: a saved expense's title, amount, date, category, notes, invoice account and
 * receipt attachment IDs, or a new expense's defaults with its prefilled invoice account (dropped when it is
 * not a valid invoice account; General / Overhead when there is none, except in the session panel). When
 * $edit_id is not an expense, prints the "Expense not found." notice and returns null.
 *
 * @param int  $edit_id         Expense ID, or 0 for a new expense.
 * @param bool $is_new          Whether the form adds an expense.
 * @param int  $prefill_account Invoice account ID to preselect on a new expense.
 * @param bool $is_entity_panel Whether the form is the session panel's.
 * @return array<string,mixed>|null amount, edate, expense_title, category, notes, acc_sel and rids; null when not found.
 */
function mankai_portal_admin_expenses_form_values( $edit_id, $is_new, $prefill_account, $is_entity_panel ) {
	$amount        = '';
	$edate         = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	$expense_title = '';
	$category      = '';
	$notes         = '';
	$acc_sel       = absint( $prefill_account );
	$rids          = array();

	if ( ! $is_new ) {
		$post = get_post( $edit_id );
		if ( ! $post || MANKAI_PORTAL_EXPENSE_CPT !== $post->post_type ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Expense not found.', 'mankai-crm' ) . '</p></div>';
			return null;
		}
		$expense_title = (string) $post->post_title;
		$amount        = (string) get_post_meta( $edit_id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, true );
		$amount        = is_numeric( $amount ) ? number_format( (float) $amount, 2, '.', '' ) : $amount; // 285.00, as the list shows it.
		$edate         = sanitize_text_field( (string) get_post_meta( $edit_id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, true ) );
		$category      = sanitize_key( (string) get_post_meta( $edit_id, MANKAI_PORTAL_EXPENSE_META_CATEGORY, true ) );
		$notes         = (string) get_post_meta( $edit_id, MANKAI_PORTAL_EXPENSE_META_NOTES, true );
		$acc_sel       = absint( get_post_meta( $edit_id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
		$rj            = get_post_meta( $edit_id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, true );
		if ( is_string( $rj ) ) {
			$dec  = json_decode( $rj, true );
			$rids = is_array( $dec ) ? array_map( 'absint', $dec ) : array();
		}
	} elseif ( $acc_sel && function_exists( 'mankai_portal_expense_validate_invoice_account' ) && ! mankai_portal_expense_validate_invoice_account( $acc_sel ) ) {
		$acc_sel = 0;
	}

	// New, non-entity expense with no chosen account → default to General/Overhead so it is
	// visible and pre-selected (otherwise it hides under the "Unassigned" client in the picker).
	if ( $is_new && ! $acc_sel && ! $is_entity_panel && function_exists( 'mankai_portal_expense_get_general_account_id' ) ) {
		$acc_sel = absint( mankai_portal_expense_get_general_account_id() );
	}

	return array(
		'amount'        => $amount,
		'edate'         => $edate,
		'expense_title' => $expense_title,
		'category'      => $category,
		'notes'         => $notes,
		'acc_sel'       => $acc_sel,
		'rids'          => $rids,
	);
}

/**
 * The category choices: the suggested slugs (filter mankai_portal_expense_suggested_categories) sanitized,
 * deduplicated and sorted, with the expense's own category added when it is not among them; and the labels
 * of the built-in categories.
 *
 * @param string $category The expense's category slug, or ''.
 * @return array{0:string[],1:array<string,string>} The slugs, and slug => label for the built-in ones.
 */
function mankai_portal_admin_expenses_form_categories( $category ) {
	$suggest        = apply_filters(
		'mankai_portal_expense_suggested_categories',
		array( 'travel', 'gear', 'software', 'mileage', 'meals', 'contractor', 'other' )
	);
	$category_slugs = array();
	foreach ( (array) $suggest as $sg ) {
		$sk = sanitize_key( (string) $sg );
		if ( '' !== $sk ) {
			$category_slugs[] = $sk;
		}
	}
	$category_slugs = array_unique( $category_slugs );
	sort( $category_slugs );
	if ( $category && ! in_array( $category, $category_slugs, true ) ) {
		$category_slugs[] = $category;
		sort( $category_slugs );
	}

	$expense_category_labels = array(
		'travel'     => __( 'Travel', 'mankai-crm' ),
		'gear'       => __( 'Gear', 'mankai-crm' ),
		'software'   => __( 'Software', 'mankai-crm' ),
		'mileage'    => __( 'Mileage paid to others', 'mankai-crm' ),
		'meals'      => __( 'Meals', 'mankai-crm' ),
		'contractor' => __( 'Contractor', 'mankai-crm' ),
		'other'      => __( 'Other', 'mankai-crm' ),
	);

	return array( $category_slugs, $expense_category_labels );
}

/**
 * The client + invoice account picker's data, from the accounts in $args['account_posts'] (queried when
 * there are none). The form uses the picker when it lists clients, and a plain account select otherwise.
 *
 * @param array<string,mixed> $args The form's args.
 * @return array{0:array<string,mixed>|null,1:bool} The picker's data, and whether to use the picker.
 */
function mankai_portal_admin_expenses_form_account_picker( $args ) {
	$account_posts = isset( $args['account_posts'] ) && is_array( $args['account_posts'] ) ? $args['account_posts'] : array();
	if ( empty( $account_posts ) && function_exists( 'mankai_portal_admin_expenses_query_invoice_accounts' ) ) {
		$account_posts = mankai_portal_admin_expenses_query_invoice_accounts( -1, array( 'fields' => 'all' ) );
	}
	$picker_payload             = function_exists( 'mankai_portal_finance_user_account_picker_data_from_posts' )
		? mankai_portal_finance_user_account_picker_data_from_posts( $account_posts )
		: null;
	$use_expense_account_picker = ! empty( $picker_payload['users'] );

	return array( $picker_payload, $use_expense_account_picker );
}

/**
 * Opens the form's frame: the list's modal (title and close button) or the session panel's embed.
 *
 * @param bool   $is_modal             Modal layout.
 * @param bool   $is_bookkeeping_panel Session panel layout.
 * @param bool   $is_entity_panel      Session panel layout.
 * @param string $form_title           "Add expense" or "Edit expense".
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_frame_open( $is_modal, $is_bookkeeping_panel, $is_entity_panel, $form_title ) {
	if ( $is_modal ) {
		echo '<div id="cp-ex-expense-overlay" class="cp-pay-detail-overlay cp-shell-overlay" hidden aria-hidden="true" data-title-new="' . esc_attr( __( 'Add expense', 'mankai-crm' ) ) . '" data-title-edit="' . esc_attr( __( 'Edit expense', 'mankai-crm' ) ) . '"' . mankai_portal_unsaved_guard_panel_attrs( '[data-cp-ex-new-dismiss]', '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
		echo '<div class="cp-pay-detail-backdrop" data-cp-ex-new-dismiss tabindex="-1" aria-hidden="true"></div>';
		echo '<div class="cp-pay-detail-modal cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-ex-expense-modal-title">';
		echo '<div class="cp-pay-detail-modal__head cp-shell-popup__header">';
		echo '<h2 id="cp-ex-expense-modal-title" class="cp-shell-popup__title">' . esc_html( $form_title ) . '</h2>';
		echo '<button type="button" class="cp-pay-detail-close cp-sv-side-panel__close cp-shell-popup__close" data-cp-ex-new-dismiss aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
		echo '</div>';
	} elseif ( $is_bookkeeping_panel ) {
		echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--expense">';
		if ( $is_entity_panel ) {
			echo '<div class="cp-ep-expense-panel">';
			echo '<header class="cp-ep-expense-panel__header">';
			echo '<h2 class="cp-ep-expense-panel__title">' . esc_html__( 'Add expense', 'mankai-crm' ) . '</h2>';
			echo '</header>';
			echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
		}
	}
}

/**
 * The form tag and its hidden inputs: the save nonce, the admin-post action, the expense ID and, in the
 * session panel, where it was saved from (plus its return URL).
 *
 * @param string              $form_id      The form's id.
 * @param string              $form_classes The form's classes.
 * @param bool                $is_modal     Modal layout (its nonce input has its own id).
 * @param int                 $edit_id      Expense ID, or 0.
 * @param string              $layout       The layout arg.
 * @param array<string,mixed> $args         The form's args (return_url).
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_form_open( $form_id, $form_classes, $is_modal, $edit_id, $layout, $args ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="' . esc_attr( $form_id ) . '" class="' . esc_attr( $form_classes ) . '">';
	if ( $is_modal ) {
		echo '<input type="hidden" id="cp-exp-nonce-modal" name="cp_portal_expense_nonce" value="' . esc_attr( wp_create_nonce( 'mankai_portal_save_expense' ) ) . '" />';
	} else {
		wp_nonce_field( 'mankai_portal_save_expense', 'cp_portal_expense_nonce' );
	}
	echo '<input type="hidden" name="action" value="mankai_portal_save_expense" />';
	echo '<input type="hidden" name="cp_expense_id" value="' . esc_attr( (string) $edit_id ) . '" />';
	if ( 'entity_panel' === $layout ) {
		echo '<input type="hidden" name="cp_expense_context" value="entity_panel" />';
		$return_u = isset( $args['return_url'] ) ? esc_url_raw( (string) $args['return_url'] ) : '';
		if ( $return_u ) {
			echo '<input type="hidden" name="cp_expense_return_url" value="' . esc_attr( $return_u ) . '" />';
		}
	}
}

/**
 * The form's fields for its layout: the session panel's lead line and field grid or the modal's compact
 * rows; then the receipts drop zone (the panel's grid has its own).
 *
 * @param array<string,mixed> $form                 The values and choices (see mankai_portal_admin_expenses_render_form()).
 * @param array<string,mixed> $args                 The form's args.
 * @param bool                $is_modal             Modal layout.
 * @param bool                $is_bookkeeping_panel Session panel layout.
 * @param bool                $is_entity_panel      Session panel layout.
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_fields( $form, $args, $is_modal, $is_bookkeeping_panel, $is_entity_panel ) {
	$acc_sel = $form['acc_sel'];
	$ix      = $form['ix'];
	$rids    = $form['rids'];

	if ( $is_bookkeeping_panel ) {
		$entity_locked_account = mankai_portal_admin_expenses_form_echo_panel_lede( $is_entity_panel, $acc_sel, $ix, $args );

		echo '<div class="cp-pe-field-grid cp-ep-expense-field-grid">';

		mankai_portal_admin_expenses_form_echo_panel_title_account( $form, $entity_locked_account );

		mankai_portal_admin_expenses_form_echo_panel_amount_date_category( $form );

		mankai_portal_admin_expenses_form_echo_panel_notes_receipts( $form );

		echo '</div>';
	}

	if ( $is_modal ) {
		mankai_portal_admin_expenses_form_echo_modal_fields( $form );
	}

	if ( ! $is_bookkeeping_panel ) {
		mankai_portal_admin_expenses_form_echo_receipts_field( $rids );
	}
}

/**
 * The session panel's lead line: "For <session>." with the account locked in as a hidden input when the
 * session is a valid invoice account, otherwise a line for the entity type.
 *
 * @param bool                $is_entity_panel Session panel layout.
 * @param int                 $acc_sel         The selected invoice account ID.
 * @param string              $ix              The field id suffix.
 * @param array<string,mixed> $args            The form's args (entity_type).
 * @return bool Whether the account is locked in (the session panel with an account).
 */
function mankai_portal_admin_expenses_form_echo_panel_lede( $is_entity_panel, $acc_sel, $ix, $args ) {
	$entity_locked_account = $is_entity_panel && $acc_sel;
	$prefill_title         = '';
	$prefill_label         = '';
	if ( $entity_locked_account ) {
		$prefill_pt    = get_post_type( $acc_sel );
		$prefill_title = function_exists( 'mankai_portal_finance_post_title_raw' )
			? mankai_portal_finance_post_title_raw( $acc_sel )
			: get_post_field( 'post_title', $acc_sel, 'raw' );
		if ( ! is_string( $prefill_title ) || '' === $prefill_title ) {
			$prefill_title = '#' . (string) $acc_sel;
		}
		$prefill_label = function_exists( 'mankai_portal_finance_invoice_account_short_label' )
			? mankai_portal_finance_invoice_account_short_label( $acc_sel, (string) $prefill_pt, $prefill_title )
			: $prefill_title;
	}

	if ( $is_entity_panel ) {
		if ( $entity_locked_account ) {
			echo '<p class="cp-ep-panel-lede cp-ep-expense-panel__lead">';
			echo esc_html__( 'For', 'mankai-crm' ) . ' ';
			echo '<em class="cp-ep-expense-panel__lead-name">' . esc_html( $prefill_title ) . '</em>.';
			echo ' ' . esc_html__( 'Saved to your ledger automatically.', 'mankai-crm' );
			echo '</p>';
			echo '<input type="hidden" name="cp_expense_invoice_account_id" id="cp_expense_invoice_account_id' . esc_attr( $ix ) . '" value="' . esc_attr( (string) $acc_sel ) . '" />';
			echo '<span class="screen-reader-text" id="cp_expense_invoice_account_id' . esc_attr( $ix ) . '-display">' . esc_html( $prefill_label ) . '</span>';
		} else {
			$entity_type = sanitize_key( (string) ( $args['entity_type'] ?? '' ) );
			if ( 'session' === $entity_type ) {
				$expense_lead = __( 'Log a cost for this session. Saved to your ledger automatically.', 'mankai-crm' );
			} else {
				$expense_lead = __( 'Saved to your ledger and linked to the account you choose below.', 'mankai-crm' );
			}
			echo '<p class="cp-ep-panel-lede cp-ep-expense-panel__lead">' . esc_html( $expense_lead ) . '</p>';
		}
	}

	return $entity_locked_account;
}

/**
 * The panel grid's Title field and, unless the session panel locked the account in, its invoice account
 * field: the client + account picker, or a plain select of the accounts.
 *
 * @param array<string,mixed> $form                  The values and choices.
 * @param bool                $entity_locked_account Whether the session panel locked the account in.
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_panel_title_account( $form, $entity_locked_account ) {
	$ix                         = $form['ix'];
	$expense_title              = $form['expense_title'];
	$use_expense_account_picker = $form['use_expense_account_picker'];
	$picker_payload             = $form['picker_payload'];
	$acc_sel                    = $form['acc_sel'];
	$account_choices            = $form['account_choices'];

	echo '<div class="cp-pe-field cp-pe-field--full">';
	echo '<label for="cp_expense_title' . esc_attr( $ix ) . '">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="cp_expense_title" id="cp_expense_title' . esc_attr( $ix ) . '" value="' . esc_attr( $expense_title ) . '" maxlength="120" autocomplete="off" placeholder="' . esc_attr__( 'e.g. Flight to client site', 'mankai-crm' ) . '" class="cp-pe-field__input" />';
	echo '</div>';

	if ( ! $entity_locked_account ) {
		if ( $use_expense_account_picker ) {
			echo '<div class="cp-pe-field cp-pe-field--full cp-ep-expense-uap-wrap">';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picker returns escaped markup.
			echo mankai_portal_finance_render_user_account_picker(
				array(
					'payload'         => $picker_payload,
					'name'            => 'cp_expense_invoice_account_id',
					'id'              => 'cp_expense_invoice_account_id' . $ix,
					'required'        => true,
					'prefill'         => $acc_sel,
					'class'           => 'cp-expense-uap',
					'select_class'    => 'cp-pe-field__input',
					'client_optional' => true,
					'client_hint'     => __( 'Leave blank for general overhead.', 'mankai-crm' ),
				)
			);
			echo '</div>';
		} else {
			echo '<div class="cp-pe-field cp-pe-field--full">';
			echo '<label for="cp_expense_invoice_account_id' . esc_attr( $ix ) . '">' . esc_html__( 'Invoice account', 'mankai-crm' ) . ' <span class="cp-ep-expense-panel__req" aria-hidden="true">*</span></label>';
			echo '<select name="cp_expense_invoice_account_id" id="cp_expense_invoice_account_id' . esc_attr( $ix ) . '" required class="cp-pe-field__input">';
			echo '<option value="">' . esc_html__( 'Select account', 'mankai-crm' ) . '</option>';
			foreach ( $account_choices as $aid => $atitle ) {
				echo '<option value="' . esc_attr( (string) $aid ) . '" ' . selected( $acc_sel, (int) $aid, false ) . '>' . esc_html( $atitle . ' #' . $aid ) . '</option>';
			}
			echo '</select></div>';
		}
	}
}

/**
 * The panel grid's Amount, Date and Category fields.
 *
 * @param array<string,mixed> $form The values and choices.
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_panel_amount_date_category( $form ) {
	$ix                      = $form['ix'];
	$amount                  = $form['amount'];
	$edate                   = $form['edate'];
	$category_slugs          = $form['category_slugs'];
	$expense_category_labels = $form['expense_category_labels'];
	$category                = $form['category'];

	echo '<div class="cp-pe-field">';
	echo '<label for="cp_expense_amount' . esc_attr( $ix ) . '">' . esc_html__( 'Amount', 'mankai-crm' ) . ' <span class="cp-ep-expense-panel__req" aria-hidden="true">*</span></label>';
	echo '<input type="text" inputmode="decimal" name="cp_expense_amount" id="cp_expense_amount' . esc_attr( $ix ) . '" value="' . esc_attr( $amount ) . '" placeholder="' . esc_attr__( '0.00', 'mankai-crm' ) . '" required class="cp-pe-field__input" />';
	echo '</div>';

	echo '<div class="cp-pe-field">';
	echo '<label for="cp_expense_date' . esc_attr( $ix ) . '">' . esc_html__( 'Date', 'mankai-crm' ) . '</label>';
	echo '<div class="cp-pu-ios-shell cp-pu-ios-shell--date">';
	echo '<input type="date" name="cp_expense_date" id="cp_expense_date' . esc_attr( $ix ) . '" value="' . esc_attr( $edate ) . '" class="cp-ex-date-input" title="' . esc_attr__( 'When the expense was incurred', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-pe-field cp-pe-field--full cp-expense-category-field">';
	echo '<label for="cp_expense_category' . esc_attr( $ix ) . '">' . esc_html__( 'Category', 'mankai-crm' ) . '</label>';
	echo '<select name="cp_expense_category" id="cp_expense_category' . esc_attr( $ix ) . '" class="cp-pe-field__input">';
	echo '<option value="">' . esc_html__( 'None', 'mankai-crm' ) . '</option>';
	foreach ( $category_slugs as $cslug ) {
		$label = mankai_portal_admin_expenses_category_label( $cslug, $expense_category_labels );
		echo '<option value="' . esc_attr( $cslug ) . '" ' . selected( $category, $cslug, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></div>';
}

/**
 * The panel grid's two optional sections: Add a note (open when the expense has notes) and Add receipts
 * (open when it has receipts), with the receipts drop zone and the receipts' hidden inputs.
 *
 * @param array<string,mixed> $form The values and choices.
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_panel_notes_receipts( $form ) {
	$rids              = $form['rids'];
	$notes             = $form['notes'];
	$ix                = $form['ix'];
	$notes_placeholder = $form['notes_placeholder'];

	$rec_list_id     = 'cp-expense-receipt-list_bk';
	$rec_inp_id      = 'cp-expense-receipt-inputs_bk';
	$rec_drop_id     = 'cp-ex-files-dropzone_bk';
	$rec_file_id     = 'cp-ex-files-input_bk';
	$rec_err_id      = 'cp-ex-files-error_bk';
	$rec_uploaded_id = 'cp-ex-files-uploaded_bk';
	$rec_ids         = array(
		'list'     => $rec_list_id,
		'inputs'   => $rec_inp_id,
		'file'     => $rec_file_id,
		'error'    => $rec_err_id,
		'uploaded' => $rec_uploaded_id,
	);
	$has_receipts    = ! empty( array_filter( array_map( 'absint', $rids ) ) );
	$notes_open      = '' !== trim( (string) $notes );

	echo '<details class="cp-ex-optional cp-pe-field--full"' . ( $notes_open ? ' open' : '' ) . '>';
	echo '<summary class="cp-ex-optional__summary">';
	echo '<span class="cp-ex-optional__summary-text">' . esc_html__( 'Add a note', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ex-optional__chevron" aria-hidden="true"></span>';
	echo '</summary>';
	echo '<div class="cp-ex-optional__body">';
	echo '<div class="cp-pe-field cp-expense-notes-field">';
	echo '<label class="screen-reader-text" for="cp_expense_notes' . esc_attr( $ix ) . '">' . esc_html__( 'Notes', 'mankai-crm' ) . '</label>';
	echo '<textarea name="cp_expense_notes" id="cp_expense_notes' . esc_attr( $ix ) . '" rows="3" class="cp-pe-field__input" placeholder="' . esc_attr( $notes_placeholder ) . '">' . esc_textarea( $notes ) . '</textarea>';
	echo '</div>';
	echo '</div>';
	echo '</details>';

	echo '<details class="cp-ex-optional cp-pe-field--full"' . ( $has_receipts ? ' open' : '' ) . '>';
	echo '<summary class="cp-ex-optional__summary">';
	echo '<span class="cp-ex-optional__summary-text">' . esc_html__( 'Add receipts', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ex-optional__chevron" aria-hidden="true"></span>';
	echo '</summary>';
	echo '<div class="cp-ex-optional__body">';
	echo '<div class="cp-pe-field cp-ex-files-field cp-ex-files-field--embed">';
	echo '<label class="screen-reader-text" for="' . esc_attr( $rec_file_id ) . '">' . esc_html__( 'Receipts', 'mankai-crm' ) . '</label>';
	echo '<div class="cp-ex-files-dropzone cp-entity-upload-dropzone cp-entity-upload-dropzone--expense cp-ex-files-dropzone--embed" id="' . esc_attr( $rec_drop_id ) . '" tabindex="0" role="group" aria-label="' . esc_attr__( 'Receipt uploads', 'mankai-crm' ) . '"' . mankai_portal_admin_expenses_receipts_attr( $rec_ids, $rids ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute is built with esc_attr() in mankai_portal_admin_expenses_receipts_attr().
	echo '<input type="file" class="cp-ex-files-input cp-entity-upload-input" id="' . esc_attr( $rec_file_id ) . '" multiple accept="image/*,application/pdf,.pdf" tabindex="-1" />';
	echo '<label for="' . esc_attr( $rec_file_id ) . '" class="cp-entity-upload-dropzone__face">';
	echo '<span class="cp-entity-upload-dropzone__icon" aria-hidden="true">';
	echo '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 16V4m0 0L8 8m4-4l4 4" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 14v2a3 3 0 003 3h10a3 3 0 003-3v-2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>';
	echo '</span>';
	echo '<span class="cp-entity-upload-dropzone__title">' . esc_html__( 'Add files or drag them here', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-entity-upload-dropzone__hint">' . esc_html__( 'PDF or image receipts. Multiple files are fine.', 'mankai-crm' ) . '</span>';
	echo '</label>';
	echo '<span class="cp-ex-files-dropzone__spinner" hidden aria-hidden="true"></span>';
	echo '<p class="cp-ex-files-error" id="' . esc_attr( $rec_err_id ) . '" hidden></p>';
	echo '</div>';
	echo '<div class="cp-ex-files-uploaded" id="' . esc_attr( $rec_uploaded_id ) . '"' . ( $has_receipts ? '' : ' hidden' ) . '>';
	echo '<p class="cp-ex-files-uploaded__label">' . esc_html__( 'Added receipts', 'mankai-crm' ) . '</p>';
	echo '<ul id="' . esc_attr( $rec_list_id ) . '" class="cp-ex-files-list cp-entity-upload-filelist" aria-live="polite"></ul>';
	echo '</div>';
	echo '<div id="' . esc_attr( $rec_inp_id ) . '">';
	foreach ( $rids as $rid ) {
		if ( $rid ) {
			echo '<input type="hidden" name="cp_expense_receipt_ids[]" value="' . esc_attr( (string) $rid ) . '" />';
		}
	}
	echo '</div></div>';
	echo '</div>';
	echo '</details>';
}

/**
 * The list modal's compact rows: Title and Category, the invoice account (picker or select), Amount and
 * Expense date, then Notes.
 *
 * @param array<string,mixed> $form The values and choices.
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_modal_fields( $form ) {
	$ix                         = $form['ix'];
	$expense_title              = $form['expense_title'];
	$category_slugs             = $form['category_slugs'];
	$expense_category_labels    = $form['expense_category_labels'];
	$category                   = $form['category'];
	$use_expense_account_picker = $form['use_expense_account_picker'];
	$picker_payload             = $form['picker_payload'];
	$acc_sel                    = $form['acc_sel'];
	$account_choices            = $form['account_choices'];
	$amount                     = $form['amount'];
	$edate                      = $form['edate'];
	$notes_placeholder          = $form['notes_placeholder'];
	$notes                      = $form['notes'];

	echo '<div class="cp-expense-form__compact">';

	echo '<div class="cp-expense-form__row cp-expense-form__row--title-cat">';
	echo '<div class="crm-field cp-expense-form__title-field">';
	echo '<label class="crm-field__label" for="cp_expense_title' . esc_attr( $ix ) . '">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="cp_expense_title" id="cp_expense_title' . esc_attr( $ix ) . '" value="' . esc_attr( $expense_title ) . '" maxlength="120" autocomplete="off" placeholder="' . esc_attr__( 'e.g. Flight to client site', 'mankai-crm' ) . '" class="cp-expense-input cp-expense-input--full" title="' . esc_attr__( 'Shown in lists and reports. If left blank, a title is generated from the invoice account.', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="crm-field cp-expense-category-field">';
	echo '<label class="crm-field__label" for="cp_expense_category' . esc_attr( $ix ) . '">' . esc_html__( 'Category', 'mankai-crm' ) . '</label>';
	echo '<select name="cp_expense_category" id="cp_expense_category' . esc_attr( $ix ) . '" class="cp-expense-input cp-expense-input--full">';
	echo '<option value="">' . esc_html__( '- None -', 'mankai-crm' ) . '</option>';
	foreach ( $category_slugs as $cslug ) {
		$cat_label = mankai_portal_admin_expenses_category_label( $cslug, $expense_category_labels );
		echo '<option value="' . esc_attr( $cslug ) . '" ' . selected( $category, $cslug, false ) . '>' . esc_html( $cat_label ) . '</option>';
	}
	echo '</select></div>';
	echo '</div>';

	echo '<div class="cp-expense-form__row cp-expense-form__row--full">';
	if ( $use_expense_account_picker ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picker returns escaped markup.
		echo mankai_portal_finance_render_user_account_picker(
			array(
				'payload'         => $picker_payload,
				'name'            => 'cp_expense_invoice_account_id',
				'id'              => 'cp_expense_invoice_account_id' . $ix,
				'required'        => true,
				'prefill'         => $acc_sel,
				'class'           => 'cp-expense-uap',
				'select_class'    => 'cp-expense-input',
				'client_optional' => true,
				'client_hint'     => '',
			)
		);
	} else {
		echo '<div class="crm-field">';
		echo '<label class="crm-field__label" for="cp_expense_invoice_account_id' . esc_attr( $ix ) . '">' . esc_html__( 'Invoice account', 'mankai-crm' ) . ' <span class="cp-finance-uap__req" aria-hidden="true">*</span></label>';
		echo '<select name="cp_expense_invoice_account_id" id="cp_expense_invoice_account_id' . esc_attr( $ix ) . '" required class="cp-expense-input cp-expense-input--full">';
		echo '<option value="">' . esc_html__( '- Select -', 'mankai-crm' ) . '</option>';
		foreach ( $account_choices as $aid => $atitle ) {
			echo '<option value="' . esc_attr( (string) $aid ) . '" ' . selected( $acc_sel, (int) $aid, false ) . '>' . esc_html( $atitle . ' #' . $aid ) . '</option>';
		}
		echo '</select></div>';
	}
	echo '</div>';

	echo '<div class="cp-expense-form__row cp-expense-form__row--amount-date">';
	echo '<div class="crm-field">';
	echo '<label class="crm-field__label" for="cp_expense_amount' . esc_attr( $ix ) . '">' . esc_html__( 'Amount', 'mankai-crm' ) . ' <span class="cp-finance-uap__req" aria-hidden="true">*</span></label>';
	echo '<input type="text" inputmode="decimal" name="cp_expense_amount" id="cp_expense_amount' . esc_attr( $ix ) . '" value="' . esc_attr( $amount ) . '" placeholder="' . esc_attr__( '0.00', 'mankai-crm' ) . '" required class="cp-expense-input cp-expense-input--full" />';
	echo '</div>';
	echo '<div class="crm-field">';
	echo '<label class="crm-field__label" for="cp_expense_date' . esc_attr( $ix ) . '">' . esc_html__( 'Expense date', 'mankai-crm' ) . '</label>';
	echo '<input type="date" name="cp_expense_date" id="cp_expense_date' . esc_attr( $ix ) . '" value="' . esc_attr( $edate ) . '" class="cp-expense-input cp-expense-input--full" />';
	echo '</div>';
	echo '</div>';

	echo '<div class="crm-field cp-expense-notes-field cp-expense-notes-field--stacked">';
	echo '<label class="crm-field__label" for="cp_expense_notes' . esc_attr( $ix ) . '">' . esc_html__( 'Notes', 'mankai-crm' ) . '</label>';
	echo '<textarea name="cp_expense_notes" id="cp_expense_notes' . esc_attr( $ix ) . '" rows="2" class="cp-expense-textarea cp-expense-textarea--full" placeholder="' . esc_attr( $notes_placeholder ) . '">' . esc_textarea( $notes ) . '</textarea></div>';

	echo '</div>';
}

/**
 * The Receipts field of the modal: the drop zone (with the uploader's settings and the receipts the expense
 * has), the uploaded list and the receipts' hidden inputs.
 *
 * @param int[] $rids The expense's receipt attachment IDs.
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_receipts_field( $rids ) {
	$rec_list_id     = 'cp-expense-receipt-list_modal';
	$rec_inp_id      = 'cp-expense-receipt-inputs_modal';
	$rec_drop_id     = 'cp-ex-files-dropzone_modal';
	$rec_file_id     = 'cp-ex-files-input_modal';
	$rec_err_id      = 'cp-ex-files-error_modal';
	$rec_uploaded_id = 'cp-ex-files-uploaded_modal';
	$rec_ids         = array(
		'list'     => $rec_list_id,
		'inputs'   => $rec_inp_id,
		'file'     => $rec_file_id,
		'error'    => $rec_err_id,
		'uploaded' => $rec_uploaded_id,
	);
	$has_receipts    = ! empty( array_filter( array_map( 'absint', $rids ) ) );

	$files_field_cls = 'crm-field cp-ex-files-field cp-ep-field cp-ep-field--upload cp-ex-files-field--stacked';
	$dropzone_cls    = 'cp-ex-files-dropzone cp-entity-upload-dropzone';

	echo '<div class="' . esc_attr( $files_field_cls ) . '">';
	echo '<span class="crm-field__label cp-ep-field__label">' . esc_html__( 'Receipts', 'mankai-crm' ) . '</span>';
	echo '<div class="' . esc_attr( $dropzone_cls ) . '" id="' . esc_attr( $rec_drop_id ) . '" tabindex="0" role="group" aria-label="' . esc_attr__( 'Receipt uploads', 'mankai-crm' ) . '"' . mankai_portal_admin_expenses_receipts_attr( $rec_ids, $rids ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute is built with esc_attr() in mankai_portal_admin_expenses_receipts_attr().
	echo '<input type="file" class="cp-ex-files-input cp-entity-upload-input" id="' . esc_attr( $rec_file_id ) . '" multiple accept="image/*,application/pdf,.pdf" tabindex="-1" />';
	echo '<label for="' . esc_attr( $rec_file_id ) . '" class="cp-entity-upload-dropzone__face">';
	echo '<span class="cp-entity-upload-dropzone__icon" aria-hidden="true">';
	echo '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 4v12m0 0l-4-4m4 4l4-4" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 15v2a3 3 0 003 3h10a3 3 0 003-3v-2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>';
	echo '</span>';
	echo '<span class="cp-entity-upload-dropzone__title">' . esc_html__( 'Drop receipts or browse', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-entity-upload-dropzone__hint">' . esc_html__( 'Images or PDF · multiple files OK', 'mankai-crm' ) . '</span>';
	echo '</label>';
	echo '<span class="cp-ex-files-dropzone__spinner" hidden aria-hidden="true"></span>';
	echo '<p class="cp-ex-files-error" id="' . esc_attr( $rec_err_id ) . '" hidden></p>';
	echo '</div>';
	echo '<div class="cp-ex-files-uploaded" id="' . esc_attr( $rec_uploaded_id ) . '"' . ( $has_receipts ? '' : ' hidden' ) . '>';
	echo '<p class="cp-ex-files-uploaded__label">' . esc_html__( 'Uploaded receipts', 'mankai-crm' ) . '</p>';
	echo '<ul id="' . esc_attr( $rec_list_id ) . '" class="cp-ex-files-list cp-entity-upload-filelist" aria-live="polite"></ul>';
	echo '</div>';
	echo '<div id="' . esc_attr( $rec_inp_id ) . '">';
	foreach ( $rids as $rid ) {
		if ( $rid ) {
			echo '<input type="hidden" name="cp_expense_receipt_ids[]" value="' . esc_attr( (string) $rid ) . '" />';
		}
	}
	echo '</div></div>';
}

/**
 * The Save button in the layout's footer, then the closing tags of the form and its frame.
 *
 * @param bool $is_modal             Modal layout.
 * @param bool $is_bookkeeping_panel Session panel layout.
 * @param bool $is_entity_panel      Session panel layout.
 * @return void
 */
function mankai_portal_admin_expenses_form_echo_actions( $is_modal, $is_bookkeeping_panel, $is_entity_panel ) {
	if ( $is_bookkeeping_panel ) {
		echo '<div class="cp-expense-form__actions cp-pu-form-actions cp-ep-panel-footer">';
	} elseif ( $is_modal ) {
		echo '</div>';
		echo '<div class="cp-pay-detail-modal__foot cp-shell-popup__footer">';
	}
	if ( $is_modal ) {
		echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-ex-new-dismiss>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	}
	echo '<button type="submit" class="crm-btn crm-btn--success">' . esc_html__( 'Save expense', 'mankai-crm' ) . '</button>';
	echo '</div></form>';

	if ( $is_modal ) {
		echo '</div></div>';
	} elseif ( $is_bookkeeping_panel ) {
		if ( $is_entity_panel ) {
			echo '</div></div>';
		}
		echo '</div>';
	}
}

/**
 * Prints the receipts uploader (assets/js/expense-receipts.js) with its upload settings and strings.
 *
 * @param array<string,string> $mankai_expense_upload_cfg The upload AJAX URL and nonce.
 * @return void
 */
function mankai_portal_admin_expenses_form_print_receipts_script( $mankai_expense_upload_cfg ) {
	mankai_portal_print_script_file(
		'mankai-expense-receipts',
		'assets/js/expense-receipts.js',
		array(
			'mankaiExpenseReceipts' => array(
				'uploadCfg' => $mankai_expense_upload_cfg,
				'i18n'      => array(
					'pdfReceipt'   => __( 'PDF receipt', 'mankai-crm' ),
					'imageReceipt' => __( 'Image receipt', 'mankai-crm' ),
					'receipt'      => __( 'Receipt', 'mankai-crm' ),
					/* translators: %d: attachment ID. */
					'attachment'   => __( 'Attachment #%d', 'mankai-crm' ),
					'tapToOpen'    => __( 'Tap to open', 'mankai-crm' ),
					/* translators: %s: file name. */
					'remove'       => __( 'Remove %s', 'mankai-crm' ),
					'uploadFailed' => __( 'Upload failed.', 'mankai-crm' ),
				),
			),
		)
	);
}
