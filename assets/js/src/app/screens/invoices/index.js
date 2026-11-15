/**
 * Invoices (route `invoices`): the invoices workspace, a rail of invoices and session accounts and the
 * selected one's invoice sheet. The rail is drawn from the resource `invoices`
 * (src/app/resources/invoices.php) by the kit's workspace (kit/workspace.js) with the money row Quotes uses
 * (kit/record-row.js); every amount arrives from PHP as words. The invoice's view (the sheet in its frame,
 * Download and the Actions menu) stays server-made in the pane host (CONTRACT.md section 5e). The menu's
 * actions run the resource's writes (actions.js); Record payment is the shell's own form, and when it says a
 * payment was recorded (cp:payment-created) the list and the view are drawn again, as cp-workspace.js does.
 * New and Edit stay links to the invoice editor (route invoices-edit). The PHP page it replaces is
 * src/features/invoices/invoices-page.php through src/features/workspace/.
 *
 * A screen exports start( ctx ) and answers { stop, update } (CONTRACT section 4).
 */
import { workspace } from '../../kit/workspace.js';
import { recordRow } from '../../kit/record-row.js';
import { RECORD_PARTS } from '../../kit/record-parts.js';
import { bindInvoiceActions } from './actions.js';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params, info ), ownsSpot }: the workspace keeps its own place on
 *                  Back and Forward.
 */
export function start( ctx ) {
	const ws = workspace( ctx, {
		resource: 'invoices',
		refusal: 'card',
		entity: 'invoice',
		variant: 'cp-ws--list-rail',
		idParam: 'cp_invoice_id',
		row: ( row ) => recordRow( row, 'invoice' ),
		parts: RECORD_PARTS,
		onWords: () => {},
		onHost: ( host ) => bindInvoiceActions( ctx, ws, host ),
	} );
	ctx.on( ctx.root.ownerDocument, 'cp:payment-created', () => ws.refresh() );
	ws.start( ctx.first );
	return {
		stop: () => ws.stop(),
		update: ( params, info ) => ws.update( params, info ),
		ownsSpot: true,
	};
}
