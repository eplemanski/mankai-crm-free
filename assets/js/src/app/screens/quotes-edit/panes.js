/**
 * The quote editor's four panes, Items, Details, Session and Notes, as the PHP page prints them
 * (src/features/quotes/editor-panes.php, editor-details.php), on the editors' shared parts (../doc-editor/). Every
 * input carries the name the save reads (mankai_quote_input_fields()); the words come from the resource's strings,
 * and the ones that carry a number, a setting or a status come with the editor's data, made by PHP.
 */
import { h } from '../../shell/dom.js';
import { avatar } from '../../kit/avatar.js';
import { panel } from '../doc-editor/frame.js';
import { createLines } from '../doc-editor/lines.js';
import { clientPicker } from '../doc-editor/picker.js';
import {
	crmField,
	fieldLabel,
	hint,
	plus,
	switchBox,
	textarea,
	withLink,
} from '../doc-editor/markup.js';

/**
 * One add-on switch with its title and the line under it (mankai_quote_editor_toggle_inner()).
 *
 * @param {Object} box   The checkbox's attributes.
 * @param {string} title What the switch turns on.
 * @param {string} sub   What that means.
 * @return {Array} The switch and its words.
 */
function toggle( box, title, sub ) {
	return [
		switchBox( box ),
		h(
			'span',
			{ class: 'cp-doc-editor__toggle-text' },
			h( 'span', { class: 'cp-doc-editor__toggle-title' }, title ),
			h( 'span', { class: 'cp-doc-editor__toggle-sub' }, sub )
		),
	];
}

/**
 * The line spec of the quote's rows (mankai_quote_editor_echo_line()), with its add-on switches.
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {Object} The spec.
 */
export function lineSpec( d, w ) {
	return {
		name: 'cp_quote_rows',
		desc: 'description',
		descId: 'desc',
		descHint: w.description_hint,
		qtyClass: '',
		priceClass: '',
		qtyHint: '1',
		noteHint: w.line_note_hint,
		symbol: d.symbol,
		words: w,
		empty: {
			id: '',
			description: '',
			qty: '1',
			unit_price: '',
			note: '',
			optional: false,
			default_on: false,
		},
		options: ( name, id, row ) =>
			h(
				'div',
				{ class: 'cp-doc-editor__line-options' },
				h(
					'label',
					{
						class: 'cp-doc-editor__toggle cp-doc-editor__addon-toggle',
					},
					toggle(
						{
							id: id + '-optional',
							name: name + '[optional]',
							value: '1',
							'data-addon-toggle': true,
							checked: row.optional && 'checked',
						},
						w.addon,
						w.addon_sub
					)
				),
				h(
					'label',
					{
						class: 'cp-doc-editor__toggle cp-doc-editor__addon-default',
						'data-addon-default': true,
						hidden: ! row.optional,
					},
					toggle(
						{
							id: id + '-default',
							name: name + '[default_on]',
							value: '1',
							checked: row.default_on && 'checked',
						},
						w.addon_default,
						w.addon_default_sub
					)
				)
			),
		// The last row is emptied instead of removed: boxes unticked, fields cleared (its id kept).
		clear: ( line ) => {
			line.querySelectorAll( 'input, textarea' ).forEach( ( field ) => {
				if ( 'checkbox' === field.type ) {
					field.checked = false;
				} else if ( 'hidden' !== field.type ) {
					field.value = /\[qty\]$/.test( field.name ) ? '1' : '';
				}
			} );
			syncAddon( line );
		},
	};
}

/**
 * "Included to start with" only means something for an add-on.
 *
 * @param {Element} line A line row.
 */
export function syncAddon( line ) {
	const box = line.querySelector( '[data-addon-toggle]' );
	const extra = line.querySelector( '[data-addon-default]' );
	if ( box && extra ) {
		extra.hidden = ! box.checked;
	}
}

/**
 * The discount: one field with an amount or a percent inside it (mankai_quote_editor_echo_discount()).
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The section.
 */
function discount( d, w ) {
	const f = d.fields.discount;
	return h(
		'section',
		{ class: 'cp-doc-editor__section' },
		h(
			'label',
			{
				class: 'cp-doc-editor__section-title',
				for: 'cp-doc-editor-discount',
			},
			w.discount
		),
		h(
			'div',
			{ class: 'cp-doc-editor__affix cp-doc-editor__unit-field' },
			h( 'input', {
				type: 'number',
				class: 'crm-field__input',
				id: 'cp-doc-editor-discount',
				name: 'cp_quote_discount_value',
				value: f.value,
				min: '0',
				step: '0.01',
				inputmode: 'decimal',
				placeholder: '0',
			} ),
			h(
				'span',
				{
					class: 'cp-doc-editor__unit',
					role: 'radiogroup',
					'aria-label': w.take_off,
				},
				d.words.units.map( ( [ type, shown, label ] ) =>
					h(
						'label',
						{ class: 'cp-doc-editor__unit-opt' },
						h( 'input', {
							type: 'radio',
							name: 'cp_quote_discount_type',
							value: type,
							'aria-label': label,
							checked: f.type === type && 'checked',
						} ),
						h( 'span', { 'aria-hidden': 'true' }, shown )
					)
				)
			)
		),
		hint( null, w.discount_hint )
	);
}

