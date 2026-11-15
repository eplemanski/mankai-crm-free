/**
 * Quotes (route `quotes`): the quotes workspace, a rail of quotes and the selected quote's view. The rail is
 * drawn from the resource `quotes` (src/app/resources/quotes.php) by the kit's workspace (kit/workspace.js);
 * the quote's view (the sheet, its alert and its action bar) stays server-made in the pane host
 * (CONTRACT.md section 5e). The view's actions run the resource's writes (actions.js). The PHP page it
 * replaces is src/features/quotes/quotes-page.php through src/features/workspace/.
 *
 * A screen exports start( ctx ) and answers { stop, update } (CONTRACT section 4).
 */
import { workspace } from '../../kit/workspace.js';
import { recordRow } from '../../kit/record-row.js';
import { RECORD_PARTS } from '../../kit/record-parts.js';
import { bindQuoteActions } from './actions.js';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params, info ), ownsSpot }: the workspace keeps its own place on
 *                  Back and Forward.
 */
export function start( ctx ) {
	const words = { undo: false };
	const ws = workspace( ctx, {
		resource: 'quotes',
		entity: 'quote',
		variant: 'cp-ws--list-rail',
		idParam: 'cp_quote_id',
		row: ( row ) => recordRow( row, 'quote' ),
		parts: RECORD_PARTS,
		onWords: ( answer ) => {
			words.undo = Boolean( answer.meta && answer.meta.undo );
		},
		onHost: ( host ) => bindQuoteActions( ctx, ws, host, words ),
	} );
	ws.start( ctx.first );
	return {
		stop: () => ws.stop(),
		update: ( params, info ) => ws.update( params, info ),
		ownsSpot: true,
	};
}
