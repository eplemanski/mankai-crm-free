/**
 * Session types (route `session-types`): the list of what a studio sells, and, with `cp_edit_st` in the address, the
 * editor of one type (or a new one). Both are drawn from the resource `session-types` (src/app/resources/); this file
 * only decides which of the two is on show and swaps them when the address changes from one to the other, in place
 * (Edit on a row, Close, Back and Forward). The list is list.js, the editor is editor.js.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { startList } from './list.js';
import { startEditor } from './editor.js';

/**
 * Whether an address is the editor's.
 *
 * @param {Object} params The address's query.
 * @return {boolean} True when it has cp_edit_st.
 */
function isEditor( params ) {
	return '' !== String( params.cp_edit_st || '' );
}

/**
 * A page load starts at the top, whichever element scrolls (the window, or the content column on a phone).
 *
 * @param {Element} root The screen's root.
 */
function scrollToTop( root ) {
	for ( let el = root; el; el = el.parentElement ) {
		el.scrollTop = 0;
	}
	if ( root.ownerDocument.scrollingElement ) {
		root.ownerDocument.scrollingElement.scrollTop = 0;
	}
}

/**
 * A part of the screen (the list or the editor) with listeners and timers of its own: the screen stays while it swaps its
 * parts in place, so what a part adds to the document and the window is let go when the part stops, not when the screen does.
 *
 * @param {Function} startPart startList or startEditor.
 * @param {Object}   ctx       The screen's context (with the params and results the part starts from).
 * @return {Object} { part, release() }.
 */
function startOwned( startPart, ctx ) {
	const owned = new window.AbortController();
	const repeating = [];
	const own = Object.assign( {}, ctx, {
		on: ( target, type, handler, options ) =>
			ctx.on( target, type, handler, {
				...( 'object' === typeof options
					? options
					: { capture: Boolean( options ) } ),
				signal: owned.signal,
			} ),
		timer: ( run, ms, repeat ) => {
			const id = ctx.timer( run, ms, repeat );
			if ( repeat ) {
				repeating.push( id );
			}
			return id;
		},
	} );
	return {
		part: startPart( own ),
		release() {
			owned.abort();
			repeating.forEach( ( id ) => window.clearInterval( id ) );
		},
	};
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params, meta ), refresh() }.
 */
export function start( ctx ) {
	let editing = isEditor( ctx.params );
	let held = startOwned( editing ? startEditor : startList, ctx );

	return {
		stop() {
			held.part.stop();
			held.release();
		},
		update( next, meta ) {
			if ( isEditor( next ) === editing ) {
				const drawn = held.part.update( next );
				// The type saved, or another of the list's pages: a page load starts at the top (Back puts the spot back after this).
				return 'pop' === ( meta && meta.how )
					? drawn
					: Promise.resolve( drawn ).then( () =>
							scrollToTop( ctx.root )
						);
			}
			// The other page: the one on show goes, and the other starts from what the address says now, not from
			// the results printed with the page load (they were for the page the load was).
			held.part.stop();
			held.release();
			editing = ! editing;
			held = startOwned(
				editing ? startEditor : startList,
				Object.assign( {}, ctx, { params: next, first: null } )
			);
		},
		refresh: () => held.part.refresh(),
	};
}
