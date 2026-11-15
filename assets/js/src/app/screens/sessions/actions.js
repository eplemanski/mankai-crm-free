/**
 * What the PHP workspace's script (assets/js/cp-workspace.js, never on a browser-drawn route) did on a session's
 * server-made view, done on the browser-drawn sessions screen: the side panels (kit/side-panel.js) through the
 * resource's `panel` read, the Notes panel's save, the gallery card's Deliver, the copy buttons, the narrow-screen
 * action sheet, Escape, the + Create your first session button, a panel named by the address (cp_open_panel),
 * and a redraw when another script asks for one (cp:ws-refresh). Writes go through the resource
 * (src/app/resources/sessions.php), which answers with the rail and the view as they now are.
 */
import { confirm, toast } from '../../kit/feedback.js';
import { sidePanel } from '../../kit/side-panel.js';
import { bindWorkflowPanel } from './workflow.js';
import { bindSheet } from './sheet.js';
import { runOnSession } from './write.js';
import { bindBillAddons } from './view/value-bill.js';
import { bindStatusPicker } from './status.js';
import { bindRemind } from './remind.js';
import { bindReassign } from './reassign.js';

/**
 * Copies text, then says so.
 *
 * @param {Window}   win  The page's window.
 * @param {string}   text The text.
 * @param {Function} done Runs once copied.
 */
function copy( win, text, done ) {
	if ( ! text || ! win.navigator.clipboard ) {
		return;
	}
	win.navigator.clipboard.writeText( text ).then( done, () => {} );
}

/**
 * The Notes panel's Save.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  ws     The workspace.
 * @param {Object}  panel  The side panel.
 * @param {Element} button The Save button.
 */
async function saveNotes( ctx, ws, panel, button ) {
	const root = button.closest( '[data-cp-notes-root]' );
	const field = root && root.querySelector( '.cp-inline-notes-field' );
	if ( ! field ) {
		return;
	}
	const answer = await runOnSession(
		ctx,
		ws,
		'notes',
		{ notes: field.value },
		button
	);
	if ( answer && answer.ok ) {
		toast( { variant: 'success', title: ctx.t( 'saved' ), message: '' } );
		panel.close();
	}
}

/**
 * The gallery card's Deliver: asks, then delivers.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  ws     The workspace.
 * @param {Element} button The button (`[id^="cp-pop-deliver-"]`, data-gid).
 */
async function deliver( ctx, ws, button ) {
	const yes = await confirm( {
		title: ctx.t( 'deliver_title' ),
		message: ctx.t( 'deliver_msg' ),
		confirmLabel: ctx.t( 'deliver_btn' ),
		cancelLabel: ctx.t( 'cancel' ),
	} );
	if ( ! yes ) {
		return;
	}
	const gallery = parseInt( button.getAttribute( 'data-gid' ) || '0', 10 );
	const answer = await runOnSession(
		ctx,
		ws,
		'deliver',
		{ gallery },
		button
	);
	if ( answer && answer.ok ) {
		toast( {
			variant: 'success',
			title: ctx.t( 'delivered' ),
			message: '',
		} );
	}
}

/**
 * Clicks on the view that are the screen's.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} ws    The workspace.
 * @param {Object} panel The side panel.
 */
function bindClicks( ctx, ws, panel ) {
	const doc = ctx.root.ownerDocument;
	const win = doc.defaultView;
	ctx.on( ctx.root, 'click', ( event ) => {
		const at = ( selector ) => event.target.closest( selector );
		const notes = at( '.cp-inline-notes-save' );
		const gift = at( '[id^="cp-pop-deliver-"]' );
		const mail = at( '.cp-sv-at-glance-client__email-copy' );
		const link = at( '.cp-sess-q-copy' );
		const first = at( '.cp-ws-new-btn' );
		if (
			notes &&
			doc.getElementById( 'cp-sv-side-panel' ).contains( notes )
		) {
			event.preventDefault();
			saveNotes( ctx, ws, panel, notes );
		} else if ( gift && ! gift.disabled ) {
			event.preventDefault();
			deliver( ctx, ws, gift );
		} else if ( mail ) {
			event.preventDefault();
			copy( win, mail.getAttribute( 'data-cp-copy' ) || '', () =>
				toast( {
					variant: 'success',
					title: ctx.t( 'copied' ),
					message: '',
				} )
			);
		} else if ( link ) {
			event.preventDefault();
			const was = link.textContent;
			copy( win, link.getAttribute( 'data-cp-copy-url' ) || '', () => {
				link.textContent = ctx.t( 'copied' );
				ctx.timer( () => ( link.textContent = was ), 1600 );
			} );
		} else if (
			first &&
			doc.getElementById( 'cp-cal-quick-modal' ) &&
			! event.ctrlKey &&
			! event.metaKey &&
			! event.shiftKey
		) {
			// The New session wizard is the shell's (sessions-quick-hub.js), opened in place.
			event.preventDefault();
			const proxy = doc.createElement( 'button' );
			proxy.setAttribute( 'data-cp-open-quick-session', '1' );
			proxy.hidden = true;
			doc.body.append( proxy );
			proxy.click();
			proxy.remove();
		}
	} );
}

/**
 * Takes the session view's behaviour.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} ws   The workspace (kit/workspace.js).
 * @param {Object} host Its pane host.
 * @param {Object} said { panels }: the panels the resource knows.
 */
export function bindSessionActions( ctx, ws, host, said ) {
	const doc = ctx.root.ownerDocument;
	const sheet = bindSheet( ctx );
	let workflow = null;
	const titles = {};
	said.panels.forEach( ( key ) => {
		titles[ key ] = ctx.t( 'panel_' + key );
	} );
	const panel = sidePanel( ctx, {
		body: doc.getElementById( 'cp-ws-main-body' ),
		host,
		titles,
		load: ( key, id, trigger ) =>
			ctx.ask( {
				id: 'panel',
				resource: 'sessions',
				op: 'panel',
				args: {
					id,
					panel: key,
					panel_arg:
						trigger.getAttribute( 'data-cp-panel-arg' ) || '',
				},
			} ),
		words: {
			loading: ctx.t( 'loading' ),
			network: ctx.t( 'error' ),
			openFullPage: ctx.t( 'open_full' ),
		},
		beforeOpen: () => {
			sheet.close();
			if ( workflow ) {
				workflow.close();
			}
		},
	} );
	workflow = bindWorkflowPanel( ctx, ws );
	bindClicks( ctx, ws, panel );
	bindBillAddons( ctx, ws );
	bindStatusPicker( ctx, ws );
	bindRemind( ctx, ws );
	bindReassign( ctx, ws );
	ctx.on( doc, 'keydown', ( event ) => {
		if ( 'Escape' !== event.key ) {
			return;
		}
		if ( panel.isOpen() ) {
			panel.close();
		} else {
			workflow.close();
		}
	} );
	ctx.on( doc, 'cp:ws-refresh', () => ws.refresh() );
	const named = ctx.params.cp_open_panel || '';
	if ( named && said.panels.includes( named ) ) {
		const trigger = doc.createElement( 'button' );
		trigger.setAttribute( 'data-cp-panel', named );
		panel.open( named, trigger );
		trigger.remove();
		const url = new URL( doc.defaultView.location.href );
		url.searchParams.delete( 'cp_open_panel' );
		ctx.replaceAddress( url.href, { follow: false } );
	}
}
