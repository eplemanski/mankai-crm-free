/**
 * The Forms hub's search and its copy buttons, both done in the browser as the page's own script
 * (assets/js/forms-hub.js) does them: typing filters the cards by the words each carries (data-fb-search),
 * opens the inactive group when a match is inside it, and shows "No forms match your search" with a button
 * that clears it; a copy button puts its text on the clipboard and says so for a moment.
 */

/** How long a copy button says it copied. */
const COPIED_MS = 1400;

/**
 * Binds the search once: the bar's field filters the cards in `surface`, whatever is drawn in it now, and the
 * Clear search button (drawn with the cards) is heard through the surface.
 *
 * @param {Object}      ctx     The screen's context (on()).
 * @param {HTMLElement} surface The records surface, which stays while the cards in it are drawn again.
 * @param {Element}     form    The bar's search form.
 * @return {Function} () => void: filters the cards by what the field holds now.
 */
export function bindSearch( ctx, surface, form ) {
	const input = form.querySelector( 'input[type="search"]' );
	const sync = () => {
		const empty = surface.querySelector( '#cp-fb-hub-empty-search' );
		const group = surface.querySelector( '#cp-fb-hub-inactive' );
		const cards = [
			...surface.querySelectorAll( '#cp-fb-hub-list .cp-fb-card' ),
		];
		const words = input.value.toLowerCase().trim();
		let shown = 0;
		let inGroup = false;
		cards.forEach( ( card ) => {
			const text = card.getAttribute( 'data-fb-search' ) || '';
			const on = ! words || text.indexOf( words ) >= 0;
			card.style.display = on ? '' : 'none';
			if ( on ) {
				shown++;
				inGroup = inGroup || Boolean( group && group.contains( card ) );
			}
		} );
		if ( group && words && inGroup ) {
			group.open = true;
		}
		if ( empty ) {
			empty.hidden = shown > 0 || ! words;
		}
	};
	ctx.on( form, 'submit', ( event ) => event.preventDefault() );
	ctx.on( input, 'input', sync );
	ctx.on( surface, 'click', ( event ) => {
		if ( event.target.closest( '#cp-fb-hub-clear-search' ) ) {
			input.value = '';
			sync();
			input.focus();
		}
	} );
	return sync;
}

/**
 * Puts text on the clipboard the old way, for a page the clipboard is closed to (an address without https).
 *
 * @param {Document} doc  The document.
 * @param {string}   text What to copy.
 */
function copyOldWay( doc, text ) {
	const area = doc.createElement( 'textarea' );
	area.value = text;
	area.style.position = 'fixed';
	area.style.left = '-9999px';
	doc.body.appendChild( area );
	area.select();
	try {
		doc.execCommand( 'copy' );
	} catch {
		// Nothing to do: the button still says it copied, as it always has.
	}
	area.remove();
}

/**
 * A copy button's click: copy its text and show "Copied!" in it for a moment.
 *
 * @param {Object}      ctx    The screen's context (timer()).
 * @param {HTMLElement} button The button.
 * @param {string}      copied What it says when done.
 */
export function copyFrom( ctx, button, copied ) {
	const text = button.getAttribute( 'data-copy' );
	if ( ! text ) {
		return;
	}
	const label = button.querySelector( '.cp-fb-copy-chip__text' );
	const was = ( label || button ).textContent;
	const paint = ( words ) => {
		( label || button ).textContent = words;
		button.classList.toggle( 'is-copied', words === copied );
	};
	const done = () => {
		paint( copied );
		ctx.timer( () => paint( was ), COPIED_MS );
	};
	const clip = window.navigator.clipboard;
	if ( clip && clip.writeText ) {
		clip.writeText( text ).then( done, () => {
			copyOldWay( button.ownerDocument, text );
			done();
		} );
	} else {
		copyOldWay( button.ownerDocument, text );
		done();
	}
}
