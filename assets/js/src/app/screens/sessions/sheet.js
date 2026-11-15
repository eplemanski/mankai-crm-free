/**
 * The record's action sheet on narrow screens (`#cp-ap-action-sheet` in the server-made view), as cp-workspace.js
 * drives it on the PHP page: its open button shows it (focus to its panel), its close button, its backdrop, a row
 * and Escape hide it (focus back where it was). A row that opens a panel or the workflow panel closes it after the
 * click has gone on.
 */

/**
 * Binds the sheet.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { close() }.
 */
export function bindSheet( ctx ) {
	const doc = ctx.root.ownerDocument;
	const win = doc.defaultView;
	let back = null;
	const sheetOf = () => doc.getElementById( 'cp-ap-action-sheet' );
	const opener = () => doc.querySelector( '.cp-ws-action-sheet__open' );

	const close = () => {
		const sheet = sheetOf();
		if ( ! sheet || sheet.hasAttribute( 'hidden' ) ) {
			return;
		}
		sheet.classList.remove( 'is-open' );
		sheet.setAttribute( 'hidden', '' );
		sheet.setAttribute( 'aria-hidden', 'true' );
		if ( opener() ) {
			opener().setAttribute( 'aria-expanded', 'false' );
		}
		doc.body.style.overflow = '';
		if ( back && back.focus ) {
			back.focus();
		}
		back = null;
	};

	const open = () => {
		const sheet = sheetOf();
		if ( ! sheet ) {
			return;
		}
		back = doc.activeElement;
		sheet.removeAttribute( 'hidden' );
		sheet.setAttribute( 'aria-hidden', 'false' );
		if ( opener() ) {
			opener().setAttribute( 'aria-expanded', 'true' );
		}
		win.requestAnimationFrame( () => sheet.classList.add( 'is-open' ) );
		doc.body.style.overflow = 'hidden';
		const panel = doc.getElementById( 'cp-ap-action-sheet-panel' );
		if ( panel ) {
			panel.focus();
		}
	};

	ctx.on( ctx.root, 'click', ( event ) => {
		const target = event.target;
		if ( target.closest( '.cp-ws-action-sheet__open' ) ) {
			event.preventDefault();
			open();
			return;
		}
		const sheet = sheetOf();
		if ( ! sheet || sheet.hasAttribute( 'hidden' ) ) {
			return;
		}
		const body = sheet.querySelector( '.cp-ap-action-sheet__body' );
		const row = target.closest(
			'a.cp-ap-action-sheet__row, button.cp-ap-action-sheet__row'
		);
		if (
			target.closest(
				'.cp-ap-action-sheet__close, .cp-ap-action-sheet__backdrop'
			)
		) {
			close();
		} else if ( row && body && body.contains( row ) ) {
			const later =
				row.classList.contains( 'cp-sv-panel-trigger' ) ||
				row.hasAttribute( 'data-cp-wf-trigger' );
			if ( later ) {
				ctx.timer( close, 0 );
			} else {
				close();
			}
		}
	} );
	ctx.on(
		doc,
		'keydown',
		( event ) => {
			const sheet = sheetOf();
			if (
				'Escape' === event.key &&
				sheet &&
				! sheet.hasAttribute( 'hidden' )
			) {
				event.preventDefault();
				event.stopImmediatePropagation();
				close();
			}
		},
		true
	);
	return { close };
}
