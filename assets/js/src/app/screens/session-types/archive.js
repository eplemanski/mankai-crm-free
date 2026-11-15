/**
 * Select's Archive (bulk-archive.php and the Select bar's script, assets/js/list-select.js): the question before it
 * (none where Undo works: the toast offers the archive back), the write, and what the toast says after it. The PHP page
 * reloads after it; this draws the list as it now is, in the same request, and says the same.
 */
import { fill } from '../../shell/strings.js';
import { toast, undoToast } from '../../kit/feedback.js';

/**
 * The question before an archive: the bar's own words, or none where the archive can be taken back.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} list  The list on show.
 * @param {number} count How many are picked.
 * @return {Object|null} The question for the CRM's confirm dialog, or null for none.
 */
export function archiveQuestion( ctx, list, count ) {
	const select = list.meta.select;
	if ( select.undo ) {
		return null;
	}
	return {
		title: fill( 1 === count ? select.one : select.many, [ count ] ),
		message: select.note,
		confirmLabel: select.verb,
		danger: true,
	};
}

/**
 * What the toast says after an archive, as the Select bar's script words it after its reload.
 *
 * @param {Function} t      Words.
 * @param {Object}   select The bar's data (done-one, done-many).
 * @param {Object}   result { archived, failed }.
 * @return {Object} The toast.
 */
function archiveToast( t, select, result ) {
	const done = result.archived.length;
	const failed = result.failed.length;
	const lines = [];
	if ( done ) {
		lines.push(
			fill( 1 === done ? select[ 'done-one' ] : select[ 'done-many' ], [
				done,
			] )
		);
	}
	if ( failed ) {
		lines.push( fill( t( 'partial' ), [ failed ] ) );
	}
	return {
		variant: failed ? 'error' : 'success',
		title: failed ? t( 'not_done' ) : t( 'done' ),
		message: lines.join( ' ' ),
	};
}

/**
 * Archives the session types picked, then shows the list as it now is and how it went.
 *
 * @param {Object}      ctx     The screen's context.
 * @param {Object}      list    The list controller.
 * @param {Object}      current The list on show (its rows carry each type's version).
 * @param {string[]}    picked  Their keys.
 * @param {HTMLElement} control The bar's button (busy until the answer).
 * @return {Promise<boolean>} True when it went through (picking stops).
 */
export async function archivePicked( ctx, list, current, picked, control ) {
	const t = ctx.t;
	const versions = new Map(
		current.data.map( ( row ) => [ row.key, row.version ] )
	);
	const answer = await list.write(
		'archive',
		{
			keys: picked,
			versions: picked.map( ( key ) => versions.get( key ) || '' ),
		},
		control
	);
	if ( ! answer ) {
		return false;
	}
	if ( ! answer.ok ) {
		toast( {
			variant: 'error',
			title: t( 'not_done' ),
			message: answer.error.message || t( 'failed' ),
		} );
		if ( [ 'conflict', 'not_found' ].includes( answer.error.code ) ) {
			list.refresh();
		}
		return false;
	}
	const note = archiveToast( t, current.meta.select, answer.data );
	if ( answer.meta.undo ) {
		// What was archived can be taken back for a few seconds: the toast offers Undo.
		undoToast(
			Object.assign( {}, answer.meta.undo, { label: note.message } )
		);
	} else {
		toast( note );
	}
	return true;
}
