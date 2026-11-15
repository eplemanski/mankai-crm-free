/**
 * The invoice editor's four panes, Items, Details, Payment and Notes, as the PHP page prints them
 * (src/features/invoices/editor-panes.php). Every input carries the name the save reads
 * (mankai_portal_save_general_invoice_core()); the words come from the resource's strings, and the ones that carry a
 * number or a setting (the due date's default, the tax rate) come with the editor's data, made by PHP.
 */
import { h } from '../../shell/dom.js';
import { panel } from '../doc-editor/frame.js';
import { createLines } from '../doc-editor/lines.js';
import { clientPicker } from '../doc-editor/picker.js';
import {
	choice,
	crmField,
	fieldLabel,
	hint,
	numberField,
	plus,
	switchBox,
	textarea,
	withLink,
} from '../doc-editor/markup.js';

/**
 * The line spec of the invoice's rows (mankai_portal_invoice_editor_echo_line()).
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {Object} The spec.
 */
export function lineSpec( d, w ) {
	return {
		name: 'cp_general_invoice_rows',
		desc: 'label',
		descId: 'label',
		descHint: w.description,
		qtyClass: 'cp-doc-editor__qty',
		priceClass: 'cp-doc-editor__price',
		qtyHint: null,
		noteHint: w.line_note_hint,
		symbol: d.symbol,
		words: w,
		empty: { id: '', label: '', qty: '1', unit_price: '', note: '' },
	};
}

/**
 * Items: the rows, Add line, the hint and the row template.
 *
 * @param {Object} lines createLines()'s answer.
 * @param {Object} w     The words.
 * @return {Object} { el, add }.
 */
export function itemsPane( lines, w ) {
	const add = h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--primary crm-btn--sm cp-doc-editor__add',
			id: 'cp-doc-editor-add-line',
		},
		plus(),
		h( 'span', null, w.add_line )
	);
	const el = panel(
		'items',
		true,
		lines.list,
		add,
		hint( null, w.items_hint ),
		lines.template
	);
	return { el, add };
}

/**
 * The client picker's options (mankai_portal_invoice_editor_echo_client_field()).
 *
 * @param {Object[]} clients [ { id, name, email, label } ].
 * @return {HTMLElement[]} The options.
 */
function clientOptions( clients ) {
	return clients.map( ( c ) =>
		h(
			'li',
			{
				class: 'cp-doc-editor__option',
				role: 'option',
				id: 'cp-doc-editor-client-' + c.id,
				'data-id': String( c.id ),
				'data-label': c.label,
				'aria-selected': 'false',
			},
			h( 'span', { class: 'cp-doc-editor__option-name' }, c.name ),
			c.email
				? h( 'span', { class: 'cp-doc-editor__option-email' }, c.email )
				: null
		)
	);
}

/**
 * Draft or open; an open invoice only says so (mankai_portal_invoice_editor_echo_status_field()).
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The field.
 */
function statusField( d, w ) {
	const draft = d.fields.draft;
	return h(
		'div',
		{ class: 'cp-doc-editor__field' },
		draft
			? h(
					'fieldset',
					{
						class: 'cp-doc-editor__choices',
						id: 'cp-doc-editor-status',
					},
					h( 'legend', { class: 'cp-doc-editor__label' }, w.status ),
					choice(
						'cp_general_invoice_save_as_draft',
						'1',
						true,
						w.draft,
						w.draft_sub
					),
					choice(
						'cp_general_invoice_save_as_draft',
						'',
						false,
						w.open,
						d.words.open_sub
					)
				)
			: h( 'span', { class: 'cp-doc-editor__label' }, w.status ),
		h(
			'p',
			{
				class: 'cp-doc-editor__status-note',
				id: 'cp-doc-editor-status-open',
				hidden: draft,
			},
			h( 'span', { class: 'cp-doc-editor__choice-title' }, w.open ),
			' ' + w.open_note
		)
	);
}