/**
 * Items: the lines, Add line, the discount, and the row template.
 *
 * @param {Object} d     The editor's data.
 * @param {Object} lines createLines()'s answer.
 * @param {Object} w     The words.
 * @return {Object} { el, add }.
 */
export function itemsPane( d, lines, w ) {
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
		h(
			'section',
			{ class: 'cp-doc-editor__section', 'aria-label': w.items },
			lines.list,
			add,
			hint( null, w.items_hint )
		),
		discount( d, w ),
		lines.template
	);
	return { el, add };
}

/**
 * The people the picker lists (mankai_quote_editor_echo_person_option()).
 *
 * @param {Object[]} people [ { key, name, sub, label, avatar } ].
 * @return {HTMLElement[]} The options.
 */
function personOptions( people ) {
	return people.map( ( p ) =>
		h(
			'li',
			{
				class: 'cp-doc-editor__option',
				role: 'option',
				id: 'cp-doc-editor-client-' + p.key.replace( ':', '-' ),
				'data-id': p.key,
				'data-label': p.label,
				'aria-selected': 'false',
			},
			avatar( p.avatar, 'cp-doc-editor__option-avatar' ),
			h(
				'span',
				{ class: 'cp-doc-editor__option-text' },
				h( 'span', { class: 'cp-doc-editor__option-name' }, p.name ),
				p.sub
					? h(
							'span',
							{ class: 'cp-doc-editor__option-email' },
							p.sub
						)
					: null
			)
		)
	);
}

/**
 * Details: the status, the title, who it is for, and how long it stays open.
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {Object} { el, picker }.
 */
export function detailsPane( d, w ) {
	const f = d.fields;
	const current = d.people.find( ( p ) => p.key === f.client );
	const picker = clientPicker( {
		name: 'cp_quote_client',
		value: f.client,
		text: current ? current.label : '',
		words: {
			client: w.client,
			placeholder: w.client_search,
			clear: w.clear,
			list: w.clients,
			empty: w.no_client,
		},
		options: personOptions( d.people ),
		after: hint( null, w.lead_hint ),
	} );
	const valid = h(
		'div',
		{ class: 'cp-doc-editor__field' },
		fieldLabel( 'cp-doc-editor-valid', w.valid_until ),
		h(
			'div',
			{ class: 'cp-doc-editor__affix' },
			h( 'input', {
				type: 'date',
				class: 'crm-field__input',
				id: 'cp-doc-editor-valid',
				name: 'mankai_quote_valid_until',
				value: f.valid,
				'aria-describedby': 'cp-doc-editor-valid-hint',
			} ),
			h(
				'button',
				{
					type: 'button',
					class: 'cp-doc-editor__affix-btn',
					id: 'cp-doc-editor-valid-clear',
					hidden: '' === f.valid,
				},
				w.use_default
			)
		),
		hint(
			{ id: 'cp-doc-editor-valid-hint' },
			withLink( d.words.valid_hint, d.urls.plans, w.change_default )
		)
	);
	const el = panel(
		'details',
		false,
		h(
			'p',
			{ class: 'cp-doc-editor__status-note' },
			h(
				'span',
				{
					class:
						'cp-doc-editor__pill cp-doc-editor__pill--' +
						d.pill.slug,
				},
				d.pill.label
			),
			h( 'span', null, d.words.status )
		),
		h(
			'section',
			{ class: 'cp-doc-editor__section' },
			crmField(
				'cp-doc-editor__field',
				'cp-doc-editor-title',
				w.quote_title,
				h( 'input', {
					type: 'text',
					class: 'crm-field__input',
					id: 'cp-doc-editor-title',
					name: 'cp_quote_title',
					value: f.title,
					placeholder: w.title_placeholder,
				} ),
				hint( null, w.title_hint )
			),
			picker.field,
			valid
		)
	);
	return { el, picker };
}

/**
 * One field of the Session grid (mankai_quote_editor_echo_input()).
 *
 * @param {Object} attrs The input's attributes (id, name, type, value, ...).
 * @param {string} label The label.
 * @return {HTMLElement} The field.
 */
function sessionInput( attrs, label ) {
	return crmField(
		'',
		attrs.id,
		label,
		h( 'input', Object.assign( { class: 'crm-field__input' }, attrs ) )
	);
}

/**
 * The Session tab's When and where.
 *
 * @param {Object} s The session fields.
 * @param {Object} w The words.
 * @return {HTMLElement} The section.
 */
