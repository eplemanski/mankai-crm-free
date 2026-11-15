/**
 * The Add and Edit expense dialog's markup (mankai_portal_admin_expenses_render_form() with the modal layout,
 * form-sections.php): the overlay with its title and close button, the form (it keeps the page's own hidden
 * fields and its unsaved-changes guard), the compact rows (Title and Category, the account, Amount and Expense
 * date, Notes), the Receipts field, and Cancel and Save expense.
 */
import { h } from '../../shell/dom.js';
import { accountField } from './account-field.js';
import { receiptsField } from './receipts-field.js';

/**
 * A labelled field.
 *
 * @param {string}       cls   The field's classes after crm-field.
 * @param {string}       id    The control's id.
 * @param {Array|string} label The label's contents.
 * @param {HTMLElement}  input The control.
 * @return {HTMLElement} `div.crm-field`.
 */
const field = ( cls, id, label, input ) =>
	h(
		'div',
		{ class: [ 'crm-field', cls ] },
		h( 'label', { class: 'crm-field__label', for: id }, label ),
		input
	);

/**
 * The required star after a label.
 *
 * @return {HTMLElement} The star.
 */
const star = () =>
	h( 'span', { class: 'cp-finance-uap__req', 'aria-hidden': 'true' }, '*' );

const INPUT = 'cp-expense-input cp-expense-input--full';

/**
 * The Title and Category row.
 *
 * @param {Function} t Words.
 * @param {Object}   v The values it opens with.
 * @return {HTMLElement} The row.
 */
function titleRow( t, v ) {
	const input = INPUT;
	return h(
		'div',
		{ class: 'cp-expense-form__row cp-expense-form__row--title-cat' },
		field(
			'cp-expense-form__title-field',
			'cp_expense_title_modal',
			t( 'field_title' ),
			h( 'input', {
				type: 'text',
				name: 'cp_expense_title',
				id: 'cp_expense_title_modal',
				value: v.title,
				maxlength: '120',
				autocomplete: 'off',
				placeholder: t( 'title_placeholder' ),
				class: input,
				title: t( 'title_hint' ),
			} )
		),
		field(
			'cp-expense-category-field',
			'cp_expense_category_modal',
			t( 'field_category' ),
			h(
				'select',
				{
					name: 'cp_expense_category',
					id: 'cp_expense_category_modal',
					class: input,
				},
				h( 'option', { value: '' }, t( 'category_none' ) ),
				v.categories.map( ( c ) =>
					h(
						'option',
						{
							value: c.value,
							selected:
								c.value === v.category ? 'selected' : null,
						},
						c.label
					)
				)
			)
		)
	);
}

/**
 * The Amount and Expense date row.
 *
 * @param {Function} t Words.
 * @param {Object}   v The values it opens with.
 * @return {HTMLElement} The row.
 */
function amountRow( t, v ) {
	const input = INPUT;
	return h(
		'div',
		{ class: 'cp-expense-form__row cp-expense-form__row--amount-date' },
		field(
			'',
			'cp_expense_amount_modal',
			[ t( 'field_amount' ) + ' ', star() ],
			h( 'input', {
				type: 'text',
				inputmode: 'decimal',
				name: 'cp_expense_amount',
				id: 'cp_expense_amount_modal',
				value: v.amount,
				placeholder: t( 'amount_placeholder' ),
				required: true,
				class: input,
			} )
		),
		field(
			'',
			'cp_expense_date_modal',
			t( 'field_date' ),
			h( 'input', {
				type: 'date',
				name: 'cp_expense_date',
				id: 'cp_expense_date_modal',
				value: v.date,
				class: input,
			} )
		)
	);
}

/**
 * The compact rows (mankai_portal_admin_expenses_form_echo_modal_fields()).
 *
 * @param {Function} t      Words.
 * @param {Object}   editor The dialog's data (expenses.editor).
 * @param {Object}   v      The values it opens with.
 * @return {HTMLElement} `div.cp-expense-form__compact`.
 */
