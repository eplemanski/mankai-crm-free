/**
 * Today's Tasks (route `tasks`): the page that gives the deck an address, a card with a button that opens it. The
 * deck itself is not drawn here: it is the overlay the shell prints on every page, run by the deck's own scripts
 * (assets/js/todays-tasks-deck*.js), which open from any `[data-minibrain-open]` by one delegated click. Drawn from
 * the resource `tasks` (src/app/resources/tasks.php); the PHP page it replaces is mankai_minibrain_tasks_page().
 */
import { h } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap } from '../../kit/frame.js';
import { errorState } from '../../kit/error-state.js';
import { titleBar } from '../../kit/title-bar.js';

/**
 * Draws the page.
 *
 * @param {Object} ctx The screen's context.
 */
function draw( ctx ) {
	setCommandBar( ctx.root, titleBar( ctx.t( 'bar_title' ) ) );
	contentWrap( ctx.root ).append(
		h(
			'div',
			{ class: 'cp-admin-card' },
			h( 'h1', null, ctx.t( 'heading' ) ),
			h( 'p', null, ctx.t( 'intro' ) ),
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--primary',
					'data-minibrain-open': true,
					'aria-haspopup': 'dialog',
				},
				ctx.t( 'open' )
			)
		)
	);
}

/**
 * Starts the screen: its words come printed with the page, or in one request on a visit in place.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop }.
 */
export function start( ctx ) {
	let error = null;

	/**
	 * Asks for the words (once printed with the page, they are not asked for again) and draws the page, or
	 * the error state with a way to try again.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async function load( first ) {
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( [
					{ id: 'strings', resource: 'tasks', op: 'strings' },
				] );
			} catch {
				return; // The screen was left before the answer came.
			}
		}
		const words = results.strings;
		if ( error ) {
			error.remove();
			error = null;
		}
		if ( words && words.ok ) {
			ctx.addStrings( words.data );
			draw( ctx );
			ctx.setState( 'ready' );
			return;
		}
		error = errorState( ctx, {
			title: ctx.t( 'load_failed' ),
			text: words && words.error ? words.error.message : '',
			retry: ctx.t( 'retry' ),
			onRetry: () => load( null ),
		} );
		contentWrap( ctx.root ).append( error );
		ctx.setState( 'error' );
	}

	load( ctx.first );
	return { stop() {} };
}
