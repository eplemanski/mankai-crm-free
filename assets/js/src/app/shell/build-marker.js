/**
 * Which build a request was made by, for the scripts a screen hosts (CONTRACT.md section 3, "A tab left open across an
 * update").
 *
 * A hosted screen's old script posts to its own handler (admin-ajax, the Mankai REST routes), not through the app's door,
 * so the door's `stale_build` never sees it. The shell adds the build the page was printed with to those requests as
 * the headers `X-Mankai-App` and `X-Mankai-Build`, by wrapping `fetch` and `XMLHttpRequest` (which jQuery.ajax uses)
 * once, on an app page; the server refuses a request that names another build before its handler runs
 * (src/app/heartbeat.php). A request to any other address, and any other site, is left exactly as it is.
 *
 * The same wrapper tells the visit memory (shell/visit.js) about writes made outside the door: a request to a staff
 * endpoint with a method other than GET, other than the door's own (admin-ajax `mankai_app`, the REST door) and
 * WordPress's `heartbeat`, may change what a kept answer shows, so `onWrite` is called before it is sent and again when
 * its answer is back, exactly as a write through the door clears it (CONTRACT.md section 3, "A move is drawn at once").
 */

/** The key the wrapper is kept under on the window, so a second start finds it instead of wrapping again. */
const KEY = '__mankaiBuildMarker';

/**
 * Whether an address is one of the site's own staff endpoints (admin-ajax or a Mankai REST route).
 *
 * @param {string} href The address as the script gave it.
 * @param {Window} win  The window.
 * @return {boolean} True when it is.
 */
export function isStaffEndpoint( href, win ) {
	let url;
	try {
		url = new win.URL( String( href ), win.location.href );
	} catch {
		return false;
	}
	if ( url.origin !== win.location.origin ) {
		return false;
	}
	return (
		url.pathname.endsWith( '/admin-ajax.php' ) ||
		url.pathname.includes( '/wp-json/mankai-crm/' ) ||
		/^\/?mankai-crm\//.test(
			( url.searchParams.get( 'rest_route' ) || '' ).replace( /^\//, '' )
		)
	);
}

/** The admin-ajax actions that write nothing a kept answer shows: the door (it clears memory itself) and the beat. */
const QUIET_ACTIONS = [ 'mankai_app', 'heartbeat' ];

/**
 * The `action` a request body names, when it can be read without consuming it.
 *
 * @param {*} body A fetch or XMLHttpRequest body.
 * @return {string} The action, or ''.
 */
function actionOf( body ) {
	if ( 'string' === typeof body ) {
		return new URLSearchParams( body ).get( 'action' ) || '';
	}
	if ( body && 'function' === typeof body.get ) {
		const action = body.get( 'action' ); // URLSearchParams, FormData.
		return 'string' === typeof action ? action : '';
	}
	return '';
}

/**
 * Whether a request to a staff endpoint may write outside the door: any method but GET, except a POST to admin-ajax
 * whose action is the door's or the beat's, and the REST door itself.
 *
 * @param {string} method The method.
 * @param {string} href   The address.
 * @param {*}      body   The body, when it can be read.
 * @param {Window} win    The window.
 * @param {string} door   The REST door's address (mankaiApp.restUrl), or ''.
 * @return {boolean} True when it may.
 */
export function writesOutsideDoor( method, href, body, win, door ) {
	if ( 'GET' === String( method || 'GET' ).toUpperCase() ) {
		return false;
	}
	let url;
	try {
		url = new win.URL( String( href ), win.location.href );
	} catch {
		return true;
	}
	if ( url.pathname.endsWith( '/admin-ajax.php' ) ) {
		const action = url.searchParams.get( 'action' ) || actionOf( body );
		return ! QUIET_ACTIONS.includes( action );
	}
	if ( ! door ) {
		return true;
	}
	const rest = new win.URL( door, win.location.href );
	return ! (
		url.pathname === rest.pathname &&
		( url.searchParams.get( 'rest_route' ) || '' ) ===
			( rest.searchParams.get( 'rest_route' ) || '' )
	);
}

/**
 * Wraps fetch and XMLHttpRequest on the window, once.
 *
 * @param {Object}   options
 * @param {Window}   options.win     The window.
 * @param {string}   options.app     The plugin version the page was printed with.
 * @param {string}   options.build   The app build id it was printed with.
 * @param {string}   options.door    The REST door's address (mankaiApp.restUrl).
 * @param {Function} options.onWrite Called before a write outside the door is sent and again when its answer is back.
 * @return {{remove: Function, installed: Function}} remove() puts the originals back; installed() says whether the
 *                                                   wrapper is on (a second call returns the first one's).
 */
export function markRequests( {
	win,
	app,
	build,
	door = '',
	onWrite = () => {},
} ) {
	if ( win[ KEY ] ) {
		return win[ KEY ];
	}
	const originalFetch = win.fetch;
	const proto = win.XMLHttpRequest && win.XMLHttpRequest.prototype;
	const originalOpen = proto && proto.open;
	const originalSend = proto && proto.send;
	const urls = new WeakMap();
	const methods = new WeakMap();
	let on = true;

	if ( 'function' === typeof originalFetch ) {
		win.fetch = function ( input, init ) {
			const href = input && 'object' === typeof input ? input.url : input;
			if ( ! on || ! isStaffEndpoint( href, win ) ) {
				return originalFetch.call( this, input, init );
			}
			const headers = new win.Headers(
				( init && init.headers ) ||
					( input && 'object' === typeof input
						? input.headers
						: undefined )
			);
			headers.set( 'X-Mankai-App', app );
			headers.set( 'X-Mankai-Build', build );
			const method =
				( init && init.method ) ||
				( input && 'object' === typeof input ? input.method : 'GET' );
			const writes = writesOutsideDoor(
				method,
				href,
				init && init.body,
				win,
				door
			);
			if ( writes ) {
				onWrite();
			}
			const sent = originalFetch.call(
				this,
				input,
				Object.assign( {}, init, { headers } )
			);
			return writes ? sent.finally( onWrite ) : sent;
		};
	}
	if ( proto ) {
		proto.open = function ( method, href, ...rest ) {
			urls.set( this, href );
			methods.set( this, method );
			return originalOpen.call( this, method, href, ...rest );
		};
		proto.send = function ( ...args ) {
			if ( on && isStaffEndpoint( urls.get( this ), win ) ) {
				this.setRequestHeader( 'X-Mankai-App', app );
				this.setRequestHeader( 'X-Mankai-Build', build );
				const href = urls.get( this );
				if (
					writesOutsideDoor(
						methods.get( this ),
						href,
						args[ 0 ],
						win,
						door
					)
				) {
					onWrite();
					if ( 'function' === typeof this.addEventListener ) {
						this.addEventListener( 'loadend', onWrite, {
							once: true,
						} );
					}
				}
			}
			return originalSend.apply( this, args );
		};
	}
	const marker = {
		remove() {
			on = false;
			if ( originalFetch ) {
				win.fetch = originalFetch;
			}
			if ( proto ) {
				proto.open = originalOpen;
				proto.send = originalSend;
			}
			delete win[ KEY ];
		},
		installed: () => on,
	};
	win[ KEY ] = marker;
	return marker;
}
