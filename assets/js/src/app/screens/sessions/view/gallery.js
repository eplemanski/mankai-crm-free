/**
 * The session view's Client gallery card (mankai_portal_session_render_gallery_card(), src/features/sessions/
 * view-parts.php): the state pill, the gallery's name, one line about what it holds, when the photos are due and the
 * links. Everything it says arrives as the text the PHP page shows; the due line and the details it opens are
 * kit/side-panel.js's, for any `.cp-sv-panel-trigger[data-cp-panel]`.
 *
 *   <section class="cp-sv-side-card cp-sv-side-card--gallery" aria-labelledby="cp-sv-sess-gal-heading">
 *     <div class="cp-sv-side-card__head"><h2 id="…" class="cp-sv-side-card__title">Client gallery</h2>
 *       [<span class="cp-admin-status cp-admin-status--{pill class}">…</span>]</div>
 *     <div class="cp-sv-side-card__body">
 *       with a gallery: <p class="cp-sv-side-gallery__title-row">{<a|span> class="cp-sv-side-gallery__name"}</p>
 *         <p class="cp-sv-side-card__muted">meta</p>[due button]
 *         <div class="cp-sv-side-card__acts">Open gallery[, Deliver]</div>
 *       without: <p class="cp-sv-side-card__lede">…</p>[due button][<div …__acts>Create gallery</div>]
 *   </section>
 */
import { h, svg } from '../../../shell/dom.js';
import { statusPill } from '../../../kit/status-pill.js';
import { partUrl } from '../../../kit/part-attrs.js';

const DUE_ICON = {
	viewBox: '0 0 24 24',
	width: '16',
	height: '16',
	fill: 'none',
	stroke: 'currentColor',
	'stroke-width': '2',
	'stroke-linecap': 'round',
	'stroke-linejoin': 'round',
	'aria-hidden': 'true',
	focusable: 'false',
};

/**
 * The calendar icon on the due line (the same fixed paths as mankai_portal_session_details_icon( 'calendar' )).
 *
 * @return {SVGElement} The icon.
 */
function dueIcon() {
	return svg(
		'svg',
		DUE_ICON,
		svg( 'rect', { x: '3', y: '4', width: '18', height: '18', rx: '2' } ),
		svg( 'path', { d: 'M16 2v4M8 2v4M3 10h18' } ),
		svg( 'path', { d: 'm9 16 2 2 4-4' } )
	);
}

/**
 * The line that says when the photos are due; it opens Edit session details.
 *
 * @param {?Object}  due { text, late }.
 * @param {Function} t   The screen's words.
 * @return {?HTMLElement} The button.
 */
function dueLine( due, t ) {
	if ( ! due ) {
		return null;
	}
	return h(
		'button',
		{
			type: 'button',
			class:
				'cp-sv-side-gallery__due cp-sv-panel-trigger' +
				( due.late ? ' cp-sv-side-gallery__due--late' : '' ),
			'data-cp-panel': 'package',
			'data-cp-panel-title': t( 'gallery_due_panel' ),
			title: t( 'gallery_due_title' ),
		},
		h( 'span', { class: 'cp-sv-side-gallery__due-ico' }, dueIcon() ),
		h( 'span', { class: 'cp-sv-side-gallery__due-text' }, due.text )
	);
}

/**
 * The gallery's name, linked when it has an address.
 *
 * @param {Object} data The card's data.
 * @return {HTMLElement} The line.
 */
function nameRow( data ) {
	return h(
		'p',
		{ class: 'cp-sv-side-gallery__title-row' },
		'' !== data.url
			? h(
					'a',
					{
						class: 'cp-sv-side-gallery__name',
						href: partUrl( data.url ),
					},
					data.name
				)
			: h( 'span', { class: 'cp-sv-side-gallery__name' }, data.name )
	);
}

/**
 * The card's body for a session with a gallery.
 *
 * @param {Object}   data The card's data.
 * @param {Function} t    The screen's words.
 * @return {Array<?HTMLElement>} The body's children.
 */
function withGallery( data, t ) {
	return [
		nameRow( data ),
		h( 'p', { class: 'cp-sv-side-card__muted' }, data.meta ),
		dueLine( data.due, t ),
		h(
			'div',
			{ class: 'cp-sv-side-card__acts' },
			h(
				'a',
				{
					class: 'crm-btn crm-btn--secondary crm-btn--sm',
					href: partUrl( data.url ),
				},
				t( 'gallery_open' )
			),
			'' !== data.deliver_url
				? h(
						'a',
						{
							href: partUrl( data.deliver_url ),
							class: 'crm-btn crm-btn--primary crm-btn--sm cp-sv-gallery-deliver-btn',
						},
						t( 'gallery_deliver' )
					)
				: null
		),
	];
}

/**
 * The card's body for a session with no gallery yet.
 *
 * @param {Object}   data The card's data.
 * @param {Function} t    The screen's words.
 * @return {Array<?HTMLElement>} The body's children.
 */
function withoutGallery( data, t ) {
	return [
		h( 'p', { class: 'cp-sv-side-card__lede' }, t( 'gallery_lede' ) ),
		dueLine( data.due, t ),
		'' !== data.create_url
			? h(
					'div',
					{ class: 'cp-sv-side-card__acts' },
					h(
						'a',
						{
							class: 'crm-btn crm-btn--primary crm-btn--sm',
							href: partUrl( data.create_url ),
						},
						t( 'gallery_create' )
					)
				)
			: null,
	];
}

/**
 * Draws the card.
 *
 * @param {Object}   data { has, pill, name, url, meta, due, create_url, deliver_url }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function galleryCard( data, t ) {
	return h(
		'section',
		{
			class: 'cp-sv-side-card cp-sv-side-card--gallery',
			'aria-labelledby': 'cp-sv-sess-gal-heading',
		},
		h(
			'div',
			{ class: 'cp-sv-side-card__head' },
			h(
				'h2',
				{
					id: 'cp-sv-sess-gal-heading',
					class: 'cp-sv-side-card__title',
				},
				t( 'gallery_title' )
			),
			data.pill
				? statusPill( {
						label: data.pill.label,
						tones: [ data.pill.class ],
					} )
				: null
		),
		h(
			'div',
			{ class: 'cp-sv-side-card__body' },
			...( data.has ? withGallery( data, t ) : withoutGallery( data, t ) )
		)
	);
}