function whenWhere( s, w ) {
	return h(
		'section',
		{ class: 'cp-doc-editor__section' },
		h( 'h3', { class: 'cp-doc-editor__section-title' }, w.when_where ),
		h(
			'div',
			{ class: 'cp-doc-editor__grid' },
			sessionInput(
				{
					type: 'date',
					id: 'cp-doc-editor-date',
					name: 'cp_quote_session_date',
					value: s.date,
				},
				w.date
			),
			sessionInput(
				{
					type: 'time',
					id: 'cp-doc-editor-time',
					name: 'cp_quote_session_time',
					value: s.time,
				},
				w.start_time
			),
			sessionInput(
				{
					type: 'number',
					id: 'cp-doc-editor-duration',
					name: 'cp_quote_session_duration',
					value: s.duration,
					min: '0',
					step: '15',
					inputmode: 'numeric',
					placeholder: w.length_hint,
				},
				w.length
			),
			sessionInput(
				{
					type: 'text',
					id: 'cp-doc-editor-location',
					name: 'cp_quote_session_location',
					value: s.location,
					placeholder: w.location_hint,
				},
				w.location
			)
		)
	);
}

/**
 * The Session tab's deposit to book.
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The section.
 */
function depositField( d, w ) {
	const s = d.fields.session;
	return h(
		'section',
		{ class: 'cp-doc-editor__section' },
		h(
			'label',
			{
				class: 'cp-doc-editor__section-title',
				for: 'cp-doc-editor-retainer',
			},
			w.deposit
		),
		h(
			'span',
			{ class: 'crm-field__money' },
			h(
				'span',
				{ class: 'crm-field__money-prefix', 'aria-hidden': 'true' },
				d.symbol
			),
			h( 'input', {
				type: 'number',
				class: 'crm-field__input',
				id: 'cp-doc-editor-retainer',
				name: 'cp_quote_retainer',
				value: s.retainer,
				min: '0',
				step: '0.01',
				inputmode: 'decimal',
				placeholder: '0.00',
			} )
		),
		hint( null, w.deposit_hint )
	);
}

/**
 * Session: what the quote books and the deposit that books it (mankai_quote_editor_echo_session_panel()).
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The panel.
 */
export function sessionPane( d, w ) {
	const s = d.fields.session;
	const select = h(
		'select',
		{
			class: 'crm-field__input',
			id: 'cp-doc-editor-type',
			name: 'cp_quote_session_type',
		},
		h( 'option', { value: '' }, w.none ),
		d.types.map( ( t ) =>
			h(
				'option',
				{ value: t.key, selected: s.type === t.key && 'selected' },
				t.label
			)
		)
	);
	return panel(
		'session',
		false,
		h(
			'section',
			{ class: 'cp-doc-editor__section' },
			crmField(
				'',
				'cp-doc-editor-type',
				w.session_type,
				select,
				hint( null, w.type_hint )
			)
		),
		whenWhere( s, w ),
		depositField( d, w )
	);
}

/**
 * One note: its title with a tag saying who sees it, the note, and a line under it (mankai_quote_editor_echo_note()).
 *
 * @param {Object} n { id, name, value, title, tag, modifier, placeholder, hint }.
 * @return {HTMLElement} The section.
 */
function note( n ) {
	return h(
		'section',
		{ class: 'cp-doc-editor__section' },
		h(
			'div',
			{ class: 'cp-doc-editor__section-head' },
			h(
				'label',
				{ class: 'cp-doc-editor__section-title', for: n.id },
				n.title
			),
			h(
				'span',
				{
					class:
						'cp-doc-editor__tag cp-doc-editor__tag--' + n.modifier,
				},
				'team' === n.modifier
					? h( 'span', {
							class: 'dashicons dashicons-lock',
							'aria-hidden': 'true',
						} )
					: null,
				n.tag
			)
		),
		textarea(
			{
				class: 'crm-field__input',
				id: n.id,
				name: n.name,
				rows: '6',
				placeholder: n.placeholder,
			},
			n.value
		),
		hint( null, n.hint )
	);
}

/**
 * Notes: what the client reads on the quote, and the team's private note.
 *
 * @param {Object} d The editor's data.
 * @param {Object} w The words.
 * @return {HTMLElement} The panel.
 */
export function notesPane( d, w ) {
	return panel(
		'notes',
		false,
		note( {
			id: 'cp-doc-editor-notes',
			name: 'cp_quote_notes',
			value: d.fields.notes,
			title: w.note_client,
			tag: w.note_client_tag,
			modifier: 'client',
			placeholder: w.note_client_hint,
			hint: w.note_client_sub,
		} ),
		note( {
			id: 'cp-doc-editor-internal',
			name: 'cp_quote_internal_note',
			value: d.fields.internal,
			title: w.note_team,
			tag: w.note_team_tag,
			modifier: 'team',
			placeholder: w.note_team_hint,
			hint: w.note_team_sub,
		} )
	);
}

export { createLines };
