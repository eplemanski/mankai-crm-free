/**
 * The editors' small pieces (the invoice and the quote editor, assets/css/components/doc-editor*.css), drawn as
 * their PHP pages print them (src/features/invoices/editor-panes.php, src/features/quotes/editor-panes.php and
 * editor-details.php). No words here: each comes from the screen's strings or data.
 */
import { h, svg } from '../../shell/dom.js';

/**
 * The disclosure chevron (never a triangle).
 *
 * @return {SVGElement} The icon.
 */
export function chevron() {
	return svg(
		'svg',
		{
			class: 'cp-doc-editor__chevron',
			viewBox: '0 0 10 6',
			width: '10',
			height: '6',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		svg( 'path', {
			d: 'M1 1l4 4 4-4',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '1.5',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
		} )
	);
}

/**
 * The plus on Add line.
 *
 * @return {SVGElement} The icon.
 */
export function plus() {
	return svg(
		'svg',
		{
			viewBox: '0 0 24 24',
			width: '14',
			height: '14',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '2.4',
			'stroke-linecap': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		svg( 'path', { d: 'M12 5v14M5 12h14' } )
	);
}

/**
 * A field label outside .crm-field, for a field with a button inside it.
 *
 * @param {string} forId The input's id.
 * @param {string} text  The words.
 * @return {HTMLElement} The label.
 */
export function fieldLabel( forId, text ) {
	return h( 'label', { class: 'cp-doc-editor__label', for: forId }, text );
}

/**
 * A hint under a field.
 *
 * @param {Object|null} props Extra attributes (an id).
 * @param {...*}        kids  Its text and links.
 * @return {HTMLElement} The paragraph.
 */
export function hint( props, ...kids ) {
	return h(
		'p',
		Object.assign( { class: 'cp-doc-editor__hint' }, props || {} ),
		...kids
	);
}

/**
 * Text, then " " and a link when there is an address, as the PHP pages print a hint with a Settings link.
 *
 * @param {string} text  The sentence.
 * @param {string} href  The link's address ('' for none).
 * @param {string} label The link's words.
 * @return {Array} The kids.
 */
export function withLink( text, href, label ) {
	// One text node before the link, as the PHP pages print it (text and the space before a link are one node).
	return href ? [ text + ' ', h( 'a', { href }, label ) ] : [ text ];
}

/**
 * One radio choice card.
 *
 * @param {string}  name    Input name.
 * @param {string}  value   Input value.
 * @param {boolean} checked Checked.
 * @param {string}  title   Bold line.
 * @param {string}  sub     What choosing it means.
 * @return {HTMLElement} The card.
 */
export function choice( name, value, checked, title, sub ) {
	return h(
		'label',
		{ class: 'cp-doc-editor__choice' },
		h( 'input', { type: 'radio', name, value, checked: checked && '' } ),
		h(
			'span',
			{ class: 'cp-doc-editor__choice-text' },
			h( 'span', { class: 'cp-doc-editor__choice-title' }, title ),
			h( 'span', { class: 'cp-doc-editor__choice-sub' }, sub )
		)
	);
}

/**
 * A labelled field in .crm-field.
 *
 * @param {string}     cls   Extra classes ('' for none).
 * @param {string}     id    The input's id.
 * @param {string}     label The label.
 * @param {...Element} kids  The input (and anything after it).
 * @return {HTMLElement} The field.
 */
export function crmField( cls, id, label, ...kids ) {
	return h(
		'div',
		{ class: [ 'crm-field', cls ] },
		h( 'label', { for: id }, label ),
		...kids
	);
}

/**
 * A number field in a plan or session grid.
 *
 * @param {Object} spec { id, name, label, value, min, max ('' for none), step, cls, placeholder }.
 * @return {HTMLElement} The field.
 */
export function numberField( spec ) {
	return crmField(
		spec.cls || '',
		spec.id,
		spec.label,
		h( 'input', {
			type: 'number',
			class: 'crm-field__input',
			id: spec.id,
			name: spec.name,
			value: spec.value,
			min: spec.min,
			max: '' === spec.max ? null : spec.max,
			step: spec.step,
			inputmode: 'decimal',
			placeholder: spec.placeholder || null,
		} )
	);
}

/**
 * A switch: the checkbox and its track.
 *
 * @param {Object} props The checkbox's attributes.
 * @return {HTMLElement} The switch.
 */
export function switchBox( props ) {
	return h(
		'span',
		{ class: 'cp-doc-editor__switch' },
		h( 'input', Object.assign( { type: 'checkbox' }, props ) ),
		h( 'span', {
			class: 'cp-doc-editor__switch-track',
			'aria-hidden': 'true',
		} )
	);
}

/**
 * A field's value as a form posts it: a textarea's line breaks become CR LF, as the browser makes them in a form's
 * data, so the server reads (and stores) what the PHP page's form posts.
 *
 * @param {HTMLInputElement|HTMLTextAreaElement} input The field.
 * @return {string} Its posted value.
 */
export function postedValue( input ) {
	return 'TEXTAREA' === input.tagName
		? input.value.replace( /\r?\n/g, '\r\n' )
		: input.value;
}

/**
 * A textarea holding its text as the PHP pages print it (the text inside, no value attribute).
 *
 * @param {Object} props Its attributes.
 * @param {string} text  Its text.
 * @return {HTMLTextAreaElement} The textarea.
 */
export function textarea( props, text ) {
	return h( 'textarea', props, text || '' );
}
