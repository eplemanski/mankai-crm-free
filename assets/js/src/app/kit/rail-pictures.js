/**
 * The rail's picture fields (the website content editors, KIT-CATALOG section 21): the cover card (one picture:
 * choose, change, remove) and the picture list (many: add, clear, remove one, drag to reorder). Both choose through
 * the media picker (kit/media-picker.js, WordPress's own library) and keep the hidden input the form posts in step
 * with what is shown. The markup is the PHP editor's (editor-chrome.php's card layout, offering-edit-sections.php's
 * gallery panel).
 */
import { h, svg } from '../shell/dom.js';
import { mediaPicker } from './media-picker.js';
import { closeIcon, railHead } from './rail-fields.js';

/**
 * The empty picture's drawing.
 *
 * @param {string} label The words under it.
 * @return {HTMLElement} `span.mk-featured-card__empty`.
 */
function emptyPicture( label ) {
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
 * The cover card: a hidden input holding the attachment id, the picture (or the empty drawing) as a button that opens
 * the library, and a remove button.
 *
 * @param {Object}   spec { id, url, name, inputId, ids (the preview, set and remove buttons' ids; the cover card's by
 *                        default), attrs (the card's and the label's data attributes), t: { add, change, remove, title, button } }.
 * @param {Function} on   The screen's listener adder.
 * @return {HTMLElement[]} [ the hidden input, the card ].
 */
export function coverCard( spec, on ) {
	const t = spec.t;
	const ids = Object.assign(
		{
			preview: 'mk-featured-preview',
			set: 'mk-set-featured',
			remove: 'mk-remove-featured',
		},
		spec.ids
	);
	const attrs = Object.assign(
		{ card: 'data-mk-featured-card', label: 'data-mk-featured-cta' },
		spec.attrs
	);
	const input = h( 'input', {
		type: 'hidden',
		name: spec.name,
		id: spec.inputId,
		value: spec.id ? String( spec.id ) : '',
	} );
	const filled = Boolean( spec.url );
	const preview = h(
		'span',
		{
			id: ids.preview,
			class: 'mk-featured-preview-wrap mk-featured-card__preview',
			'data-mk-featured-img-class': 'mk-featured-preview-img',
		},
		filled
			? h( 'img', {
					src: spec.url,
					alt: '',
					class: 'mk-featured-preview-img',
				} )
			: emptyPicture( t.add )
	);
	const cta = h(
		'span',
		{ class: 'mk-featured-card__cta-label', [ attrs.label ]: '' },
		filled ? t.change : t.add
	);
	const surface = h(
		'button',
		{
			type: 'button',
			class: 'mk-featured-card__surface',
			id: ids.set,
			'aria-label': filled ? t.change : t.add,
		},
		preview,
		h( 'span', { class: 'mk-featured-card__cta' }, cta )
	);
	const remove = h(
		'button',
		{
			type: 'button',
			class: 'mk-featured-card__remove',
			id: ids.remove,
			'aria-label': t.remove,
			hidden: filled ? null : true,
		},
		closeIcon()
	);
	const card = h(
		'div',
		{
			class: [ 'mk-featured-card', { 'is-empty': ! filled } ],
			[ attrs.card ]: '',
		},
		surface,
		remove
	);
	bindCover( { input, preview, card, cta, surface, remove }, t, on );
	return [ input, card ];
}

/**
 * The cover card's two buttons: choose a picture from the library, or take it away.
 *
 * @param {Object}   p  { input, preview, card, cta, surface, remove }.
 * @param {Object}   t  The card's words.
 * @param {Function} on The screen's listener adder.
 */
function bindCover( p, t, on ) {
	const picker = mediaPicker( { title: t.title, button: t.button } );
	const changed = () =>
		p.input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	on( p.surface, 'click', async () => {
		const chosen = await picker.open();
		if ( ! chosen ) {
			return;
		}
		p.input.value = String( chosen.id );
		p.preview.replaceChildren(
			h( 'img', {
				src: chosen.url,
				alt: '',
				class: 'mk-featured-preview-img',
			} )
		);
		p.card.classList.remove( 'is-empty' );
		p.cta.textContent = t.change;
		p.surface.setAttribute( 'aria-label', t.change );
		p.remove.hidden = false;
		p.remove.style.display = '';
		changed();
	} );
	on( p.remove, 'click', ( e ) => {
		e.stopPropagation();
		p.input.value = '';
		p.preview.replaceChildren( emptyPicture( t.add ) );
		p.card.classList.add( 'is-empty' );
		p.cta.textContent = t.add;
		p.surface.setAttribute( 'aria-label', t.add );
		p.remove.hidden = true;
		p.remove.style.display = 'none';
		changed();
	} );
}

/**
 * One picture in the list: draggable, with its remove button.
 *
 * @param {Object} item { id, url, ar (its shape, for a masonry list) }.
 * @param {Object} t    { remove, remove_image }.
 * @param {Object} tags { item (`div`, or `li` in a list), shaped (whether it carries --ar) }.
 * @return {HTMLElement} `.mk-gallery-thumb`.
 */
function thumb( item, t, tags ) {
	return h(
		tags.item,
		{
			class: 'mk-gallery-thumb',
			'data-id': String( item.id ),
			style: tags.shaped ? `--ar:${ item.ar || '1' }` : null,
			draggable: 'true',
		},
		h( 'img', {
			src: item.url,
			alt: '',
			loading: 'lazy',
			decoding: 'async',
			draggable: 'false',
		} ),
		h(
			'button',
			{
				type: 'button',
				class: 'mk-gallery-remove mk-session-rail-icon-btn',
				draggable: 'false',
				title: t.remove,
				'aria-label': t.remove_image,
			},
			closeIcon()
		)
	);
}

/**
 * A plain text button of the picture list.
 *
 * @param {string} id    Its id (none when empty).
 * @param {string} cls   Its classes.
 * @param {string} text  Its words.
 * @param {Object} extra More attributes.
 * @return {HTMLElement} The button.
 */
function textButton( id, cls, text, extra ) {
	return h(
		'button',
		Object.assign( { type: 'button', id: id || null, class: cls }, extra ),
		text
	);
}

/**
 * Drag to reorder: a picture dragged over another goes before or after it by the half it is over; the form follows
 * when the drag drops or ends.
 *
 * @param {HTMLElement} box     The thumbnails' container.
 * @param {Function}    changed Called when the order may have changed.
 * @param {Function}    on      The screen's listener adder.
 */
function reorder( box, changed, on ) {
	let drag = null;
	on( box, 'dragstart', ( e ) => {
		const one = e.target.closest
			? e.target.closest( '.mk-gallery-thumb' )
			: null;
		if ( ! one || e.target.closest( '.mk-gallery-remove' ) ) {
			e.preventDefault();
			return;
		}
		drag = one;
		one.classList.add( 'is-dragging' );
		if ( e.dataTransfer ) {
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData( 'text/plain', one.dataset.id || '' );
		}
	} );
	on( box, 'dragover', ( e ) => {
		e.preventDefault();
		if ( e.dataTransfer ) {
			e.dataTransfer.dropEffect = 'move';
		}
		const over = e.target.closest
			? e.target.closest( '.mk-gallery-thumb' )
			: null;
		if ( ! drag || ! over || drag === over ) {
			return;
		}
		const rect = over.getBoundingClientRect();
		if ( e.clientX - rect.left < rect.width / 2 ) {
			over.before( drag );
		} else {
			over.after( drag );
		}
	} );
	on( box, 'drop', ( e ) => {
		e.preventDefault();
		changed();
	} );
	on( box, 'dragend', () => {
		if ( drag ) {
			drag.classList.remove( 'is-dragging' );
		}
		drag = null;
		changed();
	} );
}

/**
 * A picture list's options with the Session group's values as the defaults.
 *
 * @param {Object} spec pictureList()'s spec.
 * @return {Object} { ids, field_, boxSpec, tags }.
 */
function listOptions( spec ) {
	return {
		ids: Object.assign(
			{
				input: 'mk_session_gallery',
				box: 'mk-gallery-preview',
				add: 'mk-gallery-select',
				clear: 'mk-gallery-clear',
			},
			spec.ids
		),
		field_: Object.assign(
			{ class: '', attr: 'data-mk-session-gallery-card' },
			spec.field
		),
		boxSpec: Object.assign(
			{ tag: 'div', class: '', attrs: {} },
			spec.box
		),
		tags: { item: spec.item || 'div', shaped: Boolean( spec.shaped ) },
	};
}

/**
 * A picture list's buttons: add from the library (the button and the empty state), clear, and remove one picture.
 *
 * @param {Object}   p       { add, empty, clear, box }.
 * @param {Object}   spec    pictureList()'s spec (its words and picture sizes).
 * @param {Object}   tags    thumb()'s tags.
 * @param {Function} changed Called after a change.
 * @param {Function} on      The screen's listener adder.
 */
function bindList( p, spec, tags, changed, on ) {
	const t = spec.t;
	const picker = mediaPicker( {
		title: t.pick_title,
		button: t.pick_button,
		multiple: true,
		size: 'thumbnail',
		sizes: spec.sizes,
	} );
	const open = async () => {
		const chosen = await picker.open();
		if ( chosen && chosen.length ) {
			chosen.forEach( ( one ) => p.box.append( thumb( one, t, tags ) ) );
			changed();
		}
	};
	on( p.add, 'click', open );
	on( p.empty, 'click', open );
	on( p.clear, 'click', () => {
		p.box.replaceChildren();
		changed();
	} );
	on( p.box, 'click', ( e ) => {
		const remove = e.target.closest( '.mk-gallery-remove' );
		if ( remove ) {
			remove.closest( '.mk-gallery-thumb' ).remove();
			changed();
		}
	} );
}

/**
 * The picture list: the head with Add and Clear, the hint, the hidden input holding the ids in order, the thumbnails
 * and the empty-state tile. The ids in the input are always the ones shown (a picture that no longer exists is not).
 *
 * @param {Object}   spec { name, raw (the stored ids as the page prints them), items: [ { id, url, ar } ], t: { images, add, clear, hint, add_images, remove, remove_image, pick_title, pick_button },
 *                        and what makes it another editor's list (the Session group editor's are the defaults): ids { input, box,
 *                        add, clear }, field { class, attr } (extra classes and the data attribute of the field), box { tag
 *                        (`div` or `ul`), class, attrs }, item (`div` or `li`), shaped (thumbnails carry --ar), head (a node
 *                        in place of the label), sizes (the picker's sizes) }.
 * @param {Function} on   The screen's listener adder.
 * @return {HTMLElement} `div.mk-session-rail-gallery`.
 */
export function pictureList( spec, on ) {
	const t = spec.t;
	const { ids, field_, boxSpec, tags } = listOptions( spec );
	const input = h( 'input', {
		type: 'hidden',
		id: ids.input,
		name: spec.name,
		value: spec.raw,
	} );
	const box = h(
		boxSpec.tag,
		Object.assign(
			{
				id: ids.box,
				class: [
					'mk-gallery-thumbs mk-session-gallery-preview',
					boxSpec.class,
				],
			},
			boxSpec.attrs
		),
		spec.items.map( ( item ) => thumb( item, t, tags ) )
	);
	const clear = textButton(
		ids.clear,
		'mk-session-rail-gallery__btn mk-session-rail-gallery__btn--muted',
		t.clear
	);
	const add = textButton( ids.add, 'mk-session-rail-gallery__btn', t.add );
	const empty = textButton(
		'',
		'mk-session-rail-gallery__empty',
		t.add_images,
		{ 'data-mk-gallery-empty-trigger': '' }
	);
	const field = h(
		'div',
		{
			class: [
				'cp-doc-editor-rail__field mk-session-rail-gallery',
				field_.class,
			],
			[ field_.attr ]: '',
		},
		railHead( spec.head || t.images, add, clear ),
		h( 'p', { class: 'cp-doc-editor-rail__hint' }, t.hint ),
		input,
		box,
		empty
	);
	/** Puts the hidden input, Clear and the empty state in step with the thumbnails. */
	function sync() {
		const shown = [ ...box.querySelectorAll( '.mk-gallery-thumb' ) ].map(
			( el ) => el.dataset.id
		);
		input.value = shown.join( ',' );
		clear.hidden = 0 === shown.length;
		field.classList.toggle( 'is-empty', 0 === shown.length );
	}
	const changed = () => {
		sync();
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	};
	bindList( { add, empty, clear, box }, spec, tags, changed, on );
	reorder( box, changed, on );
	sync();
	return field;
}
