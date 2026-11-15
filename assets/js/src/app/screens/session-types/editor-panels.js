/**
 * The Session type editor's panels (src/features/session-types/edit-screen-panels.php): Basics with its fields, and
 * the Pricing & booking, Package & add-ons and More settings panels, each a list of module rows (a title, an Edit pill
 * and the facts PHP worded). The rows' Edit pills open the slide-in drawers; the drawers are the next step, so in this
 * step a pill does nothing. The Basics fields' one behaviour here is the Custom link field, shown (and posted) only
 * while the Portfolio link select says Custom link, as assets/js/session-types-editor.js does on the PHP page.
 */
import { h } from '../../shell/dom.js';
import { barIcon } from '../../kit/icons.js';
import { keyFromLabel } from './editor-form.js';

/**
 * A panel: `fieldset.cp-ste-panel > legend.cp-ste-panel__header` and its body, which starts with the panel's line.
 *
 * @param {Object}    panel The resource's panel (id, title, desc, pill).
 * @param {Element[]} body  What follows the line.
 * @return {HTMLElement} The fieldset.
 */
function panelFrame( panel, body ) {
	return h(
		'fieldset',
		{ class: 'cp-ste-panel', id: panel.id },
		h(
			'legend',
			{ class: 'cp-ste-panel__header' },
			h( 'span', { class: 'cp-ste-panel__title' }, panel.title ),
			panel.pill
				? h( 'span', { class: 'cp-ste-panel__count' }, panel.pill )
				: null
		),
		h(
			'div',
			{ class: 'cp-ste-panel__body' },
			panel.desc
				? h( 'p', { class: 'cp-ste-panel__desc' }, panel.desc )
				: null,
			body
		)
	);
}

/**
 * One fact: an icon and its text.
 *
 * @param {Object} fact { icon, text }.
 * @return {HTMLElement} The list item.
 */
function factItem( fact ) {
	return h(
		'li',
		{ class: 'cp-ste-module__fact' },
		h( 'span', {
			class: 'dashicons dashicons-' + fact.icon,
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: 'cp-ste-module__fact-text' }, fact.text )
	);
}

/**
 * One module row: its title, the Edit pill and the facts.
 *
 * @param {Object} module { id, title, facts }.
 * @param {string} edit   The pill's word.
 * @return {HTMLElement} The row.
 */
function moduleRow( module, edit ) {
	return h(
		'div',
		{ class: 'cp-ste-module', 'data-ste-module': module.id },
		h(
			'div',
			{ class: 'cp-ste-module__head' },
			h( 'h3', { class: 'cp-ste-module__title' }, module.title ),
			h(
				'button',
				{
					class: 'crm-btn crm-btn--edit cp-ste-module__edit',
					'data-ste-drawer': module.id,
					type: 'button',
				},
				edit,
				barIcon( 'chevron-right' )
			)
		),
		h(
			'div',
			{ class: 'cp-ste-module__summary' },
			h(
				'ul',
				{
					class: 'cp-ste-module__facts',
					id: 'cp-ste-sum-' + module.id,
				},
				module.facts.map( factItem )
			)
		)
	);
}

/**
 * A field of the Basics panel: `div.cp-ste-field > label + control (+ help)`.
 *
 * @param {Object}  spec
 * @param {string}  spec.extra   More classes.
 * @param {string}  spec.id      The control's id.
 * @param {string}  spec.label   The label's text.
 * @param {boolean} spec.star    The required mark after the label.
 * @param {Element} spec.control The input, select or textarea.
 * @param {string}  spec.help    The line of help under it.
 * @param {Object}  spec.attrs   More attributes on the wrapper.
 * @return {HTMLElement} The field.
 */
function field( spec ) {
	return h(
		'div',
		Object.assign(
			{ class: [ 'cp-ste-field', spec.extra || '' ] },
			spec.attrs || {}
		),
		h(
			'label',
			{ for: spec.id },
			spec.label,
			spec.star
				? [
						' ',
						h(
							'span',
							{
								class: 'cp-ste-required',
								'aria-hidden': 'true',
							},
							'*'
						),
					]
				: null
		),
		spec.control,
		spec.help ? h( 'span', { class: 'cp-ste-help' }, spec.help ) : null
	);
}

/**
 * A select: the options with the chosen one marked as the PHP page marks it.
 *
 * @param {Object}   spec
 * @param {string}   spec.id      Its id.
 * @param {string}   spec.name    Its name.
 * @param {string}   spec.value   The chosen value.
 * @param {Object[]} spec.options { value, label } in order.
 * @return {HTMLElement} The select.
 */
function choose( spec ) {
	return h(
		'select',
		{ id: spec.id, name: spec.name },
		spec.options.map( ( option ) =>
			h(
				'option',
				{
					value: option.value,
					selected: option.value === spec.value ? 'selected' : null,
				},
				option.label
			)
		)
	);
}

/**
 * The Category and Portfolio link selects, side by side.
 *
 * @param {Object} basics The resource's basics.
 * @return {HTMLElement} The row.
 */
