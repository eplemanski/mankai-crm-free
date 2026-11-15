/**
 * The walk-through page's motion, as assets/js/deck.js gives it to the PHP page (which never runs on an app
 * route): each slide fades up when 12% of it is in view, its bars grow and its numbers count up to the figure PHP
 * wrote; the range switch's dark thumb slides to the range picked; a failed range says so for four seconds.
 * Nothing moves when the person asks for reduced motion.
 *
 * The count-up is motion, not a figure: while it runs the number is the browser's own formatting of a share of
 * the target, and it always ends on the text PHP sent.
 */

/**
 * A formatter for the count-up's frames.
 *
 * @param {Object}  env      { locale }.
 * @param {Element} el       The counting element.
 * @param {number}  decimals Digits after the point, as the target is written.
 * @return {Intl.NumberFormat} The formatter.
 */
function formatter( env, el, decimals ) {
	const currency = el.getAttribute( 'data-count-currency' );
	const options = {
		minimumFractionDigits: decimals,
		maximumFractionDigits: decimals,
	};
	if ( currency ) {
		options.style = 'currency';
		options.currency = currency;
	}
	try {
		return new Intl.NumberFormat( env.locale, options );
	} catch {
		return new Intl.NumberFormat( env.locale );
	}
}

/**
 * Counts a number up from zero over 0.9 s, ending on the text it had.
 *
 * @param {Object}  env { win, reduce, locale, gone() }.
 * @param {Element} el  An element with data-count.
 */
function countUp( env, el ) {
	const raw = el.getAttribute( 'data-count' ) || '';
	const target = parseFloat( raw );
	if ( env.reduce || ! isFinite( target ) || target <= 0 ) {
		return;
	}
	const format = formatter( env, el, ( raw.split( '.' )[ 1 ] || '' ).length );
	const done = el.textContent;
	const start = env.win.performance.now();
	const tick = ( now ) => {
		const t = Math.min( 1, ( now - start ) / 900 );
		const going = t < 1 && ! env.gone();
		// The tween's frames are motion; the last frame is PHP's own text.
		el.textContent = going
			? format.format( target * ( 1 - Math.pow( 1 - t, 3 ) ) )
			: done;
		if ( going ) {
			env.win.requestAnimationFrame( tick );
		}
	};
	el.textContent = format.format( 0 );
	env.win.requestAnimationFrame( tick );
}

/**
 * Staggers the entrance of a slide's pieces.
 *
 * @param {Element} slide    The slide.
 * @param {string}  selector Its pieces.
 * @param {number}  step     Milliseconds between two.
 * @param {number}  most     The longest wait.
 */
function stagger( slide, selector, step, most ) {
	slide.querySelectorAll( selector ).forEach( ( el, i ) => {
		el.style.transitionDelay = Math.min( i * step, most ) + 'ms';
	} );
}

/**
 * A slide comes in: its pieces staggered, then shown, then its numbers counted.
 *
 * @param {Object}  env   See countUp().
 * @param {Element} slide The slide.
 */
function show( env, slide ) {
	stagger( slide, '.cp-deck-chart__col', 16, 480 );
	stagger( slide, '.cp-deck-track__fill', 70, 420 );
	stagger( slide, '.cp-deck-flow__step, .cp-deck-flow__arrow', 70, 560 );
	slide.querySelectorAll( '.cp-deck-bar' ).forEach( ( bar ) => {
		bar.style.transitionDelay = bar.parentNode.style.transitionDelay;
	} );
	slide.classList.add( 'is-in' );
	slide
		.querySelectorAll( '[data-count]' )
		.forEach( ( el ) => countUp( env, el ) );
}

/**
 * Watches the slides and brings each in once it scrolls into view.
 *
 * @param {Object}  env    See countUp().
 * @param {Element} slides div.cp-deck-slides.
 * @return {IntersectionObserver|null} The watcher (null when everything was shown at once).
 */
function watch( env, slides ) {
	const items = slides.querySelectorAll( '.cp-deck-slide, .cp-deck-finale' );
	if ( env.reduce || ! ( 'IntersectionObserver' in env.win ) ) {
		items.forEach( ( item ) => item.classList.add( 'is-in' ) );
		return null;
	}
	const observer = new env.win.IntersectionObserver(
		( entries ) => {
			entries.forEach( ( entry ) => {
				if ( entry.isIntersecting ) {
					observer.unobserve( entry.target );
					show( env, entry.target );
				}
			} );
		},
		{ threshold: 0.12 }
	);
	items.forEach( ( item ) => observer.observe( item ) );
	return observer;
}

/**
 * Moves the thumb under a range's link.
 *
 * @param {HTMLElement|null} thumb The thumb.
 * @param {HTMLElement|null} link  The link.
 */
