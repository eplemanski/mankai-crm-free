/**
 * The Appearance & status drawer's pictures: the featured image and the extra images, as
 * assets/js/session-types-editor.js (the featured image) and assets/js/session-type-extra-images.js do on the PHP page.
 * WordPress's media chooser opens through the kit's picker; what is chosen goes into the same hidden fields the page
 * posts (`cp_st[featured_image]`, `cp_st[featured_images][]`) and the tile, the label and the thumbnails follow. The
 * summary row is worked out after a choice (`rows`), as the page's script syncs its rows. The colors are plain radios
 * and the active box a plain box: they need no code.
 */
import { h } from '../../shell/dom.js';
import { mediaPicker } from '../../kit/media-picker.js';

/**
 * One extra image's tile, as the page's script makes it.
 *
 * @param {string} name  The field name the ids post under.
 * @param {number} id    The attachment id.
 * @param {string} url   The thumbnail's address.
 * @param {string} label The Remove button's words.
 * @return {HTMLElement} The tile.
 */
function extraTile( name, id, url, label ) {
	return h(
		'div',
		{ class: 'cp-st-extras__item', 'data-id': String( id ) },
		h( 'img', { src: url, alt: '' } ),
		h( 'input', { type: 'hidden', name, value: String( id ) } ),
		h(
			'button',
			{
				type: 'button',
				class: 'cp-st-extras__remove',
				'data-extra-remove': '',
				'aria-label': label,
			},
			'×'
		)
	);
}

/**
 * Binds the featured image tile.
 *
 * @param {Object}          ctx   The screen's context.
 * @param {HTMLFormElement} form  The editor's form.
 * @param {Object}          words featuredAdd, featuredChange, featuredFrameTitle, featuredFrameButton.
 * @param {Function}        rows  Works the summary rows out again.
 */
function bindFeatured( ctx, form, words, rows ) {
	const el = ( id ) => form.querySelector( '#cp-st-featured-' + id );
	const select = el( 'select' );
	if ( ! select ) {
		return;
	}
	const picker = mediaPicker( {
		title: words.featuredFrameTitle,
		button: words.featuredFrameButton,
		type: 'image',
	} );
	const set = ( id, url ) => {
		const on = !! id;
		el( 'id' ).value = on ? String( id ) : '';
		el( 'tile' ).classList.toggle( 'is-empty', ! on );
		el( 'tile' ).classList.toggle( 'is-filled', on );
		el( 'preview' ).replaceChildren(
			...( on && url ? [ h( 'img', { src: url, alt: '' } ) ] : [] )
		);
		el( 'select-label' ).textContent = on
			? words.featuredChange
			: words.featuredAdd;
		el( 'remove' ).hidden = ! on;
		rows();
	};
	ctx.on( select, 'click', async ( event ) => {
		event.preventDefault();
		const chosen = await picker.open();
		if ( chosen && chosen.id ) {
			set( chosen.id, chosen.url );
		}
	} );
	ctx.on( el( 'remove' ), 'click', ( event ) => {
		event.preventDefault();
		event.stopPropagation();
		set( 0, '' );
	} );
}

/**
 * Binds the extra images: Add images (several at once, one already listed is skipped) and the cross on a tile.
 *
 * @param {Object}          ctx   The screen's context.
 * @param {HTMLFormElement} form  The editor's form.
 * @param {Object}          words extraTitle, extraButton, extraRemove.
 * @param {Function}        rows  Works the summary rows out again.
 */
function bindExtras( ctx, form, words, rows ) {
	const root = form.querySelector( '#cp-st-extra-images' );
	const list = root && root.querySelector( '[data-extra-list]' );
	const add = root && root.querySelector( '[data-extra-add]' );
	const name = root && root.getAttribute( 'data-name' );
	if ( ! list || ! add || ! name ) {
		return;
	}
	const picker = mediaPicker( {
		title: words.extraTitle,
		button: words.extraButton,
		type: 'image',
		multiple: true,
		size: 'thumbnail',
	} );
	ctx.on( add, 'click', async ( event ) => {
		event.preventDefault();
		const chosen = ( await picker.open() ) || [];
		chosen.forEach( ( one ) => {
			if (
				one.id &&
				! list.querySelector( '[data-id="' + one.id + '"]' )
			) {
				list.append(
					extraTile( name, one.id, one.thumb, words.extraRemove )
				);
			}
		} );
		if ( chosen.length ) {
			rows();
		}
	} );
	ctx.on( list, 'click', ( event ) => {
		const cross = event.target.closest( '[data-extra-remove]' );
		const tile = cross && cross.closest( '[data-id]' );
		if ( tile ) {
			event.preventDefault();
			tile.remove();
			rows();
		}
	} );
}

/**
 * Binds the Appearance & status drawer.
 *
 * @param {Object}          ctx     The screen's context.
 * @param {HTMLFormElement} form    The editor's form (the drawers are in it).
 * @param {Object}          drawers The answer's `drawers` (words).
 * @param {Function}        rows    Works the summary rows out again.
 */
export function bindAppearance( ctx, form, drawers, rows ) {
	bindFeatured( ctx, form, drawers.words, rows );
	bindExtras( ctx, form, drawers.words, rows );
}
