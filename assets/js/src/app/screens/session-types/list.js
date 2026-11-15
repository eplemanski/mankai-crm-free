/**
 * Session types (route `session-types`): what a studio sells, a page at a time, searched and filtered by offering,
 * with Copy link, Select (archive many, with Undo), the More menu and + New Session Type. Drawn from the resource
 * `session-types` (src/app/resources/session-types.php); the PHP page it replaces is
 * src/features/session-types/renderer.php with assets/js/session-types-list.js and list-select.js.
 *
 * Archive asks nothing where Undo works (the toast offers it back, cp-undo.js) and asks in the CRM's dialog where it
 * does not, as the Select bar's script does. After it the PHP page reloads and says how it went; this redraws in place
 * and says the same.
 *
 * Started by index.js, which also draws the editor on the same route; startList( ctx ) answers { stop, update, refresh }.
 */
import { createView } from './view.js';
import { archivePicked, archiveQuestion } from './archive.js';
import { listController } from '../../kit/list-controller.js';
import { controlMap } from '../../kit/controls.js';
import { copyLink } from '../../kit/copy-link.js';
import { listSelect } from '../../kit/list-select.js';
import { fill } from '../../shell/strings.js';

/**
 * Starts the list.
 *
 * @param {Object} ctx The screen's context (its params have no cp_edit_st).
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function startList( ctx ) {
	const controls = controlMap();
	let current = null;
	let picking = null;
	const view = createView( ctx, {
		mark: controls.mark,
		retry: () => list.refresh(),
	} );
	const list = listController( ctx, {
		resource: 'session-types',
		draw: ( answer ) => {
			current = answer.ok ? answer : current;
			view.draw( answer );
			const parts = view.parts();
			if ( parts && ! picking ) {
				picking = listSelect( ctx, {
					toggle: parts.toggle,
					bar: parts.bar,
					list: parts.list,
					words: {
						all: ctx.t( 'select_all' ),
						clear: ctx.t( 'deselect_all' ),
						none: ctx.t( 'select_items' ),
						verb: current.meta.select.verb,
						working: ctx.t( 'working' ),
						selected: ( n ) => fill( ctx.t( 'selected' ), [ n ] ),
						ask: ( count ) =>
							archiveQuestion( ctx, current, count ),
					},
					onDelete: ( picked, control ) =>
						archivePicked( ctx, list, current, picked, control ),
				} );
			}
		},
	} );
	controls.bind( ctx, {
		copy: ( row, button ) => copyLink( ctx, row.booking.url, button ),
	} );
	list.start();

	return {
		stop() {
			list.stop();
			if ( picking ) {
				picking.stop();
			}
			view.remove();
		},
		update: ( next ) => list.update( next ),
		refresh: () => list.refresh(),
	};
}
