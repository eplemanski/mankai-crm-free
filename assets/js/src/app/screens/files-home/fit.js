/**
 * The two cards reach the bottom of the window (assets/js/files-home.js on the PHP page): each shows as many of
 * its rows as fit, and no part of one: fewer in a short window, more in a tall one, worked out again whenever the
 * window changes.
 */

/**
 * Shows the items that fit above a floor and hides the rest.
 *
 * @param {HTMLElement[]} items The rows.
 * @param {number}        floor The lowest a row may reach.
 * @return {number} How many are shown.
 */
function show( items, floor ) {
	items.forEach( ( item ) => {
		item.hidden = false;
		item.classList.remove( 'is-last' );
	} );
	const bottoms = items.map(
		( item ) => item.getBoundingClientRect().bottom
	);
	let shown = 0;
	items.forEach( ( item, i ) => {
		item.hidden = bottoms[ i ] > floor + 0.5;
		shown = item.hidden ? shown : i + 1;
	} );
	if ( shown ) {
		items[ shown - 1 ].classList.add( 'is-last' );
	}
	return shown;
}

/**
 * Fits the Recent files rows and the Folders card.
 *
 * @param {Element} root The page.
 */
function fit( root ) {
	const recent = root.querySelector( '[data-cp-files-fit="rows"]' );
	const areas = root.querySelector( '[data-cp-files-fit="areas"]' );
	const biggest = root.querySelector( '[data-cp-files-fit="biggest"]' );
	const label = root.querySelector( '[data-cp-files-fit="label"]' );
	const note = root.querySelector( '[data-cp-files-fit="note"]' );
	if ( recent ) {
		const card = recent.closest( '.cp-files-card' );
		show(
			Array.from( recent.children ),
			card.getBoundingClientRect().bottom - 1
		);
	}
	if ( areas ) {
		const card = areas.closest( '.cp-files-card' );
		const rows = Array.from( areas.children );
		let floor = card.getBoundingClientRect().bottom - 1;
		[ biggest, label, note ].forEach( ( part ) => {
			if ( part ) {
				part.hidden = false;
			}
		} );
		// The four folders come first; what is under them shows only when all four fit.
		const all = show( rows, floor ) === rows.length;
		if ( note ) {
			// The note keeps the bottom of the card when the folders leave it the room.
			note.hidden =
				! all ||
				areas.getBoundingClientRect().bottom + note.offsetHeight >
					floor;
			floor -= note.hidden ? 0 : note.offsetHeight;
		}
		const more =
			all && biggest ? show( Array.from( biggest.children ), floor ) : 0;
		[ biggest, label ].forEach( ( part ) => {
			if ( part ) {
				part.hidden = ! more;
			}
		} );
	}
}

/**
 * Fits the cards now and whenever the window or a card changes size.
 *
 * @param {Object}  ctx  The screen's context (on, timer, signal).
 * @param {Element} page The home's page element.
 * @return {Object} { refit(), stop() }.
 */
export function fitCards( ctx, page ) {
	const win = page.ownerDocument.defaultView;
	let queued = 0;
	const now = () => {
		queued = 0;
		fit( page );
	};
	const later = () => {
		if ( ! queued ) {
			queued = win.requestAnimationFrame( now );
		}
	};
	ctx.on( win, 'resize', later );
	ctx.on( win, 'load', later );
	if ( page.ownerDocument.fonts && page.ownerDocument.fonts.ready ) {
		page.ownerDocument.fonts.ready.then( later );
	}
	let watch = null;
	if ( 'ResizeObserver' in win ) {
		watch = new win.ResizeObserver( later );
		page.querySelectorAll( '.cp-files-home .cp-files-card' ).forEach(
			( card ) => watch.observe( card )
		);
	}
	now();
	return {
		refit: later,
		stop() {
			if ( watch ) {
				watch.disconnect();
			}
			win.cancelAnimationFrame( queued );
		},
	};
}
