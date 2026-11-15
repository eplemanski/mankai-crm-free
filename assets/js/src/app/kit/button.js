/**
 * Buttons (KIT-CATALOG section 18): `crm-btn crm-btn--{variant}[ crm-btn--sm][ crm-btn--icon]`. A control
 * with an address is a link; a disabled one is always a `<button disabled>` (a link cannot be disabled,
 * which is why the categories' stuck move control is a button and its live one a link).
 */
import { h } from '../shell/dom.js';

/**
 * A button or a link styled as one.
 *
 * @param {Object}  spec
 * @param {string}  spec.variant   secondary, primary, success or danger.
 * @param {boolean} spec.small     crm-btn--sm.
 * @param {string}  spec.icon      A dashicon name: an icon-only control (crm-btn--icon), named by ariaLabel.
 * @param {string}  spec.label     Its text (none for icon-only).
 * @param {string}  spec.ariaLabel Its accessible name when it has no text.
 * @param {string}  spec.href      An address: drawn as a link (unless disabled).
 * @param {boolean} spec.disabled  A disabled button.
 * @param {string}  spec.extra     More classes.
 * @param {string}  spec.type      The button's type (default button).
 * @param {Object}  spec.attrs     More attributes.
 * @return {HTMLElement} The control.
 */
export function button( spec ) {
	const props = Object.assign(
		{
			class: [
				'crm-btn',
				'crm-btn--' + ( spec.variant || 'secondary' ),
				spec.small ? 'crm-btn--sm' : '',
				spec.icon ? 'crm-btn--icon' : '',
				spec.extra || '',
			],
			'aria-label': spec.ariaLabel || null,
		},
		spec.attrs || {}
	);
	const icon = spec.icon
		? h( 'span', {
				class: 'dashicons dashicons-' + spec.icon,
				'aria-hidden': 'true',
			} )
		: null;
	if ( spec.href && ! spec.disabled ) {
		return h(
			'a',
			Object.assign( { href: spec.href }, props ),
			icon,
			spec.label || null
		);
	}
	return h(
		'button',
		Object.assign(
			{ type: spec.type || 'button', disabled: Boolean( spec.disabled ) },
			props
		),
		icon,
		spec.label || null
	);
}

/**
 * A row's group of controls: `span.cp-ap-row-actions`.
 *
 * @param {...Element} controls The controls.
 * @return {HTMLElement} The group.
 */
export function rowActions( ...controls ) {
	return h( 'span', { class: 'cp-ap-row-actions' }, controls );
}
