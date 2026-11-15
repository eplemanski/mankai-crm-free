/**
 * Settings' Save: the page's form fields, as the browser would post them, through the page's save
 * (the `settings` resource's `save`, which calls the function the form's own handler calls).
 */
import { ActionIds } from '../../shell/api.js';
import { toast } from '../../kit/feedback.js';
import { busy } from '../../kit/busy.js';

const RESOURCE = 'settings';

/**
 * A form's fields as the door takes them (a `form` argument): name => value, or the list of values when the
 * form posts the name more than once (a switch's hidden off value and its checkbox).
 *
 * @param {HTMLFormElement} form The form.
 * @return {Object} The fields.
 */
function formFields( form ) {
	const out = {};
	for ( let [ name, value ] of new FormData( form ) ) {
		if ( 'string' !== typeof value ) {
			continue;
		}
		// A posted form sends every line break as CR LF (the HTML form encoding); FormData keeps the field's own.
		value = value.replace( /\r?\n/g, '\r\n' );
		if ( undefined === out[ name ] ) {
			out[ name ] = value;
		} else {
			out[ name ] = [].concat( out[ name ], value );
		}
	}
	return out;
}

/**
 * A page load starts at the top; so does the page after a save, whichever element scrolls (the window, or the
 * content column on a phone).
 *
 * @param {Element} root The screen's root.
 */
function scrollToTop( root ) {
	const doc = root.ownerDocument;
	for ( let el = root; el; el = el.parentElement ) {
		el.scrollTop = 0;
	}
	if ( doc.scrollingElement ) {
		doc.scrollingElement.scrollTop = 0;
	}
}

/**
 * Makes the form's submit handler.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {string}   tab     The page ('' for General).
 * @param {Function} version The version of the page on show.
 * @param {Function} saved   Draws the answer of a save (the page as it now is).
 * @param {Function} reload  Asks for the page again (after a conflict).
 * @param {Function} page    The page on show (`data` of its answer): `ajax` says its PHP page saves in place
 *                           (Availability), so the focus stays where it was instead of a new page with nothing
 *                           focused, and `saved_text` is the line its PHP page's toast says (empty: the shared one).
 * @param {Function} rearm   Marks the page's unsaved-changes guard dirty again: the form's submit cleared it, and a
 *                           save that did not happen (refused, failed, the site updated) leaves the changes unsaved.
 * @return {Function} The submit handler.
 */
export function createSave( ctx, tab, version, saved, reload, page, rearm ) {
	const ids = new ActionIds();

	return async function save( event ) {
		event.preventDefault();
		const control = event.submitter || null;
		const fields = formFields( event.target );
		const args = { cps_tab: tab, fields, version: version() };
		const action = JSON.stringify( args );
		const answer = await busy( control, () =>
			ctx
				.ask( {
					id: 'write',
					resource: RESOURCE,
					op: 'save',
					args: Object.assign( {}, args, {
						request_id: ids.of( action ),
					} ),
				} )
				.catch( () => null )
		);
		if ( ! answer ) {
			// The screen has gone, a second click, or the request never got an answer.
			rearm();
			return;
		}
		ids.settle( action, answer );
		if ( answer.ok && answer.meta.reload ) {
			// What was drawn around the page changed (the menus, the logo): a page load, as the form's redirect.
			ctx.root.ownerDocument.defaultView.location.assign(
				answer.meta.reload
			);
			return;
		}
		if ( answer.ok ) {
			saved( answer );
			// As after the form's redirect: a new page, at the top, nothing focused.
			scrollToTop( ctx.root );
			const focused = ctx.root.ownerDocument.activeElement;
			if ( ! page().ajax && focused && focused.blur ) {
				focused.blur();
			}
			toast( {
				variant: 'success',
				title: ctx.t( 'saved_title' ),
				message: page().saved_text || ctx.t( 'saved_text' ),
			} );
			return;
		}
		rearm();
		toast( { variant: 'error', title: answer.error.message, message: '' } );
		if ( 'conflict' === answer.error.code ) {
			reload();
		}
	};
}
