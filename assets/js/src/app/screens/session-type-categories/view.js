/**
 * The categories page: the close bar with + New category, the frame, the notice after a save, the
 * table, and the add and edit popup (renderer.php). The rows are drawn again when the list changed;
 * the popup is made once.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { closeBar } from '../../kit/close-bar.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { notice } from '../../kit/notice.js';
import { errorState } from '../../kit/error-state.js';
import { categoryRow, emptyRow } from './rows.js';
import { keyOf, controlMarker, taxTableLayout } from '../../kit/list-screen.js';

/**
 * The close bar.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Object}   meta The list's meta.
 * @param {Function} mark Notes what a control does.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
function categoriesBar( ctx, meta, mark ) {
	const t = ctx.t;
	const add = h(
		'button',
		{
			type: 'button',
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary mk-tax-open-add',
		},
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, t( 'new' ) )
	);
	return closeBar( {
		context: 'session-type-categories',
		closeUrl: meta.close,
		closeLabel: t( 'close' ),
		title: t( 'title' ),
		right: meta.may.add ? [ mark( 'add', add ) ] : [],
		replacesNav: true,
	} );
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx       The screen's context.
 * @param {WeakMap}  controls  Control => { action, row } (filled here, read by actions.js).
 * @param {Function} makePopup ( meta ) => the editor's overlay element, made once.
 * @param {Function} onRetry   Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, controls, makePopup, onRetry ) {
	const t = ctx.t;
	const tbody = h( 'tbody' );
	const markFor = controlMarker( controls );
	const parts = {
		page: null,
		bar: [],
		notice: null,
		layout: null,
		error: null,
	};
	const keys = { rows: null, bar: null };

	const frame = ( meta ) => {
		parts.page = pageFrame( ctx.root, {
			classes:
				'cp-admin-wrap mk-theme-cpt-wrap mk-tax-manage mk-tax-manage--session-type-categories admin-page-layout cp-ap-list-page cp-ap-list-page--fullbleed mk-tax-manage--portal-shell mk-tax-manage--fullbleed',
			title: t( 'title' ),
			description: t( 'description' ),
		} );
		parts.layout = taxTableLayout( {
			id: 'cp-st-categories-table',
			columns: [ 'name', 'types', 'shown', 'order', 'actions' ].map( t ),
			tbody,
		} );
		parts.page.append( parts.layout, makePopup( meta ) );
	};

	const showNotice = ( text ) => {
		if ( parts.notice ) {
			parts.notice.remove();
			parts.notice = null;
		}
		if ( text ) {
			parts.notice = notice( ctx, {
				tone: 'success',
				text,
				dismiss: t( 'kit_notice_dismiss' ),
			} );
			// Where the page's own notice ends up on a page load: after the admin notices, before the
			// description (wp-admin's common.js moves every notice after the heading).
			parts.page
				.querySelector( ':scope > p.screen-reader-text' )
				.before( parts.notice );
		}
	};

	return {
		draw( list ) {
			if ( ! list.ok ) {
				parts.error = errorState( ctx, {
					title: t( 'load_failed' ),
					text: list.error.message,
					retry: t( 'retry' ),
					onRetry,
				} );
				( parts.page || ctx.root ).append( parts.error );
				return;
			}
			if ( parts.error ) {
				parts.error.remove();
			}
			const meta = list.meta;
			if ( ! parts.page ) {
				frame( meta );
			}
			if ( keyOf( [ meta.close, meta.may ] ) !== keys.bar ) {
				parts.bar = setCommandBar(
					ctx.root,
					categoriesBar( ctx, meta, markFor( null ) )
				);
				keys.bar = keyOf( [ meta.close, meta.may ] );
			}
			showNotice( meta.notice );
			if ( keyOf( list.data ) !== keys.rows ) {
				replaceKids(
					tbody,
					list.data.length
						? list.data.map( ( row ) =>
								categoryRow( row, t, markFor( row ) )
							)
						: emptyRow( t )
				);
				keys.rows = keyOf( list.data );
			}
		},
		remove() {
			parts.bar.forEach( ( el ) => el.remove() );
			if ( parts.page ) {
				releaseFrame( parts.page );
				parts.page.remove();
			}
		},
	};
}
