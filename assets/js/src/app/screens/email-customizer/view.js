/**
 * The Emails page (src/features/email-customizer/renderer.php, mankai_admin_portal_email_list()): the hub bar (search,
 * title, Email design and New email template), the page frame, the records surface (the type tabs, the table with its
 * empty state inside it, then the pages) and, where emails can't be edited, the upgrade card under it, laid out by the
 * kit's list view.
 */
import { h } from '../../shell/dom.js';
import { routeAddress } from '../../shell/address.js';
import { hubBar } from '../../kit/hub-bar.js';
import { barNewItem } from '../../kit/bar-new.js';
import { searchForm, syncSearch } from '../../kit/search.js';
import { listView } from '../../kit/list-view.js';
import { listTabs } from '../../kit/list-tabs.js';
import { pager } from '../../kit/pager.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { headRow, emailRow } from './rows.js';

/**
 * The view's other filters, as the search form's hidden fields (mankai_portal_admin_email_echo_filter_carry_fields():
 * the type always, the Enabled filter when it is set).
 *
 * @param {Object} f The filters in force (meta.filters).
 * @return {Object} name => value.
 */
function carried( f ) {
	const carry = { ec_tab: f.tab };
	if ( '' !== f.enabled ) {
		carry.cp_ec_enabled = f.enabled;
	}
	return carry;
}

/**
 * The hub bar's right-hand items: Email design and New email template, where the Pro module that edits emails gave
 * their addresses.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta.
 * @return {HTMLElement[]} The items.
 */
function barActions( t, meta ) {
	const items = [];
	if ( meta.urls.design ) {
		items.push(
			h(
				'a',
				{
					href: meta.urls.design,
					class: 'cp-ap-context-command-bar__item cp-ec-list-design-btn',
				},
				h( 'span', {
					class: 'dashicons dashicons-art',
					'aria-hidden': 'true',
				} ),
				h(
					'span',
					{ class: 'cp-ap-context-command-bar__label' },
					t( 'design' )
				)
			)
		);
	}
	if ( meta.urls.new ) {
		items.push(
			barNewItem( {
				extra: 'cp-ec-list-new-btn',
				href: meta.urls.new,
				long: t( 'new_long' ),
				short: t( 'new_short' ),
			} )
		);
	}
	return items;
}

/**
 * The bar: the search, the title and the items.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
function emailsBar( ctx, meta ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'email-customizer',
		context: 'email-customizer-list',
		prefix: '',
		headingWrap: 'cp-ec-shell-heading-row',
		title: t( 'title' ),
		search: searchForm( ctx, {
			action: routeAddress( ctx.base, 'email-customizer' ),
			carry: carried( meta.filters ),
			name: 'cp_ec_search',
			value: meta.filters.search,
			prefix: '',
			formClass: 'cp-admin-filter-search cp-ap-list-search-form',
			inputClass: 'cp-admin-filter-search__input',
			words: {
				search: t( 'search' ),
				label: t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
			},
		} ),
		actions: barActions( t, meta ),
	} );
}

/**
 * The part under the table: the pages, or the error state.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   list    The list answer.
 * @param {Function} onRetry Asks again.
 * @return {HTMLElement|null} The part.
 */
function foot( ctx, list, onRetry ) {
	if ( ! list.ok ) {
		return errorState( ctx, {
			title: ctx.t( 'load_failed' ),
			text: list.error.message,
			retry: ctx.t( 'retry' ),
			onRetry,
			extra: 'cp-ec-records-empty',
		} );
	}
	return list.meta.pager ? h( 'div', null, pager( list.meta.pager ) ) : null;
}

/**
 * The table's only row when there is nothing to list.
 *
 * @param {Object} meta The list's meta (empty, may).
 * @return {HTMLElement} The `<tr>`.
 */
function emptyRow( meta ) {
	const e = meta.empty;
	return h(
		'tr',
		{ class: 'cp-ec-empty-row' },
		h(
			'td',
			{ colspan: meta.may.customize ? '4' : '3' },
			emptyState( {
				icon: e.icon,
				title: e.title,
				// The empty Your templates tab without the module says no more than its title (as PHP prints it).
				text: '' === e.text ? null : e.text,
				cta: e.cta
					? {
							url: e.cta.url,
							label: e.cta.label,
							variant: e.cta.variant,
						}
					: null,
				extra: 'cp-ec-records-empty',
			} )
		)
	);
}

/**
 * Makes the view.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} jobs { mark( row ) => ( action, control ) => control, watch( row ) => ( input ) => input, retry() }.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, jobs ) {
	const view = listView( ctx, {
		frame: () => ( {
			classes:
				'cp-admin-wrap cp-ec-list-page admin-page-layout cp-ap-list-page cp-ec-list-page--fullbleed cp-ec-list-page--shell-command-bar cp-ec-list-page--portal-shell',
			head: 'cp-ec-list-page__head cp-ec-list-head--portal-shell',
			title: ctx.t( 'title' ),
			subtitle: ctx.t( 'subtitle' ),
		} ),
		surface: 'cp-ec-records-surface',
		table: {
			classes: 'cp-ec-table cp-ec-card-table',
			id: 'cp-ec-list-table',
			tbody: null,
		},
		above: ( meta ) =>
			h(
				'div',
				{ class: 'cp-ec-tabs' },
				listTabs(
					meta.tabs.tabs,
					meta.tabs.counts,
					Object.assign( {}, meta.tabs.args, { ctx } )
				)
			),
		aboveKey: ( meta ) => [ meta.tabs, meta.filters.tab ],
		bar: ( meta ) => emailsBar( ctx, meta ),
		syncBar: ( bar, meta ) =>
			syncSearch( bar, carried( meta.filters ), meta.filters.search ),
		headKey: ( meta ) => [ meta.column, meta.may ],
		head: ( meta ) => headRow( ctx.t, meta ),
		row: ( row, meta ) =>
			emailRow(
				row,
				ctx.t,
				meta.may.customize,
				jobs.mark( row ),
				jobs.watch( row )
			),
		emptyRow,
		footKey: ( list ) => ( list.ok ? [ list.meta.pager ] : list.error ),
		foot: ( list ) => foot( ctx, list, jobs.retry ),
		kept: () => [],
	} );
	return {
		draw( list ) {
			view.draw( list );
		},
		remove() {
			view.remove();
		},
	};
}
