/**
 * The walk-through page's frame (src/shared/deck-render.php): the page wrapper and its root, the centred header
 * with its downloads (links to the report handlers), the row with where the numbers come from and the range
 * switch, and the slides' container. A range change redraws only what the PHP page's script rewrote: the
 * eyebrow, the source, whether the downloads show and where they point, and the slides.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { contentWrap } from '../frame.js';
import { adoptNotices, releaseNotices } from '../../shell/notices.js';
import { deckIcon } from './parts.js';

/**
 * Where the numbers come from: a first line with its link and a smaller line under it.
 *
 * The dot between the label and the link is hidden from screen readers only after a range change: on a page load
 * the PHP page's markup filter drops its aria-hidden, while deck.js puts the range answer's source in unfiltered.
 *
 * @param {Object}  source  label, link ( text, url ) or null, sub.
 * @param {boolean} swapped Drawn for a range change.
 * @return {Element[]} The lines.
 */
function sourceLines( source, swapped ) {
	return [
		h(
			'p',
			{ class: 'cp-deck-toolbar__from' },
			h( 'i', { class: 'cp-deck-toolbar__dot', 'aria-hidden': 'true' } ),
			source.label,
			source.link
				? [
						' ',
						h(
							'span',
							{ 'aria-hidden': swapped ? 'true' : null },
							'·'
						),
						' ',
						h(
							'a',
							{
								class: 'cp-deck-toolbar__link',
								href: source.link.url,
							},
							source.link.text
						),
					]
				: null
		),
		source.sub
			? h( 'p', { class: 'cp-deck-toolbar__sub' }, source.sub )
			: null,
	];
}

/**
 * The download buttons under the header; the first is the solid one.
 *
 * @param {Object} downloads shown, links ( key, label, url, icon ).
 * @return {HTMLElement} div.cp-deck-downloads.
 */
function downloadsRow( downloads ) {
	return h(
		'div',
		{
			class: 'cp-deck-downloads',
			'data-deck-downloads': '',
			hidden: downloads.shown ? null : '',
		},
		downloads.links.map( ( link, i ) =>
			h(
				'a',
				{
					class: [
						'cp-deck-download',
						i > 0 ? 'cp-deck-download--quiet' : '',
					],
					href: link.url,
					'data-deck-link': link.key,
				},
				deckIcon( link.icon ),
				link.label
			)
		)
	);
}

/**
 * The range switch's links.
 *
 * @param {Object} toolbar label, ranges ( days, label, url, on ).
 * @return {HTMLElement} nav.cp-deck-seg.
 */
function rangeSwitch( toolbar ) {
	return h(
		'nav',
		{ class: 'cp-deck-seg', 'aria-label': toolbar.label },
		toolbar.ranges.map( ( range ) =>
			h(
				'a',
				{
					class: [ 'cp-deck-seg__link', range.on ? 'is-on' : '' ],
					href: range.url,
					'data-days': String( range.days ),
					'aria-current': range.on ? 'true' : null,
				},
				range.label
			)
		)
	);
}

/**
 * Draws the page into the mount's content wrapper.
 *
 * @param {Element} root The mount.
 * @param {Object}  deck The deck answer: days, head, toolbar (or null), slides (drawn by the caller).
 * @return {Object} { page, deck, eyebrow, downloads, source, seg, slides }: the parts a range change touches.
 */
export function deckPage( root, deck ) {
	const head = deck.head;
	const title = h( 'h1', { class: 'cp-deck-title' }, head.title );
	const parts = {
		eyebrow: h(
			'span',
			{ class: 'cp-deck-eyebrow', 'data-deck-eyebrow': '' },
			head.eyebrow
		),
		downloads: head.downloads ? downloadsRow( head.downloads ) : null,
		source: null,
		seg: null,
		slides: h( 'div', { class: 'cp-deck-slides', 'data-deck-slides': '' } ),
	};
	let toolbar = null;
	if ( deck.toolbar ) {
		parts.source = h(
			'div',
			{ class: 'cp-deck-toolbar__source', 'data-deck-source': '' },
			sourceLines( deck.toolbar.source, false )
		);
		parts.seg = rangeSwitch( deck.toolbar );
		toolbar = h(
			'div',
			{ class: 'cp-deck-toolbar' },
			parts.source,
			parts.seg
		);
	}
	parts.deck = h(
		'div',
		{ class: 'cp-deck', 'data-days': String( deck.days ) },
		h(
			'header',
			{ class: 'cp-deck-head' },
			parts.eyebrow,
			title,
			h( 'p', { class: 'cp-deck-sub' }, head.sub ),
			parts.downloads
		),
		toolbar,
		parts.slides
	);
	parts.page = h(
		'div',
		{ class: 'wrap cp-admin-wrap cp-deck-page' },
		parts.deck
	);
	contentWrap( root ).append( parts.page );
	// WordPress's notices go after the page's first heading, as common.js puts them on a page load.
	adoptNotices( title );
	return parts;
}

/**
 * What a range change rewrites outside the slides: the eyebrow, the source, the downloads' visibility and
 * addresses, and the root's range.
 *
 * @param {Object} parts From deckPage().
 * @param {Object} deck  The new deck answer.
 */
export function deckRewrite( parts, deck ) {
	parts.deck.setAttribute( 'data-days', String( deck.days ) );
	parts.eyebrow.textContent = deck.head.eyebrow;
	if ( parts.source && deck.toolbar ) {
		replaceKids( parts.source, sourceLines( deck.toolbar.source, true ) );
	}
	if ( parts.downloads && deck.head.downloads ) {
		parts.downloads.hidden = ! deck.head.downloads.shown;
		deck.head.downloads.links.forEach( ( link ) => {
			parts.downloads
				.querySelectorAll( '[data-deck-link]' )
				.forEach( ( a ) => {
					if ( a.getAttribute( 'data-deck-link' ) === link.key ) {
						a.setAttribute( 'href', link.url );
					}
				} );
		} );
	}
}

/**
 * Takes the page away, keeping the page load's notices for the next screen.
 *
 * @param {Object} parts From deckPage().
 */
export function deckRemove( parts ) {
	releaseNotices( parts.page );
	parts.page.remove();
}
