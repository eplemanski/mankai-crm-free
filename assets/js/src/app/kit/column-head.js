/**
 * A table header's column filter drawn from the arguments its PHP list draws it from
 * (mankai_admin_portal_column_filter_html(), sent as data by mankai_app_finance_column() and
 * mankai_app_finance_date_column()): the header button, the menu's sections and, by kind, the people
 * search panel or the date range. Every address and every word comes from PHP; the reused scripts
 * (column-filter.js, filter-menu.js, column-filter-search.js, client-picker.js, date-range-picker.js) own
 * the behaviour, as they do for any column filter (KIT-CATALOG, "Behaviour owners").
 */
import { columnFilter } from './column-filter.js';
import { filterMenu } from './filter-menu.js';
import { dateRange } from './date-range.js';
import { personSearch } from './person-search.js';

/**
 * The column filter.
 *
 * @param {Object} shape { key, label, display, active, kind (list|search|dates), find, sections,
 *                       clear_url, search, dates }.
 * @param {Object} words The kit's words: { menu, dates } (the shell's kit_* words).
 * @return {HTMLElement} `div.cp-col-filter`.
 */
export function columnHead( shape, words ) {
	let tail = [];
	if ( 'dates' === shape.kind && shape.dates ) {
		tail = [ dateRange( shape.dates, words.dates ) ];
	} else if ( 'search' === shape.kind && shape.search ) {
		tail = [
			personSearch( shape.key, shape.search, shape.search.strings ),
		];
	}
	const menuWords = shape.find
		? Object.assign( {}, words.menu, { find: shape.find } )
		: words.menu;
	return columnFilter(
		shape,
		filterMenu( {
			title: shape.label,
			active: shape.active,
			clearUrl: shape.clear_url,
			sections: shape.sections,
			tail,
			words: menuWords,
		} )
	);
}
