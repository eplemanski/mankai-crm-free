/**
 * The app's entry: reads window.mankaiApp (printed by PHP, CONTRACT.md section 3), starts the
 * screen the page was loaded for, and from then on draws the other screens in place.
 *
 * It does nothing on a page without a mount or without a screen for its route, so a route that
 * is off is exactly the PHP page.
 */

import { addStrings, setPluralForms, t, screenWords } from './shell/strings.js';
import { createApi } from './shell/api.js';
import { createStore } from './shell/store.js';
import { createRouter } from './shell/router.js';
import { showToast, unsavedGuard } from './shell/legacy.js';
import { reloadToContinue } from './kit/feedback.js';
import { kit, kitVersion } from './kit/index.js';
import { keepFields, restoreRestOfFields } from './shell/fields.js';
import { createUpdatedNotice } from './shell/updated.js';
import { getReady } from './shell/prepare.js';
import { warmFacts, learnFacts } from './shell/warm.js';
import { createVisit, redrawBy } from './shell/visit.js';
import { writesFrom } from './shell/wire.js';
import { watchIntent } from './shell/intent.js';
import { warmNext } from './shell/warm-next.js';
import { watchWait } from './shell/wait-ring.js';
import { loadTable } from './shell/table.js';
import { markRequests } from './shell/build-marker.js';
import { keepNoncesFresh } from './shell/beat.js';
import { giveUp } from './shell/fallback.js';

/**
 * Starts the app once.
 *
 * @param {Object} config window.mankaiApp.
 * @return {Promise<void>} Resolves when the first screen has started.
 */