/**
 * Details: title, client, due date and status.
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {Object} { el, picker }.
 */
export function detailsPane( d, w ) {
	const current = d.clients.find(
		( c ) => String( c.id ) === d.fields.client
	);
	const picker = clientPicker( {
		name: 'cp_general_invoice_client',
		value: d.fields.client,
		text: current ? current.label : '',
		words: {
			client: w.client,
			placeholder: w.client_search,
			clear: w.clear,
			list: w.clients,
			empty: w.no_client,
		},
		options: clientOptions( d.clients ),
	} );
	const due = h(
		'div',
		{ class: 'cp-doc-editor__field' },
		fieldLabel( 'cp-doc-editor-due', w.due_date ),
		h(
			'div',
			{ class: 'cp-doc-editor__affix' },
			h( 'input', {
				type: 'date',
				class: 'crm-field__input',
				id: 'cp-doc-editor-due',
				name: 'cp_general_invoice_due_date',
				value: d.fields.due,
				'aria-describedby': 'cp-doc-editor-due-hint',
			} ),
			h(
				'button',
				{
					type: 'button',
					class: 'cp-doc-editor__affix-btn',
					id: 'cp-doc-editor-due-clear',
					hidden: '' === d.fields.due,
				},
				w.use_default
			)
		),
		hint(
			{ id: 'cp-doc-editor-due-hint' },
			withLink( d.words.due_hint, d.urls.plans, w.change_default )
		)
	);
	const el = panel(
		'details',
		false,
		crmField(
			'cp-doc-editor__field',
			'cp-doc-editor-title',
			w.invoice_title,
			h( 'input', {
				type: 'text',
				class: 'crm-field__input',
				id: 'cp-doc-editor-title',
				name: 'cp_general_invoice_title',
				value: d.fields.title,
				placeholder: w.title_placeholder,
			} )
		),
		picker.field,
		due,
		statusField( d, w ),
		d.fields.print ? hint( null, w.print_hint ) : null
	);
	return { el, picker };
}

/**
 * The deposit + plan fields: a preset, then the numbers it fills in (mankai_portal_invoice_editor_echo_plan_fields()).
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The plan.
 */
function planFields( d, w ) {
	const f = d.fields;
	let presets = null;
	if ( d.presets.length ) {
		presets = crmField(
			'',
			'cp-doc-editor-preset',
			w.payment_plan,
			h(
				'select',
				{
					class: 'crm-field__input',
					id: 'cp-doc-editor-preset',
					name: 'cp_general_invoice_payment_plan_preset',
				},
				h( 'option', { value: '' }, w.custom_plan ),
				d.presets.map( ( p ) =>
					h(
						'option',
						{
							value: p.key,
							selected: f.preset === p.key && 'selected',
						},
						p.label
					)
				)
			),
			hint( null, w.preset_hint )
		);
	} else if ( d.urls.plans ) {
		presets = hint(
			null,
			withLink( w.presets_hint, d.urls.plans, w.presets_link )
		);
	}
	const num = ( id, name, label, value, min, max, step ) =>
		numberField( { id, name, label, value, min, max, step } );
	return h(
		'div',
		{
			class: 'cp-doc-editor__plan',
			id: 'cp-doc-editor-plan',
			hidden: 'deposit_and_plan' !== f.mode,
		},
		presets,
		h(
			'div',
			{ class: 'cp-doc-editor__grid' },
			num(
				'cp-doc-editor-deposit',
				'cp_general_invoice_deposit_percent',
				w.deposit,
				f.deposit,
				'0',
				'100',
				'1'
			),
			num(
				'cp-doc-editor-months',
				'cp_general_invoice_plan_months',
				w.months,
				f.months,
				'0',
				'',
				'1'
			),
			num(
				'cp-doc-editor-fee',
				'cp_general_invoice_finance_charge_percent',
				w.fee,
				f.fee,
				'0',
				'',
				'0.01'
			),
			num(
				'cp-doc-editor-due-day',
				'cp_general_invoice_billing_due_day',
				w.due_day,
				f.due_day,
				'1',
				'31',
				'1'
			),
			crmField(
				'cp-doc-editor__span',
				'cp-doc-editor-start',
				w.start,
				h( 'input', {
					type: 'date',
					class: 'crm-field__input',
					id: 'cp-doc-editor-start',
					name: 'cp_general_invoice_billing_start',
					value: f.start,
				} )
			)
		),
		hint( null, w.plan_hint )
	);
}

