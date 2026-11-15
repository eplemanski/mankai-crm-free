/**
 * The walk-through's range switch in place (deck.js pick() and apply()): a range click marks the range at once,
 * fades the slides out, asks the resource for that range, waits until the fade has had 220 ms, then puts the new
 * slides, eyebrow, source and download links in and writes the range into the address, replacing the entry as the
 * PHP page does. A range that does not come back puts the previous one back and says so for four seconds.
 */
import { replaceKids } from '../../shell/dom.js';
import { deckRewrite } from './page.js';
import { deckParts } from './parts.js';

const LEAVE = 220;

/**
 * Whether an answer leaves the screen as it is: signed out, or a refused nonce (the shell tells the person).
 *
 * @param {Object} result An operation's result.
 * @return {boolean} True when it does.
 */
export function keepsScreen( result ) {
	const code = result && ! result.ok && result.error ? result.error.code : '';
	return 'signed_out' === code || 'bad_nonce' === code;
}

/**
 * Puts another range's answer in, or the previous range back when it did not come.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} s      The screen's state (parts, motion, params, switched).
 * @param {Object} turn   The pick: id, shown (the page it was made on), link, previous, started.
 * @param {Object} answer The deck operation's result.
 */
function land( ctx, s, turn, answer ) {
	const { shown } = turn;
	const done = () => {
		shown.slides.classList.remove( 'is-leaving' );
		shown.deck.removeAttribute( 'aria-busy' );
	};
	if ( ! answer || ! answer.ok ) {
		s.motion.mark( shown.seg, turn.previous );
		done();
		if ( ! keepsScreen( answer ) ) {
			s.motion.flash( shown.seg, ctx.t( 'failed' ) );
		}
		return;
	}
	// Let the old slides finish fading before the new ones come in.
	const wait = Math.max( 0, LEAVE - ( Date.now() - turn.started ) );
	ctx.timer( () => {
		if ( turn.id !== s.switched || shown !== s.parts ) {
			return;
		}
		replaceKids( shown.slides, deckParts( answer.data.slides ) );
		deckRewrite( shown, answer.data );
		ctx.replaceAddress( turn.link.href, { follow: false } );
		s.params = Object.assign( {}, s.params, {
			range: String( answer.data.days ),
		} );
		done();
		s.motion.reveal( shown.slides );
	}, wait );
}

/**
 * Another range, in place.
 *
 * @param {Object}  ctx  The screen's context.
 * @param {Object}  s    The screen's state.
 * @param {Object}  deps { ops( range ), words( results ) }.
 * @param {Element} link The range's link.
 */
export function pickRange( ctx, s, deps, link ) {
	const shown = s.parts;
	const turn = {
		id: ++s.switched,
		shown,
		link,
		previous: shown.seg.querySelector( '.cp-deck-seg__link.is-on' ),
		started: Date.now(),
	};
	s.motion.mark( shown.seg, link );
	shown.slides.classList.add( 'is-leaving' );
	shown.deck.setAttribute( 'aria-busy', 'true' );
	ctx.ask( deps.ops( Number( link.getAttribute( 'data-days' ) ) ) ).then(
		( results ) => {
			if ( turn.id === s.switched && shown === s.parts ) {
				deps.words( results );
				land( ctx, s, turn, results.deck );
			}
		},
		() => {} // The screen was left.
	);
}
