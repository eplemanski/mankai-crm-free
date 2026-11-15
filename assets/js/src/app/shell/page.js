/**
 * What a page load would have set around a screen, set again for an in-place visit: the body
 * class the page's rules are scoped by, the document title, the route's stylesheet bundle and the
 * top bar's current section.
 */

const ROUTE_SHEET = 'mankai-staff-route-css';
// A screen's own stylesheet beyond its route bundle (CONTRACT.md section 5f): PHP marks the ones a page
// load printed, the router the ones it adds.
const OWN_SHEET = 'data-mankai-app-sheet';
const SHEET_WAIT = 8000;

/**
 * Space-separated class names as a list.
 *
 * @param {string} value Class names.
 * @return {string[]} The names.
 */
function names( value ) {
	const list = Array.isArray( value )
		? value
		: String( value || '' ).split( /\s+/ );
	return list.map( String ).filter( Boolean );
}

/**
 * Swaps the route's body classes.
 *
 * @param {Document} doc  The document.
 * @param {string[]} from The body classes of the route being left (mankaiApp.screens[r].bodyClasses).
 * @param {string[]} to   The body classes of the route being opened.
 */
export function swapBodyClass( doc, from, to ) {
	const next = names( to );
	// Only the difference: a class both routes have is never taken off, even for a moment.
	doc.body.classList.remove(
		...names( from ).filter( ( name ) => ! next.includes( name ) )
	);
	doc.body.classList.add( ...next );
}

/**
 * The route stylesheets on the page now: the bundle WordPress printed and any the app added after it,
 * and the screen's own stylesheets (marked).
 *
 * @param {Document} doc The document.
 * @return {HTMLLinkElement[]} The links, in order.
 */
export function routeSheets( doc ) {
	return [ ...doc.querySelectorAll( 'link[rel="stylesheet"]' ) ].filter(
		( link ) =>
			link.hasAttribute( OWN_SHEET ) ||
			new RegExp( '^' + ROUTE_SHEET + '(-\\d+)?$' ).test( link.id )
	);
}

/**
 * A new stylesheet link where a page load prints it: the route's bundle (the first address) after the
 * route sheets there are, the screen's own ones after the last stylesheet of the head, marked.
 *
 * @param {Document}             doc    The document.
 * @param {string}               url    Its address.
 * @param {boolean}              bundle Whether it is the route's bundle.
 * @param {HTMLLinkElement|null} anchor The last route bundle link now, or null.
 * @return {HTMLLinkElement} The link, in the document.
 */
function sheetLink( doc, url, bundle, anchor ) {
	const link = doc.createElement( 'link' );
	link.rel = 'stylesheet';
	link.href = url;
	link.media = 'all';
	if ( ! bundle ) {
		link.setAttribute( OWN_SHEET, '' );
	}
	if ( bundle && anchor ) {
		anchor.after( link );
	} else {
		doc.head.appendChild( link );
	}
	return link;
}

/**
 * Waits for a stylesheet to load.
 *
 * @param {HTMLLinkElement} link The link.
 * @return {Promise<void>} Resolves when loaded; rejects on an error or after a long wait.
 */
function loaded( link ) {
	return new Promise( ( resolve, reject ) => {
		const timer = setTimeout(
			() => reject( new Error( 'stylesheet' ) ),
			SHEET_WAIT
		);
		link.addEventListener(
			'load',
			() => {
				clearTimeout( timer );
				resolve();
			},
			{ once: true }
		);
		link.addEventListener(
			'error',
			() => {
				clearTimeout( timer );
				reject( new Error( 'stylesheet' ) );
			},
			{ once: true }
		);
	} );
}

/**
 * Loads the next route's stylesheets beside the current ones, where a page load prints them: the
 * bundle (the first address) where the bundle sits in the cascade, the screen's own (the rest) after
 * the head's last stylesheet. Nothing is removed yet: commit() does that once the screen is ready to
 * draw, cancel() takes the new ones out again. A sheet both routes use stays as it is.
 *
 * @param {Document} doc  The document.
 * @param {string[]} urls The next route's stylesheets.
 * @return {Promise<{commit: Function, cancel: Function}>} The swap.
 */
export async function loadSheets( doc, urls ) {
	const now = routeSheets( doc );
	const keep = now.filter( ( link ) => urls.includes( link.href ) );
	const bundles = now.filter( ( link ) => ! link.hasAttribute( OWN_SHEET ) );
	const anchor = bundles.length ? bundles[ bundles.length - 1 ] : null;
	const added = urls
		.filter( ( url ) => ! keep.some( ( link ) => link.href === url ) )
		.map( ( url ) => sheetLink( doc, url, url === urls[ 0 ], anchor ) );
	try {
		await Promise.all( added.map( loaded ) );
	} catch ( error ) {
		added.forEach( ( link ) => link.remove() );
		throw error;
	}
	return {
		commit() {
			now.filter( ( link ) => ! keep.includes( link ) ).forEach(
				( link ) => link.remove()
			);
			const bundle = ( link ) => ! link.hasAttribute( OWN_SHEET );
			routeSheets( doc )
				.filter( bundle )
				.forEach( ( link ) => link.removeAttribute( 'id' ) );
			[ ...keep, ...added ].filter( bundle ).forEach( ( link, i ) => {
				link.id = i ? ROUTE_SHEET + '-' + ( i + 1 ) : ROUTE_SHEET;
			} );
		},
		cancel() {
			added.forEach( ( link ) => link.remove() );
		},
	};
}

