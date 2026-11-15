/**
 * Coupons (route `coupons`): the studio's discount codes, a page at a time, filtered from the search and the column
 * headers, with New coupon, Edit and Delete. Drawn from the resource `coupons` (src/app/resources/coupons.php); the
 * PHP page it replaces is src/features/coupons/renderer.php with assets/js/coupons.js.
 *
 * After a save the PHP page shows a toast and reloads; the screen shows the same toast and draws the list from the
 * answer to the same request. Delete asks nothing where Undo works (the toast offers it back, cp-undo.js), and asks in
 * the CRM's dialog where it does not, as the page's script does. A dialog with changes not saved guards leaving.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { createEditor } from './editor.js';
import { listController } from '../../kit/list-controller.js';
import { controlMap } from '../../kit/controls.js';
import { reportWrite } from '../../kit/write-report.js';
import { toast, confirm, undoToast } from '../../kit/feedback.js';
import { isBusy } from '../../kit/busy.js';

/**
 * The screen's jobs: Save, and Delete (at once where Undo works, after the CRM's dialog where it does not: coupons.js,
 * cpCpnDel()).
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   list    The list controller.
 * @param {Function} getMeta () => the list's meta now (or null).
 * @return {Object} { save( values, control ), remove( row, control ) }.
 */
function jobsOf( ctx, list, getMeta ) {
	const t = ctx.t;
	const words = {
		done: t( 'done_title' ),
		error: t( 'error_title' ),
		stale: () => list.refresh(),
	};
	const deleted = ( answer ) => {
		if ( ! undoToast( answer.meta.undo ) ) {
			toast( {
				variant: 'success',
				title: words.done,
				message: t( 'deleted' ),
			} );
		}
	};
	return {
		async save( values, control ) {
			const answer = await list.write( 'save', values, control );
			reportWrite( ctx, answer, words );
			return answer;
		},
		async remove( row, control ) {
			if ( isBusy( control ) ) {
				return;
			}
			const meta = getMeta();
			const yes =
				( meta && meta.may.undo ) ||
				( await confirm( {
					title: t( 'delete_title' ),
					message: t( 'delete_message' ),
					confirmLabel: t( 'delete' ),
					cancelLabel: t( 'cancel' ),
					danger: true,
				} ) );
			if ( yes ) {
				const args = { id: row.id, version: row.version };
				const answer = await list.write( 'delete', args, control );
				reportWrite(
					ctx,
					answer,
					Object.assign( { success: deleted }, words )
				);
			}
		},
	};
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	const controls = controlMap();
	let editor = null;
	let meta = null;
	const view = createView( ctx, {
		mark: controls.mark,
		dialog: ( m ) => {
			editor =
				editor || createEditor( ctx, m, ( v, c ) => jobs.save( v, c ) );
			return editor.overlay;
		},
		retry: () => list.refresh(),
	} );
	const list = listController( ctx, {
		resource: 'coupons',
		draw: ( answer ) => {
			meta = answer.ok ? answer.meta : meta;
			view.draw( answer );
		},
	} );
	const jobs = jobsOf( ctx, list, () => meta );
	controls.bind( ctx, {
		new: () => editor && editor.open( null ),
		edit: ( row ) => editor && editor.open( row ),
		delete: ( row, el ) => jobs.remove( row, el ),
	} );
	ctx.guard( () => Boolean( editor && editor.dirty() ) );
	list.start();

	return {
		stop() {
			list.stop();
			if ( editor ) {
				editor.close();
			}
			view.remove();
		},
		update: ( next ) => list.update( next ),
		refresh: () => list.refresh(),
	};
}
