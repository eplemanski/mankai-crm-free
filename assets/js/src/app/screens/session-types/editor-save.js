/**
 * The Session type editor's Save and Archive: what the PHP page's form handlers do, through the `session-types`
 * resource. Save posts the whole form (editor-form.js) with the version the editor opened with, so a type changed
 * since is refused and nothing is stored, and goes where the handler's redirect goes: the editor of the saved type with
 * the saved notice. Archive asks what the page asks (nothing where Undo works), archives through the list's archive,
 * and goes to the list as the handler's redirect does.
 */
import { ActionIds } from '../../shell/api.js';
import { unsavedGuard } from '../../shell/legacy.js';
import { toast, undoToast, confirm } from '../../kit/feedback.js';
import { busy } from '../../kit/busy.js';
import { formFields } from './editor-form.js';

const RESOURCE = 'session-types';

/**
 * Makes the one write the editor sends at a time: the control is busy until it answers, and the same action keeps its
 * request id until it is answered, so a retry never writes twice.
 *
 * @param {Object} ctx The screen's context.
 * @return {Function} write( op, args, control ): the answer; null when the screen has gone; undefined when busy.
 */
function createWriter( ctx ) {
	const ids = new ActionIds();
	return async function write( op, args, control ) {
		const action = JSON.stringify( [ op, args ] );
		const answer = await busy( control, () =>
			ctx
				.ask( {
					id: 'write',
					resource: RESOURCE,
					op,
					args: Object.assign( {}, args, {
						request_id: ids.of( action ),
					} ),
				} )
				.catch( () => null )
		);
		if ( answer ) {
			ids.settle( action, answer );
		}
		return answer;
	};
}

/**
 * Says why a write was refused. A type that changed meanwhile loads again, as Settings does.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Function} reload Asks for the editor again.
 * @param {Object}   answer The refusal.
 */
function refused( ctx, reload, answer ) {
	toast( {
		variant: 'error',
		title: answer.error.message || ctx.t( 'failed' ),
		message: '',
	} );
	if ( [ 'conflict', 'not_found' ].includes( answer.error.code ) ) {
		reload();
	}
}

/**
 * Archives the type the editor is on and goes to the list.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {Function}    write  The writer.
 * @param {Object}      editor { data, page, reload }.
 * @param {HTMLElement} button The Archive item.
 * @return {Promise<void>} Resolves when done.
 */
async function archiveType( ctx, write, editor, button ) {
	const { data, page, reload } = editor;
	const words = data.words.archive;
	if ( '1' !== button.getAttribute( 'data-cp-undo' ) ) {
		const ok = await confirm( {
			title: words.title,
			message: words.message,
			confirmLabel: words.confirm,
			cancelLabel: words.cancel,
			danger: false,
		} );
		if ( ! ok ) {
			return;
		}
	}
	if ( ! ( await unsavedGuard.mayLeave( page ) ) ) {
		return;
	}
	const answer = await write(
		'archive',
		{ keys: [ data.key ], versions: [ data.version ], editor: true },
		button
	);
	if ( ! answer ) {
		return;
	}
	if ( ! answer.ok || answer.data.failed.length ) {
		const refusal = answer.ok
			? { error: { code: 'conflict', message: ctx.t( 'failed' ) } }
			: answer;
		refused( ctx, reload, refusal );
		return;
	}
	unsavedGuard.stop( page );
	const list = new URL( data.bar.close.url, window.location.href );
	if ( ! answer.meta.undo ) {
		list.searchParams.set( 'cp_st_saved', 'archived' );
	}
	await ctx.navigate( list.href );
	if ( answer.meta.undo ) {
		undoToast( answer.meta.undo );
	}
}

/**
 * Makes the editor's Save and Archive.
 *
 * @param {Object}   ctx The screen's context.
 * @param {Function} get () => { data, page, reload, settle }: the editor on show, how to ask for it again, and the
 *                       rules' settle (the fields the page's script sets as the form is sent).
 * @return {Object} { save( event ), archive( button ) }.
 */
export function createEditorActions( ctx, get ) {
	const write = createWriter( ctx );
	return {
		async save( event ) {
			event.preventDefault();
			const { data, page, reload, settle } = get();
			settle(); // The fields the page's script sets as the form is sent are set before they are read.
			const answer = await write(
				'save',
				{
					fields: formFields( data.fields, event.target ),
					version: data.version,
				},
				event.submitter || null
			);
			if ( ! answer ) {
				return; // The screen has gone, or a second click.
			}
			if ( ! answer.ok ) {
				refused( ctx, reload, answer );
				return;
			}
			// The handler's redirect is a page: the guard that watched this one stops, and the editor of the saved
			// type is asked for with the saved notice.
			unsavedGuard.stop( page );
			ctx.navigate( answer.meta.after.saved );
		},
		archive: ( button ) => archiveType( ctx, write, get(), button ),
	};
}
