/**
 * The Overview's page (mankai_dashboard_overview_render(), overview-page.php): the greeting, the lines under it,
 * then two columns of cards. Left: Coming up, To do, Money. Right: Website, Activity, Quick actions. The page
 * has no command bar and no hidden heading: its heading is the greeting, and WordPress's notices go after it,
 * as wp-admin's own script puts them after the first heading of a page load.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { contentWrap, releaseFrame } from '../../kit/frame.js';
import { adoptNotices } from '../../shell/notices.js';
import { cardError } from './card.js';
import { comingUpCard } from './coming-up.js';
import { todoCard } from './todo.js';
import { moneyCard } from './money.js';
import { websiteCard } from './website.js';
import { activityCard } from './activity.js';
import { actionsCard } from './actions.js';
import { upsellCard } from '../../kit/upsell-card.js';

/** Each column's cards: the operation, how it is drawn, and its class for a card that failed. */
const COLUMNS = [
	[
		[ 'coming_up', comingUpCard, 'cp-ov-card--coming' ],
		[ 'todo', todoCard, 'cp-ov-card--todo' ],
		[ 'money', moneyCard, 'cp-ov-card--money' ],
	],
	[
		[ 'website', websiteCard, '' ],
		[ 'activity', activityCard, 'cp-ov-card--activity' ],
		[ 'actions', actionsCard, 'cp-ov-card--actions' ],
	],
];

/**
 * The greeting: the time-of-day illustration (cropped by its key), the greeting, the line under it.
 *
 * @param {Object} hero dashboard.page's hero.
 * @return {Object} { section, heading }.
 */
function heroPart( hero ) {
	const heading = h( 'h1', { class: 'cp-ov-hero__title' }, hero.title );
	const section = h(
		'section',
		{ class: 'cp-ov-hero' },
		hero.art.url
			? h( 'img', {
					class: 'cp-ov-hero__art',
					'data-art': hero.art.key,
					src: hero.art.url,
					alt: '',
					width: '224',
					height: '224',
					decoding: 'async',
				} )
			: null,
		h(
			'div',
			{ class: 'cp-ov-hero__copy' },
			heading,
			h( 'p', { class: 'cp-ov-hero__sub' }, hero.sub )
		)
	);
	return { section, heading };
}

/**
 * One line under the greeting (dashboard.page's notes), as the page prints it on mankai_dashboard_overview_notes: a
 * module's upgrade card.
 *
 * @param {Object} note { kind: 'upsell', … }.
 * @return {?HTMLElement} The line.
 */
function notePart( note ) {
	return 'upsell' === note.kind ? upsellCard( note ) : null;
}

/**
 * One card from its answer: drawn, left out (refused: someone the finance check refuses has no Money card), or
 * the kit's error state.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   answer  The card's result.
 * @param {Array}    card    [ op, draw, class ].
 * @param {Function} onRetry Asks again.
 * @return {Array} What the card adds to its column.
 */
function cardPart( ctx, answer, card, onRetry ) {
	if ( answer && answer.ok ) {
		return [ card[ 1 ]( ctx, answer.data ) ];
	}
	if ( answer && answer.error && 'forbidden' === answer.error.code ) {
		return [];
	}
	return [ cardError( ctx, card[ 2 ], answer, onRetry ) ];
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( results ), remove() }.
 */
export function createView( ctx, onRetry ) {
	const inner = h( 'div', { class: 'cp-ov' } );
	const page = h( 'div', { class: 'wrap cp-admin-wrap cp-ov-page' }, inner );
	let away = []; // What the choice dialog's script may have moved out of the page (to <body>).

	return {
		/**
		 * Draws every card from the results.
		 *
		 * @param {Object} results The answers, by operation.
		 * @return {boolean} True when every card that may be shown was drawn.
		 */
		draw( results ) {
			if ( page.isConnected ) {
				releaseFrame( page );
			} else {
				contentWrap( ctx.root ).append( page );
			}
			away.forEach( ( el ) => el.remove() );
			const top = results.page;
			let whole = true;
			let heading = null;
			const head = [];
			if ( top && top.ok ) {
				const hero = heroPart( top.data.hero );
				heading = hero.heading;
				head.push( hero.section, ...top.data.notes.map( notePart ) );
			} else {
				whole = false;
				head.push( cardError( ctx, '', top, onRetry ) );
			}
			const stacks = COLUMNS.map( ( column ) =>
				h(
					'div',
					{ class: 'cp-ov-stack' },
					column.map( ( card ) => {
						const answer = results[ card[ 0 ] ];
						whole =
							whole &&
							!! answer &&
							( answer.ok ||
								( answer.error &&
									'forbidden' === answer.error.code ) );
						return cardPart( ctx, answer, card, onRetry );
					} )
				)
			);
			replaceKids( inner, [
				head,
				h( 'div', { class: 'cp-ov-cols' }, stacks ),
			] );
			away = [ ...inner.querySelectorAll( '.cp-choice-dialog' ) ];
			if ( heading ) {
				adoptNotices( heading );
			}
			return whole;
		},
		remove() {
			releaseFrame( page );
			away.forEach( ( el ) => el.remove() );
			page.remove();
		},
	};
}
