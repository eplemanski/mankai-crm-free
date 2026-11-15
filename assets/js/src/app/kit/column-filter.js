/**
 * A column filter in a table header (KIT-CATALOG section 8): its button and its panel. Its behaviour
 * (opening, placing, Escape, arrows, Tab) is owned by the existing column-filter.js, reused (CONTRACT
 * section 5c): PHP enqueues it on every app page, the markup carries exactly the attributes it reads
 * (data-cp-col-filter, data-cp-col-kind, aria-controls), and after the screen redraws a header the
 * shell gives it the signal it gets today (redrawn() fires cp:live-swap). The kit owns none of it.
 *
 * Markup only, behaviour elsewhere: when the app takes this behaviour over, this part is where it goes.
 */
import { h } from '../shell/dom.js';
import { barIcon } from './icons.js';

/**
 * The text on the button, cut to 28 characters as PHP cuts it (mankai_admin_portal_column_filter_clip()).
 *
 * @param {string} text The text.
 * @return {string} The text the button shows.
 */
function clip( text ) {
	const chars = [ ...String( text ) ];
	return chars.length > 28
		? chars.slice( 0, 27 ).join( '' ).trimEnd() + '…'
		: String( text );
}

/**
 * A column filter.
 *
 * @param {Object}  filter
 * @param {string}  filter.key     Its key (the panel is cp-col-filter-{key}).
 * @param {string}  filter.label   The column's name (the panel's label and the menu's title).
 * @param {string}  filter.display What the button says (the chosen filter, or the label).
 * @param {boolean} filter.active  A filter of it is in force.
 * @param {string}  filter.kind    list, search or dates.
 * @param {Element} menu           The panel's content (filterMenu()).
 * @return {HTMLElement} `div.cp-col-filter`.
 */
export function columnFilter( filter, menu ) {
	const panel = 'cp-col-filter-' + filter.key;
	const kind =
		'search' === filter.kind || 'dates' === filter.kind ? filter.kind : '';
	const display = String( filter.display || filter.label );
	const shown = clip( display );
	return h(
		'div',
		{
			class: { 'cp-col-filter': true, 'is-active': filter.active },
			'data-cp-col-filter': filter.key,
			'data-cp-col-kind': kind || null,
		},
		h(
			'button',
			{
				type: 'button',
				class: 'cp-col-filter__btn',
				'aria-expanded': 'false',
				'aria-controls': panel,
				'aria-haspopup': 'dialog',
				title: shown !== display ? display : null,
			},
			h( 'span', { class: 'cp-col-filter__label' }, shown ),
			barIcon( 'chevron', 'cp-col-filter__chevron' )
		),
		h(
			'div',
			{
				class: [
					'cp-col-filter__panel',
					kind ? 'cp-col-filter__panel--' + kind : '',
				],
				id: panel,
				role: 'dialog',
				'aria-label': filter.label,
				hidden: true,
			},
			menu
		)
	);
}
