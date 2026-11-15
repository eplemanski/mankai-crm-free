/**
 * Reading the editor's form and sending it through the data door: the save (the form's fields with the version the
 * tab opened the item at and a request id kept while the same form is sent again) and the preview state (the
 * unsaved values stored for the preview frame, which saves nothing to the item).
 */
import { writeOp } from '../../kit/list-screen.js';
import { ActionIds } from '../../shell/api.js';

const RESOURCE = 'website-editors';

/** Names the PHP form carries for its own handler; the door needs none of them. */
const SKIP = [
	'_cp_admin_portal_referer',
	'cp_website_offering_nonce',
	'_wp_http_referer',
	'action',
	'post_id',
];

/**
 * The form's values as the `form` argument takes them: each name to a text, or to a list of texts when the name ends
 * in [] or appears more than once (a hidden 0 and a checked 1).
 *
 * @param {HTMLFormElement} form The editor's form.
 * @return {Object} name => text | texts.
 */
export function formValues( form ) {
	const out = {};
	new FormData( form ).forEach( ( value, name ) => {
		if ( SKIP.includes( name ) || 'string' !== typeof value ) {
			return;
		}
		// A browser posts a text area's line breaks as CRLF, so the PHP form stores them so.
		const area = form.elements.namedItem( name );
		if ( area && 'TEXTAREA' === area.tagName ) {
			value = value.replace( /\r?\n/g, '\r\n' );
		}
		if ( name in out ) {
			out[ name ] = [].concat( out[ name ], value );
		} else {
			out[ name ] = name.endsWith( '[]' ) ? [ value ] : value;
		}
	} );
	return out;
}

/**
 * A short fingerprint of a text, so a changed form is a new action and an unchanged one the same.
 *
 * @param {string} text The text.
 * @return {string} The fingerprint.
 */
function fingerprint( text ) {
	let hash = 5381;
	for ( let i = 0; i < text.length; i++ ) {
		hash = ( hash * 33 + text.charCodeAt( i ) ) % 4294967296;
	}
	return hash.toString( 36 ) + ':' + text.length;
}

/**
 * The editor's two writes.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} state { route, id, version }; a save moves the version.
 * @return {{ save: Function, preview: Function }} save( form ) answers the operation's answer; preview( form ) the
 *         preview state's.
 */
export function editorWrites( ctx, state ) {
	const ids = new ActionIds();
	let previews = 0;
	return {
		async save( form ) {
			const values = formValues( form );
			const action =
				'save:' +
				state.id +
				':' +
				fingerprint( JSON.stringify( values ) );
			const answer = await ctx.ask(
				writeOp(
					RESOURCE,
					'save',
					{
						route: state.route,
						id: state.id,
						version: state.version,
						form: values,
					},
					ids.of( action )
				)
			);
			ids.settle( action, answer );
			if ( answer.ok ) {
				state.version = answer.meta.version || state.version;
			}
			return answer;
		},
		preview( form ) {
			previews++;
			return ctx.ask(
				writeOp(
					RESOURCE,
					'preview_state',
					{
						route: state.route,
						id: state.id,
						form: formValues( form ),
					},
					ids.of( 'preview:' + state.id + ':' + previews )
				)
			);
		},
	};
}
