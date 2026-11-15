/**
 * Client Galleries: the command bar (renderer.php, mankai_portal_admin_render_galleries_list(), and list-view.php,
 * mankai_portal_galleries_echo_hub_search_and_filters() and mankai_portal_galleries_list_echo_shell_actions()): the
 * search and the Filters button with its dialog on the left (only once there is a gallery), the title, then Select,
 * the Settings link and New Gallery. The search is an ordinary GET form the router submits in place; the filter
 * choices are links to the list, also drawn in place.
 */
import { h, svg } from '../../shell/dom.js';
import { searchForm } from '../../kit/search.js';
import { filterMenu } from '../../kit/filter-menu.js';
import { filtersDialog } from '../../kit/filters-dialog.js';
import { moreMenu } from '../../kit/more-menu.js';
import { keepFocus } from '../../kit/keep-focus.js';
import { listSelectToggle } from '../../kit/list-select.js';

const PANEL = 'cp-galleries-shell-filters-panel';
const TOGGLE = 'cp-galleries-shell-filters-toggle';

/**
 * The Filters button.
 *
 * @param {Object}  words  Words.
 * @param {boolean} active A search or filter is in force.
 * @return {HTMLElement} The button.
 */
function filtersButton( words, active ) {
	return h(
		'button',
		{
			type: 'button',
			class: {
				'cp-projects-content-search__filters-btn': true,
				'cp-projects-shell-filters-btn--active': active,
			},
			id: TOGGLE,
			'aria-expanded': 'false',
			'aria-controls': PANEL,
			'aria-haspopup': 'dialog',
			'aria-label': words.label,
			title: words.title,
		},
		svg(
			'svg',
			{
				xmlns: 'http://www.w3.org/2000/svg',
				width: '14',
				height: '14',
				viewBox: '0 0 24 24',
				fill: 'none',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			svg( 'path', {
				d: 'M4 5h16l-6.5 7.5V19l-3 1.5v-8L4 5z',
				stroke: 'currentColor',
				'stroke-width': '1.8',
				'stroke-linejoin': 'round',
			} )
		)
	);
}

/**
 * The filters panel's menu.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list answer's meta.
 * @return {HTMLElement} `div.cp-filter-menu`.
 */
function menuOf( ctx, meta ) {
	const t = ctx.t;
	return filterMenu( {
		column: false,
		title: t( 'kit_filter_title' ),
		active: meta.menu.active,
		clearUrl: meta.menu.clear,
		sections: meta.menu.sections.map( ( section ) =>
			Object.assign( {}, section, {
				total: null === section.total ? undefined : section.total,
			} )
		),
		words: {
			clear: t( 'kit_filter_clear' ),
			empty: t( 'kit_filter_empty' ),
			more: ( n ) => ctx.tn( n, 'kit_filter_more' ),
		},
	} );
}

/**
 * The search form.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list answer's meta.
 * @return {HTMLFormElement} The form.
 */
function searchOf( ctx, meta ) {
	const t = ctx.t;
	return searchForm( ctx, {
		action: meta.base,
		carry: meta.carry,
		name: 'cp_gal_search',
		value: meta.filters.search,
		prefix: 'gal',
		formClass:
			'cp-admin-filter-search cp-ap-list-search-form cp-gal-hub-bar-search',
		autocomplete: 'off',
		words: {
			search: t( 'search' ),
			label: t( 'search_label' ),
			placeholder: t( 'search_placeholder' ),
		},
	} );
}

/**
 * The search, the Filters button and its dialog.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list answer's meta.
 * @return {Object} { el: `div.cp-gal-hub-chrome-controls`, form, toggle, body (the dialog's body) }.
 */
function controls( ctx, meta ) {
	const t = ctx.t;
	const toggle = filtersButton(
		{ label: t( 'filter_label' ), title: t( 'filters' ) },
		meta.filters.active
	);
	const form = searchOf( ctx, meta );
	const dialog = filtersDialog( ctx, {
		id: PANEL,
		titleId: 'cp-galleries-shell-filters-title',
		title: t( 'filters_title' ),
		closeLabel: t( 'close' ),
		body: menuOf( ctx, meta ),
		toggle,
	} );
	const el = h(
		'div',
		{ class: 'cp-gal-hub-chrome-controls' },
		h(
			'div',
			{ class: 'cp-gal-hub-search-combo' },
			form,
			h(
				'div',
				{
					class: 'cp-projects-shell-filters-wrap cp-galleries-shell-filters-wrap',
				},
				toggle,
				dialog
			)
		)
	);
	return {
		el,
		form,
		toggle,
		body: dialog.querySelector( '.cp-ap-shell-filters-dialog__body' ),
	};
}

/**
 * A new view shown in place, as live-list.js shows it on the PHP page: the bar stays (an open filters dialog stays
 * open, focus stays where it is); the filter menu is drawn again, the Filters button takes the view's classes, the
 * search form's hidden fields are the view's and its words are the view's unless it is being typed in.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} c    controls().
 * @param {Object} meta The new list answer's meta.
 */
function follow( ctx, c, meta ) {
	// Focus on the choice followed comes back to the same choice, as live-list.js refocuses the menu's region.
	keepFocus( c.body, () => c.body.replaceChildren( menuOf( ctx, meta ) ) );
	c.toggle.classList.toggle(
		'cp-projects-shell-filters-btn--active',
		meta.filters.active
	);
	// The fields searchForm() carries: the list address's own arguments, then the view's other filters.
	const own = new Set( [ 'cp_gal_search', ...Object.keys( meta.carry ) ] );
	const fields = [ ...new URL( meta.base, 'http://x.invalid/' ).searchParams ]
		.filter( ( [ name ] ) => ! own.has( name ) )
		.concat( Object.entries( meta.carry ) );
	const input = c.form.querySelector( 'input[type="search"]' );
	c.form
		.querySelectorAll( 'input[type="hidden"]' )
		.forEach( ( el ) => el.remove() );
	c.form.prepend(
		...fields.map( ( [ name, value ] ) =>
			h( 'input', { type: 'hidden', name, value } )
		)
	);
	if ( input !== input.ownerDocument.activeElement ) {
		input.value = meta.filters.search;
	}
}

/**
 * The bar's right-hand items: Select, Settings (its own pill, in More's place) and New Gallery.
 *
 * @param {Object}  ctx   The screen's context.
 * @param {Object}  meta  The list answer's meta.
 * @param {boolean} empty No card is shown (Select stays hidden).
 * @return {Object} { items, toggle }.
 */
function actions( ctx, meta, empty ) {
	const t = ctx.t;
	const toggle = listSelectToggle(
		'cp-gal-select-bar',
		{ select: t( 'select' ), cancel: t( 'cancel' ) },
		empty
	);
	const add = h(
		'button',
		{
			type: 'button',
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-projects-shell-header-new cp-gal-open-add-modal',
			'data-cp-choice-dialog-open': 'cp-gal-add-modal',
			'aria-haspopup': 'dialog',
		},
		h( 'span', {
			class: 'dashicons dashicons-plus-alt2',
			'aria-hidden': 'true',
		} ),
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--long',
			},
			t( 'new_long' )
		),
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short',
				'aria-hidden': 'true',
			},
			t( 'new_short' )
		)
	);
	return {
		items: [ toggle, moreMenu( meta.more, t( 'more' ) ), add ],
		toggle,
	};
}

