/**
 * A walk-through screen (Money review, Website analytics): the whole page from one resource's `deck` answer, with
 * the range switch in place (./switch.js) and the motion (./motion.js). The PHP page's script (assets/js/deck.js)
 * is never on an app route; these files are the one owner of what it did there (KIT-CATALOG, "Behaviour owners").
 *
 * Every figure, word and measurement is PHP's (src/shared/deck.php); these files draw and move.
 */
import { replaceKids } from '../../shell/dom.js';
import { errorState } from '../error-state.js';
import { drawRefusal, isRefusal } from '../refusal.js';
import { deckPage, deckRemove } from './page.js';
import { deckParts } from './parts.js';
import { deckMotion, followPick } from './motion.js';
import { pickRange, keepsScreen } from './switch.js';

/**
 * The operations for a range: the deck, and the words the first time.
 *
 * @param {Object}                  s     The screen's state.
 * @param {string|number|undefined} range The range asked for (none: the resource's own default).
 * @return {Object[]} The operations.
 */
function deckOps( s, range ) {
	const list = [
		{
			id: 'deck',
			resource: s.resource,
			op: 'deck',
			args: undefined === range ? {} : { range },
		},
	];
	if ( ! s.haveWords ) {
		list.push( {
			id: 'strings',
			resource: s.resource,
			op: 'strings',
			args: {},
		} );
	}
	return list;
}

/**
 * Takes the words an answer brought.
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} s       The screen's state.
 * @param {Object} results The answer.
 */
function takeWords( ctx, s, results ) {
	if ( results.strings && results.strings.ok ) {
		ctx.addStrings( results.strings.data );
		s.haveWords = true;
	}
}

/**
 * Takes away what the screen drew.
 *
 * @param {Object} s The screen's state.
 */
function clear( s ) {
	if ( s.motion ) {
		s.motion.stop();
		s.motion = null;
	}
	if ( s.parts ) {
		deckRemove( s.parts );
		s.parts = null;
	}
	if ( s.error ) {
		s.error.remove();
		s.error = null;
	}
}

/**
 * Draws a whole page from a deck answer, as a page load shows it.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} s    The screen's state.
 * @param {Object} deck The deck answer's data.
 */
function draw( ctx, s, deck ) {
	clear( s );
	s.parts = deckPage( ctx.root, deck );
	replaceKids( s.parts.slides, deckParts( deck.slides ) );
	s.motion = deckMotion( ctx, s.parts.deck );
	if ( s.parts.seg ) {
		s.motion.thumb( s.parts.seg );
	}
	s.motion.ready();
	s.motion.reveal( s.parts.slides );
}

/**
 * Asks for the page (and the words, the first time) and draws it, or the error state.
 *
 * @param {Object}      ctx   The screen's context.
 * @param {Object}      s     The screen's state.
 * @param {Object|null} first Results printed with the page.
 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
 */
async function load( ctx, s, first ) {
	const id = ++s.asked;
	s.switched++;
	ctx.setState( 'loading' );
	let results = first;
	if ( ! results ) {
		try {
			results = await ctx.ask( deckOps( s, s.params.range ) );
		} catch {
			return; // The screen was left.
		}
	}
	if ( id !== s.asked ) {
		return;
	}
	takeWords( ctx, s, results );
	if ( results.deck && results.deck.ok ) {
		draw( ctx, s, results.deck.data );
		ctx.setState( 'ready' );
		return;
	}
	if ( s.refusal && isRefusal( results.deck ) ) {
		clear( s ); // A person the finance check refuses: PHP's own words, as its page printed them.
		s.error = drawRefusal( ctx, results.deck, s.refusal );
		ctx.setState( 'ready' );
		return;
	}
	if ( keepsScreen( results.deck ) && s.parts ) {
		return; // The shell tells the person; what they see stays.
	}
	clear( s );
	s.error = errorState( ctx, {
		title: ctx.t( 'load_failed' ),
		text:
			results.deck && results.deck.error
				? results.deck.error.message
				: '',
		retry: ctx.t( 'retry' ),
		onRetry: () => load( ctx, s, null ),
	} );
	ctx.root.append( s.error );
	ctx.setState( 'error' );
}

/**
 * Starts a walk-through screen.
 *
 * @param {Object} ctx      The screen's context.
 * @param {string} resource The resource that answers `deck` and `strings`.
 * @param {string} refusal  How a person the door refuses is shown (kit/refusal.js `die` or `card`); none: the error state.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function deckScreen( ctx, resource, refusal ) {
	const s = {
		resource,
		refusal: refusal || '',
		params: ctx.params,
		asked: 0,
		switched: 0,
		haveWords: false,
		parts: null,
		motion: null,
		error: null,
	};
	const deps = {
		ops: ( range ) => deckOps( s, range ),
		words: ( results ) => takeWords( ctx, s, results ),
	};
	ctx.on( ctx.root, 'click', ( event ) => {
		const seg = s.parts && s.parts.seg;
		const link =
			seg && event.target instanceof Element
				? event.target.closest( '.cp-deck-seg__link' )
				: null;
		// As deck.js: a click with a key that opens elsewhere, or another button, is left to the browser.
		if (
			! link ||
			! seg.contains( link ) ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.button > 0
		) {
			return;
		}
		event.preventDefault();
		if ( ! link.classList.contains( 'is-on' ) ) {
			pickRange( ctx, s, deps, link );
		}
	} );
	ctx.on( ctx.root, 'change', ( event ) => {
		if (
			event.target instanceof Element &&
			event.target.matches( 'select[data-deck-pick]' )
		) {
			followPick( event.target );
		}
	} );
	load( ctx, s, ctx.first && ctx.first.deck ? ctx.first : null );
	return {
		stop() {
			s.asked++;
			s.switched++;
			clear( s );
		},
		update( next ) {
			s.params = next;
			return load( ctx, s, null );
		},
		refresh: () => load( ctx, s, null ),
	};
}
