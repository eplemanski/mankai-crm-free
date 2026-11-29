/**
 * Workflows (route `workflows`): the studio's workflows, a page at a time, Custom or System, filtered from the search and
 * the column headers, each with its Run history. A custom workflow's row has the controls an add-on adds (Edit and
 * Delete, and New workflow in the bar), which arrive as data. Drawn from the resource `workflows`
 * (src/app/resources/workflows.php); the PHP page it replaces is src/features/workflows/workflows-page.php with
 * assets/js/workflows-list.js. The route's builder addresses are not this screen's, apart from a system workflow's
 * summary and the add-on builder page (detail.js), which are page loads.
 *
 * Delete goes where the PHP page's link goes: to the plain list, with the Undo offer where Undo works and the
 * "Deleted" toast where it does not. The list has no control that switches a workflow on or off.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { createHistory } from './history.js';
import { drawDetail } from './detail.js';
import { listController } from '../../kit/list-controller.js';
import { controlMap } from '../../kit/controls.js';
import { reportWrite } from '../../kit/write-report.js';
import { toast, confirm, undoToast } from '../../kit/feedback.js';

/**
 * The address the PHP page lands on after a delete: the plain list, as the remembered view makes it.
 *
 * @param {Object} meta The list's meta (base, params).
 * @param {Object} keep The address's query now (the renderer switch stays).
 * @return {string} The address.
 */
function landing( meta, keep ) {
	const url = new URL( meta.base, window.location.href );
	Object.keys( meta.params ).forEach( ( name ) =>
		url.searchParams.set( name, meta.params[ name ] )
	);
	if ( undefined !== keep.mankai_app ) {
		url.searchParams.set( 'mankai_app', keep.mankai_app );
	}
	return url.href;
}

/**
 * The screen's jobs: Run history, and an add-on control that runs the row action (Delete).
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} parts { list, history, meta: () => the list's meta now }.
 * @return {Object} action => ( record, control ) => void.
 */
function jobsOf( ctx, parts ) {
	const t = ctx.t;
	const { list, history, meta: getMeta } = parts;
	const words = {
		done: t( 'done_title' ),
		error: t( 'error_title' ),
		stale: () => list.refresh(),
		success: ( answer ) => {
			const meta = answer.meta;
			if ( ! undoToast( meta.undo ) ) {
				// What the page's toast script shows after the redirect that carries cp_wf_deleted.
				toast( {
					variant: meta.deleted ? 'destructive' : 'success',
					title: t( meta.deleted ? 'deleted_title' : 'done_title' ),
					message: meta.message,
				} );
			}
		},
	};
	return {
		history: ( row ) => history.show( row.id ),
		async run( record, control ) {
			const { row, control: action } = record;
			if ( action.confirm ) {
				const yes = await confirm( {
					title: action.confirm.title,
					message: action.confirm.message,
					confirmLabel: action.confirm.ok,
					cancelLabel: t( 'cancel' ),
					danger: 'danger' === action.variant,
				} );
				if ( ! yes ) {
					return;
				}
			}
			const answer = await list.write(
				'row_action',
				{ id: row.id, action: action.key, version: row.version },
				control,
				{ plain: true }
			);
			if ( answer && answer.ok ) {
				ctx.replaceAddress( landing( getMeta(), ctx.params ) );
			}
			reportWrite( ctx, answer, words );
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
	let history = null;
	let detail = null;
	let meta = null;
	const view = createView( ctx, {
		mark: controls.mark,
		dialog: () => {
			history = history || createHistory( ctx );
			return history.overlay;
		},
		retry: () => list.refresh(),
	} );
	const list = listController( ctx, {
		resource: 'workflows',
		draw: ( answer ) => {
			meta = answer.ok ? answer.meta : meta;
			if ( answer.ok && 'list' !== answer.meta.view ) {
				detail = detail || drawDetail( ctx, answer );
				return;
			}
			view.draw( answer );
			if ( answer.ok && answer.meta.history && history ) {
				const id = answer.meta.history;
				answer.meta.history = '';
				history.show( id );
				// The address without the link's flag, as the page's script leaves it.
				const url = new URL( window.location.href );
				url.searchParams.delete( 'cp_wf_hist' );
				ctx.replaceAddress( url.href, { follow: false } );
			}
		},
	} );
	controls.bind(
		ctx,
		jobsOf( ctx, {
			list,
			history: { show: ( id ) => history.show( id ) },
			meta: () => meta,
		} )
	);
	list.start();

	return {
		stop() {
			list.stop();
			if ( history ) {
				history.close();
			}
			if ( detail ) {
				detail.remove();
			}
			view.remove();
		},
		update: ( next ) => list.update( next ),
		refresh: () => list.refresh(),
	};
}
