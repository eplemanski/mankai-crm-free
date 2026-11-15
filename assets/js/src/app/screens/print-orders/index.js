/**
 * Print orders (route `print-orders`): the Print Shop workspace, a rail of orders and the selected order's
 * view. The rail is drawn from the resource `print-orders` (src/app/resources/print-orders.php) by the kit's
 * workspace (kit/workspace.js) with this screen's row (row.js); the order's view, its side panels
 * (tracking, shipping address, problem note, notes) and the panel root stay server-made, hosted by the
 * pane host and the side panel (CONTRACT.md section 5e). The view's actions and the panels' saves run the
 * resource's writes (actions.js). The PHP page it replaces is src/features/print-orders/renderer.php
 * through src/features/workspace/.
 *
 * A screen exports start( ctx ) and answers { stop, update } (CONTRACT section 4).
 */
import { workspace } from '../../kit/workspace.js';
import { sidePanel } from '../../kit/side-panel.js';
import { printOrderRow } from './row.js';
import { bindPrintOrderActions } from './actions.js';
import { ORDER_VIEW_PARTS } from './view/index.js';

/** The side panels an order has, by `data-cp-panel`. */
const PANELS = [ 'notes', 'tracking', 'shipping', 'problem' ];

/**
 * Opens the panel the address names (`cp_open_panel`), as the PHP page does once it has loaded, then
 * takes it out of the address.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} panel The side panel.
 * @param {Object} host  The pane host.
 */
function openFromAddress( ctx, panel, host ) {
	const key = ctx.params.cp_open_panel || '';
	if ( ! key ) {
		return;
	}
	const doc = ctx.root.ownerDocument;
	const record = doc.querySelector(
		'#cp-ws-main-body [data-cp-ws-entity-ctx]'
	);
	if ( PANELS.includes( key ) && record ) {
		const fake = doc.createElement( 'button' );
		fake.setAttribute( 'data-cp-panel', key );
		record.appendChild( fake );
		panel.open( key, fake );
		fake.remove();
	}
	const url = new URL( doc.defaultView.location.href );
	url.searchParams.delete( 'cp_open_panel' );
	ctx.replaceAddress( url.toString(), { follow: false } );
	host.closeMenus();
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params, info ), ownsSpot }: the workspace keeps its own place on
 *                  Back and Forward.
 */
export function start( ctx ) {
	let panel = null;
	const ws = workspace( ctx, {
		resource: 'print-orders',
		entity: 'print_order',
		variant: 'cp-ws--list-rail',
		idParam: 'cp_print_order_id',
		row: printOrderRow,
		parts: ORDER_VIEW_PARTS,
		onWords: () => {},
		onHost: ( host ) => {
			const titles = {};
			PANELS.forEach( ( key ) => {
				titles[ key ] = ctx.t( 'panel_' + key );
			} );
			panel = sidePanel( ctx, {
				body: ctx.root.ownerDocument.getElementById(
					'cp-ws-main-body'
				),
				host,
				titles,
				words: {
					loading: ctx.t( 'loading' ),
					network: ctx.t( 'network' ),
					openFullPage: ctx.t( 'open_full_page' ),
				},
				load: ( key, id ) =>
					ctx.ask( {
						id: 'panel',
						resource: 'print-orders',
						op: 'panel',
						args: { id, panel: key },
					} ),
			} );
			bindPrintOrderActions( ctx, ws, host );
		},
	} );
	ws.start( ctx.first ).then( () => {
		if ( panel && ws.host() ) {
			openFromAddress( ctx, panel, ws.host() );
		}
	} );
	return {
		stop: () => {
			if ( panel ) {
				panel.close();
			}
			ws.stop();
		},
		update: ( params, info ) => ws.update( params, info ),
		ownsSpot: true,
	};
}
