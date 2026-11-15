/**
 * The Expense Records page (mankai_portal_admin_expenses_page(), renderer.php; list-filters.php): the
 * command bar, the page wrap with its screen-reader heading and the notices its address asks for, and the
 * records surface: the table with its filter headers and a row per expense and the pages, or the table's
 * header and the empty state with its drawing. The surface is drawn again when the list changes; the bar
 * stays (its search and Export follow the view).
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { settleSearch } from '../../kit/search.js';
import { contentWrap } from '../../kit/frame.js';
import { adoptNotices, releaseNotices } from '../../shell/notices.js';
import { headCell } from '../../kit/cell.js';
import { columnHead } from '../../kit/column-head.js';
import { kitWords } from '../../kit/kit-words.js';
import { notice } from '../../kit/notice.js';
import { pager } from '../../kit/pager.js';
import { errorState } from '../../kit/error-state.js';
import { keepFocus } from '../../kit/keep-focus.js';
import { expensesBar, syncExpensesBar } from './bar.js';
import { expenseRow } from './rows.js';
import { keyOf } from './state.js';

const TABLE =
	'crm-table cp-ap-card-table cp-ap-card-table--expenses cp-ex-card-table cpbk-table';
const WRAP =
	'crm-table-wrap cp-ex-table-wrap cp-expenses-list-card cp-ex-records-table-wrap';

/**
 * The header row (mankai_portal_admin_expenses_echo_table_headers()).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement} The `<tr>`.
 */
function headRow( ctx, meta ) {
	const t = ctx.t;
	const words = kitWords( t );
	const col = ( name ) => columnHead( meta.columns[ name ], words );
	return h(
		'tr',
		null,
		headCell( 'cp-ex-th cp-ex-th--date', col( 'date' ) ),
		headCell( 'cp-ex-th', t( 'col_amount' ) ),
		headCell( 'cp-ex-th cp-ex-th--account', col( 'account' ) ),
		headCell( 'cp-ex-th cp-ex-th--category', col( 'category' ) ),
		headCell( 'cp-ex-th', t( 'col_title' ) ),
		headCell( 'cp-ex-th', t( 'col_id' ) )
	);
}

/**
 * The empty state (mankai_portal_admin_expenses_echo_empty()), with the catalog's drawing when it has one.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta.
 * @return {HTMLElement} `div.crm-empty`.
 */
function empty( t, meta ) {
	const art = meta.illust
		? h( 'img', {
				class: meta.illust.cls,
				src: meta.illust.src,
				alt: '',
				width: String( meta.illust.size ),
				height: String( meta.illust.size ),
				decoding: 'async',
				'aria-hidden': 'true',
			} )
		: h( 'span', {
				class: 'dashicons dashicons-chart-area crm-empty__icon-dash',
				'aria-hidden': 'true',
			} );
	return h(
		'div',
		{
			class: 'crm-empty crm-empty--ap-list cp-ex-empty cp-ex-records-empty',
			role: 'status',
		},
		art,
		h(
			'p',
			{ class: 'crm-empty__title' },
			meta.filtered ? t( 'empty_filtered_title' ) : t( 'empty_title' )
		),
		h(
			'p',
			{ class: 'crm-empty__text' },
			meta.filtered ? t( 'empty_filtered_text' ) : t( 'empty_text' )
		),
		meta.filtered
			? h(
					'a',
					{
						href: meta.clear_url,
						class: 'crm-btn crm-btn--secondary crm-empty__cta',
					},
					t( 'clear_filters' )
				)
			: null
	);
}

/**
 * The surface's contents for a list with expenses, or for one without.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} list The list answer.
 * @return {Array} The contents.
 */
function surfaceOf( ctx, list ) {
	const meta = list.meta;
	const thead = h( 'thead', null, headRow( ctx, meta ) );
	if ( ! list.data.length ) {
		return [
			h(
				'div',
				{ class: WRAP },
				h( 'table', { class: TABLE, id: 'cp-ex-expenses' }, thead )
			),
			empty( ctx.t, meta ),
		];
	}
	const rows = list.data.map( ( r ) => expenseRow( r, ctx.t ) );
	return [
		h(
			'div',
			{ class: WRAP },
			h(
				'div',
				{ class: 'cp-ap-list-body cp-expenses-list-body' },
				h(
					'table',
					{
						class: TABLE.replace(
							'crm-table ',
							'crm-table crm-table--hover crm-table--responsive '
						),
						id: 'cp-ex-expenses',
					},
					thead,
					h( 'tbody', null, rows )
				)
			)
		),
		meta.pager
			? h( 'div', { class: 'cp-ex-pages' }, pager( meta.pager ) )
			: null,
	];
}