function place( thumb, link ) {
	if ( link && thumb ) {
		thumb.style.width = link.offsetWidth + 'px';
		thumb.style.transform = 'translateX(' + link.offsetLeft + 'px)';
	}
}

/**
 * Marks a range as the one shown.
 *
 * @param {Element}      seg  nav.cp-deck-seg.
 * @param {Element|null} link The range's link.
 */
function markRange( seg, link ) {
	seg.querySelectorAll( '.cp-deck-seg__link' ).forEach( ( a ) => {
		const on = a === link;
		a.classList.toggle( 'is-on', on );
		if ( on ) {
			a.setAttribute( 'aria-current', 'true' );
		} else {
			a.removeAttribute( 'aria-current' );
		}
	} );
}

/**
 * Puts the dark thumb in the range switch under the range shown, and keeps it there as the links' widths change
 * (web fonts arriving, a narrower window).
 *
 * @param {Object}  ctx The screen's context.
 * @param {Object}  env See countUp().
 * @param {Element} seg nav.cp-deck-seg.
 * @return {Object} { thumb, resize }: the thumb and its size watcher (or null).
 */
function addThumb( ctx, env, seg ) {
	const doc = seg.ownerDocument;
	const thumb = doc.createElement( 'span' );
	thumb.className = 'cp-deck-seg__thumb';
	thumb.setAttribute( 'aria-hidden', 'true' );
	seg.appendChild( thumb );
	const again = () =>
		place( thumb, seg.querySelector( '.cp-deck-seg__link.is-on' ) );
	again();
	env.win.requestAnimationFrame( () => {
		if ( ! env.gone() ) {
			seg.classList.add( 'has-thumb' );
		}
	} );
	let resize = null;
	if ( 'ResizeObserver' in env.win ) {
		resize = new env.win.ResizeObserver( again );
		resize.observe( seg );
	} else {
		ctx.on( env.win, 'resize', again );
	}
	if ( doc.fonts && doc.fonts.ready ) {
		doc.fonts.ready.then( () => ! env.gone() && again() );
	}
	return { thumb, resize };
}

/**
 * Makes the motion for one drawn page.
 *
 * @param {Object}  ctx  The screen's context (listeners and timers through ctx.on() and ctx.timer()).
 * @param {Element} root The page's root (div.cp-deck).
 * @return {Object} { reveal( slides ), thumb( seg ), mark( seg, link ), flash( seg, text ), ready(), stop() }.
 */
export function deckMotion( ctx, root ) {
	const win = root.ownerDocument.defaultView;
	let gone = false;
	let observer = null;
	let held = { thumb: null, resize: null };
	const env = {
		win,
		reduce:
			!! win.matchMedia &&
			win.matchMedia( '(prefers-reduced-motion: reduce)' ).matches,
		locale: root.ownerDocument.documentElement.lang || undefined,
		gone: () => gone,
	};
	return {
		reveal( slides ) {
			if ( observer ) {
				observer.disconnect();
			}
			observer = watch( env, slides );
		},
		thumb( seg ) {
			held = addThumb( ctx, env, seg );
		},
		mark( seg, link ) {
			markRange( seg, link );
			place( held.thumb, link );
		},
		/**
		 * Says something for four seconds just before the range switch (a range that did not load).
		 *
		 * @param {Element} seg  nav.cp-deck-seg.
		 * @param {string}  text The words.
		 */
		flash( seg, text ) {
			let note = root.querySelector( '.cp-deck-flash' );
			if ( ! note ) {
				note = root.ownerDocument.createElement( 'p' );
				note.className = 'cp-deck-flash';
				note.setAttribute( 'role', 'status' );
				seg.before( note );
			}
			note.textContent = text;
			note.hidden = false;
			ctx.timer( () => {
				note.hidden = true;
			}, 4000 );
		},
		/** The page is drawn: the entrances may run (deck.css waits for .is-ready). */
		ready() {
			root.classList.add( 'is-ready' );
		},
		stop() {
			gone = true;
			if ( observer ) {
				observer.disconnect();
			}
			if ( held.resize ) {
				held.resize.disconnect();
			}
		},
	};
}

/**
 * Keeps a report card's download links on the month, quarter or year picked (deck.js follow()).
 *
 * @param {Element} select select[data-deck-pick].
 */
export function followPick( select ) {
	const param = select.getAttribute( 'data-deck-param' ) || '';
	( select.getAttribute( 'data-deck-pick' ) || '' )
		.split( /\s+/ )
		.filter( Boolean )
		.forEach( ( id ) => {
			const link = select.ownerDocument.getElementById( id );
			if ( ! link || ! param ) {
				return;
			}
			try {
				const url = new URL( link.href, select.ownerDocument.baseURI );
				url.searchParams.set( param, select.value );
				link.href = url.toString();
			} catch {}
		} );
}
