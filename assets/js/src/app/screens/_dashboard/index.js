/**
 * The Overview (the CRM's own address, no route; screen `_dashboard`): the greeting and the studio's day in
 * cards. Drawn from the resource `dashboard` (src/app/resources/dashboard.php), one operation per card, so a
 * card whose data fails shows the kit's error state and the others are drawn. The PHP page it replaces is
 * src/features/dashboard/overview-page.php. It writes nothing; the day buttons and the chart's range switch
 * act in place on data the answer already holds.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';

/** The cards' operations, in the order the page draws them (mankai_app_dashboard_cards()). */
export const CARDS = [
	'page',
	'coming_up',
	'todo',
	'money',
	'website',
	'activity',
	'actions',
];

/**
 * The operations for a visit: every card, and the words the first time.
 *
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} The operations.
 */
export function overviewOps( withWords ) {
	const ops = CARDS.map( ( op ) => ( {
		id: op,
		resource: 'dashboard',
		op,
	} ) );
	if ( withWords ) {
		ops.push( { id: 'strings', resource: 'dashboard', op: 'strings' } );
	}
	return ops;
}

/**
 * Whether an answer leaves the screen as it is: signed out, or a refused nonce (the shell tells the
 * person; nothing they see changes).
 *
 * @param {Object} results The answers.
 * @return {boolean} True when it does.
 */
function keepsScreen( results ) {
	const code =
		results.page && ! results.page.ok && results.page.error
			? results.page.error.code
			: '';
	return 'signed_out' === code || 'bad_nonce' === code;
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update(), refresh() }.
 */
export function start( ctx ) {
	let asked = 0;
	let haveWords = false;
	let drawn = false;
	const view = createView( ctx, () => load( null ) );

	/**
	 * Asks for the cards (and the words, the first time) and draws the answer.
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
				results = await ctx.ask( overviewOps( ! haveWords ) );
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
		if ( keepsScreen( results ) && drawn ) {
			ctx.setState( 'ready' );
			return;
		}
		drawn = true;
		const whole = view.draw( results );
		ctx.redrawn();
		ctx.setState( whole ? 'ready' : 'error' );
	}

	load( ctx.first && ctx.first.page ? ctx.first : null );

	return {
		stop() {
			asked++;
			view.remove();
		},
		update: () => load( null ),
		refresh: () => load( null ),
	};
}
