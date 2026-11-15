/**
 * The Add and Edit expense dialog's account row (form-sections.php, mankai_portal_admin_expenses_form_echo_modal_fields()):
 * the client and invoice account picker (mankai_portal_finance_render_user_account_picker(): the shared client
 * picker over a select the reused assets/js/finance-account-picker.js fills from its JSON payload), or, when
 * no client has an account, a plain select of the accounts.
 */
import { h } from '../../shell/dom.js';
import { clientPicker } from '../../kit/client-picker.js';

const ID = 'cp_expense_invoice_account_id_modal';

/**
 * A field label with the required star.
 *
 * @param {string} forId The field's id.
 * @param {string} text  The label.
 * @return {HTMLElement} The label.
 */
const required = ( forId, text ) =>
	h(
		'label',
		{ class: 'crm-field__label', for: forId },
		text + ' ',
		h(
			'span',
			{ class: 'cp-finance-uap__req', 'aria-hidden': 'true' },
			'*'
		)
	);

/**
 * The picker.
 *
 * @param {Function} t       Words.
 * @param {Object}   picker  { payload, people, strings, pick } (expenses.editor).
 * @param {number}   account The account chosen.
 * @return {HTMLElement} `div.cp-finance-uap`.
 */
function accountPicker( t, picker, account ) {
	return h(
		'div',
		{
			class: 'cp-finance-uap cp-expense-uap',
			'data-cp-finance-uap': true,
			'data-prefill-account': String( account || 0 ),
		},
		h(
			'script',
			{ type: 'application/json', class: 'cp-finance-uap__payload' },
			picker.payload
		),
		h(
			'div',
			{
				class: 'crm-field cp-finance-uap__field cp-finance-uap__field--client',
			},
			h(
				'label',
				{ class: 'crm-field__label', for: ID + '-search' },
				t( 'field_client' ) + ' ', // One text run, as PHP prints it.
				h(
					'span',
					{ class: 'crm-field__hint-inline' },
					t( 'optional' )
				)
			),
			clientPicker( {
				id: ID + '-search',
				mode: 'choose',
				people: picker.people,
				strings: picker.strings,
				placeholder: t( 'client_search' ),
				label: t( 'client_search_aria' ),
				listLabel: t( 'clients' ),
				cls: 'cp-finance-uap__picker cp-client-picker--inline',
			} )
		),
		h(
			'div',
			{
				class: 'crm-field cp-finance-uap__field cp-finance-uap__field--account',
			},
			required( ID, t( 'field_account' ) ),
			h(
				'select',
				{
					name: 'cp_expense_invoice_account_id',
					id: ID,
					class: 'cp-finance-uap__account cp-expense-input',
					required: true,
				},
				h( 'option', { value: '' }, picker.pick )
			)
		)
	);
}

/**
 * The plain select of the accounts.
 *
 * @param {Function} t        Words.
 * @param {Object[]} accounts [ { value, label } ].
 * @param {number}   account  The account chosen.
 * @return {HTMLElement} `div.crm-field`.
 */
function accountSelect( t, accounts, account ) {
	return h(
		'div',
		{ class: 'crm-field' },
		required( ID, t( 'field_account' ) ),
		h(
			'select',
			{
				name: 'cp_expense_invoice_account_id',
				id: ID,
				required: true,
				class: 'cp-expense-input cp-expense-input--full',
			},
			h( 'option', { value: '' }, t( 'account_select' ) ),
			accounts.map( ( a ) =>
				h(
					'option',
					{
						value: a.value,
						selected:
							String( account ) === a.value ? 'selected' : null,
					},
					a.label
				)
			)
		)
	);
}

/**
 * The account row's field.
 *
 * @param {Function} t       Words.
 * @param {Object}   editor  The dialog's data (expenses.editor): picker or accounts.
 * @param {number}   account The account chosen.
 * @return {HTMLElement} The field.
 */
export function accountField( t, editor, account ) {
	return editor.picker
		? accountPicker( t, editor.picker, account )
		: accountSelect( t, editor.accounts, account );
}

/**
 * Chooses an account again in the field already drawn, as expenses-list-modal.js does on the PHP page: the
 * picker starts over from the account (its script picks the account's client), the select takes the value.
 *
 * @param {HTMLElement} form    The form.
 * @param {number}      account The account, or 0.
 * @param {Object|null} people  The client picker's script (shell/legacy.js clientPickerApi()).
 */
export function chooseAccount( form, account, people ) {
	const uap = form.querySelector( '[data-cp-finance-uap]' );
	if ( ! uap ) {
		const select = form.querySelector(
			'[name="cp_expense_invoice_account_id"]'
		);
		select.value = account > 0 ? String( account ) : '';
		return;
	}
	uap.removeAttribute( 'data-cp-finance-uap-inited' );
	uap.setAttribute(
		'data-prefill-account',
		String( account > 0 ? account : 0 )
	);
	const picker = form.querySelector( '[data-cp-client-picker]' );
	if ( picker && people ) {
		people.clear( picker, { silent: true } );
	}
	form.ownerDocument.dispatchEvent(
		new CustomEvent( 'cp-finance-uap-init' )
	);
}
