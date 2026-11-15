/**
 * The fields of an editor's left rail (the website content editors, KIT-CATALOG section 21): a field wrapper with its
 * label, a text box, a text area, a select, the iOS-style switch and the published switch with its pill, the check
 * list and the close icon. They draw the markup the PHP editors print (src/features/website/offerings.php and
 * session-packages.php) with the same classes, so the rail's stylesheet (surfaces/website-session-editor.css) styles
 * them. A pane is a list of these built from data; nothing here knows which editor it is in.
 */
import { h, svg } from '../shell/dom.js';

/**
 * A field: the rail's block with a label and its control.
 *
 * @param {string|Object} extra A class added after the field's own, or { class } .
 * @param {...*}          kids  The field's children.
 * @return {HTMLElement} `div.cp-doc-editor-rail__field`.
 */
export function railField( extra, ...kids ) {
	return h(
		'div',
		{ class: [ 'cp-doc-editor-rail__field', extra || '' ] },
		kids
	);
}

/**
 * A field's label: a `<label>` for a control, a plain span for a group.
 *
 * @param {string} text  The words.
 * @param {string} forId The control's id; empty for a span.
 * @return {HTMLElement} The label.
 */
export function railLabel( text, forId ) {
	return forId
		? h( 'label', { class: 'cp-doc-editor-rail__label', for: forId }, text )
		: h( 'span', { class: 'cp-doc-editor-rail__label' }, text );
}

/**
 * The head of a list field (pictures, packages): its label and the actions beside it (Add, Clear).
 *
 * @param {string}  text    The label's words.
 * @param {...Node} actions The action controls.
 * @return {HTMLElement} `div.mk-session-rail-gallery__head`.
 */
export function railHead( text, ...actions ) {
	return h(
		'div',
		{ class: 'mk-session-rail-gallery__head' },
		'string' === typeof text
			? h( 'span', { class: 'cp-doc-editor-rail__label' }, text )
			: text,
		h( 'div', { class: 'mk-session-rail-gallery__actions' }, actions )
	);
}

/**
 * A hint paragraph under a label.
 *
 * @param {string} text  The words.
 * @param {string} extra More classes.
 * @return {HTMLElement} `p.cp-doc-editor-rail__hint`.
 */
export function railHint( text, extra ) {
	return h(
		'p',
		{ class: [ 'cp-doc-editor-rail__hint', extra || '' ] },
		text
	);
}

/**
 * A single-line text box.
 *
 * @param {Object} spec { id, name, value, placeholder, required, autocomplete, type (`text`, `url` or `datetime-local`),
 *                      extra (more classes) }.
 * @return {HTMLElement} The input.
 */
export function railText( spec ) {
	return h( 'input', {
		type: spec.type || 'text',
		name: spec.name,
		id: spec.id,
		class: [ 'cp-doc-editor-rail__control', spec.extra || '' ],
		value: spec.value,
		placeholder: spec.placeholder,
		required: spec.required ? true : null,
		autocomplete: spec.autocomplete || null,
	} );
}

/**
 * A text area (its text is a child, as the PHP page prints it).
 *
 * @param {Object} spec { id, name, rows, value, placeholder }.
 * @return {HTMLElement} The text area.
 */
export function railTextarea( spec ) {
	return h(
		'textarea',
		{
			name: spec.name,
			id: spec.id,
			rows: spec.rows,
			class: 'cp-doc-editor-rail__control',
			placeholder: spec.placeholder,
		},
		spec.value
	);
}

/**
 * A select: options are { value, label }; the chosen one carries `selected`.
 *
 * @param {Object} spec { id, name, class, title, value, options }.
 * @return {HTMLElement} The select.
 */
export function railSelect( spec ) {
	return h(
		'select',
		{
			name: spec.name,
			id: spec.id,
			class: spec.class,
			title: spec.title || null,
		},
		spec.options.map( ( o ) =>
			h(
				'option',
				{
					value: o.value,
					selected: String( o.value ) === String( spec.value ),
				},
				o.label
			)
		)
	);
}

/**
 * The remove icon (the cross on a picture and on a package row).
 *
 * @return {SVGElement} The icon.
 */
