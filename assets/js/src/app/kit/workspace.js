/**
 * The workspace list: the rail-and-record layout Quotes, Invoices, Print orders and Sessions share
 * (src/features/workspace/workspace-shell.php, workspace-ajax.php and assets/js/cp-workspace.js, which never
 * loads on a browser-drawn route). The kit draws and owns the rail (title, compose link, view tabs with
 * their counts, search), the rows with their headings and Load more (15 at a time), the empty and loading
 * states, stacked mode below 1025 px, the keys through the rows, and opening a record from the rail with
 * the address and Back and Forward in step. The record's pane and the panel root stay server-made, hosted by
 * kit/pane-host.js (CONTRACT.md section 5e).
 *
 * It talks to one resource through the operations every workspace resource has (src/app/workspace.php):
 * `list`, `pane`, `panels` and `strings`, and the resource's own writes through write().
 */
import { Workspace } from './workspace/controller.js';

/**
 * A workspace screen.
 *
 * @param {Object}   ctx              The screen's context.
 * @param {Object}   spec
 * @param {string}   spec.resource    The resource (quotes).
 * @param {string}   spec.entity      `#cp-ws`'s data-entity (quote).
 * @param {string}   spec.variant     The layout's class (cp-ws--list-rail).
 * @param {string}   spec.idParam     The record's address key (cp_quote_id).
 * @param {string}   spec.defaultView The view the list opens on (all).
 * @param {string}   spec.refusal     How a person the door refuses is shown (kit/refusal.js: `card`); none: the error state.
 * @param {Function} spec.row         ( row ) => the row's element (kit/record-row.js for money records).
 * @param {Function} spec.onWords     ( stringsAnswer ) => void, once the resource's words have come.
 * @param {Function} spec.onHost      ( host ) => void, once the pane host is there (to take the pane's
 *                                    action buttons with host.onAction()).
 * @param {Function} spec.compose     () => the compose link's own words, classes and attributes
 *                                    ({ label, extra, attrs }), asked once the words have come.
 * @param {Function} spec.railExtra   () => what the rail holds after its search (a dialog), drawn once.
 * @param {Function} spec.mainHead    () => what the main section shows above the record (a work chrome).
 * @param {Object}   spec.parts       { kind: ( data, word ) => element }, the parts of a record's pane PHP leaves to
 *                                    the browser (an empty `[data-cp-part]` in the markup, its data in `parts`).
 * @param {Function} spec.onPane      ( paneAnswer|null, body ) => void, after a record's pane is shown, or
 *                                    null once no record is.
 * @return {Object} { start( first ), update( params, info ), stop(), write( op, args, options ),
 *                  refresh(), record(), host(), state(), select( id, options ) }: write() runs one of the resource's writes from the
 *                  pane and draws the list and the pane again in the same request; refresh() draws
 *                  them again after a change made elsewhere (a payment recorded in the shell's
 *                  form); record() is the open record's { id, version }; host() is the pane host
 *                  (onAction()); state() is the workspace state; select() opens a record.
 */
export function workspace( ctx, spec ) {
	const ws = new Workspace( ctx, spec );
	return {
		start: ( first ) => ws.start( first ),
		update: ( params, info ) => ws.update( params, info ),
		stop: () => ws.stop(),
		write: ( op, args, options ) => ws.write( op, args, options ),
		refresh: () => ws.refresh(),
		record: () => ws.record,
		host: () => ws.host,
		state: () => ws.st,
		select: ( id, options ) => ws.select( id, options ),
	};
}
