/**
 * Settings (routes settings and settings/<page>): one Settings page, drawn from the `settings` resource's
 * nodes, and saved through the door (save.js). The answer to a save is the page as it now is (or, when the
 * save changed what is drawn around the page, the address to load, as the form's redirect would).
 *
 * Behaviour on the page's markup keeps its PHP page's owners: Copy, Send a test, the logo pickers, the
 * switches that show more and the slide-in panels are settings.js and settings-drawers.js (reused,
 * src/app/screen-data.php), and leaving with unsaved changes is cp-portal-unsaved-guard.js, with the
 * page's own words. Only Save is this screen's.
 */
import { unsavedGuard, pageScripts } from '../../shell/legacy.js';
import { errorState } from '../../kit/error-state.js';
import { contentWrap } from '../../kit/frame.js';
import { drawBar, drawPage } from './view.js';
import { createSave } from './save.js';
import { runPageScripts } from './scripts.js';
import { startImport } from './import.js';
import { start as startMailLog } from './mail-log.js';

const RESOURCE = 'settings';

/**
 * The first request of a visit: the page, and the words the first time.
 *
 * @param {string}  tab       The page ('' for General).
 * @param {boolean} withWords Whether the words are wanted.
 * @return {Object[]} The operations.
 */
function pageOps( tab, withWords ) {
	const ops = [
		{
			id: 'page',
			resource: RESOURCE,
			op: 'page',
			args: { cps_tab: tab },
		},
	];
	if ( withWords ) {
		ops.push( { id: 'strings', resource: RESOURCE, op: 'strings' } );
	}
	return ops;
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, refresh() }.
 */
export function start( ctx ) {
	const tab = String( ctx.route ).split( '/' )[ 1 ] || '';
	// The Delivery log is a list, not a page of nodes: its own screen, inside the same frame.
	if ( 'comm-log' === tab ) {
		return startMailLog( ctx );
	}
	const parts = { el: null, bar: [], error: null, meta: null };
	let asked = 0;
	let haveWords = false;

	const guardOf = () => ( parts.el ? parts.el.cpUnsavedGuardApi : null );
	ctx.guard( () => {
		const api = guardOf();
		return Boolean( api && api.isDirty() );
	} );

	/** Takes the page away, and its guard with it (a guard left armed would still ask). */
	function clear() {
		unsavedGuard.stop( parts.el );
		parts.scriptsFor = null;
		if ( parts.stopScripts ) {
			parts.stopScripts();
		}
		parts.bar.forEach( ( el ) => el.remove() );
		[ parts.el, parts.error ].forEach( ( el ) => el && el.remove() );
		Object.assign( parts, {
			el: null,
			bar: [],
			error: null,
			stopScripts: null,
		} );
	}

	/**
	 * Starts the page's scripts once the files its answer names (the Login page's preview) are loaded; a page
	 * that names none starts them at once. A page that went meanwhile starts nothing.
	 *
	 * @param {Object} page The page (`data` of the answer).
	 */
	function startScripts( page ) {
		const mine = {};
		parts.scriptsFor = mine;
		const begin = () => {
			if ( parts.scriptsFor === mine ) {
				parts.stopScripts = pageScripts.start();
				ctx.setState( 'ready' );
			}
		};
		if ( page.scripts && page.scripts.length ) {
			runPageScripts( page.scripts, ctx.root.ownerDocument ).then(
				begin
			);
		} else {
			begin();
		}
	}

	/**
	 * Draws an answer and says how it went.
	 *
	 * @param {Object} answer The page answer.
	 */
	function show( answer ) {
		clear();
		if ( ! answer.ok ) {
			parts.error = errorState( ctx, {
				title: ctx.t( 'load_failed' ),
				text: answer.error.message,
				retry: ctx.t( 'retry' ),
				onRetry: () => load( null ),
			} );
			contentWrap( ctx.root ).append( parts.error );
			ctx.setState( 'error' );
			return;
		}
		parts.meta = answer.meta;
		parts.data = answer.data;
		parts.bar = drawBar( ctx, answer.data, answer.meta );
		parts.el = drawPage( ctx, answer.data );
		unsavedGuard.start( parts.el );
		const form = parts.el.querySelector( 'form' );
		if ( form ) {
			ctx.on( form, 'submit', save );
		}
		if ( answer.data.import ) {
			startImport( ctx, parts.el, answer.data.import );
		}
		startScripts( answer.data );
	}

	/**
	 * Asks for the page (and the words, the first time) and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async function load( first ) {
		const id = ++asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( pageOps( tab, ! haveWords ) );
			} catch {
				return;
			}
		}
		if ( id === asked ) {
			if ( results.strings && results.strings.ok ) {
				ctx.addStrings( results.strings.data );
				haveWords = true;
			}
			show( results.page );
		}
	}

	const save = createSave(
		ctx,
		tab,
		() => parts.meta.version,
		( answer ) => {
			asked++;
			show( answer );
		},
		() => load( null ),
		() => parts.data,
		() => {
			const api = guardOf();
			if ( api ) {
				api.markDirty();
			}
		}
	);

	load( ctx.first && ctx.first.page ? ctx.first : null );

	return {
		stop() {
			asked++;
			clear();
		},
		refresh: () => load( null ),
	};
}
