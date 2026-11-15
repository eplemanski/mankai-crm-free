/**
 * What the page's two scripted controls do, the jobs assets/js/system-health.js does on the PHP page: a
 * Test connection button asks the server to test one integration and shows OK or Fail with the reason
 * beside it, and Copy report puts the report on the clipboard (or selects it where the clipboard is
 * missing) and says "Copied!" for a moment. One click listener on the screen.
 */
import { h } from '../../shell/dom.js';
import { busy } from '../../kit/busy.js';
import { ActionIds } from '../../shell/api.js';
import { testOp } from './state.js';

/**
 * Shows a test's outcome in the button's result slot.
 *
 * @param {Element} slot    The result slot (`.cp-syshealth-test-result`).
 * @param {Object}  status  { text, pill }.
 * @param {string}  message The reason, or ''.
 */
function setResult( slot, status, message ) {
	slot.replaceChildren(
		h( 'span', { class: status.pill }, status.text ),
		message ? h( 'span', { class: 'description' }, message ) : null
	);
}

/**
 * Runs one connection test from its button.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {ActionIds}   ids    The presses' request ids.
 * @param {HTMLElement} button The Test connection button.
 * @param {Object}      fail   The Fail pill ({ text, pill }) for an answer that did not come.
 * @return {Promise<void>} Resolves when the result is shown.
 */
async function runTest( ctx, ids, button, fail ) {
	const which = button.getAttribute( 'data-cp-conn-test' );
	const slot = ctx.root.querySelector(
		'.cp-syshealth-test-result[data-for="' + which + '"]'
	);
	const idle = button.textContent;
	button.textContent = button.getAttribute( 'data-busy-label' );
	slot.replaceChildren();
	const answer = await busy( button, () =>
		ctx.ask( testOp( which, ids.of( which ) ) ).catch( () => null )
	);
	button.textContent = idle;
	if ( undefined === answer || null === answer ) {
		return; // The screen has gone, or a second click.
	}
	ids.settle( which, answer );
	if ( answer.ok ) {
		setResult( slot, answer.data.status, answer.data.message );
	} else {
		setResult( slot, fail, answer.error.message );
	}
}

/**
 * Copies the report.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {HTMLElement} button The Copy report button.
 */
async function copyReport( ctx, button ) {
	const area = ctx.root.querySelector( '#cp-syshealth-report' );
	const label = button.querySelector( '.cp-ap-context-command-bar__label' );
	const said = () => {
		const idle = label.textContent;
		label.textContent = button.getAttribute( 'data-copied-label' );
		ctx.timer( () => {
			label.textContent = idle;
		}, 1600 );
	};
	const select = () => {
		area.classList.add( 'is-copy-fallback' );
		area.removeAttribute( 'aria-hidden' );
		area.focus();
		area.select();
	};
	try {
		await area.ownerDocument.defaultView.navigator.clipboard.writeText(
			area.value
		);
	} catch {
		select();
	}
	said();
}

/**
 * Binds the controls.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} fail The Fail pill the screen shows for a test whose answer did not come.
 */
export function bindActions( ctx, fail ) {
	const ids = new ActionIds();
	ctx.on( ctx.root, 'click', ( event ) => {
		const target = event.target instanceof Element ? event.target : null;
		const test = target && target.closest( '.cp-syshealth-test-btn' );
		if ( test ) {
			runTest( ctx, ids, test, fail() );
			return;
		}
		const copy = target && target.closest( '#cp-syshealth-copy' );
		if ( copy ) {
			copyReport( ctx, copy );
		}
	} );
}