function compact( t, editor, v ) {
	return h(
		'div',
		{ class: 'cp-expense-form__compact' },
		titleRow( t, v ),
		h(
			'div',
			{ class: 'cp-expense-form__row cp-expense-form__row--full' },
			accountField( t, editor, v.account )
		),
		amountRow( t, v ),
		field(
			'cp-expense-notes-field cp-expense-notes-field--stacked',
			'cp_expense_notes_modal',
			t( 'field_notes' ),
			h(
				'textarea',
				{
					name: 'cp_expense_notes',
					id: 'cp_expense_notes_modal',
					rows: '2',
					class: 'cp-expense-textarea cp-expense-textarea--full',
					placeholder: t( 'notes_placeholder' ),
				},
				v.notes
			)
		)
	);
}

/**
 * The form: the page's hidden fields, the body (rows and receipts) and the footer.
 *
 * @param {Function} t      Words.
 * @param {Object}   editor The dialog's data.
 * @param {Object}   v      The values it opens with.
 * @return {HTMLFormElement} The form.
 */
function formOf( t, editor, v ) {
	const hidden = ( attrs ) =>
		h( 'input', Object.assign( { type: 'hidden' }, attrs ) );
	return h(
		'form',
		{
			method: 'post',
			action: editor.action,
			id: 'cp-expense-form-modal',
			class: 'cp-expense-form',
		},
		// The staff referer field the shell adds to admin-post forms (mankai_admin_portal_inject_form_referer()).
		hidden( { name: '_cp_admin_portal_referer', value: '1' } ),
		hidden( {
			id: 'cp-exp-nonce-modal',
			name: 'cp_portal_expense_nonce',
			value: editor.nonce,
		} ),
		hidden( { name: 'action', value: 'mankai_portal_save_expense' } ),
		hidden( { name: 'cp_expense_id', value: String( v.id ) } ),
		h(
			'div',
			{
				class: 'cp-pay-detail-modal__body cp-shell-popup__body',
				id: 'cp-ex-expense-modal-body',
			},
			compact( t, editor, v ),
			receiptsField( t )
		),
		h(
			'div',
			{ class: 'cp-pay-detail-modal__foot cp-shell-popup__footer' },
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--secondary',
					'data-cp-ex-new-dismiss': true,
				},
				t( 'cancel' )
			),
			h(
				'button',
				{ type: 'submit', class: 'crm-btn crm-btn--success' },
				t( 'save' )
			)
		)
	);
}

/**
 * The dialog.
 *
 * @param {Function} t      Words.
 * @param {Object}   editor The dialog's data (expenses.editor).
 * @param {Object}   v      The values it opens with.
 * @return {Object} { overlay, form, title }.
 */
export function editorMarkup( t, editor, v ) {
	const title = h(
		'h2',
		{ id: 'cp-ex-expense-modal-title', class: 'cp-shell-popup__title' },
		v.id ? t( 'edit_title' ) : t( 'add_title' )
	);
	const form = formOf( t, editor, v );
	const dismiss = { 'data-cp-ex-new-dismiss': true };
	const overlay = h(
		'div',
		{
			id: 'cp-ex-expense-overlay',
			class: 'cp-pay-detail-overlay cp-shell-overlay',
			hidden: true,
			'aria-hidden': 'true',
			'data-title-new': t( 'add_title' ),
			'data-title-edit': t( 'edit_title' ),
			// The unsaved-changes guard (cp-portal-unsaved-guard.js, reused): it asks before Cancel, × or Escape
			// throw edits away, and before a link leaves the page, as on the PHP page.
			'data-cp-unsaved-guard': '1',
			'data-cp-guard-exit': '[data-cp-ex-new-dismiss]',
			'data-cp-guard-esc': '1',
			'data-cp-guard-compare': '1',
		},
		h(
			'div',
			Object.assign(
				{
					class: 'cp-pay-detail-backdrop',
					tabindex: '-1',
					'aria-hidden': 'true',
				},
				dismiss
			)
		),
		h(
			'div',
			{
				class: 'cp-pay-detail-modal cp-shell-popup cp-shell-popup--dialog',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': 'cp-ex-expense-modal-title',
			},
			h(
				'div',
				{ class: 'cp-pay-detail-modal__head cp-shell-popup__header' },
				title,
				h(
					'button',
					Object.assign(
						{
							type: 'button',
							class: 'cp-pay-detail-close cp-sv-side-panel__close cp-shell-popup__close',
							'aria-label': t( 'close' ),
						},
						dismiss
					),
					'×'
				)
			),
			form
		)
	);
	return { overlay, form, title };
}
