/**
 * The Session types list page (renderer.php, mankai_portal_admin_render_session_types_list()): the hub bar, the saved
 * notice before the page head, the records surface holding the table, Select's bar and the pages, or the empty state
 * alone, laid out by the kit's list view.
 */
import { h } from '../../shell/dom.js';
import { listView } from '../../kit/list-view.js';
import { listSelectBar } from '../../kit/list-select.js';
import { syncSearch } from '../../kit/search.js';
import { pager } from '../../kit/pager.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { notice } from '../../kit/notice.js';
import { keyOf } from '../../kit/list-screen.js';
import { typesBar, carried, SELECT_BAR_ID } from './bar.js';
import { headRow, typeRow } from './rows.js';

/**
 * The part under the table: the pages, an empty state, or the error state.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   list    The list answer.
 * @param {Function} onRetry Asks again.
 * @return {HTMLElement|null} The part.
 */
function foot( ctx, list, onRetry ) {
	const t = ctx.t;
	const extra = 'cp-st-records-empty';
	if ( ! list.ok ) {
		return errorState( ctx, {
			title: t( 'load_failed' ),
			text: list.error.message,
			retry: t( 'retry' ),
			onRetry,
			extra,
		} );
	}
	if ( 'match' === list.meta.empty ) {
		return emptyState( {
			icon: 'search',
			title: t( 'empty_filtered_title' ),
			text: t( 'empty_filtered_text' ),
			cta: { url: list.meta.base, label: t( 'clear_filters' ) },
			extra,
		} );
	}
	if ( 'none' === list.meta.empty ) {
		return emptyState( {
			icon: 'camera',
			title: t( 'empty_title' ),
			text: t( 'empty_text' ),
			cta: {
				url: list.meta.add_url,
				label: t( 'new_long' ),
				variant: 'primary',
			},
			extra,
		} );
	}
	return list.meta.pager ? h( 'div', null, pager( list.meta.pager ) ) : null;
}

/**
 * Makes the view.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} jobs { mark( row ) => ( action, control ) => control, retry() }.
 * @return {Object} { draw( list ), remove(), parts() }.
 */
export function createView( ctx, jobs ) {
	const t = ctx.t;
	let selectBar = null;
	let notePart = null;
	let noteKey = '';
	const view = listView( ctx, {
		frame: () => ( {
			classes:
				'admin-page-layout cp-admin-wrap cp-admin-session-types cp-ap-list-page cp-session-types-list-page cp-session-types-rail-page cp-session-types-list-page--fullbleed cp-session-types-list-page--portal-shell',
			head: 'cp-session-types-list-head--portal-shell',
			title: t( 'title' ),
			subtitle: t( 'subtitle' ),
		} ),
		surface: 'cp-st-records-surface',
		wrap: null,
		table: {
			classes: 'cp-st-card-table',
			id: 'cp-session-types-table',
			tbody: null,
		},
		bar: ( meta ) => typesBar( ctx, meta ),
		syncBar: ( bar, meta ) => {
			syncSearch( bar, carried( meta.filters ), meta.filters.search );
			bar.querySelector( '[data-cp-select-toggle]' ).hidden =
				'' !== meta.empty;
		},
		headKey: ( meta ) => meta.column,
		head: ( meta ) => headRow( t, meta ),
		row: ( row ) => typeRow( row, t, jobs.mark( row ) ),
		footKey: ( list ) =>
			list.ok
				? [ list.meta.empty, list.meta.pager, list.meta.filtered ]
				: list.error,
		foot: ( list ) => foot( ctx, list, jobs.retry ),
		kept: () => [],
		bare: ( list ) => '' !== list.meta.empty,
		afterTable: ( meta ) => {
			selectBar =
				selectBar ||
				listSelectBar( {
					id: SELECT_BAR_ID,
					label: t( 'selection' ),
					data: meta.select,
					words: {
						all: t( 'select_all' ),
						none: t( 'select_items' ),
						verb: meta.select.verb,
					},
				} );
			return selectBar;
		},
	} );
	/**
	 * The saved notice sits before the page head, where the PHP page prints it.
	 *
	 * @param {Object} list The list answer.
	 */
	function placeNotice( list ) {
		const note = list.ok ? list.meta.notice : null;
		if ( keyOf( note ) === noteKey || ! view.page ) {
			return;
		}
		noteKey = keyOf( note );
		if ( notePart ) {
			notePart.remove();
			notePart = null;
		}
		if ( note ) {
			notePart = notice( ctx, {
				tone: note.tone,
				text: note.text,
				dismiss: t( 'kit_notice_dismiss' ),
			} );
			view.page.prepend( notePart );
		}
	}
	return {
		draw( list ) {
			view.draw( list );
			placeNotice( list );
		},
		remove: () => view.remove(),
		/**
		 * What Select binds to, once the first list is drawn.
		 *
		 * @return {Object|null} { toggle, bar, list } or null before then.
		 */
		parts() {
			return selectBar
				? {
						toggle: view.bar[ 1 ].querySelector(
							'[data-cp-select-toggle]'
						),
						bar: selectBar,
						list: view.holder,
					}
				: null;
		},
	};
}
