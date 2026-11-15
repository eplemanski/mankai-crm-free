/**
 * Client Galleries: the page (renderer.php, mankai_portal_admin_render_galleries_list()): the command bar, the page's
 * one-time notices, its wrapper and heading, then the stage tabs and cards, the "no galleries match" state when the
 * search and filters leave none, or the "no galleries yet" state; and the New gallery dialog. The bar and the list are
 * drawn again only when what they show changed.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap } from '../../kit/frame.js';
import { notice } from '../../kit/notice.js';
import { errorState } from '../../kit/error-state.js';
import { illustration } from '../../kit/illustration.js';
import { keyOf } from '../../kit/list-screen.js';
import { commandBar } from './bar.js';
import { grid } from './cards.js';
import { newGalleryDialog, dialogShown } from './dialog.js';

/**
 * The "no galleries match" state: the search and filters leave none.
 *
 * @param {Object}   meta The list answer's meta.
 * @param {Function} t    Words.
 * @return {HTMLElement} `div.crm-empty`.
 */
function noMatch( meta, t ) {
	return h(
		'div',
		{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
		illustration( meta.illust.filtered ),
		h( 'p', { class: 'crm-empty__title' }, t( 'filtered_title' ) ),
		h( 'p', { class: 'crm-empty__text' }, t( 'filtered_text' ) ),
		h(
			'a',
			{
				href: meta.base,
				class: 'crm-btn crm-btn--secondary crm-empty__cta',
			},
			t( 'clear_filters' )
		)
	);
}

/**
 * The "no galleries yet" state, with its New Gallery button.
 *
 * @param {Object}   meta The list answer's meta.
 * @param {Function} t    Words.
 * @return {HTMLElement} `div.crm-empty`.
 */
function noneYet( meta, t ) {
	return h(
		'div',
		{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
		illustration( meta.illust.none ),
		h( 'p', { class: 'crm-empty__title' }, t( 'empty_title' ) ),
		h( 'p', { class: 'crm-empty__text' }, t( 'empty_text' ) ),
		h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--primary crm-empty__cta cp-gal-open-add-modal',
				'data-cp-choice-dialog-open': 'cp-gal-add-modal',
				'aria-haspopup': 'dialog',
			},
			t( 'new_cta' )
		)
	);
}

/**
 * Puts the New gallery dialog in its place: inside the list page while there are galleries, after it when there are
 * none (the page closes it first); left where it is while it is open (choice-dialog.js has moved it to <body>).
 *
 * @param {Object}      v      The view's parts (createView()).
 * @param {Object|null} dialog The `dialog` answer.
 * @param {boolean}     hasAny There is a gallery.
 */
function placeDialog( v, dialog, hasAny ) {
	if ( ! dialog || ! dialog.ok ) {
		return;
	}
	if ( v.dialog && v.dialogOf !== dialog ) {
		// A new answer (after a write, as the PHP page's reload draws it again): drawn anew.
		v.dialog.remove();
		v.dialog = null;
	}
	v.dialogOf = dialog;
	const fresh = ! v.dialog;
	if ( fresh ) {
		v.dialog = newGalleryDialog( dialog.data, v.win );
	}
	const home = hasAny ? v.page : v.wrap;
	const at = v.dialog.parentNode;
	if (
		! v.dialog.isConnected ||
		( at !== home && at !== v.win.document.body )
	) {
		home.append( v.dialog );
	}
	if ( fresh ) {
		dialogShown( v.dialog );
	}
}

/**
 * The page's one-time notices, before its wrapper.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Object}   v     The view's parts.
 * @param {Object[]} shown { tone, text }.
 */
function placeNotices( ctx, v, shown ) {
	v.notices.forEach( ( el ) => el.remove() );
	v.notices = ( shown || [] ).map( ( one ) =>
		notice( ctx, {
			tone: one.tone,
			text: one.text,
			dismiss: ctx.t( 'kit_notice_dismiss' ),
		} )
	);
	v.wrap.before( ...v.notices );
}

/**
 * What is under the heading: the tabs and cards, or one of the empty states.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Object}   list  The list answer.
 * @param {Function} onTab ( key ) => void.
 * @return {Object} { body, drawn: the grid's parts or null }.
 */
