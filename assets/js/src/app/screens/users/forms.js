/**
 * The insides of New client and Edit, as the PHP pane script draws them (cp-clients-hub.js, renderAdd()
 * and renderEdit()), and what each form holds when it is sent.
 */
import { h, replaceKids } from '../../shell/dom.js';

/**
 * A labelled field.
 *
 * @param {string}      label   The label.
 * @param {HTMLElement} control The input.
 * @return {HTMLElement} `div.cp-cl-field`.
 */
function field( label, control ) {
	return h(
		'div',
		{ class: 'cp-cl-field' },
		h( 'label', null, label ),
		control
	);
}

/**
 * A text input of a pane, as the PHP script writes it (no type unless given).
 *
 * @param {string} id    Its id.
 * @param {Object} attrs value, placeholder, autocomplete, type.
 * @return {HTMLElement} The input.
 */
function input( id, attrs ) {
	return h(
		'input',
		Object.assign(
			{ id },
			attrs.type ? { type: attrs.type } : {},
			undefined !== attrs.value ? { value: attrs.value } : {},
			{ placeholder: attrs.placeholder },
			{ autocomplete: attrs.autocomplete }
		)
	);
}

/**
 * The Person section: first and last name, email, phone.
 *
 * @param {string}      pre The ids' prefix (cp-cl-add or cp-cl-edit).
 * @param {Object|null} p   The person (Edit), or null (New client).
 * @param {Function}    t   Words.
 * @return {HTMLElement} The section.
 */
function personSection( pre, p, t ) {
	const value = ( key ) => ( p ? p[ key ] : undefined );
	return h(
		'section',
		{ class: 'cp-cl-sec' },
		h( 'h3', null, t( 'person' ) ),
		h(
			'div',
			{ class: 'cp-cl-row2' },
			field(
				t( 'first' ),
				input( pre + '-first', {
					value: value( 'first' ),
					placeholder: t( 'ph_first' ),
					autocomplete: 'given-name',
				} )
			),
			field(
				t( 'last' ),
				input( pre + '-last', {
					value: value( 'last' ),
					placeholder: t( 'ph_last' ),
					autocomplete: 'family-name',
				} )
			)
		),
		field(
			t( 'email' ),
			input( pre + '-email', {
				type: 'email',
				value: value( 'email' ),
				placeholder: t( 'ph_email' ),
				autocomplete: 'email',
			} )
		),
		field(
			t( 'phone' ),
			input( pre + '-phone', {
				value: value( 'phone' ),
				placeholder: t( 'ph_phone' ),
				autocomplete: 'tel',
			} )
		)
	);
}

/**
 * The Internal notes section.
 *
 * @param {string}   pre   The ids' prefix.
 * @param {string}   notes What it holds.
 * @param {Function} t     Words.
 * @return {HTMLElement} The section.
 */
function notesSection( pre, notes, t ) {
	return h(
		'section',
		{ class: 'cp-cl-sec' },
		h( 'h3', null, t( 'internal_notes' ) ),
		h(
			'div',
			{ class: 'cp-cl-field' },
			h(
				'textarea',
				{ id: pre + '-notes', placeholder: t( 'ph_notes' ) },
				notes || null // No empty text node in an empty box, as the PHP script leaves it.
			)
		)
	);
}

/**
 * Draws New client's form.
 *
 * @param {HTMLElement} body The pane's body.
 * @param {Function}    t    Words.
 */
export function drawAdd( body, t ) {
	replaceKids(
		body,
		personSection( 'cp-cl-add', null, t ),
		h(
			'section',
			{ class: 'cp-cl-sec' },
			h( 'h3', null, t( 'type' ) ),
			h(
				'div',
				{ class: 'cp-cl-field' },
				h( 'label', null, t( 'this_person' ) ),
				h(
					'select',
					{ id: 'cp-cl-add-type' },
					h( 'option', { value: 'client' }, t( 'client' ) ),
					h( 'option', { value: 'lead' }, t( 'lead' ) )
				)
			)
		),
		notesSection( 'cp-cl-add', '', t )
	);
}

/**
 * Draws Edit's form for a person, and its title (Edit and their first name).
 *
 * @param {Object}   edit The pane's parts.
 * @param {Object}   p    The person.
 * @param {Function} t    Words.
 */
export function drawEdit( edit, p, t ) {
	edit.title.textContent =
		t( 'edit' ) + ( p.name ? ' ' + p.name.split( ' ' )[ 0 ] : '' );
	const pass = p.login
		? [
				field(
					t( 'new_password' ),
					input( 'cp-cl-edit-password', {
						type: 'password',
						placeholder: t( 'new_password' ),
						autocomplete: 'new-password',
					} )
				),
				h( 'p', { class: 'cp-cl-empty' }, t( 'password_hint' ) ),
			]
		: h( 'p', { class: 'cp-cl-empty' }, t( 'no_login_hint' ) );
	replaceKids(
		edit.body,
		personSection( 'cp-cl-edit', p, t ),
		notesSection( 'cp-cl-edit', p.notes, t ),
		h(
			'section',
			{ class: 'cp-cl-sec' },
			h( 'h3', null, t( 'password' ) ),
			pass
		)
	);
}

/**
 * What a form holds, by field: first, last, email, phone, notes, and the type (New client) or the
 * password (Edit), as the PHP script sends them.
 *
 * @param {HTMLElement} body The pane's body.
 * @param {string}      pre  The ids' prefix.
 * @return {Object} The fields.
 */
export function formValues( body, pre ) {
	const out = {};
	[ 'first', 'last', 'email', 'phone', 'notes', 'type', 'password' ].forEach(
		( name ) => {
			const el = body.querySelector( '#' + pre + '-' + name );
			if ( el ) {
				out[ name ] = el.value || '';
			}
		}
	);
	return out;
}