async function boot( config ) {
	const mount = document.querySelector( '[data-mankai-app]' );
	const first = config.screens && config.screens[ config.route ];
	if ( ! mount || ! first ) {
		return;
	}
	// Before the router writes this entry's state: the fields it kept when the page was left (shell/fields.js).
	keepFields( window );
	addStrings( config.strings );
	if ( config.pluralForms || config.plural ) {
		setPluralForms( config.pluralForms || config.plural );
	}
	const store = createStore();
	const saveData = () =>
		Boolean(
			window.navigator.connection && window.navigator.connection.saveData
		);
	// What a visit finds in memory instead of waiting for the server (shell/visit.js).
	const visit = createVisit( {
		ask: ( what, settings ) => api.ask( what, settings ),
		store,
		writes: writesFrom( config.writes ),
		fresh: new Set( config.fresh || [] ),
		freshRoutes: new Set( config.freshRoutes || [] ),
		redraw: redrawBy( () => router ),
		now: () => window.performance.now(),
		saveData,
	} );
	// The table of screens (shell/table.js): asked for once, by the first screen being usable or by a click that needs it.
	let tableAsked = null;
	let tableIn = false;
	const table = {
		pending: () => ! tableIn && !! config.table,
		wait: () =>
			tableAsked ||
			( tableAsked = loadTable( config, ( url, init ) =>
				window.fetch( url, init )
			).finally( () => {
				tableIn = true;
			} ) ),
	};
	let router = null;
	let updated = null;
	const api = createApi( {
		url: config.ajaxUrl,
		restUrl: config.restUrl,
		restNonce: config.restNonce,
		nonce: config.nonce,
		user: config.user,
		version: config.version,
		build: config.build,
		writes: config.writes,
		fetch: ( url, init ) => window.fetch( url, init ),
		t,
		// A write went through: the page's own scripts (the Today's Tasks count) hear it from the document.
		onWritten: () =>
			document.dispatchEvent( new CustomEvent( 'mankai-app:written' ) ),
		// The site was updated under this tab: nothing more is drawn from it, the person is told, and the page
		// reloads (asking first when something is unsaved). See shell/updated.js.
		onStale: ( what ) => {
			if ( router ) {
				router.markStale();
			}
			if ( updated ) {
				updated.show( what );
			}
		},
		// Someone else signed in in another tab: never act as them, show the page as it is now.
		onUserChanged: () => window.location.reload(),
		// The nonce was refused: nothing is retried or redrawn, so what was typed stays.
		onBadNonce: () =>
			reloadToContinue( {
				text: t( 'error_bad_nonce' ),
				reload: t( 'reload' ),
				onReload: () => window.location.reload(),
			} ),
		onSignedOut() {
			visit.wrote();
			showToast( {
				variant: 'error',
				title: t( 'signed_out_title' ),
				message: t( 'signed_out_text' ),
			} );
		},
	} );
	router = createRouter( {
		config,
		win: window,
		mount,
		t,
		kit,
		kitVersion,
		slots: config.slots,
		importScreen: ( url ) => import( /* webpackIgnore: true */ url ),
		// A screen's reused scripts, on an in-place arrival (src/app/screen-scripts.php), run through the pane model.
		screenScripts: ( route ) => visit.readScripts( route ),
		table,
		shown: visit.shown,
		// A screen the page was printed without the shell key of: asked for before the visit is decided (shell/warm.js).
		learn: ( route ) =>
			learnFacts(
				{ screens: config.screens, ask: ( op ) => api.ask( op ) },
				route
			),
		runScripts: async ( entries ) =>
			( await import( './kit/pane-host.js' ) ).runScripts(
				entries,
				document.body,
				document
			),
		context: ( parts ) => {
			// Each screen its own words, over the shell's (shell/strings.js).
			const words = screenWords();
			return Object.assign( parts, {
				base: config.base,
				ask: visit.forScreen( parts.route, parts.signal ),
				t: words.t,
				tn: words.tn,
				addStrings: words.add,
				store,
			} );
		},
	} );
	updated = createUpdatedNotice( {
		t,
		showToast,
		// The screen's own guards, and the page's unsaved-changes guards (a field typed in and not saved).
		dirty: () => router.dirty() || unsavedGuard.anyDirty(),
		mayLeave: () =>
			router.dirty() ? router.mayLeave() : unsavedGuard.ask(),
		reload: () => window.location.reload(),
		age: () => window.performance.now(),
		later: ( fn, ms ) => window.setTimeout( fn, ms ),
	} );
	keepNoncesFresh( { jq: window.jQuery, doc: document, api, config } );
	markRequests( {
		win: window,
		app: config.version || '',
		build: config.build || '',
		door: config.restUrl || '',
		// A write a hosted or pane script makes outside the door forgets what is kept, as a door write does.
		onWrite: () => visit.wrote(),
	} );
	let mod;
	try {
		mod = await import( /* webpackIgnore: true */ first.chunk );
	} catch ( error ) {
		mount.setAttribute( 'data-mankai-app-state', 'error' );
		// Back to the PHP page; a retired route has none and shows a card (shell/fallback.js).
		giveUp( { config, mount, win: window, t } );
		throw error;
	}
	// For the proofs (tools/parity, tests/js/router.e2e.mjs): what the screen on show holds, read only.
	config.counts = () => router.counts();
	config.memory = () => visit.counts();
	await router.start( mod );
	restoreRestOfFields( document );
	const idle = ( fn ) =>
		'function' === typeof window.requestIdleCallback
			? window.requestIdleCallback( fn, { timeout: 4000 } )
			: window.setTimeout( fn, 800 );
	// The first screen is usable: the other screens' entries (the table: from the browser's cache, or one request), so
	// the first click anywhere is drawn in place, and then the files to get ready, which the table lists.
	await table.wait();
	// Get every other screen ready in the background (shell/prepare.js).
	getReady( {
		prepare: config.prepare,
		boot: import.meta.url,
		fetch: ( url, init ) => window.fetch( url, init ),
		t,
		doc: document,
		connection: window.navigator.connection,
		idle,
	} ).catch( () => {} );
	// ...and the facts of the screens the page was printed without, so the first click anywhere is drawn in place.
	const near = {
		config,
		win: window,
		router,
		visit,
		importScreen: ( url ) => import( /* webpackIgnore: true */ url ),
		saveData,
	};
	// Once that is done, the top bar's direct links get their code and first data in idle time (shell/warm-next.js).
	warmFacts( {
		screens: config.screens,
		ask: ( op ) => api.ask( op ),
		idle,
	} )
		.then( () =>
			warmNext( {
				...near,
				idle,
				wait: ( ms ) =>
					new Promise( ( go ) => window.setTimeout( go, ms ) ),
				now: () => window.performance.now(),
			} )
		)
		.catch( () => {} );
	// A move that has waited a moment shows a small ring until the screen is drawn (shell/wait-ring.js).
	watchWait( { doc: document, mount, t } );
	// A pointer going down on, or resting on, a link starts its visit before the click (shell/intent.js).
	watchIntent( near );
	if (
		'error' === mount.getAttribute( 'data-mankai-app-state' ) &&
		! mount.firstChild
	) {
		giveUp( { config, mount, win: window, t } );
	}
}

const config = window.mankaiApp;
// Staff pages print their scripts twice; a module runs once per address, and this covers the rest.
if ( config && 'object' === typeof config && ! config.started ) {
	config.started = true;
	boot( config ).catch( ( error ) => window.console.error( error ) );
}
