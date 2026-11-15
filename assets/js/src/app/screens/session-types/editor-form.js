/**
 * The Session type editor's form state. The page's form posts every field of the type, drawers included, and the app
 * draws every control of it, so what goes back is what the form holds now: the resource's `fields` (every name the PHP
 * form posts for the type, with the value it would send) are what the form started with, and a name that has no control
 * left (a row the person removed) is not sent. The save function gives a field missing from the post its default.
 *
 * The browser makes no decision here: which names exist, and their values, are PHP's.
 */

/** Fields of the page's form that only its own admin-post handler uses: the app has a door of its own. */
const TRANSPORT = [
	'_cp_admin_portal_referer',
	'cp_portal_session_type_nonce',
	'_wp_http_referer',
	'action',
];

/**
 * The value as a posted form sends it: every line break as CR LF (FormData keeps the field's own).
 *
 * @param {string} value A field's value.
 * @return {string} The value.
 */
function posted( value ) {
	return value.replace( /\r?\n/g, '\r\n' );
}

/**
 * The fields the form would post now: the resource's fields, with every control that is in the form (the Basics
 * fields) as it stands. A control that is switched off (the custom link while another portfolio link is chosen)
 * posts nothing, whatever the resource held for it.
 *
 * @param {Object}          held The resource's `fields` (name => value, or the list of values).
 * @param {HTMLFormElement} form The editor's form.
 * @return {Object} name => value, or the list of values when the form posts the name more than once.
 */
export function formFields( held, form ) {
	const out = Object.assign( {}, held );
	TRANSPORT.forEach( ( name ) => delete out[ name ] );
	form.querySelectorAll( '[name]' ).forEach( ( control ) => {
		delete out[ control.name ];
	} );
	// Every control of the form is drawn, so a held field with no control left is one the person took away: a list they
	// emptied (the extra images) or a row they removed (a to-do step, an add-on). It goes, and the rows that remain are
	// sent in the order they have on the screen, as a posted form sends them.
	const named = new Set(
		[ ...form.querySelectorAll( '[name]' ) ].map( ( c ) => c.name )
	);
	Object.keys( out ).forEach( ( name ) => {
		if ( ! named.has( name ) ) {
			delete out[ name ];
		}
	} );
	for ( const [ name, value ] of new FormData( form ) ) {
		if ( 'string' !== typeof value || TRANSPORT.includes( name ) ) {
			continue;
		}
		if ( name.endsWith( '[]' ) ) {
			out[ name ] = [].concat( out[ name ] || [], posted( value ) );
		} else {
			out[ name ] =
				undefined === out[ name ]
					? posted( value )
					: [].concat( out[ name ], posted( value ) );
		}
	}
	return out;
}

/**
 * A key from a name, as the PHP page's script makes it for a new type: lower case, anything else an underscore, none
 * at either end (assets/js/session-types-editor.js).
 *
 * @param {string} label The display name.
 * @return {string} The key.
 */
export function keyFromLabel( label ) {
	return String( label || '' )
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' );
}
