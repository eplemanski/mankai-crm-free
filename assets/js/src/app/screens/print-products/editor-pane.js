/**
 * The print shop editor's details pane (editor.php, the `aside`): the Active switch with its pill, the shop's image, its
 * name, delivery time, base price and receipt note.
 */
import { h } from '../../shell/dom.js';

/**
 * One labelled field of the pane.
 *
 * @param {string}      id    The field's id.
 * @param {string}      label Its label.
 * @param {HTMLElement} el    The input, textarea or money wrapper.
 * @return {HTMLElement} `div.crm-field`.
 */
function labelled( id, label, el ) {
	return h(
		'div',
		{ class: 'crm-field' },
		h( 'label', { for: id }, label ),
		el
	);
}

/**
 * A text input of the pane.
 *
 * @param {Object} ctx   The screen's context.
 * @param {string} name  Its id suffix and name (name, eta).
 * @param {string} value What it holds.
 * @param {string} hint  The placeholder's word.
 * @return {HTMLElement} The input.
 */
function textInput( ctx, name, value, hint ) {
	return h( 'input', {
		type: 'text',
		class: 'crm-field__input',
		id: 'psp-' + name,
		name,
		value,
		placeholder: ctx.t( hint ),
	} );
}

/**
 * The shop's image button: the picture when there is one, and the caption.
 *
 * @param {Object} ctx   The screen's context.
 * @param {string} thumb The picture's address ('' for none).
 * @return {HTMLElement} `button.cp-print-catalog-editor__logo`.
 */
export function logoButton( ctx, thumb ) {
	return h(
		'button',
		{
			type: 'button',
			class: [ 'cp-print-catalog-editor__logo', thumb ? '' : 'is-empty' ],
			id: 'psp-logo-btn',
			'aria-label': ctx.t( 'addImage' ),
		},
		thumb ? h( 'img', { src: thumb, alt: '' } ) : null,
		h(
			'span',
			{ class: 'cp-print-catalog-editor__logo-cap' },
			ctx.t( 'addImage' )
		)
	);
}

/**
 * The Active switch with its pill.
 *
 * @param {Object}  ctx The screen's context.
 * @param {boolean} on  Whether the shop is on.
 * @return {HTMLElement} `label.cp-print-catalog-editor__toggle`.
 */
function toggle( ctx, on ) {
	return h(
		'label',
		{ class: 'cp-print-catalog-editor__toggle', for: 'psp-enabled' },
		h(
			'span',
			{
				class: [ 'cp-print-catalog-editor__pill', on ? 'is-on' : '' ],
				id: 'psp-enabled-pill',
			},
			on ? ctx.t( 'active' ) : ctx.t( 'inactive' )
		),
		h(
			'span',
			{ class: 'cp-print-catalog-editor__switch' },
			h( 'input', {
				type: 'checkbox',
				id: 'psp-enabled',
				name: 'enabled',
				checked: on,
			} ),
			h( 'span', { class: 'cp-print-catalog-editor__switch-track' } )
		)
	);
}

/**
 * The base price field, with its currency sign.
 *
 * @param {Object} ctx    The screen's context.
 * @param {string} value  What it holds.
 * @param {string} symbol The currency sign.
 * @return {HTMLElement} `span.crm-field__money`.
 */
function baseMoney( ctx, value, symbol ) {
	return h(
		'span',
		{ class: 'crm-field__money' },
		h(
			'span',
			{ class: 'crm-field__money-prefix', 'aria-hidden': 'true' },
			symbol
		),
		h( 'input', {
			type: 'number',
			class: 'crm-field__input',
			id: 'psp-base',
			name: 'base',
			min: '0',
			step: '0.01',
			value,
			placeholder: ctx.t( 'moneyPlaceholder' ),
		} )
	);
}

/**
 * The pane.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} shop   The shop (editor shape).
 * @param {string} symbol The currency sign.
 * @return {HTMLElement} `aside.cp-print-catalog-editor__aside`.
 */
export function detailsPane( ctx, shop, symbol ) {
	const note = h(
		'textarea',
		{
			class: 'crm-field__input',
			id: 'psp-note',
			name: 'note',
			rows: '3',
			placeholder: ctx.t( 'note_ph' ),
		},
		shop.note
	);
	return h(
		'aside',
		{ class: 'cp-print-catalog-editor__aside' },
		h(
			'div',
			{ class: 'cp-print-catalog-editor__pane' },
			toggle( ctx, shop.enabled ),
			logoButton( ctx, shop.logo.thumb ),
			labelled(
				'psp-name',
				ctx.t( 'name' ),
				textInput( ctx, 'name', shop.name, 'name_ph' )
			),
			labelled(
				'psp-eta',
				ctx.t( 'eta' ),
				textInput( ctx, 'eta', shop.eta, 'eta_ph' )
			),
			labelled(
				'psp-base',
				ctx.t( 'base' ),
				baseMoney( ctx, shop.base, symbol )
			),
			labelled( 'psp-note', ctx.t( 'note' ), note )
		)
	);
}
