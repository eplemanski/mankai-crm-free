/**
 * All files' column filters (all-files-columns.php): Kind and In (short lists), Client (a person search) and Added
 * (a date range). Their behaviour is the reused scripts' (CONTRACT section 5c); the screen draws their markup from the
 * answer, whose every address PHP made.
 */
import { columnFilter } from '../../kit/column-filter.js';
import { filterMenu } from '../../kit/filter-menu.js';
import { dateRange } from '../../kit/date-range.js';
import { personSearch } from '../../kit/person-search.js';

/**
 * The kit's words, from the shell's.
 *
 * @param {Function} t Words.
 * @return {Object} { menu, dates }.
 */
function kitWords( t ) {
	return {
		menu: {
			clear: t( 'kit_filter_clear' ),
			find: t( 'kit_column_find' ),
			none: t( 'kit_filter_none' ),
			empty: t( 'kit_filter_empty' ),
			more: ( n ) => t( 'kit_filter_more', [ n ] ),
		},
		dates: {
			prev: t( 'kit_dates_prev' ),
			next: t( 'kit_dates_next' ),
			quick: t( 'kit_dates_quick' ),
			from: t( 'kit_dates_from' ),
			to: t( 'kit_dates_to' ),
			startDate: t( 'kit_dates_start' ),
			endDate: t( 'kit_dates_end' ),
			hint: t( 'kit_dates_hint' ),
			apply: t( 'kit_dates_apply' ),
		},
	};
}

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
 * A short list as a column filter.
 *
 * @param {string} key    The filter's key (files-kind, files-area).
 * @param {Object} filter The answer's column: { label, display, active, clear_url, options }.
 * @param {Object} words  The kit's words.
 * @return {HTMLElement} The filter.
 */
function listColumn( key, filter, words ) {
	return column(
		{
			key,
			label: filter.label,
			display: filter.display,
			active: filter.active,
			kind: 'list',
			sections: [
				{
					label: '',
					layout: '',
					limit: filter.options.length,
					options: filter.options.map( ( option ) =>
						Object.assign( { count: null }, option )
					),
				},
			],
			clear_url: filter.clear_url,
		},
		[],
		words
	);
}

/**
 * The Client column.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} filter The answer's client column.
 * @param {Object} words  The kit's words.
 * @return {HTMLElement} The filter.
 */
function clientColumn( ctx, filter, words ) {
	const t = ctx.t;
	const shape = {
		key: 'files-client',
		label: filter.label,
		display: filter.display,
		active: filter.active,
		kind: 'search',
		sections: [],
		clear_url: filter.clear_url,
	};
	const search = {
		source: 'files-clients',
		url: filter.url,
		label: '',
		placeholder: filter.placeholder,
		list_label: filter.list_label,
		chosen: filter.chosen,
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
		[ personSearch( 'files-client', search, picker ) ],
		words
	);
}

/**
 * The Added column.
 *
 * @param {Object} filter The answer's added column.
 * @param {Object} words  The kit's words.
 * @return {HTMLElement} The filter.
 */
function addedColumn( filter, words ) {
	const range = {
		key: 'files-added',
		action: filter.action,
		names: filter.names,
		from: filter.from,
		to: filter.to,
		from_text: filter.from_text,
		to_text: filter.to_text,
		quick: filter.quick,
		carry: filter.carry,
		today: filter.today,
		week: filter.week,
	};
	return column(
		{
			key: 'files-added',
			label: filter.label,
			display: filter.display,
			active: filter.active,
			kind: 'dates',
			sections: [],
			clear_url: filter.clear_url,
		},
		[ dateRange( range, words.dates ) ],
		words
	);
}

/**
 * The table's columns, for the records table.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data The answer's data.
 * @return {Object[]} Columns.
 */
export function allColumns( ctx, data ) {
	const words = kitWords( ctx.t );
	const filters = data.columns;
	return [
		{ key: 'name', label: ctx.t( 'col_file' ) },
		{ key: 'kind', node: listColumn( 'files-kind', filters.kind, words ) },
		{ key: 'in', node: listColumn( 'files-area', filters.area, words ) },
		{ key: 'client', node: clientColumn( ctx, filters.client, words ) },
		{ key: 'added', node: addedColumn( filters.added, words ) },
		{
			key: 'size',
			label: filters.size.label || ctx.t( 'col_size' ),
			num: true,
			sort: filters.size,
		},
	];
}