export function closeIcon() {
	return svg(
		'svg',
		{
			viewBox: '0 0 16 16',
			width: '12',
			height: '12',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		svg( 'path', {
			fill: 'currentColor',
			d: 'M3.53 2.47 8 6.94l4.47-4.47 1.06 1.06L9.06 8l4.47 4.47-1.06 1.06L8 9.06l-4.47 4.47-1.06-1.06L6.94 8 2.47 3.53z',
		} )
	);
}

/**
 * The iOS-style switch with its title and hint (Featured, a package's Highlight).
 *
 * @param {Object} spec { id, name, value, checked, title, hint, compact }.
 * @return {HTMLElement} `div.mk-session-switch-row`.
 */
export function railSwitch( spec ) {
	const box = h( 'input', {
		type: 'checkbox',
		class: 'mk-session-switch__input',
		id: spec.id,
		name: spec.name || null,
		value: spec.name ? spec.value || '1' : null,
		role: 'switch',
		checked: Boolean( spec.checked ),
	} );
	const track = h( 'span', {
		class: 'mk-session-switch__track',
		'aria-hidden': 'true',
	} );
	const lab = h( 'label', { class: 'mk-session-switch' }, box, track );
	if ( spec.compact ) {
		return h(
			'div',
			{ class: 'mk-session-switch-row mk-session-switch-row--compact' },
			h(
				'label',
				{ class: 'mk-session-switch-row__title', for: spec.id },
				spec.title
			),
			lab
		);
	}
	return h(
		'div',
		{ class: 'mk-session-switch-row' },
		h(
			'div',
			{ class: 'mk-session-switch-row__copy' },
			h(
				'label',
				{ class: 'mk-session-switch-row__title', for: spec.id },
				spec.title
			),
			spec.hint
				? h( 'p', { class: 'mk-session-switch-row__hint' }, spec.hint )
				: null
		),
		lab
	);
}

/**
 * The published switch: the hidden status the form posts, the pill that says which it is and the switch. Switching
 * posts `publish`, or the unpublished status the item had (draft, pending, private, future).
 *
 * @param {Object}   spec { status, ids: { hidden }, t }.
 * @param {Function} on   ( target, type, handler ) the screen's listener adder, so the screen's stop removes it.
 * @return {HTMLElement[]} [ the hidden input, the switch row ].
 */
export function statusSwitch( spec, on ) {
	const hiddenId = spec.hidden || 'mk_post_status';
	const pillId = hiddenId + '_pill';
	const published = 'publish' === spec.status;
	const offStatus = published ? 'draft' : spec.status;
	const hidden = h( 'input', {
		type: 'hidden',
		name: 'post_status',
		id: hiddenId,
		value: spec.status,
		'data-mk-status-off': offStatus,
	} );
	const pill = h(
		'span',
		{
			class: [ 'mk-session-pub-pill', { 'is-on': published } ],
			id: pillId,
		},
		published ? spec.t( 'published' ) : spec.t( 'unpublished' )
	);
	const box = h( 'input', {
		type: 'checkbox',
		class: 'mk-session-switch__input',
		id: hiddenId + '_toggle',
		role: 'switch',
		'aria-labelledby': pillId,
		checked: published,
		'data-mk-status-switch': hiddenId,
		'data-mk-status-pill': pillId,
		'data-mk-status-on-label': spec.t( 'published' ),
		'data-mk-status-off-label': spec.t( 'unpublished' ),
	} );
	on( box, 'change', () => {
		hidden.value = box.checked ? 'publish' : offStatus;
		pill.classList.toggle( 'is-on', box.checked );
		pill.textContent = box.checked
			? spec.t( 'published' )
			: spec.t( 'unpublished' );
	} );
	const row = h(
		'div',
		{ class: 'mk-session-switch-row mk-session-switch-row--status' },
		pill,
		h(
			'label',
			{
				class: 'mk-session-switch',
				title: spec.t( 'publishing_status' ),
			},
			box,
			h( 'span', {
				class: 'mk-session-switch__track',
				'aria-hidden': 'true',
			} )
		)
	);
	return [ hidden, row ];
}

/**
 * A check list in a group (the session types): each item { id, name, label, checked }.
 *
 * @param {string}   name  The checkboxes' name (`tax_mankai_session_type[]`).
 * @param {Object[]} items { id, label, checked }.
 * @return {HTMLElement} `div.mk-session-rail-checkboxes`.
 */
export function railChecks( name, items ) {
	return h(
		'div',
		{ class: 'mk-session-rail-checkboxes', role: 'group' },
		items.map( ( item ) => {
			const id = 'mk_tax_st_' + item.id;
			return h(
				'label',
				{ class: 'mk-session-rail-check', for: id },
				h( 'input', {
					type: 'checkbox',
					name,
					id,
					value: String( item.id ),
					checked: Boolean( item.checked ),
				} ),
				h( 'span', { class: 'mk-session-rail-check__text' }, item.name )
			);
		} )
	);
}
