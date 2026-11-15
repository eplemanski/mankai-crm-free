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
 *   priority. It never touches the screen: the only thing it draws is one thin line at the top of the window
 *   (pointer-events none), removed when it is done.
 * - A file that fails is left for the click that needs it. When most fail (offline) the ready file is not fetched, so
 *   the next page load tries again.
 */

const AT_ONCE = 2;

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
 * Draws the line.
 *
 * @param {Document} doc  The document.
 * @param {string}   text The words.
 * @param {number}   max  How many files there are.
 * @return {{update: Function, remove: Function}} The line.
 */
function drawLine( doc, text, max ) {
	const line = doc.createElement( 'div' );
	line.className = 'mankai-app-prepare';
	line.setAttribute( 'role', 'status' );
	const label = doc.createElement( 'span' );
	label.className = 'mankai-app-prepare__text';
	label.textContent = text;
	const bar = doc.createElement( 'progress' );
	bar.className = 'mankai-app-prepare__bar';
	bar.max = max;
	bar.value = 0;
	line.append( label, bar );
	doc.body.appendChild( line );
	return {
		update( done ) {
			bar.value = done;
		},
		remove() {
			line.remove();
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
	const line = drawLine( doc, deps.t( 'getting_ready' ), files.length );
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
	if ( result.failed * 2 < result.fetched + result.failed ) {
		await fetch( prepare.ready, { credentials: 'same-origin' } ).then(
			( answer ) => answer.arrayBuffer(),
			() => null
		);
	}
	line.remove();
	return result;
}
