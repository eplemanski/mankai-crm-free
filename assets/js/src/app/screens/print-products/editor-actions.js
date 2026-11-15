/**
 * What the print shop editor does when told to (assets/js/print-shop-editor.js): keep the dirty mark and the Save button in
 * step, show the errors strip, leave, save, delete and choose the shop's image. Each takes the editor's state `st`
 * (editor.js): { root, save (the button), guard, dirty, saving, answer, picker }.
 */
import { h } from '../../shell/dom.js';
import { toast, confirm } from '../../kit/feedback.js';
import { mediaPicker } from '../../kit/media-picker.js';
import { unsavedGuard } from '../../shell/legacy.js';
import { logoButton } from './editor-pane.js';
import { collectShop } from './editor-form.js';

const field = ( st, id ) => st.root.querySelector( '#' + id );

/**
 * Marks the form as changed (or saved): the guard and the Save button follow.
 *
 * @param {Object}  st The editor's state.
 * @param {boolean} on Whether there are changes.
 */
export function setDirty( st, on ) {
	st.dirty = Boolean( on );
	if ( st.guard ) {
		st.guard[ st.dirty ? 'markDirty' : 'markClean' ]();
	}
	st.save.disabled = ! st.dirty || st.saving;
}

/**
 * Shows the errors strip, or hides it for none.
 *
 * @param {Object}   st       The editor's state.
 * @param {string[]} messages What to say, one line each.
 */
export function showErrors( st, messages ) {
	const box = field( st, 'psp-errors' );
	box.replaceChildren(
		...messages.map( ( text ) => h( 'p', null, String( text ) ) )
	);
	box.hidden = ! messages.length;
}

/**
 * Leaves the editor for an address: the guard is told there is nothing to ask about.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} st  The editor's state.
 * @param {string} url Where to go.
 * @return {Promise} The visit.
 */
export function leave( ctx, st, url ) {
	if ( st.guard ) {
		st.guard.markClean();
		st.guard.disable();
	}
	return ctx.navigate( url );
}

/**
 * Close (Escape): straight out when nothing changed, else after the guard's question.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} st  The editor's state.
 */
export async function requestClose( ctx, st ) {
	if ( ! st.dirty || ( await unsavedGuard.ask() ) ) {
		leave( ctx, st, st.answer.meta.close );
	}
}

/**
 * What a saved shop gives back: the version, and the ids the rows were given (a row added by hand has none until it is
 * saved), in place, so what is typed stays as it is.
 *
 * @param {Object} st   The editor's state.
 * @param {Object} data The saved shop (editor shape).
 */
function adopt( st, data ) {
	field( st, 'psp-id' ).value = data.id;
	st.answer.meta.version = data.version;
	[
		[ 'size', 'sizes' ],
		[ 'finish', 'finishes' ],
		[ 'frame', 'frames' ],
	].forEach( ( [ kind, list ] ) => {
		st.root
			.querySelectorAll( 'tr[data-kind="' + kind + '"]' )
			.forEach( ( tr, i ) => {
				if ( data[ list ][ i ] ) {
					tr.setAttribute( 'data-id', data[ list ][ i ].id );
				}
			} );
	} );
}

/**
 * A save that did not go through: the strip and the toast say why, and the form stays changed.
 *
 * @param {Object}   ctx      The screen's context.
 * @param {Object}   st       The editor's state.
 * @param {string[]} messages The reasons.
 */
function failedSave( ctx, st, messages ) {
	showErrors( st, messages );
	toast( {
		variant: 'error',
		title: ctx.t( 'saveFailedTitle' ),
		message: messages[ 0 ] || ctx.t( 'saveFailed' ),
	} );
	setDirty( st, true );
}

/**
 * Save: posts the form as it is; a shop that exists carries its version. A new shop opens at its own address once saved.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} runner The screen's runner (write(), load()).
 * @param {Object} st     The editor's state.
 */
export async function saveShop( ctx, runner, st ) {
	if ( st.saving || ! st.dirty ) {
		return;
	}
	st.saving = true;
	st.save.disabled = true;
	showErrors( st, [] );
	const args = { shop: collectShop( st.root ) };
	if ( ! st.answer.data.is_new ) {
		args.version = st.answer.meta.version;
	}
	const answer = await runner.write( 'save', args, st.save );
	st.saving = false;
	if ( ! answer ) {
		failedSave( ctx, st, [ ctx.t( 'saveFailed' ) ] );
		return;
	}
	if ( ! answer.ok ) {
		if ( [ 'conflict', 'not_found' ].includes( answer.error.code ) ) {
			// Someone changed the shop: say so and show it as it now is.
			toast( { variant: 'error', title: answer.error.message } );
			setDirty( st, false );
			runner.load( null );
			return;
		}
		const fields = Object.values( answer.error.fields || {} );
		failedSave(
			ctx,
			st,
			fields.length ? fields : [ answer.error.message ]
		);
		return;
	}
	toast( {
		variant: 'success',
		title: ctx.t( 'savedTitle' ),
		message: ctx.t( 'savedMessage' ),
	} );
	setDirty( st, false );
	if ( answer.meta.was_new ) {
		leave( ctx, st, answer.meta.edit_url );
		return;
	}
	adopt( st, answer.data );
}

/**
 * Delete print shop: asks first, then deletes and leaves for the list.
 *
 * @param {Object}  ctx     The screen's context.
 * @param {Object}  runner  The screen's runner (write()).
 * @param {Object}  st      The editor's state.
 * @param {Element} control The Delete item (it is busy until the answer).
 */
export async function deleteShop( ctx, runner, st, control ) {
	const ok = await confirm( {
		title: ctx.t( 'deleteTitle' ),
		message: ctx.t( 'deleteConfirm' ),
		danger: true,
		confirmLabel: ctx.t( 'deleteLabel' ),
		cancelLabel: ctx.t( 'cancel' ),
	} );
	if ( ! ok ) {
		return;
	}
	const answer = await runner.write(
		'delete',
		{ id: field( st, 'psp-id' ).value, version: st.answer.meta.version },
		control
	);
	if ( answer && answer.ok ) {
		leave( ctx, st, answer.meta.close );
		return;
	}
	const text = answer ? answer.error.message : ctx.t( 'deleteFailed' );
	showErrors( st, [ text ] );
	toast( {
		variant: 'error',
		title: ctx.t( 'deleteFailedTitle' ),
		message: text,
	} );
}

/**
 * The shop's image: WordPress's chooser, then the button shows the picture.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} st  The editor's state.
 */
export async function chooseLogo( ctx, st ) {
	st.picker =
		st.picker ||
		mediaPicker( {
			title: ctx.t( 'mediaTitle' ),
			button: ctx.t( 'mediaButton' ),
		} );
	const chosen = await st.picker.open();
	if ( ! chosen ) {
		return;
	}
	field( st, 'psp-logo' ).value = String( chosen.id || '' );
	field( st, 'psp-logo-btn' ).replaceWith( logoButton( ctx, chosen.url ) );
	setDirty( st, true );
}
