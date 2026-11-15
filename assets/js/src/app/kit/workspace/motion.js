/**
 * What the workspace does as the window and the keys move (cp-workspace.js, which never loads on a
 * browser-drawn route): list and record stacked below 1025 px, the view tabs' strip that scrolls and drags
 * sideways with its edge marks, and Up, Down, Home and End through the rows. Every listener goes through
 * ctx.on(), so it ends with the screen.
 */

/**
 * Below 1025 px the list and the record stack; with a record open the record shows.
 *
 * @param {Window}  win  The window.
 * @param {Element} root `#cp-ws`.
 * @param {boolean} open A record is open.
 */
export function syncStacked( win, root, open ) {
	const stacked =
		Boolean( win.matchMedia ) &&
		win.matchMedia( '(max-width: 1024px)' ).matches;
	root.classList.toggle( 'cp-ws--stacked', stacked );
	root.classList.toggle( 'cp-ws--detail-open', stacked && open );
}

/**
 * The view tabs' strip: its edge marks (is-at-start, is-at-end), dragging it with a mouse, the wheel
 * scrolling it sideways, and bringing the lit tab into view.
 *
 * @param {Object}  ctx   The screen's context.
 * @param {Element} root  `#cp-ws`.
 * @param {Element} strip `ul.cp-ws-rail__buckets`.
 * @param {Element} wrap  `div.cp-ws-rail__buckets-wrap`.
 * @return {Function} Brings the lit tab into view (after a filter changes).
 */
export function bindStrip( ctx, root, strip, wrap ) {
	const win = root.ownerDocument.defaultView;
	const drag = { on: false, moved: false, x: 0, left: 0 };
	const sync = () => {
		const max = strip.scrollWidth - strip.clientWidth;
		const left = strip.scrollLeft;
		const none = max <= 1;
		wrap.classList.toggle( 'is-at-start', none || left <= 1 );
		wrap.classList.toggle( 'is-at-end', none || left >= max - 1 );
	};
	const end = () => {
		if ( ! drag.on ) {
			return;
		}
		drag.on = false;
		strip.classList.remove( 'is-dragging' );
		sync();
		if ( drag.moved ) {
			// The click that ends a drag is not a tab press.
			root.setAttribute( 'data-cp-ws-slider-dragged', '1' );
			ctx.timer(
				() => root.removeAttribute( 'data-cp-ws-slider-dragged' ),
				0
			);
		}
	};
	ctx.on( strip, 'pointerdown', ( event ) => {
		if ( 'touch' === event.pointerType || 0 !== event.button ) {
			return;
		}
		Object.assign( drag, {
			on: true,
			moved: false,
			x: event.clientX,
			left: strip.scrollLeft,
		} );
	} );
	ctx.on( strip, 'pointermove', ( event ) => {
		if ( ! drag.on ) {
			return;
		}
		const dx = event.clientX - drag.x;
		if ( ! drag.moved && Math.abs( dx ) > 5 ) {
			drag.moved = true;
			strip.classList.add( 'is-dragging' );
			try {
				strip.setPointerCapture( event.pointerId );
			} catch {}
		}
		if ( drag.moved ) {
			strip.scrollLeft = drag.left - dx;
		}
	} );
	[ 'pointerup', 'pointercancel', 'lostpointercapture' ].forEach( ( type ) =>
		ctx.on( strip, type, end )
	);
	ctx.on( strip, 'scroll', sync, { passive: true } );
	ctx.on(
		strip,
		'wheel',
		( event ) => {
			if (
				strip.scrollWidth <= strip.clientWidth + 1 ||
				Math.abs( event.deltaY ) <= Math.abs( event.deltaX )
			) {
				return;
			}
			strip.scrollLeft += event.deltaY;
			event.preventDefault();
		},
		{ passive: false }
	);
	ctx.on( win, 'resize', sync );
	return () => {
		const lit = strip.querySelector( '.cp-ws-rail__bucket.is-active' );
		if ( lit ) {
			const box = strip.getBoundingClientRect();
			const pill = lit.getBoundingClientRect();
			const left =
				strip.scrollLeft +
				( pill.left + pill.width / 2 ) -
				( box.left + box.width / 2 );
			const still =
				win.matchMedia &&
				win.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
			if ( still || 'function' !== typeof strip.scrollTo ) {
				strip.scrollLeft = left;
			} else {
				strip.scrollTo( { left, behavior: 'smooth' } );
			}
		}
		win.requestAnimationFrame( sync );
	};
}

/**
 * Up, Down, Home and End move between the rows while focus is in the list.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Element}  list `section#cp-ws-list`.
 * @param {Function} rows () => the row elements.
 */
export function bindRowKeys( ctx, list, rows ) {
	const doc = list.ownerDocument;
	ctx.on( doc, 'keydown', ( event ) => {
		const target = event.target;
		if (
			! target.closest ||
			! (
				target.closest( '#cp-ws-list' ) ||
				target.classList.contains( 'cp-ws-row' )
			)
		) {
			return;
		}
		const all = rows();
		if ( ! all.length ) {
			return;
		}
		let at = all.indexOf( doc.activeElement );
		if ( -1 === at ) {
			at = all.findIndex( ( row ) =>
				row.classList.contains( 'is-active' )
			);
		}
		const moves = {
			ArrowDown: () =>
				all[ Math.min( all.length - 1, at + 1 ) ] || all[ 0 ],
			ArrowUp: () => all[ Math.max( 0, at - 1 ) ] || all[ 0 ],
			Home: () => all[ 0 ],
			End: () => all[ all.length - 1 ],
		};
		if ( ! moves[ event.key ] ) {
			return;
		}
		event.preventDefault();
		moves[ event.key ]().focus();
	} );
}
