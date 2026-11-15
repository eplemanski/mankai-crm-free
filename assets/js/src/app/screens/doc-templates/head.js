/**
 * The Documents table's header: Template, Category (the shared column filter when more than one category is in use,
 * else its name), Updated and Actions (list-filters.php, mankai_portal_admin_document_templates_echo_table_headers()).
 * The column filter's behaviour is the reused script's (CONTRACT section 5c); the screen draws its markup from the
 * answer, with the options' addresses PHP made.
 */
import { h } from '../../shell/dom.js';
import { headCell } from '../../kit/cell.js';
import { columnFilter } from '../../kit/column-filter.js';
import { filterMenu } from '../../kit/filter-menu.js';

/**
 * The Category column's filter.
 *
 * @param {Object}   category The answer's `category`: { key, label, display, active, limit, options, clear_url }.
 * @param {Function} t        Words.
 * @return {HTMLElement} The filter.
 */
function categoryFilter( category, t ) {
	const menu = filterMenu( {
		title: category.label,
		active: category.active,
		clearUrl: category.clear_url,
		sections: [
			{
				label: '',
				layout: '',
				limit: category.limit,
				options: category.options.map( ( o ) => ( {
					label: o.label,
					count: o.count,
					count_text: o.count_text,
					active: o.active,
					url: o.url,
				} ) ),
			},
		],
		tail: [],
		words: {
			clear: t( 'kit_filter_clear' ),
			find: t( 'kit_column_find' ),
			none: t( 'kit_filter_none' ),
			empty: t( 'kit_filter_empty' ),
			more: ( n ) => t( 'kit_filter_more', [ n ] ),
		},
	} );
	return columnFilter(
		{
			key: category.key,
			label: category.label,
			display: category.display,
			active: category.active,
			kind: 'list',
		},
		menu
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
	const t = ctx.t;
	return h(
		'tr',
		null,
		headCell( 'cp-dt-th cp-doc-col-template', t( 'col_template' ) ),
		headCell(
			'cp-dt-th cp-dt-th--category cp-doc-col-category',
			meta.category
				? categoryFilter( meta.category, t )
				: t( 'col_category' )
		),
		headCell( 'cp-dt-th cp-doc-col-updated', t( 'col_updated' ) ),
		headCell( 'cp-dt-th cp-doc-col-actions', t( 'col_actions' ) )
	);
}
