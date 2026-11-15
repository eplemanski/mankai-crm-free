/**
 * Files home (route `studio-storage`): where the space goes, what was added lately, and the folders. Drawn from
 * the resource `files` (src/app/resources/files-home.php); the PHP page it replaces is
 * src/features/studio-storage/home-page.php and home-cards.php.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { createCounter } from './count.js';
import { bindPlan } from './plan.js';
import { fitCards } from './fit.js';
import { scanFilesThumbs } from '../../shell/legacy.js';

const RESOURCE = 'files';

/**
 * The operations that ask for the home (and the words, the first time).
 *
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} Operations.
 */
function viewOps( withWords ) {
	const ops = [
		{ id: 'view', resource: RESOURCE, op: 'files-home', args: {} },
	];
	if ( withWords ) {
		ops.push( {
			id: 'strings',
			resource: RESOURCE,
			op: 'strings',
			args: {},
		} );
	}
	return ops;
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	let asked = 0;
	let haveWords = false;
	let fit = null;
	let load = null;
	const view = createView( ctx, () => load( null ) );

	/**
	 * Binds what the drawn page does: Count again, Plan size and the fitting of the cards.
	 *
	 * @param {Object} drawn { page, home } from the view.
	 */
	function bind( drawn ) {
		const recount = ctx.root.querySelector( '#cp-files-recount' );
		const stamp = ctx.root.querySelector( '#cp-files-counted' );
		const doc = ctx.root.ownerDocument;
		const say = ( percent ) => {
			const text = ctx.t( 'counting', { percent } );
			stamp.textContent = text;
			const words = doc.getElementById( 'cp-files-counting-words' );
			const bar = doc.getElementById( 'cp-files-counting-bar' );
			if ( words ) {
				words.textContent = text;
			}
			if ( bar ) {
				bar.style.setProperty( '--cp-files-share', percent + '%' );
			}
		};
		const counter = createCounter( ctx, {
			say,
			start() {
				recount.disabled = true;
				recount.classList.add( 'is-busy' );
			},
			stop() {
				recount.disabled = false;
				recount.classList.remove( 'is-busy' );
				stamp.textContent = ctx.t( 'count_failed' );
			},
			done: () => load( null ),
		} );
		ctx.on( recount, 'click', () => counter.run( true ) );
		const plan = ctx.root.querySelector( '#cp-files-plan' );
		if ( plan ) {
			if (
				window.mankaiPortalDialog &&
				window.mankaiPortalDialog.prompt
			) {
				bindPlan( ctx, plan, drawn.home.plan, () => load( null ) );
			} else {
				// Nothing to ask with: no button that does nothing.
				plan.hidden = true;
			}
		}
		fit = fitCards( ctx, drawn.page );
		scanFilesThumbs( drawn.page );
		if ( drawn.home.count.running ) {
			counter.run( false );
		}
	}

	/**
	 * Asks for the home (and the words, the first time) and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	load = async ( first ) => {
		const id = ++asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( viewOps( ! haveWords ) );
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
		if ( fit ) {
			fit.stop();
			fit = null;
		}
		const drawn = view.draw( results.view );
		if ( drawn ) {
			bind( drawn );
		}
		ctx.redrawn();
		ctx.setState( drawn ? 'ready' : 'error' );
	};

	load( ctx.first && ctx.first.view ? ctx.first : null );

	return {
		stop() {
			asked++;
			if ( fit ) {
				fit.stop();
			}
			view.remove();
		},
		update() {
			return load( null );
		},
		refresh: () => load( null ),
	};
}
