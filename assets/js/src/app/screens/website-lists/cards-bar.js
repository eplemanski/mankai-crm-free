/**
 * The card lists' command bar (editor-chrome.php, mankai_website_register_blog_list_shell_command_bar() and its
 * portfolio and session group twins): the search and the Filters button with its dialog on the left, the title
 * in the middle, and Select, More (Archives, Categories) and + New on the right. Its classes follow the list
 * (cp-{hub}-hub-search-lead, cp-{hub}-shell-actions, …), as the PHP bars print them.
 */
import { h, svg } from '../../shell/dom.js';
import { searchForm, syncSearch } from '../../kit/search.js';
import { filtersDialog } from '../../kit/filters-dialog.js';
import { filterMenu } from '../../kit/filter-menu.js';
import { moreMenu } from '../../kit/more-menu.js';
import { keepFocus } from '../../kit/keep-focus.js';
import { listSelectToggle } from '../../kit/list-select.js';

/**
 * The Filters button and its dialog (mankai_website_cpt_list_echo_hub_search_and_filters()).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta (id_base, filters).
 * @return {HTMLElement} `div.cp-projects-shell-filters-wrap`.
 */
function filtersWrap( ctx, meta ) {
	const id = 'cp-' + meta.id_base + '-shell-filters';
	const f = meta.filters;
	const toggle = h(
		'button',
		{
			type: 'button',
			class: {
				'cp-projects-content-search__filters-btn': true,
				'cp-projects-shell-filters-btn--active': f.active_any,
			},
			id: id + '-toggle',
			'aria-expanded': 'false',
			'aria-controls': id + '-panel',
			'aria-haspopup': 'dialog',
			'aria-label': f.aria,
			title: ctx.t( 'kit_filter_title' ),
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
	const menu = cardsFilterMenu( ctx, meta );
	const panel = filtersDialog( ctx, {
		id: id + '-panel',
		titleId: id + '-title',
		title: f.title,
		closeLabel: ctx.t( 'close' ),
		body: menu,
		toggle,
	} );
	return h(
		'div',
		{
			class:
				'cp-projects-shell-filters-wrap cp-galleries-shell-filters-wrap cp-' +
				meta.id_base +
				'-shell-filters-wrap',
		},
		toggle,
		panel
	);
}

/**
 * The Filters dialog's menu (mankai_website_cpt_list_echo_filter_menu()).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta (filters.menu).
 * @return {HTMLElement} `div.cp-filter-menu`.
 */
export function cardsFilterMenu( ctx, meta ) {
	const f = meta.filters;
	return filterMenu( {
		column: false,
		title: ctx.t( 'kit_filter_title' ),
		active: f.menu.active,
		clearUrl: f.menu.clear_url,
		sections: f.menu.sections,
		words: {
			clear: ctx.t( 'kit_filter_clear' ),
			find: ctx.t( 'kit_column_find' ),
			none: ctx.t( 'kit_filter_none' ),
			empty: ctx.t( 'kit_filter_empty' ),
			more: ( n ) => ctx.tn( n, 'kit_filter_more', [ n ] ),
		},
	} );
}

/**
 * A later answer on the bar drawn already, as live-list.js updates a PHP bar after a list loads in place: the
 * Filters dialog's menu is swapped, the search's carried filters and its words follow the new page (syncSearch()),
 * and Select shows once there is something to pick. The rest of the bar stays as it is (an open search or dialog
 * stays open, as live-list.js leaves them, and focus on the choice followed comes back to the same choice).
 *
 * @param {Object}  ctx  The screen's context.
 * @param {Element} bar  The bar.
 * @param {Object}  meta The new answer's meta.
 */
export function updateCardsBar( ctx, bar, meta ) {
	const body = bar.querySelector( '.cp-ap-shell-filters-dialog__body' );
	if ( body ) {
		// The choice followed keeps focus in the redrawn menu, as live-list.js refocuses the PHP menu's region.
		keepFocus( body, () =>
			body.replaceChildren( cardsFilterMenu( ctx, meta ) )
		);
	}
	syncSearch( bar, meta.search.carry, meta.search.value );
	const toggle = bar.querySelector( '.cp-list-select-toggle' );
	if ( toggle ) {
		toggle.hidden = ! meta.has_items;
	}
	const filters = bar.querySelector(
		'.cp-projects-content-search__filters-btn'
	);
	if ( filters ) {
		filters.classList.toggle(
			'cp-projects-shell-filters-btn--active',
			meta.filters.active_any
		);
	}
}

/**
 * The list's search form (an ordinary GET form the router submits in place).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLFormElement} The form.
 */
export function cardsSearch( ctx, meta ) {
	return searchForm( ctx, {
		action: meta.search.action,
		carry: meta.search.carry,
		name: 'cp_search',
		value: meta.search.value,
		prefix: 'gal',
		formClass:
			'cp-admin-filter-search cp-gal-hub-bar-search cp-portfolio-hub-bar-search',
		autocomplete: 'off',
		words: {
			search: ctx.t( 'search' ),
			label: meta.search.aria,
			placeholder: meta.search.placeholder,
		},
	} );
}

/**
 * + New: a plain link (it makes a draft on the server and opens the PHP editor).
 *
 * @param {Object} meta The list's meta (add).
 * @return {HTMLElement} The link.
 */
function addLink( meta ) {
	return h(
		'a',
		{
			href: meta.add.url,
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary',
		},
		h(
			'span',
			{ class: 'cp-ap-context-command-bar__label' },
			meta.add.label
		)
	);
}

/**
 * The command bar every list of the family shares: the search side on the left, the title in the middle and
 * the actions on the right (mankai_website_register_*_list_shell_command_bar()). Its classes follow the list
 * (cp-{hub}-hub-search-lead, cp-{hub}-shell-actions, ...), as the PHP bars print them.
 *
 * @param {Object}    ctx     The screen's context.
 * @param {Object}    meta    The list's meta (hub, id_base).
 * @param {Element}   lead    What the left side holds (the search, with its Filters button for the cards).
 * @param {Element[]} actions The right side's controls, in order (Select, More, + New).
 * @return {Object} { parts: [ spacer, bar ] }.
 */
export function shellBar( ctx, meta, lead, actions ) {
	const hub = meta.hub;
	const bar = h(
		'div',
		{
			class:
				'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--' +
				meta.id_base +
				'-hub cp-ap-context-command-bar--unified cp-projects-hub--shell-profile',
			id: 'cp-ap-context-command-bar',
			'data-cp-shell-context': meta.id_base + '-list',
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
							class:
								'cp-projects-shell-title-rail__lead cp-gal-hub-search-lead cp-' +
								hub +
								'-hub-search-lead',
						},
						lead
					),
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
							role: 'status',
						},
						h(
							'span',
							{ class: 'cp-' + hub + '-shell-heading-row' },
							h(
								'span',
								{
									class: 'cp-ap-context-command-bar__edit-heading-text',
								},
								ctx.t( 'title' )
							)
						)
					),
					h(
						'div',
						{
							class:
								'cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions cp-' +
								hub +
								'-shell-actions',
						},
						h( 'div', { class: 'cp-mk-shell-cta-group' }, actions )
					)
				)
			)
		)
	);
	// The PHP card bars' spacer has no unified class (the bar itself is printed unified).
	const spacer = h( 'div', {
		class: 'cp-ap-context-command-bar__flow-spacer',
		id: 'cp-ap-context-command-bar-spacer',
		'aria-hidden': 'true',
	} );
	return { parts: [ spacer, bar ] };
}

/**
 * The bar.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {Object} { parts: [ spacer, bar ], toggle }. + New is a plain link: it makes a draft on the server
 *                  and opens it in the PHP editor.
 */
export function cardsBar( ctx, meta ) {
	const search = cardsSearch( ctx, meta );
	const toggle = listSelectToggle(
		'cp-' + meta.id_base + '-select-bar',
		{ select: ctx.t( 'select' ), cancel: ctx.t( 'cancel' ) },
		! meta.has_items
	);
	const lead = h(
		'div',
		{
			class: 'cp-gal-hub-chrome-controls cp-portfolio-hub-chrome-controls',
		},
		h(
			'div',
			{ class: 'cp-gal-hub-search-combo' },
			search,
			filtersWrap( ctx, meta )
		)
	);
	const made = shellBar( ctx, meta, lead, [
		toggle,
		moreMenu( meta.more, ctx.t( 'more' ) ),
		addLink( meta ),
	] );
	return { parts: made.parts, toggle };
}