function listBody( ctx, list, onTab ) {
	const meta = list.meta;
	if ( ! meta.has_any ) {
		return { body: noneYet( meta, ctx.t ), drawn: null };
	}
	if ( ! list.data.length ) {
		return {
			body: h(
				'div',
				{ class: 'cp-gal-list-body' },
				noMatch( meta, ctx.t )
			),
			drawn: null,
		};
	}
	const drawn = grid( ctx, list, onTab );
	return {
		body: h( 'div', { class: 'cp-gal-list-body' }, drawn.nodes ),
		drawn,
	};
}

/**
 * Draws an answer that could not be had: the kit's error state, under the heading when the page is there.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   v       The view's parts.
 * @param {Object}   list    The failed answer.
 * @param {Function} onRetry Asks again.
 */
function drawError( ctx, v, list, onRetry ) {
	v.error = errorState( ctx, {
		title: ctx.t( 'load_failed' ),
		text: list.error.message,
		retry: ctx.t( 'retry' ),
		onRetry,
	} );
	( v.wrap.isConnected ? v.page : contentWrap( ctx.root ) ).append( v.error );
}

/**
 * Draws a list answer: the bar and the page are drawn again only when what they show changed.
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  v      The view's parts.
 * @param {Object}  spec   createView()'s spec.
 * @param {Object}  list   The list answer.
 * @param {Object}  dialog The `dialog` answer.
 * @param {boolean} fresh  Draw the bar anew, as after the PHP page's reload.
 */
function drawList( ctx, v, spec, list, dialog, fresh ) {
	const meta = list.meta;
	if ( ! v.wrap.isConnected ) {
		contentWrap( ctx.root ).append( v.wrap );
	}
	placeNotices( ctx, v, meta.notices );
	// The bar is drawn as a page load draws it the first time, after a write (the PHP page reloads) and when the
	// search appears or goes; otherwise it follows the view as live-list.js makes it follow on the PHP page.
	const rebuilt = fresh || ! v.barOf || v.barOf.hasSearch !== meta.has_any;
	if ( rebuilt ) {
		v.barOf = commandBar( ctx, list );
		v.bar = setCommandBar( ctx.root, v.barOf.parts );
	} else {
		v.barOf.update( list );
	}
	const key = keyOf( [
		list.data,
		meta.filters,
		meta.tabs,
		meta.menu,
		meta.has_any,
	] );
	if ( key === v.key && ! rebuilt ) {
		return;
	}
	v.key = key;
	const shown = listBody( ctx, list, spec.onTab );
	replaceKids(
		v.page,
		h( 'h1', { class: 'screen-reader-text' }, ctx.t( 'title' ) ),
		h( 'p', { class: 'screen-reader-text' }, ctx.t( 'description' ) ),
		shown.body
	);
	placeDialog( v, dialog, meta.has_any );
	spec.onDrawn( {
		toggle: v.barOf.toggle,
		grid: shown.drawn ? shown.drawn.grid : null,
		bar: shown.drawn ? shown.drawn.bar : null,
	} );
}

/**
 * Makes the view.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec { onRetry, onTab( key ), onDrawn( parts ) (the bar's Select toggle, the grid and its bar) }.
 * @return {Object} { draw( list, dialog, fresh ), remove() }.
 */
export function createView( ctx, spec ) {
	const page = h( 'div', {
		class: 'cp-ap-list-page cp-galleries-list-page cp-galleries-rail-page cp-galleries-list-page--portal-shell',
	} );
	const v = {
		win: ctx.root.ownerDocument.defaultView,
		page,
		wrap: h(
			'div',
			{
				class: 'cp-admin-wrap cp-galleries-wrap admin-page-layout cp-admin-galleries',
			},
			h( 'div', { class: 'cp-admin-topbar' } ),
			page
		),
		bar: [],
		barOf: null,
		notices: [],
		dialog: null,
		dialogOf: null,
		error: null,
		key: null,
	};
	return {
		draw( list, dialog, fresh ) {
			if ( v.error ) {
				v.error.remove();
				v.error = null;
			}
			if ( list.ok ) {
				drawList( ctx, v, spec, list, dialog, fresh );
			} else {
				drawError( ctx, v, list, spec.onRetry );
			}
		},
		remove() {
			v.bar.forEach( ( el ) => el.remove() );
			v.notices.forEach( ( el ) => el.remove() );
			// choice-dialog.js moves an open dialog to <body>.
			if ( v.dialog ) {
				v.dialog.remove();
			}
			v.wrap.remove();
		},
	};
}
