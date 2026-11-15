/**
 * Gift cards (route `gift-cards`): the studio's gift cards with their value and balance, a page at a time, newest
 * first, filtered from the search and the column headers, with New gift card, History and Deactivate. Drawn from the
 * resource `gift-cards` (src/app/resources/gift-cards.php); the PHP page it replaces is
 * src/features/gift-cards/renderer.php with assets/js/gift-cards.js.
 *
 * Every amount is PHP's. A new card is real money: the write keeps its request id until a definitive answer and its
 * button is busy until then, so a double press or a retry never issues two cards. Deactivate asks first in the CRM's
 * dialog, as the page's script does. The create dialog with changes not saved guards leaving.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { createDialog, historyDialog } from './dialogs.js';
import { listController } from '../../kit/list-controller.js';
import { controlMap } from '../../kit/controls.js';
import { reportWrite } from '../../kit/write-report.js';
import { toast, confirm } from '../../kit/feedback.js';
import { isBusy } from '../../kit/busy.js';

/**
 * The screen's jobs: Create, and Deactivate after the CRM's dialog (gift-cards.js, cpGcDeactivate()).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} list The list controller.
 * @return {Object} { create( values, control ), deactivate( row, control ) }.
 */
function jobsOf( ctx, list ) {
	const t = ctx.t;
	const words = {
		done: t( 'done_title' ),
		error: t( 'error_title' ),
		stale: () => list.refresh(),
	};
	return {
		async create( values, control ) {
			const answer = await list.write( 'create', values, control );
			reportWrite( ctx, answer, words );
			return answer;
		},
		async deactivate( row, control ) {
			if ( isBusy( control ) ) {
				return;
			}
			const yes = await confirm( {
				title: t( 'deactivate_title' ),
				message: t( 'deactivate_message' ),
				confirmLabel: t( 'deactivate' ),
				cancelLabel: t( 'cancel' ),
				danger: true,
			} );
			if ( yes ) {
				const args = { id: row.id, version: row.version };
				const answer = await list.write( 'deactivate', args, control );
				reportWrite(
					ctx,
					answer,
					Object.assign(
						{
							success: () =>
								toast( {
									variant: 'success',
									title: words.done,
									message: t( 'deactivated' ),
								} ),
						},
						words
					)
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
	let creator = null;
	let history = null;
	const view = createView( ctx, {
		mark: controls.mark,
		dialogs: () => {
			creator =
				creator || createDialog( ctx, ( v, c ) => jobs.create( v, c ) );
			history = history || historyDialog( ctx );
			return [ creator.overlay, history.overlay ];
		},
		retry: () => list.refresh(),
	} );
	const list = listController( ctx, {
		resource: 'gift-cards',
		draw: ( answer ) => view.draw( answer ),
	} );
	const jobs = jobsOf( ctx, list );
	controls.bind( ctx, {
		new: () => creator && creator.open(),
		history: ( row ) => history && history.open( row ),
		deactivate: ( row, el ) => jobs.deactivate( row, el ),
	} );
	ctx.guard( () => Boolean( creator && creator.dirty() ) );
	list.start();

	return {
		stop() {
			list.stop();
			if ( creator ) {
				creator.close();
			}
			if ( history ) {
				history.close();
			}
			view.remove();
		},
		update: ( next ) => list.update( next ),
		refresh: () => list.refresh(),
	};
}
