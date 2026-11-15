/**
 * The popup checkbox (KIT-CATALOG section 20): a stacked label, the hidden `0` that posts when the box is
 * clear, and `label.cp-shell-popup__check` holding the box and its words.
 */
import { h } from '../shell/dom.js';

/**
 * A checkbox field.
 *
 * @param {Object}  spec
 * @param {string}  spec.legend  The stacked label above it.
 * @param {string}  spec.id      The box's id.
 * @param {string}  spec.name    Its name.
 * @param {string}  spec.label   Its words.
 * @param {boolean} spec.checked Ticked.
 * @return {HTMLElement} The wrapper (its box: wrapper.querySelector( 'input[type=checkbox]' )).
 */
export function checkbox( spec ) {
	return h(
		'div',
		{ class: 'cp-pe-field mk-theme-cpt-field' },
		h( 'span', { class: 'mk-theme-cpt-stack-label' }, spec.legend ),
		h( 'input', { type: 'hidden', name: spec.name, value: '0' } ),
		h(
			'label',
			{ class: 'cp-shell-popup__check', for: spec.id },
			h( 'input', {
				type: 'checkbox',
				id: spec.id,
				name: spec.name,
				value: '1',
				checked: Boolean( spec.checked ),
			} ),
			h( 'span', null, spec.label )
		)
	);
}
