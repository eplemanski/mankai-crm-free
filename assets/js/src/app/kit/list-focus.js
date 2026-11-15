/**
 * Where focus goes when the list is drawn again in place, as today's in-place list does it
 * (live-list.js, focusSpot() and refocus()): back on the same column filter's button, else on an
 * element of the same kind with the same words, else on the list's first link, button or field.
 * Focus outside the list (the search box) is left where it is.
 */

/**
 * Notes where focus is inside the list.
 *
 * @param {Element} surface The list's region.
 * @return {Object|null} How to find the control again, or null when focus is not in the list.
 */
export function focusSpot( surface ) {
	const el = surface.ownerDocument.activeElement;
	if ( ! el || ! surface.contains( el ) ) {
		return null;
	}
	const column = el.closest( '.cp-col-filter' );
	const button = column
		? column.querySelector( '.cp-col-filter__btn' )
		: null;
	return {
		panel: button ? button.getAttribute( 'aria-controls' ) : '',
		text: ( el.textContent || '' ).trim(),
		tag: el.tagName,
	};
}

/**
 * Puts focus back after a redraw.
 *
 * @param {Element}     surface The list's region.
 * @param {Object|null} spot    From focusSpot().
 */
export function refocus( surface, spot ) {
	if ( ! spot ) {
		return;
	}
	let target = spot.panel
		? surface.querySelector( `button[aria-controls="${ spot.panel }"]` )
		: null;
	if ( ! target ) {
		target = [ ...surface.querySelectorAll( spot.tag ) ].find(
			( el ) => ( el.textContent || '' ).trim() === spot.text
		);
	}
	if ( ! target ) {
		target = surface.querySelector( 'a[href], button, input' );
	}
	if ( target ) {
		target.focus();
	}
}