/**
 * The bar: its spacer and the bar itself, for setCommandBar(), and how it follows a new view of the list.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} list The list answer.
 * @return {Object} { parts: [ spacer, bar ], toggle, update( list ) }.
 */
export function commandBar( ctx, list ) {
	const meta = list.meta;
	const right = actions( ctx, meta, ! list.data.length );
	const c = meta.has_any ? controls( ctx, meta ) : null;
	const bar = h(
		'div',
		{
			class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--galleries-hub cp-ap-context-command-bar--unified cp-projects-hub--shell-profile',
			id: 'cp-ap-context-command-bar',
			'data-cp-shell-context': 'galleries-list',
			'data-cp-unified-chrome': '1',
		},
		h(
			'div',
			{
				class: 'cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked',
			},
			h(
				'div',
				{ class: 'cp-hub-shell-row cp-hub-shell-row--title' },
				h(
					'div',
					{ class: 'cp-projects-shell-title-rail' },
					h(
						'div',
						{
							class: 'cp-projects-shell-title-rail__lead cp-gal-hub-search-lead',
						},
						c ? c.el : null
					),
					heading( ctx ),
					h(
						'div',
						{
							class: 'cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions',
						},
						right.items
					)
				)
			)
		)
	);
	const spacer = h( 'div', {
		class: 'cp-ap-context-command-bar__flow-spacer',
		id: 'cp-ap-context-command-bar-spacer',
		'aria-hidden': 'true',
	} );
	return {
		parts: [ spacer, bar ],
		toggle: right.toggle,
		hasSearch: Boolean( c ),
		update( next ) {
			right.toggle.hidden = ! next.data.length;
			if ( c ) {
				follow( ctx, c, next.meta );
			}
		},
	};
}

/**
 * The bar's title.
 *
 * @param {Object} ctx The screen's context.
 * @return {HTMLElement} The heading column.
 */
function heading( ctx ) {
	return h(
		'div',
		{
			class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
			role: 'status',
		},
		h(
			'span',
			{ class: 'cp-galleries-shell-heading-row' },
			h(
				'span',
				{ class: 'cp-ap-context-command-bar__edit-heading-text' },
				ctx.t( 'title' )
			)
		)
	);
}
