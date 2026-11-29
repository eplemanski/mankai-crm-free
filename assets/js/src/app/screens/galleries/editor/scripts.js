/**
 * The editor's page scripts. They are the PHP page's own (assets/js/gallery-editor*.js and the pieces beside them).
 * Nothing here runs because it appears in markup: the answer names each script as data (`scripts`, the one pane model's
 * list of `{ handle, src, globals, every }`, src/app/pane-scripts.php), and the pane host (kit/pane-host.js) checks each
 * against the page's `mankaiApp.paneScripts` (a file of the plugin, window names PHP declared), sets its data and loads
 * its file, in order, once the screen has drawn the markup they bind to.
 *
 * Each of them is a start and stop pair registered on `window.MankaiGalleryEditorParts` under its script's handle (the PHP
 * page starts each once, as the file loads). A file loads once a page, so the screen starts the pairs again on every
 * later arrival, and stops them when the person leaves (or the shell finds the tab on an old build, which stops the
 * screen the same way; CONTRACT section 3, "Hosted old scripts in a tab left open across an update"). A pair that was
 * running before the screen arrived (another screen's script, Settings' expiry buttons) is not the screen's to stop.
 */
import { runScripts, mayRun } from '../../../kit/pane-host.js';

/**
 * The scripts' data for this arrival. A file that loaded on an earlier arrival is not loaded again, so its data (the
 * gallery's id, the nonces, the words) is set here, where the pane host would not.
 *
 * @param {Window}   win     The page's window.
 * @param {Object[]} scripts The answer's `scripts`.
 */
function setData( win, scripts ) {
	scripts.forEach( ( entry ) => {
		if ( ! mayRun( entry, win ) ) {
			return;
		}
		Object.keys( entry.globals || {} ).forEach( ( name ) => {
			win[ name ] = entry.globals[ name ];
		} );
	} );
}

/**
 * Loads the editor's scripts and starts their pairs.
 *
 * @param {Document} doc       The page's document.
 * @param {Object[]} scripts   The answer's `scripts`.
 * @param {Function} isCurrent Whether the screen is still on show.
 * @return {Promise<{stop: Function, busy: Function}>} stop() stops what this arrival started; busy() says whether a file is going up.
 */
export async function startScripts( doc, scripts, isCurrent ) {
	const win = doc.defaultView;
	const list = Array.isArray( scripts ) ? scripts : [];
	const registry = () => win.MankaiGalleryEditorParts || {};
	const before = new Set(
		Object.keys( registry() ).filter( ( name ) =>
			registry()[ name ].running()
		)
	);
	setData( win, list );
	await runScripts( list, doc.body, doc );
	const owned = [];
	list.forEach( ( entry ) => {
		const part = registry()[ entry.handle ];
		if ( ! part || before.has( entry.handle ) ) {
			return;
		}
		if ( isCurrent() && ! part.running() ) {
			part.start();
		}
		if ( part.running() ) {
			owned.push( entry.handle );
		}
	} );
	const stop = () => {
		// The way a page would have ended them: the last started stops first.
		owned
			.splice( 0 )
			.reverse()
			.forEach( ( name ) => {
				const part = registry()[ name ];
				if ( part ) {
					part.stop();
				}
			} );
	};
	if ( ! isCurrent() ) {
		stop(); // Left while the files were loading.
	}
	return {
		stop,
		busy: () =>
			owned.some( ( name ) => {
				const part = registry()[ name ];
				return Boolean( part && part.busy && part.busy() );
			} ),
	};
}

/**
 * Whether a stylesheet address may be added: a file of the plugin on this page's own origin (the folders PHP named for
 * the editor's scripts, `mankaiApp.paneScripts.bases`).
 *
 * @param {URL}    url The address.
 * @param {Window} win The page's window.
 * @return {boolean} True when it may.
 */
function mayAddSheet( url, win ) {
	const own = ( win.mankaiApp && win.mankaiApp.paneScripts ) || {};
	const bases = Array.isArray( own.bases ) ? own.bases : [];
	return (
		url.origin === win.location.origin &&
		/\.css$/.test( url.pathname ) &&
		bases.some( ( base ) => {
			try {
				const root = new URL( base, win.location.href );
				return (
					root.origin === win.location.origin &&
					url.pathname.startsWith( root.pathname )
				);
			} catch {
				return false;
			}
		} )
	);
}

/**
 * The stylesheets the editor's server-made pieces queued (an add-on's switch or video tile), which the PHP page
 * prints in its footer: added when this page does not have them, and taken away when the editor is left.
 *
 * @param {Document} doc    The page's document.
 * @param {Object[]} styles The answer's `styles`: { handle, src }.
 * @return {Promise<{remove: Function}>} Resolves when they have loaded (or failed); remove() takes the added ones away.
 */
export async function loadStyles( doc, styles ) {
	const win = doc.defaultView;
	const added = [];
	const have = ( href ) =>
		[ ...doc.querySelectorAll( 'link[rel="stylesheet"]' ) ].some(
			( link ) => link.href === href
		);
	const waits = ( Array.isArray( styles ) ? styles : [] ).map( ( entry ) => {
		let url = null;
		try {
			url = new URL( String( entry.src ), win.location.href );
		} catch {
			return null;
		}
		if ( ! mayAddSheet( url, win ) || have( url.href ) ) {
			return null;
		}
		const link = doc.createElement( 'link' );
		link.rel = 'stylesheet';
		link.href = url.href;
		link.setAttribute( 'data-cp-editor-sheet', String( entry.handle ) );
		doc.head.append( link );
		added.push( link );
		return new Promise( ( done ) => {
			link.onload = link.onerror = () => done();
		} );
	} );
	await Promise.all( waits );
	return {
		remove: () => added.splice( 0 ).forEach( ( link ) => link.remove() ),
	};
}
