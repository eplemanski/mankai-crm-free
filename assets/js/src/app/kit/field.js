/**
 * Popup and website fields (KIT-CATALOG section 19, family `cp-pe-field`), and a field's error shown
 * where the PHP page shows one: in the browser's own message at the field (the categories name is a
 * `required` field; a name the server refuses gets its message the same way).
 */
import { h } from '../shell/dom.js';

/**
 * A text field: `div.cp-pe-field.mk-theme-cpt-field > label + input.regular-text.cp-pe-field__input`.
 *
 * @param {Object}  spec
 * @param {string}  spec.id           The input's id (the label points at it).
 * @param {string}  spec.name         Its name ('' for a field that posts nothing, like a read-only key).
 * @param {string}  spec.label        The label.
 * @param {string}  spec.value        Its value.
 * @param {string}  spec.placeholder  Placeholder.
 * @param {boolean} spec.required     Required.
 * @param {boolean} spec.readOnly     Read-only.
 * @param {string}  spec.autocomplete autocomplete.
 * @param {string}  spec.hint         A hint under it.
 * @param {string}  spec.wrapId       The wrapper's id.
 * @param {boolean} spec.hidden       The wrapper starts hidden.
 * @return {HTMLElement} The wrapper (its input: wrapper.querySelector( 'input' )).
 */
export function textField( spec ) {
	return h(
		'div',
		{
			class: 'cp-pe-field mk-theme-cpt-field',
			id: spec.wrapId || null,
			hidden: Boolean( spec.hidden ),
		},
		h( 'label', { for: spec.id }, spec.label ),
		h( 'input', {
			type: 'text',
			name: spec.name || null,
			id: spec.id,
			class: 'regular-text cp-pe-field__input',
			required: Boolean( spec.required ),
			value: spec.value || '',
			autocomplete: spec.autocomplete || null,
			placeholder: spec.placeholder || null,
			readonly: Boolean( spec.readOnly ),
		} ),
		spec.hint
			? h( 'p', { class: 'cp-shell-popup__hint' }, spec.hint )
			: null
	);
}

/**
 * Shows a field's error at the field, in the browser's own message (the place the PHP form's
 * `required` check shows its), and clears it as soon as the field changes.
 *
 * @param {Object}           ctx   The screen's context.
 * @param {HTMLInputElement} input The field.
 * @param {string}           text  The message from the answer's `fields`.
 */
export function fieldError( ctx, input, text ) {
	input.setCustomValidity( text );
	input.reportValidity();
	ctx.on( input, 'input', () => input.setCustomValidity( '' ), {
		once: true,
	} );
}