/**
 * Sales tax on or off, and the rate lock an existing invoice may carry (mankai_portal_invoice_editor_echo_tax_fields()).
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {Array} The pieces.
 */
function taxFields( d, w ) {
	const words = d.words;
	return [
		h(
			'label',
			{ class: 'cp-doc-editor__switch-row', for: 'cp-doc-editor-tax' },
			h(
				'span',
				{ class: 'cp-doc-editor__choice-text' },
				h(
					'span',
					{ class: 'cp-doc-editor__choice-title' },
					words.tax_label
				),
				h(
					'span',
					{ class: 'cp-doc-editor__choice-sub' },
					words.tax_sub
				)
			),
			switchBox( {
				id: 'cp-doc-editor-tax',
				name: 'cp_general_invoice_taxes_enabled',
				value: '1',
				checked: d.fields.tax && 'checked',
			} )
		),
		words.tax_zero
			? h(
					'p',
					{
						class: 'cp-doc-editor__warn',
						id: 'cp-doc-editor-tax-zero',
						hidden: ! d.fields.tax,
					},
					withLink( w.tax_zero, d.urls.tax, w.tax_set_rate )
				)
			: null,
		null === words.tax_recalc
			? null
			: h(
					'label',
					{ class: 'cp-doc-editor__check' },
					h( 'input', {
						type: 'checkbox',
						name: 'cp_general_invoice_tax_recalc',
						value: '1',
						checked: d.fields.tax_recalc && 'checked',
					} ),
					h( 'span', null, words.tax_recalc )
				),
	];
}

/**
 * Payment: pay in full or deposit + plan, the plan, and sales tax.
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The panel.
 */
export function paymentPane( d, w ) {
	const plan = 'deposit_and_plan' === d.fields.mode;
	return panel(
		'payment',
		false,
		h(
			'fieldset',
			{ class: 'cp-doc-editor__choices' },
			h( 'legend', { class: 'cp-doc-editor__label' }, w.how_pays ),
			choice(
				'cp_general_invoice_payment_mode',
				'pay_in_full',
				! plan,
				w.pay_in_full,
				w.pay_in_full_sub
			),
			choice(
				'cp_general_invoice_payment_mode',
				'deposit_and_plan',
				plan,
				w.plan,
				w.plan_sub
			)
		),
		planFields( d, w ),
		h( 'div', { class: 'cp-doc-editor__section-label' }, w.tax ),
		taxFields( d, w )
	);
}

/**
 * Notes: the team's internal notes, never shown to the client.
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The panel.
 */
export function notesPane( d, w ) {
	return panel(
		'notes',
		false,
		h(
			'p',
			{ class: 'cp-doc-editor__private' },
			h( 'span', {
				class: 'dashicons dashicons-lock',
				'aria-hidden': 'true',
			} ),
			h(
				'span',
				null,
				h( 'strong', null, w.private_title ),
				' ' + w.private_text
			)
		),
		crmField(
			'',
			'cp-doc-editor-notes',
			w.notes,
			textarea(
				{
					class: 'crm-field__input',
					id: 'cp-doc-editor-notes',
					name: 'cp_general_invoice_admin_notes',
					rows: '8',
					placeholder: w.notes_placeholder,
				},
				d.fields.notes
			)
		)
	);
}

export { createLines };