function metaRow( basics ) {
	const w = basics.words;
	return h(
		'div',
		{ class: 'cp-ste-grid cp-ste-grid--2 cp-ste-basics-meta' },
		field( {
			id: 'cp-st-category',
			label: w.category,
			help: w.category_help,
			control: choose( {
				id: 'cp-st-category',
				name: 'cp_st[category]',
				value: basics.category,
				options: [ { value: '', label: w.category_none } ].concat(
					basics.categories
				),
			} ),
		} ),
		field( {
			id: 'cp-st-portfolio-mode',
			label: w.portfolio,
			help: w.portfolio_help,
			control: choose( {
				id: 'cp-st-portfolio-mode',
				name: 'cp_st[portfolio_mode]',
				value: basics.portfolio.mode,
				options: [ { value: '', label: w.portfolio_none } ]
					.concat( basics.portfolio.choices )
					.concat( [
						{ value: 'custom', label: w.portfolio_custom },
					] ),
			} ),
		} )
	);
}

/**
 * The custom portfolio link: shown, and posted, only when the Portfolio link select says Custom link.
 *
 * @param {Object} basics The resource's basics.
 * @return {HTMLElement} The field.
 */
function customLink( basics ) {
	const w = basics.words;
	const custom = 'custom' === basics.portfolio.mode;
	return field( {
		extra: 'cp-ste-field--full cp-ste-portfolio-custom',
		attrs: { id: 'cp-st-portfolio-custom', hidden: ! custom },
		id: 'cp-st-portfolio-url',
		label: w.portfolio_url,
		control: h( 'input', {
			id: 'cp-st-portfolio-url',
			type: 'url',
			inputmode: 'url',
			name: 'cp_st[portfolio_url]',
			value: basics.portfolio.url,
			placeholder: w.portfolio_url_placeholder,
			autocomplete: 'url',
			disabled: ! custom,
		} ),
	} );
}

/**
 * The Basics panel's fields.
 *
 * @param {Object} basics The resource's basics.
 * @return {HTMLElement} The grid.
 */
function basicsFields( basics ) {
	const w = basics.words;
	return h(
		'div',
		{ class: 'cp-ste-grid cp-ste-grid--1' },
		field( {
			id: 'cp-st-label',
			label: w.label,
			star: true,
			help: w.label_help,
			control: h( 'input', {
				id: 'cp-st-label',
				type: 'text',
				name: 'cp_st[label]',
				value: basics.label,
				placeholder: w.label_placeholder,
				required: true,
			} ),
		} ),
		h( 'input', {
			id: 'cp-st-key',
			type: 'hidden',
			name: 'cp_st[key]',
			value: basics.key,
		} ),
		field( {
			extra: 'cp-ste-field--full',
			id: 'cp-st-tagline',
			label: w.tagline,
			control: h( 'input', {
				id: 'cp-st-tagline',
				type: 'text',
				name: 'cp_st[tagline]',
				value: basics.tagline,
				placeholder: w.tagline_placeholder,
			} ),
		} ),
		field( {
			extra: 'cp-ste-field--full',
			id: 'cp-st-desc',
			label: w.desc,
			control: h(
				'textarea',
				{
					id: 'cp-st-desc',
					name: 'cp_st[description]',
					class: 'cp-ste-tall',
					rows: '5',
					placeholder: w.desc_placeholder,
				},
				basics.desc
			),
		} ),
		metaRow( basics ),
		customLink( basics )
	);
}

/**
 * The four panels, in the order the page prints them.
 *
 * @param {Object} data The resource's editor answer (basics, panels, words).
 * @return {HTMLElement[]} The fieldsets.
 */
export function editorPanels( data ) {
	return data.panels.map( ( panel ) =>
		panelFrame(
			panel,
			'cp-ste-acc-basics' === panel.id
				? basicsFields( data.basics )
				: h(
						'div',
						{ class: 'cp-ste-compact-block--modules' },
						panel.modules.map( ( module ) =>
							moduleRow( module, data.words.edit )
						)
					)
		)
	);
}

/**
 * Binds the Basics fields' behaviour, as assets/js/session-types-editor.js does on the PHP page: choosing a Portfolio
 * link shows or hides the custom link and posts it or not, and a new type's key follows its name (a saved type keeps
 * its key forever; renaming it would orphan the sessions that reference it).
 *
 * @param {Object}      ctx   The screen's context (on).
 * @param {HTMLElement} form  The editor's form.
 * @param {boolean}     isNew Whether this is the add screen.
 */
export function bindBasics( ctx, form, isNew ) {
	const label = form.querySelector( '#cp-st-label' );
	const key = form.querySelector( '#cp-st-key' );
	if ( isNew && label && key && '' === key.value ) {
		const sync = () => {
			key.value = keyFromLabel( label.value );
		};
		ctx.on( label, 'input', sync );
		ctx.on( label, 'change', sync );
		ctx.on( form, 'submit', sync, true );
	}
	const select = form.querySelector( '#cp-st-portfolio-mode' );
	const wrap = form.querySelector( '#cp-st-portfolio-custom' );
	const url = form.querySelector( '#cp-st-portfolio-url' );
	if ( ! select || ! wrap || ! url ) {
		return;
	}
	ctx.on( select, 'change', () => {
		const custom = 'custom' === select.value;
		wrap.hidden = ! custom;
		url.disabled = ! custom;
	} );
}

/**
 * Draws the summary rows' facts again from a `preview` answer: the rows stay, their facts are PHP's new ones.
 *
 * @param {HTMLElement} page   The editor's wrapper.
 * @param {Object[]}    panels The answer's panels (each with modules: id, facts).
 */
export function updateFacts( page, panels ) {
	panels.forEach( ( panel ) =>
		panel.modules.forEach( ( module ) => {
			const list = page.querySelector( '#cp-ste-sum-' + module.id );
			if ( list ) {
				list.replaceChildren( ...module.facts.map( factItem ) );
			}
		} )
	);
}
