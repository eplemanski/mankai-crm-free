/**
 * The editors' live preview: the sheet PHP renders for the unsaved fields, asked for 300 ms after the last change
 * (assets/js/invoice-editor.js, quote-editor.js: schedulePreview(), requestPreview()), with "Updating…" in the
 * preview bar while it is asked and a failure line that keeps the form. Only the latest answer is drawn. Every
 * figure on the sheet is PHP's: the browser adds nothing up. The sheet is fitted to its pane by the reused
 * invoice-sheet-frame.js (window.mankaiInvoiceSheetFrame), as on the PHP page.
 */
import { sheetDocument } from '../../kit/pane-host.js';

/** The codes whose message is the editor's own words; any other failure shows the preview's failure line. */
const OWN_WORDS = [ 'invalid', 'forbidden', 'not_found' ];

/**
 * Makes the preview.
 *
 * @param {Object}   ctx          The screen's context.
 * @param {Object}   parts        editorFrame()'s preview parts: { state, stage, paper, frame }.
 * @param {Object}   spec
 * @param {boolean}  spec.locked  A locked editor never asks (its sheet is the saved one).
 * @param {Function} spec.ask     () => Promise of the `preview` answer.
 * @param {Object}   spec.words   { updating, preview_failed }.
 * @param {Object}   spec.fitVars { scaleVar, heightVar }.
 * @return {Object} { schedule, fit, measure, setState }.
 */
export function createPreview( ctx, parts, spec ) {
	const { state, frame } = parts;
	const options = Object.assign(
		{ paper: parts.paper, stage: parts.stage },
		spec.fitVars
	);
	let latest = 0;
	let waiting = 0;

	function setState( text, isError ) {
		state.textContent = text || '';
		state.classList.toggle( 'is-error', Boolean( isError ) );
	}
	function fit() {
		if ( window.mankaiInvoiceSheetFrame ) {
			window.mankaiInvoiceSheetFrame.fit( frame, options );
		}
	}
	// A hidden preview (another tab on a phone) keeps its last height until it shows.
	function measure() {
		if ( window.mankaiInvoiceSheetFrame ) {
			window.mankaiInvoiceSheetFrame.measure( frame, options );
		}
	}

	async function request() {
		const seq = ++latest;
		let answer = null;
		try {
			answer = await spec.ask();
		} catch {
			answer = null;
		}
		if ( seq !== latest || ctx.signal.aborted ) {
			return;
		}
		if ( ! answer || ! answer.ok ) {
			const own =
				answer &&
				answer.error &&
				OWN_WORDS.includes( answer.error.code );
			setState(
				own ? answer.error.message : spec.words.preview_failed,
				true
			);
			return;
		}
		sheetDocument( frame, answer.data.html );
		setState( '' );
	}

	/** Asks again 300 ms after the last call; an earlier wait gives way to the later one. */
	function schedule() {
		if ( spec.locked ) {
			return;
		}
		const mine = ++waiting;
		setState( spec.words.updating );
		ctx.timer( () => {
			if ( mine === waiting ) {
				request();
			}
		}, 300 );
	}

	if ( window.ResizeObserver ) {
		const watch = new window.ResizeObserver( fit );
		watch.observe( parts.stage );
		ctx.signal.addEventListener( 'abort', () => watch.disconnect() );
	} else {
		ctx.on( window, 'resize', fit );
	}
	frame.addEventListener( 'load', measure );
	return { schedule, fit, measure, setState };
}
