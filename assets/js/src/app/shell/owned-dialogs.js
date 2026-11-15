/**
 * Dialogs a screen owns (CONTRACT section 5c, "Dialogs a screen owns"). A route whose page prints its own
 * copy of one of the shell's dialogs inside <main> (Expenses: New expense; Galleries: New gallery) lists
 * the root ids of the shell's copies in its frame's `owns`. While that screen is shown the shell's copy is
 * out of the document, held here with its place, so the page has one copy of each dialog and the copy is
 * the screen's; when another screen is shown it goes back where it was. The shell's copy keeps whatever
 * its own script bound to it.
 *
 * A page the browser draws prints every shell dialog (src/shell/shell-quick-create.php), so the router
 * takes them out before the first screen draws, as on an in-place arrival.
 */

/**
 * Makes the holder for one document.
 *
 * @param {Document} doc   The document.
 * @param {Element}  mount The screens' mount (<main>): a copy inside it is the screen's, never taken.
 * @return {Object} { apply( owns ), held() }.
 */
export function ownedDialogs( doc, mount ) {
	// id => { el, parent, next }, in the order taken out.
	const held = new Map();
	const outside = ( id ) =>
		[
			...doc.querySelectorAll(
				`[id="${ id.replace( /[^\w-]/g, '' ) }"]`
			),
		].find( ( el ) => ! mount.contains( el ) ) || null;
	return {
		/**
		 * Shows the shell for a screen that owns these dialogs: puts back the ones it does not own (the
		 * last taken out first, so each goes back before the sibling it had), then takes out the rest.
		 *
		 * @param {string[]} owns Root ids (frame.owns); empty or missing for none.
		 */
		apply( owns ) {
			const want = new Set( Array.isArray( owns ) ? owns : [] );
			[ ...held.keys() ].reverse().forEach( ( id ) => {
				if ( want.has( id ) ) {
					return;
				}
				const { el, parent, next } = held.get( id );
				held.delete( id );
				parent.insertBefore(
					el,
					next && next.parentNode === parent ? next : null
				);
			} );
			want.forEach( ( id ) => {
				const el = held.has( id ) ? null : outside( id );
				if ( el ) {
					held.set( id, {
						el,
						parent: el.parentNode,
						next: el.nextSibling,
					} );
					el.remove();
				}
			} );
		},
		/**
		 * The ids held out of the document now.
		 *
		 * @return {string[]} Ids.
		 */
		held: () => [ ...held.keys() ],
	};
}
