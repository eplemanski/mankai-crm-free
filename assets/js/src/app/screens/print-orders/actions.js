/**
 * The print order view's actions on a browser-drawn print orders screen, from the controls the
 * server-made view and its side panels carry: the stage picker, the next step and Cancel order
 * ([data-cp-ws-porder-stage]), the rush, problem and archive flags ([data-cp-ws-porder-flag]), a side
 * panel's form (tracking, shipping address, problem note: form[data-cp-porder-panel]) and the notes
 * panel's Save (.cp-inline-notes-save). The same questions and messages as cp-workspace.js and
 * print-order-panels.js, which never act on this screen; each then runs the resource's write
 * (src/app/resources/print-orders.php), which answers with the list and the view as they now are in the
 * same request (kit/workspace.js write()).
 */
import { confirm, prompt, toast } from '../../kit/feedback.js';

/**
 * Runs a write and says how it went, as the PHP page's toasts do.
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} ws      The workspace.
 * @param {string} name    The write.
 * @param {Object} args    Its arguments (id and its own).
 * @param {Object} options { control, success: ( answer ) => toast spec, error: the failure's title }.
 * @return {Promise<Object|null|undefined>} The write's answer.
 */
async function run( ctx, ws, name, args, options ) {
	const record = ws.record();
	const answer = await ws.write(
		name,
		Object.assign(
			{ version: record.id === args.id ? record.version : '' },
			args
		),
		{ control: options.control }
	);
	if ( ! answer ) {
		return answer;
	}
	if ( answer.ok ) {
		toast( options.success( answer ) );
	} else {
		toast( {
			variant: 'error',
			title: options.error || ctx.t( 'error' ),
			message: answer.error.message,
		} );
	}
	return answer;
}

/**
 * The order a control belongs to.
 *
 * @param {Element} el The control.
 * @return {number} The order's ID (0 for none).
 */
const orderOf = ( el ) =>
	parseInt( el.getAttribute( 'data-cp-porder' ) || '0', 10 ) || 0;

/**
 * A stage control: the picker's options, the next step's button and Cancel order (with its question).
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  ws     The workspace.
 * @param {Element} button The control.
 */
async function stage( ctx, ws, button ) {
	const t = ctx.t;
	const id = orderOf( button );
	const next = button.getAttribute( 'data-cp-ws-porder-stage' ) || '';
	if ( ! id || ! next ) {
		return;
	}
	if ( 'true' === button.getAttribute( 'aria-selected' ) ) {
		const picker = button.closest( 'details' );
		if ( picker ) {
			picker.open = false;
		}
		return;
	}
	if (
		'cancelled' === next &&
		! ( await confirm( {
			title: t( 'cancel_title' ),
			message: t( 'cancel_message' ),
			confirmLabel: t( 'cancel_ok' ),
			cancelLabel: t( 'keep' ),
			danger: true,
		} ) )
	) {
		return;
	}
	await run(
		ctx,
		ws,
		'set_status',
		{ id, status: next },
		{
			control: button,
			success: ( answer ) => ( {
				variant: 'cancelled' === next ? 'destructive' : 'success',
				title: t( 'done' ),
				message: answer.data.message || t( 'saved' ),
			} ),
		}
	);
}

/**
 * A flag control: rush, problem and archived on or off; turning the problem flag on asks for a note.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  ws     The workspace.
 * @param {Element} button The control.
 */
async function flag( ctx, ws, button ) {
	const t = ctx.t;
	const id = orderOf( button );
	const key = button.getAttribute( 'data-cp-ws-porder-flag' ) || '';
	const value = '1' === button.getAttribute( 'data-cp-flag-value' );
	if ( ! id || ! key ) {
		return;
	}
	let note = '';
	if ( 'problem' === key && value ) {
		note = await prompt( {
			title: t( 'problem_title' ),
			message: t( 'problem_text' ),
			placeholder: t( 'problem_hint' ),
			confirmLabel: t( 'problem_ok' ),
			cancelLabel: t( 'cancel' ),
		} );
		if ( null === note ) {
			return;
		}
	}
	await run(
		ctx,
		ws,
		'set_flag',
		{ id, flag: key, value, note },
		{
			control: button,
			success: () => ( {
				variant: 'success',
				title: t( 'done' ),
				message: t( 'saved' ),
			} ),
		}
	);
}

/**
 * A side panel's form (tracking, shipping address, problem note): its fields, saved by the panel's own
 * save function; the panel closes when the view is drawn again, as the PHP page's reload closes it.
 *
 * @param {Object}          ctx  The screen's context.
 * @param {Object}          ws   The workspace.
 * @param {HTMLFormElement} form The form.
 */
async function savePanel( ctx, ws, form ) {
	const t = ctx.t;
	const args = {
		id: parseInt( form.elements.cp_porder_id?.value || '0', 10 ) || 0,
		panel: form.getAttribute( 'data-cp-porder-panel' ) || '',
	};
	[ ...form.elements ].forEach( ( field ) => {
		if (
			/^cp_pof_/.test( field.name || '' ) &&
			'cp_pof_panel' !== field.name
		) {
			args[ field.name ] = field.value;
		}
	} );
	if ( ! args.id ) {
		return;
	}
	await run( ctx, ws, 'save_panel', args, {
		control: form.querySelector( 'button[type=submit]' ),
		error: t( 'panel_error' ),
		success: ( answer ) => ( {
			variant: 'success',
			title: t( 'panel_saved' ),
			message: answer.data.message,
		} ),
	} );
}

/**
 * The notes panel's Save: the text, saved by the notes' own save function.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  ws     The workspace.
 * @param {Element} button The Save button.
 */
async function saveNotes( ctx, ws, button ) {
	const t = ctx.t;
	const root = button.closest( '[data-cp-notes-root]' );
	const field = root ? root.querySelector( '.cp-inline-notes-field' ) : null;
	if ( ! field ) {
		return;
	}
	await run(
		ctx,
		ws,
		'save_notes',
		{
			id:
				parseInt(
					root.getAttribute( 'data-cp-notes-entity-id' ) || '0',
					10
				) || 0,
			notes: field.value,
		},
		{
			control: button,
			success: () => ( {
				variant: 'success',
				title: t( 'saved' ),
				message: '',
			} ),
		}
	);
}

/**
 * Takes the view's and its side panels' controls.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} ws   The workspace (kit/workspace.js).
 * @param {Object} host Its pane host.
 */
export function bindPrintOrderActions( ctx, ws, host ) {
	host.onAction( '[data-cp-ws-porder-stage]', ( button ) =>
		stage( ctx, ws, button )
	);
	host.onAction( '[data-cp-ws-porder-flag]', ( button ) =>
		flag( ctx, ws, button )
	);
	const doc = ctx.root.ownerDocument;
	const inPanel = ( el ) => Boolean( el.closest( '#cp-sv-side-panel' ) );
	ctx.on( doc, 'submit', ( event ) => {
		const form = event.target;
		if (
			form.matches &&
			form.matches( 'form[data-cp-porder-panel]' ) &&
			inPanel( form )
		) {
			event.preventDefault();
			savePanel( ctx, ws, form );
		}
	} );
	ctx.on( doc, 'click', ( event ) => {
		const button = event.target.closest
			? event.target.closest( '.cp-inline-notes-save' )
			: null;
		if ( button && inPanel( button ) ) {
			event.preventDefault();
			saveNotes( ctx, ws, button );
		}
	} );
}
