/**
 * A records list's empty state (KIT-CATALOG section 15). The page's own classes come after the shared
 * ones; the live-list hook PHP adds (data-cp-live-links) is left out: the router owns that job.
 */
import { h } from '../shell/dom.js';

/**
 * The call to action under an empty state's words.
 *
 * @param {Object} spec { url, label, variant } for a link (secondary by default); { button: true, variant, classes, label } for a button.
 * @return {HTMLElement} The link or button.
 */
function cta( spec ) {
	if ( spec.button ) {
		return h(
			'button',
			{
				type: 'button',
				class: [
					'crm-btn crm-btn--' + ( spec.variant || 'secondary' ),
					'crm-empty__cta',
					spec.classes || '',
				],
			},
			spec.label
		);
	}
	return h(
		'a',
		{
			href: spec.url,
			class:
				'crm-btn crm-btn--' +
				( spec.variant || 'secondary' ) +
				' crm-empty__cta',
		},
		spec.label
	);
}

/**
 * The empty state's picture: the illustration PHP chose, else the dashicon, else nothing.
 *
 * @param {Object} spec emptyState()'s spec.
 * @return {HTMLElement|null} The picture.
 */
function artOf( spec ) {
	if ( spec.art ) {
		return h( 'img', {
			class:
				'cp-illust cp-illust--' +
				spec.art.placement +
				' crm-empty__illust',
			src: spec.art.src,
			alt: '',
			width: String( spec.art.size ),
			height: String( spec.art.size ),
			decoding: 'async',
			'aria-hidden': 'true',
		} );
	}
	return spec.icon
		? h( 'span', {
				class:
					'dashicons dashicons-' +
					spec.icon +
					' crm-empty__icon-dash',
				'aria-hidden': 'true',
			} )
		: null;
}

/**
 * The empty state.
 *
 * @param {Object}  spec
 * @param {string}  spec.icon  A dashicon name (search for a filtered list, list-view otherwise); '' for a state that
 *                             prints no icon (the Documents list's no-match row).
 * @param {string}  spec.title The title.
 * @param {?string} spec.text  The text under it; null for none.
 * @param {Object}  spec.cta   { url, label, variant }: a link (secondary by default: Clear filters), or null. With `button` set it is a
 *                             <button type="button"> of `variant` (default secondary) with its own `classes` (the
 *                             quick responses' New template).
 * @param {string}  spec.extra The page's own classes.
 * @param {Object}  spec.art   A picture in place of the icon (mankai_illust_empty_markup()): { src, placement, size },
 *                             all from PHP; null or left out for the icon.
 * @return {HTMLElement} `div.crm-empty.crm-empty--ap-list[role=status]`.
 */
export function emptyState( spec ) {
	return h(
		'div',
		{
			class: [ 'crm-empty crm-empty--ap-list', spec.extra || '' ],
			role: 'status',
		},
		artOf( spec ),
		h( 'p', { class: 'crm-empty__title' }, spec.title ),
		null === spec.text
			? null
			: h( 'p', { class: 'crm-empty__text' }, spec.text ),
		spec.cta ? cta( spec.cta ) : null
	);
}
