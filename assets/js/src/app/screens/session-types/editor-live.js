/**
 * The Session type editor's live rules. The PHP page's script rewrites the hidden fields and the summary rows as the
 * person edits, and asks the server nothing while it does; the editor does the same, with the same code: the rules
 * are assets/js/session-type-editor-rules.js, the file the PHP page's script uses (the screen loads it as a reused
 * script, `session-type-rules`: one copy of each rule). The words and the money's symbol come from PHP (the `editor` answer's `rules`); the save recomputes
 * everything from the posted fields, so what the rows show while editing is display only.
 *
 * Wired as the page wires them: a choice or a keystroke anywhere in the form works the rows out again; the way to pay,
 * the deposit amount, a phase's amount and the whole-gallery price each first set the fields that follow them.
 */
const PAY = 'input[name="cp_st_deposit_ui"]';

/**
 * Starts the rules for the editor on show.
 *
 * @param {Object}          ctx   The screen's context.
 * @param {HTMLElement}     page  The editor's wrapper (the rows are in it).
 * @param {HTMLFormElement} form  The editor's form.
 * @param {Object}          words The answer's `rules` (strings, duration).
 * @return {Object} { rows(), phases(), settle() }.
 */
export function createLive( ctx, page, form, words ) {
	const rules = window.mankaiStEditorRules;
	const lengthOf = ( minutes ) =>
		window.mankaiDurationWords( minutes, words.duration );
	// The scheduling facts a module's fields give the rows (what the PHP page's script passes the same rules; null while no
	// module's script has set them).
	const rows = () =>
		rules.showFacts(
			page,
			words.strings,

			window.mankaiStEditorExt || null,
			lengthOf
		);
	const phases = () => rules.phasePrice( form );
	const pay = () => rules.syncPay( form );

	// The page's script sets these fields once when it opens.
	pay();
	form.querySelectorAll( PAY ).forEach( ( radio ) =>
		ctx.on( radio, 'change', pay )
	);
	ctx.on( form, 'input', ( event ) => {
		const target = event.target;
		if ( 'cp-st-ret-amt' === target.id ) {
			pay();
		} else if ( target.classList.contains( 'cp-ste-ms-amt' ) ) {
			phases();
		} else if ( 'cp-st-upsell-wg-price' === target.id ) {
			rules.wholeGalleryFollowsPrice( form );
		}
		rows();
	} );
	ctx.on( form, 'change', rows );
	// What a module's drawer script asks of the page when its rows change (the PHP page's script offers the same name).
	// eslint-disable-next-line no-restricted-syntax -- a module's drawer script, which runs as it is, calls this window name as it does on the PHP page.
	window.mankaiSteSyncPreview = rows;

	return {
		rows,
		phases,
		/**
		 * Sets the fields the page's script sets as the form is sent.
		 */
		settle: pay,
	};
}
