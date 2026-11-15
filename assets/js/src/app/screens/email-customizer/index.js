/**
 * Emails (route `email-customizer`): the emails the studio's site sends, one type at a time under the type tabs,
 * filtered by the Enabled column and the search, each with its on/off switch and, where the Pro module that edits
 * emails is there, its buttons. Drawn from the resource `email-customizer` (src/app/resources/email-customizer.php);
 * the PHP page it replaces is src/features/email-customizer/renderer.php with assets/js/email-list-toggles.js.
 *
 * The editor (Edit, Email design, New email template) is the Pro module's PHP page: those buttons are links. Delete
 * asks in the CRM's dialog and then follows its link, as the PHP page's link does.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { createSwitches } from './switches.js';
import { listController } from '../../kit/list-controller.js';
import { controlMap } from '../../kit/controls.js';
import { confirm } from '../../kit/feedback.js';
import { workMode } from '../../kit/work-mode.js';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	const controls = controlMap();
	let docked = false;
	const switches = createSwitches( ctx, () => list.refresh() );
	const view = createView( ctx, {
		mark: controls.mark,
		watch: switches.watch,
		retry: () => list.refresh(),
	} );
	const list = listController( ctx, {
		resource: 'email-customizer',
		draw: ( answer ) => {
			view.draw( answer );
			// The bar docks when the page scrolls, as the PHP page's does: bound once, on the first full draw.
			const bar = ctx.root.querySelector( '#cp-ap-context-command-bar' );
			if ( answer.ok && answer.meta.work_mode && bar && ! docked ) {
				docked = true;
				workMode( ctx, bar.previousElementSibling, bar );
			}
		},
	} );
	controls.bind( ctx, {
		confirm: async ( row, el ) => {
			const link = row.actions.find(
				( a ) => a.url === el.getAttribute( 'href' )
			);
			const ask = link && link.confirm;
			const yes =
				ask &&
				( await confirm( {
					title: ask.title,
					message: ask.message,
					confirmLabel: ask.ok,
					danger: true,
				} ) );
			if ( yes ) {
				window.location.assign( link.url );
			}
		},
	} );
	switches.bind();
	list.start();

	return {
		stop() {
			list.stop();
			view.remove();
		},
		update: ( next ) => list.update( next ),
		refresh: () => list.refresh(),
	};
}
