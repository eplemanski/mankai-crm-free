/**
 * Getting ready: after an update, or in a browser that has never loaded this build, the page fetches in the
 * background every script and stylesheet the app can need (every screen's chunk, the chunks they share, every
 * screen's stylesheet), so no click after that waits on a download (CONTRACT.md section 3, "Getting ready").
 *
 * - Whether the browser already has this build is asked of the browser's own HTTP cache (nothing is stored by the
 *   app): `prepare.ready` is a small file only this step fetches, last; `cache: 'only-if-cached'` answers from the
 *   cache without a request, and is asked only when the boot file came without its body (hadBuild()), so a browser
 *   new to the build never logs the cache's miss. Found, nothing is shown and nothing is fetched.
 * - It starts after the first screen is usable, when the browser is idle, and fetches two files at a time at low
 *   priority. It never touches the screen: the only thing it draws is a small card in the bottom right corner
 *   (pointer-events none) with a bar and how far it has got, which shows a tick when it is done and then slides away.
 * - A file that fails is left for the click that needs it. When most fail (offline) the ready file is not fetched, so
 *   the next page load tries again.
 */

const AT_ONCE = 2;

// How long the card shows its tick once everything is in, and how long it takes to slide away (app-prepare.css).
const DONE_MS = 1100;
const LEAVE_MS = 200;

/**
 * The browser's own record of the last load of an address (Resource Timing), or null.
 *
 * @param {string} url The address.
 * @return {Object|null} The entry ({ transferSize, encodedBodySize }).
 */
function lastLoad( url ) {
	const perf = globalThis.performance;
	if ( ! perf || 'function' !== typeof perf.getEntriesByName ) {
		return null;
	}
	const entries = perf.getEntriesByName(
		new URL( url, globalThis.location ).href
	);
	return entries.length ? entries[ entries.length - 1 ] : null;
}

/**
 * An address as Resource Timing names it.
 *
 * @param {string} url The address, absolute or from the page.
 * @return {string} The absolute address.
 */
function absolute( url ) {
	try {
		return new URL( url, globalThis.location && globalThis.location.href )
			.href;
	} catch {
		return String( url );
	}
}

/**
 * The addresses this page has fetched already (Resource Timing): the chunks and stylesheets the first screen needed.
 * They are in the browser's cache now, so the step does not ask for them again.
 *
 * @return {Set<string>} Absolute addresses.
 */
function fetchedByPage() {
	const perf = globalThis.performance;
	if ( ! perf || 'function' !== typeof perf.getEntriesByType ) {
		return new Set();
	}
	return new Set(
		perf.getEntriesByType( 'resource' ).map( ( entry ) => entry.name )
	);
}

/**
 * Whether this browser had this build before this page: the boot file (its name carries the build) came without its
 * body, from the cache or as a "not modified" answer. A browser that downloaded it now has never got ready for this
 * build, so there is nothing to ask the cache (and its miss, which Chrome writes to the console, never happens there).
 *
 * @param {string}   boot   The boot file's address (boot.js's import.meta.url).
 * @param {Function} timing The last load of an address.
 * @return {boolean} True when it came without its body.
 */
export function hadBuild( boot, timing = lastLoad ) {
	const load = boot ? timing( boot ) : null;
	return Boolean(
		load &&
		load.encodedBodySize > 0 &&
		load.transferSize < load.encodedBodySize
	);
}

/**
 * Whether the browser's HTTP cache holds a file: asked of the cache alone (`only-if-cached`), no request made.
 *
 * @param {Function} fetch fetch.
 * @param {string}   url   The file's address.
 * @return {Promise<boolean>} True when it does.
 */
export async function isCached( fetch, url ) {
	try {
		const answer = await fetch( url, {
			cache: 'only-if-cached',
			mode: 'same-origin',
			credentials: 'same-origin',
		} );
		return Boolean( answer && answer.ok );
	} catch {
		return false;
	}
}

/**
 * How a share (0 to 1) is written in the page's language: "42%", "42 %". Rounded down, so it reads 100% only when done.
 *
 * @param {Document} doc The document.
 * @return {Function} ( share ) => string.
 */
function percentText( doc ) {
	const lang =
		( doc.documentElement && doc.documentElement.lang ) || undefined;
	let format = null;
	try {
		format = new Intl.NumberFormat( lang, {
			style: 'percent',
			maximumFractionDigits: 0,
		} );
	} catch {
		format = null;
	}
	return ( share ) => {
		const whole = Math.floor( share * 100 );
		return format ? format.format( whole / 100 ) : whole + '%';
	};
}

/**
 * The words as their first sentence and the rest ("Mankai is getting ready." and "You can carry on."), for a bold line
 * and a quieter one under it. Words with no sentence break stay whole.
 *
 * @param {string} text The words.
 * @return {string[]} [ first, rest ]; rest is '' when there is none.
 */
export function sentences( text ) {
	const match = /^(.+?[.!?。！？])\s*(\S.*)$/su.exec( String( text ) );
	return match ? [ match[ 1 ], match[ 2 ] ] : [ String( text ), '' ];
}

