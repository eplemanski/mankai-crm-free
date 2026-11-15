/**
 * Forms (route `forms`): one card per session type questionnaire, the contact form's card and the folded group of
 * inactive types, with a search in the bar. Drawn from the resource `forms` (src/app/resources/forms.php); the PHP
 * page it replaces is src/features/forms/forms-hub.php. A card opens the form builder by an ordinary link.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { copyFrom } from './find.js';
import {
	listOps,
	controlMarker,
	bindControls,
	keepsScreen,
} from '../../kit/list-screen.js';

const RESOURCE = 'forms';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	let asked = 0;
	let haveWords = false;
	let drawn = false;
	const controls = new WeakMap();
	const view = createView( ctx, controlMarker( controls )( null ), () =>
		load( null )
	);

	/**
	 * Asks for the cards (and the words, the first time) and draws them.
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
				results = await ctx.ask( listOps( RESOURCE, {}, ! haveWords ) );
			} catch {
				return; // The screen was left: nothing to draw.
			}
		}
		if ( id !== asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
			haveWords = true;
		}
		if ( keepsScreen( results.list ) && drawn ) {
			// Signed out or a refused nonce: the shell says so; what is on screen stays as it is.
			ctx.setState( 'ready' );
			return;
		}
		drawn = true;
		view.draw( results.list );
		ctx.setState( results.list.ok ? 'ready' : 'error' );
	}

	bindControls( ctx, controls, {
		copy: ( row, button ) => copyFrom( ctx, button, ctx.t( 'copied' ) ),
	} );
	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			view.remove();
		},
		update: () => load( null ),
		refresh: () => load( null ),
	};
}