/**
 * The page wrap and its head.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { page, heading, stack, head }.
 */
function pageWrap( ctx ) {
	const heading = h(
		'h1',
		{ class: 'crm-page-head__title screen-reader-text' },
		ctx.t( 'heading' )
	);
	const stack = h( 'div', { class: 'cp-ap-list-title-stack' }, heading );
	const head = h(
		'div',
		{
			class: 'crm-page-head cp-ap-list-page-head cp-expenses-list-head cp-expenses-list-head--portal-shell',
		},
		h( 'div', { class: 'cp-ap-list-title-line' }, stack )
	);
	const page = h(
		'div',
		{
			class: 'wrap admin-page-layout cp-admin-wrap cp-expenses-wrap cp-ap-list-page cp-expenses-list-page cp-expenses-rail-page cp-expenses-list-page--fullbleed cp-expenses-list-page--portal-shell',
		},
		head
	);
	return { page, heading, stack, head };
}

/**
 * The notices an address asks for ("Expense saved." and the rest). A view that asks for none (a filter, the
 * search, a page) keeps the ones shown, as the PHP page's in-place list does; they go with the next page load,
 * which on this screen is a write (clear()).
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Function} wrapOf () => the page wrap ({ head, stack }).
 * @return {Object} { show( list ), clear() }.
 */
function noticeShelf( ctx, wrapOf ) {
	let shown = [];
	const clear = () => {
		shown.forEach( ( el ) => el.remove() );
		shown = [];
	};
	const boxOf = ( n ) =>
		'head' === n.place
			? h(
					'div',
					{
						class: 'cp-admin-notice cp-admin-notice--error',
						role: 'alert',
					},
					h( 'p', null, n.text )
				)
			: notice( ctx, {
					tone: n.tone,
					text: n.text,
					dismiss: ctx.t( 'kit_notice_dismiss' ),
					fixed: 'error' === n.tone,
				} );
	return {
		show( list ) {
			if ( ! ( list.meta.notices || [] ).length ) {
				return;
			}
			clear();
			const wrap = wrapOf();
			shown = list.meta.notices.map( ( n ) => {
				const box = boxOf( n );
				// After the page's admin notices, as WordPress's common.js moves them; the edit error after the head.
				if ( 'head' === n.place ) {
					wrap.head.after( box );
				} else {
					wrap.stack.append( box );
				}
				return box;
			} );
		},
		clear,
	};
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( list ), page(), afterWrite(), remove() }.
 */
export function createView( ctx, onRetry ) {
	const surface = h( 'div', { class: 'cp-ex-records-surface' } );
	let wrap = null;
	let bar = [];
	let key = null;
	let reloaded = false;
	const notices = noticeShelf( ctx, () => wrap );
	return {
		draw( list ) {
			if ( ! wrap ) {
				wrap = pageWrap( ctx );
				wrap.page.append( surface );
				contentWrap( ctx.root ).append( wrap.page );
				adoptNotices( wrap.heading );
			}
			if ( ! list.ok ) {
				key = null;
				replaceKids(
					surface,
					errorState( ctx, {
						title: ctx.t( 'load_failed' ),
						text: list.error.message,
						retry: ctx.t( 'retry' ),
						onRetry,
						extra: 'cp-ex-empty',
					} )
				);
				return;
			}
			if ( ! bar.length ) {
				bar = setCommandBar( ctx.root, expensesBar( ctx, list.meta ) );
			} else {
				syncExpensesBar( ctx, bar[ 1 ], list.meta );
			}
			const fresh = reloaded;
			if ( fresh ) {
				// As the page the write's handler loads: the search folds unless it holds words.
				reloaded = false;
				settleSearch( bar[ 1 ].querySelector( 'form[role="search"]' ) );
			}
			notices.show( list );
			const next = keyOf( [
				list.data,
				list.meta.columns,
				list.meta.pager,
			] );
			if ( next !== key ) {
				keepFocus( surface, () =>
					replaceKids( surface, surfaceOf( ctx, list ) )
				);
				key = next;
				ctx.redrawn();
			}
			const focused = ctx.root.ownerDocument.activeElement;
			if ( fresh && focused && ctx.root.contains( focused ) ) {
				focused.blur(); // A page load leaves nothing focused.
			}
		},
		page: () => ( wrap ? wrap.page : null ),
		/**
		 * A write's PHP handler reloads the page: the notices shown go, and the next draw is the page it loads.
		 */
		afterWrite() {
			notices.clear();
			reloaded = bar.length > 0;
		},
		remove() {
			bar.forEach( ( el ) => el.remove() );
			if ( wrap ) {
				releaseNotices( wrap.page );
				wrap.page.remove();
			}
		},
	};
}
