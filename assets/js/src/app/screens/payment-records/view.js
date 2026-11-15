/**
 * The Payment Records page (renderer.php, list-page-sections.php): the command bar, the page wrap with its
 * screen-reader heading, and the records surface: the table with its filter headers and a row per payment
 * and the pages, or the table's header and the empty state. The surface is drawn again when the list
 * changes; the bar stays (its search and Export follow the view).
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap } from '../../kit/frame.js';
import { adoptNotices, releaseNotices } from '../../shell/notices.js';
import { headCell } from '../../kit/cell.js';
import { columnHead } from '../../kit/column-head.js';
import { kitWords } from '../../kit/kit-words.js';
import { pager } from '../../kit/pager.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { keepFocus } from '../../kit/keep-focus.js';
import { paymentsBar, syncPaymentsBar } from './bar.js';
import { paymentRow } from './rows.js';
import { keyOf } from './state.js';

const TABLE =
	'crm-table cp-ap-card-table cp-ap-card-table--payment-records cp-fpr-card-table cpbk-table';
const WRAP =
	'crm-table-wrap cp-fpr-table-wrap cp-payment-records-list-card cp-pr-records-table-wrap';

/**
 * The header row (mankai_portal_admin_payment_records_echo_table_headers()).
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
		headCell( 'cp-pr-th cp-pr-th--date', col( 'date' ) ),
		headCell( 'cp-pr-th', t( 'col_amount' ) ),
		headCell( 'cp-pr-th', t( 'col_tax' ) ),
		headCell( 'cp-pr-th cp-pr-th--status', col( 'status' ) ),
		headCell( 'cp-pr-th cp-pr-th--method', col( 'method' ) ),
		headCell( 'cp-pr-th cp-pr-th--client', col( 'client' ) ),
		headCell( 'cp-pr-th', t( 'col_source' ) ),
		headCell( 'cp-pr-th cp-pr-th--id', t( 'col_id' ) )
	);
}

/**
 * The surface's contents for a list with payments, or for one without.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} list The list answer.
 * @return {Array} The contents.
 */
function surfaceOf( ctx, list ) {
	const t = ctx.t;
	const meta = list.meta;
	const thead = h( 'thead', null, headRow( ctx, meta ) );
	if ( list.data.length ) {
		return [
			h(
				'div',
				{ class: WRAP },
				h(
					'div',
					{ class: 'cp-ap-list-body cp-payment-records-list-body' },
					h(
						'table',
						{
							class: TABLE.replace(
								'crm-table ',
								'crm-table crm-table--hover crm-table--responsive '
							),
							id: 'cp-pr-payments',
						},
						thead,
						h(
							'tbody',
							null,
							list.data.map( ( r ) => paymentRow( r, t ) )
						)
					)
				)
			),
			meta.pager
				? h( 'div', { class: 'cp-pr-pages' }, pager( meta.pager ) )
				: null,
		];
	}
	return [
		h(
			'div',
			{ class: WRAP },
			h( 'table', { class: TABLE, id: 'cp-pr-payments' }, thead )
		),
		emptyState(
			meta.filtered
				? {
						icon: 'list-view',
						title: t( 'empty_filtered_title' ),
						text: t( 'empty_filtered_text' ),
						cta: {
							url: meta.clear_url,
							label: t( 'clear_filters' ),
						},
						extra: 'cp-fpr-empty cp-pr-records-empty',
					}
				: {
						icon: 'list-view',
						title: t( 'empty_title' ),
						text: t( 'empty_text' ),
						cta: null,
						extra: 'cp-fpr-empty cp-pr-records-empty',
					}
		),
	];
}

/**
 * The page wrap (mankai_portal_admin_payment_records_echo_page_open()).
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { page, heading }.
 */
function pageWrap( ctx ) {
	const heading = h(
		'h1',
		{
			class: 'crm-page-head__title cp-fpr-head__title screen-reader-text',
		},
		ctx.t( 'title' )
	);
	const page = h(
		'div',
		{
			id: 'cp-fpr-app',
			class: 'wrap admin-page-layout cp-admin-wrap cp-fpr-wrap cp-ap-list-page cp-admin-payment-records cp-payment-records-list-page cp-payment-records-rail-page cp-payment-records-list-page--fullbleed cp-payment-records-list-page--portal-shell',
		},
		h(
			'div',
			{
				class: 'crm-page-head crm-page-head--stack cp-ap-list-page-head cp-fpr-head cp-fpr-head--portal-shell',
			},
			h(
				'div',
				{ class: 'cp-fpr-head__row' },
				h( 'div', { class: 'cp-fpr-head__titles' }, heading )
			)
		)
	);
	return { page, heading };
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( list ), page(), remove() }.
 */
export function createView( ctx, onRetry ) {
	const surface = h( 'div', { class: 'cp-pr-records-surface' } );
	let wrap = null;
	let bar = [];
	let key = null;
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
						extra: 'cp-fpr-empty',
					} )
				);
				return;
			}
			if ( ! bar.length ) {
				bar = setCommandBar( ctx.root, paymentsBar( ctx, list.meta ) );
			} else {
				syncPaymentsBar( ctx, bar[ 1 ], list.meta );
			}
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
		},
		page: () => ( wrap ? wrap.page : null ),
		remove() {
			bar.forEach( ( el ) => el.remove() );
			if ( wrap ) {
				releaseNotices( wrap.page );
				wrap.page.remove();
			}
		},
	};
}
