/**
 * Keeps focus where it was across a redraw of part of a list, as the PHP list that loads in place does
 * (live-list.js refocuses the column filter's button it came from): a header filter's button by the panel
 * it opens, else the control with the same text, else the part's first control.
 */

/**
 * Runs a redraw of a part and puts focus back.
 *
 * @param {HTMLElement} part   The part being redrawn (it stays in the page).
 * @param {Function}    redraw Draws it again.
 */
export function keepFocus( part, redraw ) {
	const el = part.ownerDocument.activeElement;
	const inside = el && part.contains( el ) ? el : null;
	const column = inside ? inside.closest( '.cp-col-filter' ) : null;
	const panel = column
		? column
				.querySelector( '.cp-col-filter__btn' )
				.getAttribute( 'aria-controls' )
		: '';
	const text = inside ? ( inside.textContent || '' ).trim() : '';
	const tag = inside ? inside.tagName : '';
	redraw();
	if ( ! inside || part.contains( part.ownerDocument.activeElement ) ) {
		return;
	}
	const target =
		( panel &&
			part.querySelector( `button[aria-controls="${ panel }"]` ) ) ||
		[ ...part.querySelectorAll( tag ) ].find(
			( found ) => ( found.textContent || '' ).trim() === text
		) ||
		part.querySelector( 'a[href], button, input' );
	if ( target ) {
		target.focus();
	}
}
