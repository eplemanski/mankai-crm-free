/**
 * The builder's save through the data door: the form as JSON with the version it was opened from and a request id
 * that is kept while the same form is sent again (a lost answer is retried with the same id, so it saves once), and
 * the answer in the shape the builder script reads from its own admin-ajax action ({ success, data: { message } }).
 */
import { writeOp } from '../../kit/list-screen.js';
import { ActionIds } from '../../shell/api.js';

const RESOURCE = 'forms-builder';

/**
 * A short fingerprint of the form's text, so a changed form is a new action and an unchanged one is the same.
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
 * Makes the save hook the builder script takes.
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} state   { version }: the stored form's version the tab holds; a save moves it.
 * @param {string} formKey The form (the address's `cp_edit_form`).
 * @return {Function} save( form, config ) => Promise<{ success, data }>.
 */
export function saveHook( ctx, state, formKey ) {
	const ids = new ActionIds();
	return ( form, config ) => {
		const text = JSON.stringify( form );
		const action = 'save:' + formKey + ':' + fingerprint( text );
		return ctx
			.ask(
				writeOp(
					RESOURCE,
					'save',
					{
						form_data: text,
						form_post_id: Number( config.formPostId ) || 0,
						session_type_key: config.sessionTypeKey || '',
						version: state.version,
					},
					ids.of( action )
				)
			)
			.then( ( answer ) => {
				ids.settle( action, answer );
				if ( answer.ok ) {
					state.version = answer.data.version || state.version;
					return { success: true, data: answer.data };
				}
				return {
					success: false,
					data: { message: answer.error.message },
				};
			} );
	};
}