/**
 * The route a top bar link opens.
 *
 * @param {Element} link A link.
 * @return {string} The route, or ''.
 */
function linkRoute( link ) {
	const named = link.getAttribute( 'data-ap-route' );
	if ( named ) {
		return named;
	}
	try {
		return new URL( link.href ).searchParams.get( 'route' ) || '';
	} catch {
		return '';
	}
}

const BAR =
	'.cp-admin-portal-sidebar, .cp-admin-portal-dock, .cp-admin-portal-mobile-nav';
const LINK_ON = 'cp-admin-portal-nav-link--active';
const ITEM_ON = 'cp-admin-portal-nav-item--child-active';
const DOCK_ON = 'is-active';

/**
 * Marks the top bar's current section for a route, as the PHP nav marks it on a page load: the
 * route's links lit and named current, the section holding a lit child marked. Routes listed in
 * `also` (a screen's related routes) light their links too.
 *
 * @param {Document} doc   The document.
 * @param {string}   route The route.
 * @param {string[]} also  More routes whose links count as current.
 */
export function markNav( doc, route, also = [] ) {
	const bars = [ ...doc.querySelectorAll( BAR ) ];
	const lit = [ route, ...also ];
	bars.forEach( ( bar ) => {
		bar.querySelectorAll( '.' + LINK_ON ).forEach( ( el ) =>
			el.classList.remove( LINK_ON )
		);
		bar.querySelectorAll( '.' + ITEM_ON ).forEach( ( el ) =>
			el.classList.remove( ITEM_ON )
		);
		bar.querySelectorAll(
			'.cp-admin-portal-dock__item.' + DOCK_ON
		).forEach( ( el ) => el.classList.remove( DOCK_ON ) );
		bar.querySelectorAll( 'a[aria-current="page"]' ).forEach( ( el ) =>
			el.removeAttribute( 'aria-current' )
		);
		bar.querySelectorAll( 'a[href]' ).forEach( ( link ) => {
			if ( ! lit.includes( linkRoute( link ) ) ) {
				return;
			}
			const dock = link.classList.contains(
				'cp-admin-portal-dock__item'
			);
			link.classList.add( dock ? DOCK_ON : LINK_ON );
			if ( linkRoute( link ) === route ) {
				link.setAttribute( 'aria-current', 'page' );
			}
			const item = link.classList.contains(
				'cp-admin-portal-nav-link--child'
			)
				? link.closest( '.cp-admin-portal-nav-item--has-children' )
				: null;
			if ( item ) {
				item.classList.add( ITEM_ON );
			}
		} );
	} );
}

/**
 * Sets the document title.
 *
 * @param {Document} doc   The document.
 * @param {string}   title The title ('' leaves it).
 */
export function setTitle( doc, title ) {
	if ( title ) {
		doc.title = title;
	}
}

/**
 * Says the new screen's title in a polite live region, as a page load announces its title to a
 * screen reader. The region is the shell's own, outside the mount, made once.
 *
 * @param {Document} doc  The document.
 * @param {string}   text The title.
 */
export function announce( doc, text ) {
	let region = doc.getElementById( 'mankai-app-announce' );
	if ( ! region ) {
		region = doc.createElement( 'div' );
		region.id = 'mankai-app-announce';
		region.className = 'screen-reader-text';
		region.setAttribute( 'aria-live', 'polite' );
		region.setAttribute( 'aria-atomic', 'true' );
		doc.body.appendChild( region );
	}
	region.textContent = '';
	// A new text node, a moment later, so the same title twice is still read.
	setTimeout( () => {
		region.textContent = String( text || '' );
	}, 50 );
}

/**
 * Loads classic scripts by address that the page does not have yet, in order (a hosted screen's own page script,
 * as Marketing's loader). A script already on the page is not loaded again.
 *
 * @param {Document} doc  The document.
 * @param {string[]} urls The scripts.
 * @return {Promise<void>} Resolves when all have run; rejects when one fails.
 */
export async function loadScripts( doc, urls ) {
	const have = new Set(
		[ ...doc.querySelectorAll( 'script[src]' ) ].map(
			( el ) => el.src.split( '?' )[ 0 ]
		)
	);
	for ( const url of urls || [] ) {
		if ( have.has( String( url ).split( '?' )[ 0 ] ) ) {
			continue;
		}
		await new Promise( ( resolve, reject ) => {
			const el = doc.createElement( 'script' );
			el.src = url;
			el.async = false;
			el.addEventListener( 'load', resolve, { once: true } );
			el.addEventListener(
				'error',
				() => reject( new Error( 'script' ) ),
				{ once: true }
			);
			doc.body.appendChild( el );
		} );
	}
}

/**
 * The reused scripts a screen names (CONTRACT.md section 4, screens[route].scripts: script handles) that
 * this page does not have: WordPress prints a queued script as `<handle>-js`, and kit/pane-host.js gives
 * a script it loads once a page the same id.
 *
 * @param {Document} doc     The document.
 * @param {string[]} handles The screen's script handles.
 * @return {string[]} The ones missing.
 */
export function missingScripts( doc, handles ) {
	return ( handles || [] ).filter(
		( handle ) => ! doc.getElementById( String( handle ) + '-js' )
	);
}
