/**
 * The form builder (route `forms`, `cp_edit_form`). The builder already draws itself in the browser, from a data
 * object, with its own scripts (assets/js/forms-builder.js and the scripts paid modules add): this screen draws the
 * frame the PHP page prints around it (frame.js), starts those scripts on it with the data the resource answers,
 * saves through the data door (save.js: the version the tab opened the form at, a request id), and stops them when the
 * person leaves. The PHP page it replaces is src/features/forms/form-builder-page.php. An editor has a shell of its
 * own, so a visit to it is a page load.
 *
 * A screen exports start( ctx ) and answers { stop } (CONTRACT section 4).
 */
import { h } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { errorState } from '../../kit/error-state.js';
import { titleBar } from '../../kit/title-bar.js';
import { builderBar, builderView } from './frame.js';
import { startBuilder } from './scripts.js';
import { saveHook } from './save.js';

const RESOURCE = 'forms-builder';

/**
 * The page's operations: the form with the builder's data, and the frame's words.
 *
 * @param {string} key The address's `cp_edit_form`.
 * @return {Object[]} The operations, ids `page` and `strings`.
 */
function pageOps( key ) {
	return [
		{
			id: 'page',
			resource: RESOURCE,
			op: 'page',
			args: { cp_edit_form: key },
		},
		{ id: 'strings', resource: RESOURCE, op: 'strings' },
	];
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {{stop: Function}} The running screen.
 */
export function start( ctx ) {
	const key = String( ctx.params.cp_edit_form || '' );
	const drawn = { page: null, bar: [], builder: null };
	let stopped = false;

	/**
	 * Draws the frame, then starts the builder on it.
	 *
	 * @param {Object} data The `page` answer's data.
	 * @param {Object} meta Its meta (the stored form's version).
	 */
	function draw( data, meta ) {
		const t = ctx.t;
		drawn.page = pageFrame( ctx.root, {
			classes:
				'cp-admin-wrap cp-fb-wrap cp-fb-builder cp-fb-portal-page cp-fb-wrap--shell-command-bar',
			title: data.title,
		} );
		drawn.page.id = 'cp-fb-app';
		drawn.page.setAttribute( 'data-cp-unsaved-guard', '1' );
		drawn.page.setAttribute( 'data-cp-guard-save-event', '1' );
		drawn.page.append( builderView( t, data ) );
		drawn.bar = setCommandBar( ctx.root, builderBar( t, data ) );
		const state = { version: meta.version };
		drawn.builder = startBuilder( drawn.page, data.config, {
			save: saveHook( ctx, state, key ),
		} );
		ctx.setState( drawn.builder ? 'ready' : 'error' );
	}

	/**
	 * What the page says when there is no such form, as the PHP page prints it: the shell's default bar with the
	 * route's title (the page queued no bar of its own), and the sentence in a plain `div.wrap` with no heading.
	 *
	 * @param {string} message The words.
	 */
	function missing( message ) {
		drawn.page = pageFrame( ctx.root, { classes: '' } );
		drawn.page.append( h( 'p', {}, message ) );
		drawn.bar = setCommandBar( ctx.root, titleBar( ctx.t( 'bar_title' ) ) );
		ctx.setState( 'ready' );
	}

	/**
	 * Asks for the page (unless it came with the page load) and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async function load( first ) {
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( pageOps( key ) );
			} catch {
				return;
			}
		}
		if ( stopped ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
		}
		const page = results.page;
		if ( page.ok ) {
			draw( page.data, page.meta );
		} else if ( 'not_found' === page.error.code ) {
			missing( page.error.message );
		} else {
			const wrap = pageFrame( ctx.root, {
				classes: 'cp-admin-wrap',
				title: ctx.t( 'close' ),
			} );
			drawn.page = wrap;
			wrap.append(
				errorState( ctx, {
					title: ctx.t( 'load_failed' ),
					text: page.error.message,
					retry: ctx.t( 'retry' ),
					onRetry: () => {
						releaseFrame( wrap );
						wrap.remove();
						load( null );
					},
				} )
			);
			ctx.setState( 'error' );
		}
	}

	load( ctx.first && ctx.first.page ? ctx.first : null );

	return {
		stop() {
			stopped = true;
			if ( drawn.builder ) {
				drawn.builder.stop();
			}
			drawn.bar.forEach( ( el ) => el.remove() );
			if ( drawn.page ) {
				releaseFrame( drawn.page );
				drawn.page.remove();
			}
		},
	};
}
