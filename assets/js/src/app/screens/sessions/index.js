/**
 * Sessions (route `sessions`): the sessions workspace in three panes, the rail of sessions, the work chrome (the
 * open session's title, status pill and Actions) and the session's view. The rail and the chrome are drawn from
 * the resource `sessions` (src/app/resources/sessions.php) by the kit's workspace (kit/workspace.js) and work
 * chrome (kit/work-chrome.js); the rail's + Session opens the New session choice (kit/choice-dialog.js, opened by
 * the shell's choice-dialog.js). The session's view, its Actions menu, its side panels and the panel root stay
 * server-made in the pane host (CONTRACT.md section 5e), and what the PHP workspace's script did on them is done
 * here (actions.js, workflow.js). The PHP page it replaces is src/features/sessions/sessions-page.php through
 * src/features/workspace/.
 *
 * Paid modules add to the session's view through PHP hooks (the Actions menu's rows, the side cards, the details
 * sections, the add-ons panel and the reschedule add-ons field): those parts are server-made, so the slots
 * below (SLOTS) draw nothing until a module ships a chunk for one.
 *
 * A screen exports start( ctx ) and answers { stop, update } (CONTRACT section 4).
 */
import { workspace } from '../../kit/workspace.js';
import { choiceDialog } from '../../kit/choice-dialog.js';
import { workChrome } from '../../kit/work-chrome.js';
import { sessionRow } from './row.js';
import { bindSessionActions } from './actions.js';
import { SESSION_PARTS } from './view/index.js';
import { setUpPickers } from '../../shell/legacy.js';
import { forgetShownNotices } from './seen.js';

/** The named slots of the session page, one per PHP hook a paid module uses there. */
export const SLOTS = [
	'actions-menu',
	'side-cards',
	'details-sections',
	'addons-panel',
	'reschedule-addons',
	'chat-identity',
];

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params, info ), ownsSpot }.
 */
export function start( ctx ) {
	const said = { choice: null, panels: [] };
	let chrome = null;
	let dialog = null;
	const ws = workspace( ctx, {
		resource: 'sessions',
		entity: 'session',
		variant: 'cp-ws--sessions-shell',
		idParam: 'cp_session_id',
		row: sessionRow,
		parts: SESSION_PARTS,
		compose: () => ( {
			extra: '',
			label: ctx.t( 'compose' ),
			attrs: {
				'data-cp-choice-dialog-open': 'cp-sessions-new-choice',
				'aria-haspopup': 'dialog',
			},
		} ),
		railExtra: () => {
			dialog = said.choice ? choiceDialog( said.choice ) : null;
			return dialog;
		},
		mainHead: () => {
			chrome = workChrome( { route: ctx.t( 'title' ) } );
			return chrome.el;
		},
		onWords: ( answer ) => {
			said.choice = ( answer.meta && answer.meta.choice ) || null;
			said.panels = ( answer.meta && answer.meta.panels ) || [];
		},
		onPane: ( answer, body ) => {
			forgetShownNotices( ctx, answer ); // The view is drawn: its one-time banner may go.
			if ( ! chrome ) {
				return;
			}
			if ( answer && answer.ok && answer.meta.chrome ) {
				chrome.show( answer.meta.chrome, body );
				if ( ! said.drawn ) {
					// The first view is what a page load prints: its pickers are set up as the page's are.
					said.drawn = true;
					setUpPickers( chrome.el );
				}
			}
			// With no session open the PHP page leaves the bar as it was (cp-workspace.js goList() and
			// postEmptyPane() do not touch it): the last session's title, pill and Actions stay.
		},
		onHost: ( host ) => bindSessionActions( ctx, ws, host, said ),
	} );
	SLOTS.forEach(
		( name ) => ctx.slots && ctx.slots.get && ctx.slots.get( name )
	);
	ws.start( ctx.first );
	return {
		stop: () => {
			ws.stop();
			// choice-dialog.js moves an open dialog to <body>: take it away with the screen.
			if ( dialog && ! ctx.root.contains( dialog ) ) {
				dialog.remove();
			}
			// The view's Balance due dialog left open in <body> goes with the screen too.
			ctx.root.ownerDocument
				.querySelectorAll( 'body > #cp-sv-balance-choice' )
				.forEach( ( open ) => open.remove() );
		},
		update: ( params, info ) => ws.update( params, info ),
		ownsSpot: true,
	};
}
