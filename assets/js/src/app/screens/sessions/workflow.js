/**
 * The Run custom workflow panel (`#cp-sv-wf-panel` in the server-made panel root), as cp-workspace.js drives it on
 * the PHP page: Actions > Run custom workflow ([data-cp-wf-trigger]) opens it with the picker cleared, its Run
 * button runs the chosen workflow on the session through the resource's `workflow` write and lists each step's
 * label with a tick or a cross (as text), then becomes Done; its close button and Escape close it. The picker's
 * search is workflows-run-picker.js, loaded with the panel root.
 */
import { replaceKids } from '../../shell/dom.js';
import { toast } from '../../kit/feedback.js';
import { runOnSession } from './write.js';

/**
 * The panel's elements.
 *
 * @param {Document} doc The page.
 * @return {Object} { panel, backdrop, result, apply, select }.
 */
function parts( doc ) {
	return {
		panel: doc.getElementById( 'cp-sv-wf-panel' ),
		backdrop: doc.getElementById( 'cp-sv-wf-backdrop' ),
		result: doc.getElementById( 'cp-sv-wf-result' ),
		apply: doc.getElementById( 'cp-sv-wf-modal-apply' ),
		select: doc.getElementById( 'cp-sv-wf-select' ),
	};
}

/**
 * Shows the panel's result line.
 *
 * @param {?Element} el    The line.
 * @param {string}   state hidden | ok | err.
 * @param {Array}    kids  What it says.
 */
function say( el, state, kids ) {
	if ( ! el ) {
		return;
	}
	el.className = 'cp-wf-panel__result cp-wf-panel__result--' + state;
	replaceKids( el, kids );
}

/**
 * Runs the chosen workflow on the open session and shows how it went.
 *
 * @param {Object}  ctx   The screen's context.
 * @param {Object}  ws    The workspace.
 * @param {Element} apply The Run button.
 * @param {string}  id    The chosen workflow ('' for none).
 * @return {Promise<boolean>} Whether it ran (the button is then Done).
 */
async function runWorkflow( ctx, ws, apply, id ) {
	const doc = ctx.root.ownerDocument;
	const p = parts( doc );
	if ( ! id ) {
		say( p.result, 'err', [ ctx.t( 'wf_pick' ) ] );
		return false;
	}
	apply.textContent = ctx.t( 'wf_running' );
	say( p.result, 'hidden', [] );
	const answer = await runOnSession(
		ctx,
		ws,
		'workflow',
		{ workflow: id },
		apply
	);
	apply.disabled = false;
	if ( ! answer || ! answer.ok ) {
		apply.textContent = ctx.t( 'wf_apply' );
		say( p.result, 'err', [
			( answer && answer.error.message ) || ctx.t( 'wf_failed' ),
		] );
		return false;
	}
	toast( {
		variant: 'success',
		title: ctx.t( 'wf_done' ),
		message: ctx.t( 'wf_applied' ),
	} );
	const lines = [ ctx.t( 'wf_applied' ) ];
	answer.data.results.forEach( ( step ) => {
		lines.push(
			doc.createElement( 'br' ),
			( step.success ? '✓' : '✗' ) + ' ' + step.label
		);
	} );
	say( p.result, 'ok', lines );
	apply.textContent = ctx.t( 'wf_done' );
	return true;
}

/**
 * Binds the panel.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} ws  The workspace.
 * @return {Object} { close() }.
 */
export function bindWorkflowPanel( ctx, ws ) {
	const doc = ctx.root.ownerDocument;
	let done = false;

	const reset = () => {
		const p = parts( doc );
		if ( p.select ) {
			p.select.value = '';
		}
		if ( ! p.panel ) {
			return;
		}
		p.panel
			.querySelectorAll(
				'.cp-sv-q-attach-opt__input, .cp-wf-panel__radio'
			)
			.forEach( ( radio ) => ( radio.checked = false ) );
		const search = p.panel.querySelector( '.cp-sv-q-attach-search' );
		if ( search ) {
			search.value = '';
			search.dispatchEvent( new doc.defaultView.Event( 'input' ) );
		}
	};

	const show = ( open ) => {
		const p = parts( doc );
		[
			[ p.panel, 'is-open' ],
			[ p.backdrop, 'is-visible' ],
		].forEach( ( [ el, cls ] ) => {
			if ( el ) {
				el.classList.toggle( cls, open );
				el.setAttribute( 'aria-hidden', open ? 'false' : 'true' );
			}
		} );
	};

	const close = () => {
		show( false );
		say( parts( doc ).result, 'hidden', [] );
		reset();
		done = false;
	};

	const chosen = () => {
		const p = parts( doc );
		const checked =
			p.panel &&
			p.panel.querySelector(
				'.cp-sv-q-attach-opt__input:checked, .cp-wf-panel__radio:checked'
			);
		return (
			( p.select && p.select.value ) || ( checked ? checked.value : '' )
		);
	};

	const run = ( apply ) =>
		runWorkflow( ctx, ws, apply, chosen() ).then( ( ok ) => {
			done = ok;
		} );

	ctx.on( ctx.root, 'click', ( event ) => {
		const target = event.target;
		if ( target.closest( '[data-cp-wf-trigger]' ) ) {
			event.preventDefault();
			const p = parts( doc );
			reset();
			say( p.result, 'hidden', [] );
			if ( p.apply ) {
				p.apply.disabled = false;
				p.apply.textContent = ctx.t( 'wf_apply' );
			}
			done = false;
			show( true );
		} else if ( target.closest( '#cp-sv-wf-modal-close' ) ) {
			close();
		} else if ( target.closest( '#cp-sv-wf-modal-apply' ) ) {
			event.preventDefault();
			if ( done ) {
				close();
			} else {
				run( target.closest( '#cp-sv-wf-modal-apply' ) );
			}
		}
	} );
	return { close };
}
