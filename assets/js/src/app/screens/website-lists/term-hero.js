/**
 * The category popup's hero image field (taxonomy-manage-sections.php,
 * mankai_website_taxonomy_manage_echo_modal_hero_field()), with what website-taxonomy-hero.js does on the
 * PHP page: the card shows the chosen picture or the empty drawing, Choose opens WordPress's media
 * library chooser (kit/media-picker.js), Remove empties it. The hidden field posts the attachment id.
 */
import { h, svg, replaceKids } from '../../shell/dom.js';
import { mediaPicker } from '../../kit/media-picker.js';

/**
 * The empty card's drawing and words (mankai_website_taxonomy_manage_hero_labels()).
 *
 * @param {string} label "Add hero image".
 * @return {HTMLElement} `span.mk-featured-card__empty`.
 */
function emptyDrawing( label ) {
	return h(
		'span',
		{ class: 'mk-featured-card__empty', 'aria-hidden': 'true' },
		svg(
			'svg',
			{
				viewBox: '0 0 24 24',
				width: '28',
				height: '28',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '1.6',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
			},
			svg( 'rect', {
				x: '3',
				y: '5',
				width: '18',
				height: '14',
				rx: '2',
			} ),
			svg( 'circle', { cx: '9', cy: '10', r: '1.6' } ),
			svg( 'path', { d: 'm21 16-4.5-4.5L9 19' } )
		),
		h( 'span', { class: 'mk-featured-card__empty-label' }, label )
	);
}

/**
 * The hero card's elements, empty.
 *
 * @param {Function} t Words.
 * @return {Object} { input, preview, cta, choose, remove, card }.
 */
function heroParts( t ) {
	const input = h( 'input', {
		type: 'hidden',
		name: 'term_hero_image',
		id: 'mk-tax-modal-hero-id',
		value: '',
	} );
	const preview = h(
		'span',
		{ class: 'mk-featured-card__preview', 'data-mk-tax-hero-preview': '' },
		emptyDrawing( t( 'hero_empty' ) )
	);
	const cta = h(
		'span',
		{ class: 'mk-featured-card__cta-label', 'data-mk-tax-hero-cta': '' },
		t( 'hero_empty' )
	);
	const choose = h(
		'button',
		{
			type: 'button',
			class: 'mk-featured-card__surface mk-tax-modal-hero-select',
			id: 'mk-tax-modal-hero-select',
			'aria-label': t( 'hero_empty' ),
		},
		preview,
		h( 'span', { class: 'mk-featured-card__cta' }, cta )
	);
	const remove = h(
		'button',
		{
			type: 'button',
			class: 'mk-featured-card__remove mk-tax-modal-hero-remove',
			'aria-label': t( 'hero_remove' ),
			hidden: true,
		},
		h( 'span', {
			class: 'dashicons dashicons-trash',
			'aria-hidden': 'true',
		} )
	);
	const card = h(
		'div',
		{ class: 'mk-featured-card is-empty', 'data-mk-tax-hero-card': '' },
		choose,
		remove
	);
	return { input, preview, cta, choose, remove, card };
}

/**
 * The hero field.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { field, apply( id, url ), value(), reset(), choosing() }.
 */
export function heroField( ctx ) {
	const t = ctx.t;
	const { input, preview, cta, choose, remove, card } = heroParts( t );
	const field = h(
		'div',
		{ class: 'cp-pe-field mk-theme-cpt-field' },
		h( 'label', { for: 'mk-tax-modal-hero-select' }, t( 'hero_label' ) ),
		h(
			'div',
			{ class: 'mankai-cat-hero-field mk-tax-modal-hero-field' },
			input,
			card,
			h( 'p', { class: 'cp-shell-popup__hint' }, t( 'hero_hint' ) )
		)
	);
	// As website-taxonomy-hero.js applyHero(): the picture or the empty drawing, the words, Remove.
	const apply = ( id, url ) => {
		input.value = id ? String( id ) : '';
		const on = Boolean( url );
		replaceKids(
			preview,
			on
				? h( 'img', {
						src: url,
						alt: '',
						class: 'mk-tax-modal-hero-preview mk-featured-preview-img',
					} )
				: emptyDrawing( t( 'hero_empty' ) )
		);
		card.classList.toggle( 'is-empty', ! on );
		cta.textContent = on ? t( 'hero_change' ) : t( 'hero_empty' );
		choose.setAttribute(
			'aria-label',
			on ? t( 'hero_change' ) : t( 'hero_empty' )
		);
		remove.hidden = ! on;
		remove.style.display = on ? '' : 'none';
	};
	let choosing = false;
	const picker = mediaPicker( {
		title: t( 'hero_title' ),
		button: t( 'hero_use' ),
		type: 'image',
	} );
	ctx.on( choose, 'click', async ( event ) => {
		event.preventDefault();
		event.stopPropagation();
		choosing = true;
		const picked = await picker.open();
		choosing = false;
		if ( picked ) {
			apply( picked.id, picked.url );
		}
	} );
	ctx.on( remove, 'click', ( event ) => {
		event.preventDefault();
		event.stopPropagation();
		apply( 0, '' );
	} );
	return {
		field,
		apply,
		value: () => Number( input.value ) || 0,
		// As a page load leaves it: empty, Remove hidden by its attribute only.
		reset() {
			apply( 0, '' );
			remove.removeAttribute( 'style' );
		},
		// The chooser is open (its Escape closes it before the popup hears the key).
		choosing: () => choosing,
	};
}