/**
 * Draws the card: the words, how far it has got (a bar and a number), and a tick when it is done.
 *
 * @param {Document} doc   The document.
 * @param {string}   text  The words.
 * @param {number}   max   How many files there are.
 * @param {Function} later ( fn, ms ) => void: runs fn after ms.
 * @return {{update: Function, finish: Function}} The card.
 */
function drawLine( doc, text, max, later ) {
	const part = ( tag, name ) => {
		const el = doc.createElement( tag );
		el.className = 'mankai-app-prepare' + ( name ? '__' + name : '' );
		return el;
	};
	const line = part( 'div' );
	line.setAttribute( 'role', 'status' );
	line.setAttribute( 'data-state', 'busy' );
	const label = part( 'span', 'text' );
	const [ first, rest ] = sentences( text );
	const title = part( 'span', 'title' );
	title.textContent = first;
	label.append( title );
	if ( rest ) {
		const note = part( 'span', 'note' );
		note.textContent = rest;
		label.append( note );
	}
	const count = part( 'span', 'count' );
	count.setAttribute( 'aria-hidden', 'true' );
	const head = part( 'div', 'head' );
	head.append( label, count );
	const track = part( 'div', 'track' );
	track.setAttribute( 'role', 'progressbar' );
	track.setAttribute( 'aria-label', text );
	track.setAttribute( 'aria-valuemin', '0' );
	track.setAttribute( 'aria-valuemax', String( max ) );
	const fill = part( 'span', 'fill' );
	track.append( fill );
	line.append( head, track );
	const percent = percentText( doc );
	const update = ( done ) => {
		const share = max > 0 ? Math.min( 1, done / max ) : 1;
		track.setAttribute( 'aria-valuenow', String( done ) );
		fill.style.setProperty( '--done', String( share ) );
		count.textContent = percent( share );
	};
	update( 0 );
	doc.body.appendChild( line );
	return {
		update,
		/**
		 * Ends the card: with a tick first when the files came in, then it slides away and is removed.
		 *
		 * @param {boolean} ok Whether most files came in.
		 */
		finish( ok ) {
			if ( ok ) {
				update( max );
				count.textContent = '';
				line.setAttribute( 'data-state', 'done' );
			}
			later(
				() => {
					line.setAttribute( 'data-state', 'leaving' );
					later( () => line.remove(), LEAVE_MS );
				},
				ok ? DONE_MS : 0
			);
		},
	};
}

/**
 * Gets the app ready.
 *
 * @param {Object}   deps
 * @param {Object}   deps.prepare window.mankaiApp.prepare: { ready, files }.
 * @param {Function} deps.fetch   fetch.
 * @param {Function} deps.t       Words (getting_ready).
 * @param {Document} deps.doc     The document.
 * @param {Function} deps.idle    ( fn ) => void: runs fn when the browser is idle.
 * @param {Function} [deps.later] ( fn, ms ) => void: runs fn after ms (the card's tick and its going).
 * @return {Promise<Object>} { shown, fetched, failed } for the proofs.
 */
export async function getReady( deps ) {
	const { prepare, fetch, doc } = deps;
	const none = { shown: false, fetched: 0, failed: 0 };
	if (
		! prepare ||
		! prepare.ready ||
		! Array.isArray( prepare.files ) ||
		! prepare.files.length
	) {
		return none;
	}
	const connection = deps.connection || {};
	if (
		connection.saveData ||
		// A browser that downloaded the boot file just now has not got ready for this build: no need to ask.
		( hadBuild( deps.boot, deps.timing ) &&
			( await isCached( fetch, prepare.ready ) ) )
	) {
		return none;
	}
	await new Promise( ( go ) => deps.idle( go ) );
	const have = deps.have || fetchedByPage();
	const files = prepare.files.filter(
		( url ) => ! have.has( absolute( url ) )
	);
	if ( ! files.length ) {
		await fetch( prepare.ready, { credentials: 'same-origin' } ).then(
			( answer ) => answer.arrayBuffer(),
			() => null
		);
		return none;
	}
	const later =
		deps.later || ( ( fn, ms ) => globalThis.setTimeout( fn, ms ) );
	const line = drawLine(
		doc,
		deps.t( 'getting_ready' ),
		files.length,
		later
	);
	const result = { shown: true, fetched: 0, failed: 0 };
	const next = async () => {
		while ( files.length ) {
			const url = files.shift();
			try {
				// A name that carries its content's hash (or a ?ver=) is safe to take from the cache as it is.
				const answer = await fetch( url, {
					credentials: 'same-origin',
					priority: 'low',
					cache: 'force-cache',
				} );
				if ( ! answer.ok ) {
					throw new Error( 'status' );
				}
				await answer.arrayBuffer();
				result.fetched++;
			} catch {
				result.failed++;
			}
			line.update( result.fetched + result.failed );
		}
	};
	await Promise.all( Array.from( { length: AT_ONCE }, next ) );
	const ok = result.failed * 2 < result.fetched + result.failed;
	if ( ok ) {
		await fetch( prepare.ready, { credentials: 'same-origin' } ).then(
			( answer ) => answer.arrayBuffer(),
			() => null
		);
	}
	line.finish( ok );
	return result;
}
