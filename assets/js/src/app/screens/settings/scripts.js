/**
 * The scripts a Settings page's answer names (`scripts`: { handle, src, globals } built by PHP, CONTRACT.md 5e): the
 * Login page's live preview and what a paid module adds to it. Each entry may run only when the pane host's rules
 * allow it (a file inside the plugin's folders, data only for the window properties PHP listed). The data is set
 * on every visit, so it is the page's as it now is; a file loads once and starts with the page through
 * shell/legacy.js pageScripts (a file registers a start and stop pair there).
 */
import { mayRun } from '../../kit/pane-host.js';

/**
 * Loads one file and waits for it.
 *
 * @param {Document} doc   The page's document.
 * @param {Object}   entry { handle, src }.
 * @param {string}   id    The element's id.
 * @return {Promise<void>} Resolves when it has run (or failed to load).
 */
function load( doc, entry, id ) {
	return new Promise( ( resolve ) => {
		const fresh = doc.createElement( 'script' );
		fresh.id = id;
		fresh.setAttribute( 'data-cp-script', String( entry.handle || '' ) );
		fresh.async = false;
		fresh.onload = fresh.onerror = () => resolve();
		fresh.src = entry.src;
		doc.body.append( fresh );
	} );
}

/**
 * Sets the data of the page's scripts and loads the files the page does not have yet, in order.
 *
 * @param {Object[]} scripts The answer's scripts.
 * @param {Document} doc     The page's document.
 * @return {Promise<void>} Resolves when every file has run.
 */
export async function runPageScripts( scripts, doc ) {
	const win = doc.defaultView;
	for ( const entry of Array.isArray( scripts ) ? scripts : [] ) {
		if ( ! mayRun( entry, win ) ) {
			continue;
		}
		Object.keys( entry.globals || {} ).forEach( ( name ) => {
			win[ name ] = entry.globals[ name ];
		} );
		const id = String( entry.handle || '' ) + '-js';
		if ( entry.src && ! doc.getElementById( id ) ) {
			await load( doc, entry, id );
		}
	}
}
