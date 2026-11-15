/**
 * The Delivery log's table (mankai_comm_settings_log_results_html() and mankai_comm_settings_log_echo_row(),
 * src/features/comm-settings/settings-pages.php): the header with its two column filters, a row for each message,
 * the pages inside the same bordered card, and the two empty states. Every word comes from PHP: the rows are
 * mankai_comm_settings_log_row_parts()'s, the filters and pages are the arguments PHP builds its own from.
 */
import { h } from '../../shell/dom.js';
import { cell, headCell } from '../../kit/cell.js';
import { listColumn } from '../../kit/list-column.js';
import { pager } from '../../kit/pager.js';

/**
 * The filter menu's words, from the shell's; a column's own find box words win (the Kind filter's).
 *
 * @param {Function} t     Words.
 * @param {Object}   shape The column filter's shape.
 * @return {Object} { clear, find, none, empty, more( n ) }.
 */
function menuWords( t, shape ) {
	return {
		clear: t( 'kit_filter_clear' ),
		find: shape.find || t( 'kit_column_find' ),
		none: t( 'kit_filter_none' ),
		empty: t( 'kit_filter_empty' ),
		more: ( n ) => t( 'kit_filter_more', [ n ] ),
	};
}

/**
 * The header row.
 *
 * @param {Function} t       Words.
 * @param {Object}   columns meta.columns: { event, status }.
 * @return {HTMLElement} The `<thead>`.
 */
function head( t, columns ) {
	const filter = ( shape ) => listColumn( shape, menuWords( t, shape ) );
	return h(
		'thead',
		null,
		h(
			'tr',
			null,
			headCell( 'cp-comm-log__th-when', t( 'col_when' ) ),
			headCell( 'cp-comm-log__th-to', t( 'col_to' ) ),
			headCell( 'cp-comm-log__th-subject', t( 'col_subject' ) ),
			headCell(
				'cp-comm-log__th-kind cp-comm-log__th--filter',
				filter( columns.event )
			),
			headCell(
				'cp-comm-log__th-status cp-comm-log__th--filter',
				filter( columns.status )
			),
			headCell( 'cp-comm-log__th-transport', t( 'col_transport' ) )
		)
	);
}

/**
 * A span with a class, or nothing when it has no words.
 *
 * @param {string} cls  The class.
 * @param {string} text The words.
 * @return {HTMLElement|null} The span.
 */
const note = ( cls, text ) =>
	text ? h( 'span', { class: cls }, text ) : null;

/**
 * One message's row.
 *
 * @param {Object}   p Row words (mankai_comm_settings_log_row_parts()).
 * @param {Function} t Words.
 * @return {HTMLElement} The `<tr>`.
 */
function row( p, t ) {
	return h(
		'tr',
		{
			class: 'cp-comm-log__row cp-comm-log__row--' + p.state,
		},
		cell(
			{ cls: 'cp-comm-log__when', label: t( 'col_when' ) },
			p.date
				? [
						note( 'cp-comm-log__date', p.date ),
						note( 'cp-comm-log__time', p.time ),
					]
				: '-'
		),
		cell(
			{ cls: 'cp-comm-log__to', label: t( 'col_to' ) },
			p.to,
			p.more ? [ ' ', note( 'cp-comm-log__more', p.more ) ] : null
		),
		cell(
			{ cls: 'cp-comm-log__subject', label: t( 'col_subject' ) },
			note( 'cp-comm-log__subject-text', p.subject ),
			note( 'cp-comm-log__error', p.error ),
			note( 'cp-comm-log__hint', p.hint )
		),
		cell(
			{ cls: 'cp-comm-log__kind', label: t( 'col_kind' ) },
			p.kind,
			note( 'cp-comm-log__cause', p.cause )
		),
		cell(
			{ cls: 'cp-comm-log__status', label: t( 'col_status' ) },
			h(
				'span',
				{ class: 'cp-admin-status crm-status ' + p.pill_class },
				p.pill
			),
			p.attempts
				? [ ' ', note( 'cp-comm-log__attempts', p.attempts ) ]
				: null
		),
		cell(
			{ cls: 'cp-comm-log__transport', label: t( 'col_transport' ) },
			p.transport,
			note( 'cp-comm-log__from', p.from )
		)
	);
}

/**
 * The empty state: nothing ever sent (on its own), or a filtered miss (inside the table, with Clear filters).
 *
 * @param {Object}   meta     The list's meta (art, base).
 * @param {boolean}  filtered Whether the filters left nothing.
 * @param {Function} t        Words.
 * @return {HTMLElement} `div.crm-empty`.
 */
function empty( meta, filtered, t ) {
	const art = meta.art
		? h( 'img', {
				class:
					'cp-illust cp-illust--' +
					meta.art.placement +
					' crm-empty__illust',
				src: meta.art.src,
				alt: '',
				width: String( meta.art.size ),
				height: String( meta.art.size ),
				decoding: 'async',
				'aria-hidden': 'true',
			} )
		: h( 'span', {
				class: 'dashicons dashicons-email-alt crm-empty__icon-dash',
				'aria-hidden': 'true',
			} );
	return h(
		'div',
		{
			class: [
				'crm-empty cp-comm-log__empty',
				filtered && 'cp-comm-log__empty--inline',
			],
			role: 'status',
		},
		art,
		h(
			'p',
			{ class: 'crm-empty__title' },
			t( filtered ? 'empty_filtered' : 'empty_title' )
		),
		filtered
			? h(
					'a',
					{
						href: meta.base,
						class: 'crm-btn crm-btn--secondary crm-empty__cta',
					},
					t( 'clear_filters' )
				)
			: h( 'p', { class: 'crm-empty__text' }, t( 'empty_text' ) )
	);
}

/**
 * What the log's region holds: the table with its filters and pages, a filtered miss inside the table (so the
 * filters stay to widen), or, when nothing was ever sent, the empty state on its own.
 *
 * @param {Object[]} rows The rows.
 * @param {Object}   meta The list's meta.
 * @param {Function} t    Words.
 * @return {HTMLElement} The wrapper (or the empty state).
 */
export function results( rows, meta, t ) {
	if ( ! rows.length && ! meta.filtered ) {
		return empty( meta, false, t );
	}
	const body = rows.length
		? rows.map( ( p ) => row( p, t ) )
		: h(
				'tr',
				{ class: 'cp-comm-log__row cp-comm-log__row--empty' },
				cell(
					{ cls: 'cp-comm-log__empty-cell', colspan: '6' },
					empty( meta, true, t )
				)
			);
	return h(
		'div',
		{ class: 'crm-table-wrap cp-comm-log__table-wrap' },
		h(
			'table',
			{
				class: 'crm-table crm-table--hover crm-table--responsive cp-comm-log__table',
			},
			head( t, meta.columns ),
			h( 'tbody', null, body )
		),
		rows.length && meta.pager ? h( 'div', null, pager( meta.pager ) ) : null
	);
}
