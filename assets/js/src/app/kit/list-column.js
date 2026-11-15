/**
 * A table header's column filter drawn from the arguments PHP's column filter is built from
 * (mankai_app_shape_column_filter_args(), src/app/list-pager.php): the button, its panel and the filter menu, and
 * for a `search` column the people search under the choices. Every choice, count, address and word comes from PHP.
 *
 * Markup only, behaviour elsewhere: the panel's behaviour is column-filter.js's, "Show N more" is filter-menu.js's and
 * the people search is column-filter-search.js's and client-picker.js's (CONTRACT section 5c), as on the PHP page.
 */
import { columnFilter } from './column-filter.js';
import { filterMenu } from './filter-menu.js';
import { personSearch } from './person-search.js';

/**
 * The column filter.
 *
 * @param {Object} shape         { key, label, display, active, kind, sections, clear_url, search? }.
 * @param {Object} words         The filter menu's words: { clear, find, none, empty, more( n ) }.
 * @param {string} pickerStrings For a search column: the client picker's words, as the JSON PHP prints.
 * @return {HTMLElement} `div.cp-col-filter`.
 */
export function listColumn( shape, words, pickerStrings = '' ) {
	const tail =
		'search' === shape.kind && shape.search
			? [ personSearch( shape.key, shape.search, pickerStrings ) ]
			: [];
	return columnFilter(
		shape,
		filterMenu( {
			title: shape.label,
			active: shape.active,
			clearUrl: shape.clear_url,
			sections: shape.sections,
			tail,
			words,
		} )
	);
}
