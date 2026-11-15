/**
 * Activity's table header: When (a date range), Who (pills and a person search), What happened, Kind
 * and a hidden Open (list-columns.php). The column filters' behaviour is the reused scripts' (CONTRACT
 * section 5c); the screen draws their markup from the answer's filters, choices and studio clock.
 */
import { h } from '../../shell/dom.js';
import { routeAddress } from '../../shell/address.js';
import { headCell } from '../../kit/cell.js';
import { columnFilter } from '../../kit/column-filter.js';
import { filterMenu } from '../../kit/filter-menu.js';
import { dateRange } from '../../kit/date-range.js';
import { personSearch } from '../../kit/person-search.js';
import { ARGS, carried, listUrl, kitWords } from './state.js';

/**
 * A column filter with its menu.
 *
 * @param {Object}    shape { key, label, display, active, kind, sections, clear_url }.
 * @param {Element[]} tail  What follows the sections.
 * @param {Object}    words The kit's words.
 * @return {HTMLElement} The filter.
 */
function column( shape, tail, words ) {
	return columnFilter(
		shape,
		filterMenu( {
			title: shape.label,
			active: shape.active,
			clearUrl: shape.clear_url,
			sections: shape.sections,
			tail,
			words: words.menu,
		} )
	);
}

/**
 * The choices of a filter, each linking to the view with it on (or off, when it is the one on).
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   filters The filters in force.
 * @param {Object[]} choices [ { value, label } ].
 * @param {string}   filter  Which filter.
 * @return {Object[]} Options for the filter menu.
 */
function options( ctx, filters, choices, filter ) {
	return choices.map( ( c ) => {
		const on = String( filters[ filter ] ) === c.value;
		return {
			label: c.label,
			count: null,
			active: on,
			url: listUrl( ctx.base, filters, {
				[ filter ]: on ? '' : c.value,
			} ),
		};
	} );
}

/**
 * The When column.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} meta  The list's meta.
 * @param {Object} words The kit's words.
 * @return {HTMLElement} The filter.
 */
function whenColumn( ctx, meta, words ) {
	const f = meta.filters;
	const label = ctx.t( 'col_when' );
	const range = {
		key: 'act-date',
		action: routeAddress( ctx.base, 'activity' ),
		names: { from: ARGS.from, to: ARGS.to },
		from: f.from,
		to: f.to,
		from_text: f.from_text,
		to_text: f.to_text,
		quick: meta.quick,
		carry: carried( f, [ 'search', 'kind', 'by', 'client' ] ),
		today: meta.today,
		week: meta.week,
	};
	const shape = {
		key: 'act-date',
		label,
		display: f.dates_text || label,
		active: '' !== f.dates_text,
		kind: 'dates',
		sections: [],
		clear_url: listUrl( ctx.base, f, { from: '', to: '' } ),
	};
	return column( shape, [ dateRange( range, words.dates ) ], words );
}

/**
 * The Who column: who did it (pills), and a client.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} meta  The list's meta.
 * @param {Object} words The kit's words.
 * @return {HTMLElement} The filter.
 */
function whoColumn( ctx, meta, words ) {
	const t = ctx.t;
	const f = meta.filters;
	const chosen = meta.chosen;
	const shape = {
		key: 'act-who',
		label: t( 'col_who' ),
		display: f.who_text,
		active: '' !== f.by || Number( f.client ) > 0,
		kind: 'search',
		sections: [
			{
				label: t( 'who_did' ),
				layout: 'pills',
				options: options( ctx, f, meta.who, 'by' ),
			},
		],
		clear_url: listUrl( ctx.base, f, { by: '', client: 0 } ),
	};
	const search = {
		source: 'activity-clients',
		url: listUrl( ctx.base, f, { client: '987654321012' } ).replace(
			'987654321012',
			'__ID__'
		),
		label: t( 'about_client' ),
		placeholder: t( 'search_clients' ),
		list_label: t( 'clients' ),
		chosen: chosen
			? {
					name: chosen.name,
					sub: chosen.sub,
					url: chosen.clear_url,
					avatar: chosen.avatar || null,
				}
			: null,
	};
	const picker = JSON.stringify( {
		empty: t( 'picker_empty' ),
		noMatch: t( 'picker_no_match' ),
		more: t( 'picker_more' ),
		change: t( 'picker_change' ),
		clear: t( 'picker_clear' ),
	} );
	return column(
		shape,
		[ personSearch( 'act-who', search, picker ) ],
		words
	);
}

/**
 * The Kind column.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} meta  The list's meta.
 * @param {Object} words The kit's words.
 * @return {HTMLElement} The filter.
 */
function kindColumn( ctx, meta, words ) {
	const f = meta.filters;
	const label = ctx.t( 'col_kind' );
	const on = meta.kinds.find( ( k ) => k.value === f.kind );
	return column(
		{
			key: 'act-kind',
			label,
			display: on ? on.label : label,
			active: '' !== f.kind,
			kind: 'list',
			sections: [
				{
					label: '',
					layout: '',
					limit: meta.kinds.length,
					options: options( ctx, f, meta.kinds, 'kind' ),
				},
			],
			clear_url: listUrl( ctx.base, f, { kind: '' } ),
		},
		[],
		words
	);
}

/**
 * The header row.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( ctx, meta ) {
	const words = kitWords( ctx.t );
	return h(
		'tr',
		null,
		headCell( 'cp-act-th cp-act-th--when', whenColumn( ctx, meta, words ) ),
		headCell( 'cp-act-th cp-act-th--who', whoColumn( ctx, meta, words ) ),
		headCell( 'cp-act-th cp-act-th--what', ctx.t( 'col_what' ) ),
		headCell( 'cp-act-th cp-act-th--kind', kindColumn( ctx, meta, words ) ),
		headCell(
			'cp-act-th cp-act-th--open',
			h( 'span', { class: 'screen-reader-text' }, ctx.t( 'col_open' ) )
		)
	);
}
