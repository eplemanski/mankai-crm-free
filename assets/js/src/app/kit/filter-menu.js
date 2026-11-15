/**
 * The filter menu inside a column filter (KIT-CATALOG section 9, column variant), with the rules of
 * src/shell/filter-menu.php: an option with a count below 1 that is not active is dropped; a list
 * section shows `limit` options (3 by default) and hides the rest behind "Show N more" unless the
 * active one is among them; pills are never limited; a long list gets a find box. The "Show N more"
 * and find behaviours are the reused scripts' (filter-menu.js, column-filter.js), whose hooks
 * (data-cp-filter-*) stay in the markup. The live-list hook is left out.
 */
import { h, svg } from '../shell/dom.js';

/**
 * One choice. Its count shows as PHP printed it (count_text, number_format_i18n()) when the shape has one.
 *
 * @param {Object}  o    { label, count, count_text?, active, url, color }.
 * @param {boolean} pill A pill (not a row).
 * @param {boolean} dot  Its section shows colour dots (grey without a colour).
 * @return {HTMLElement} The link.
 */
function option( o, pill, dot ) {
	return h(
		'a',
		{
			class: {
				'cp-filter-menu__option': true,
				'cp-filter-menu__option--row': ! pill,
				'is-active': o.active,
			},
			href: o.url,
			'aria-current': o.active ? 'true' : null,
		},
		dot
			? h( 'span', {
					class: 'cp-filter-menu__dot',
					style: o.color ? '--cp-filter-dot:' + o.color : null,
					'aria-hidden': 'true',
				} )
			: null,
		h( 'span', { class: 'cp-filter-menu__name' }, o.label ),
		null !== o.count && undefined !== o.count
			? h(
					'span',
					{ class: 'cp-filter-menu__count' },
					'string' === typeof o.count_text
						? o.count_text
						: String( o.count )
				)
			: null
	);
}

/**
 * One section, or null when it has nothing to show.
 *
 * @param {Object}   section { label, layout, limit, dots, total, always, options }.
 * @param {Function} more    ( n ) => "Show n more".
 * @return {HTMLElement|null} The section.
 */
function sectionOf( section, more ) {
	const pills = 'pills' === section.layout;
	const options = section.options.filter(
		( o ) =>
			o.active ||
			null === o.count ||
			undefined === o.count ||
			o.count >= 1
	);
	// A list section none of whose choices narrows the list (each holds every item: section.total, when
	// given) is left out unless it is always shown, as filter-menu.php leaves it out.
	const narrows =
		undefined === section.total ||
		options.some(
			( o ) =>
				o.active ||
				null === o.count ||
				undefined === o.count ||
				o.count < section.total
		);
	if ( ! options.length || ( ! pills && ! narrows && ! section.always ) ) {
		return null;
	}
	const limit = pills ? options.length : Math.max( 1, section.limit || 3 );
	let extra = Math.max( 0, options.length - limit );
	if ( extra && options.slice( limit ).some( ( o ) => o.active ) ) {
		extra = 0;
	}
	return h(
		'div',
		{
			class: {
				'cp-filter-menu__section': true,
				'cp-filter-menu__section--pills': pills,
			},
		},
		section.label
			? h( 'p', { class: 'cp-filter-menu__label' }, section.label )
			: null,
		h(
			'ul',
			{ class: 'cp-filter-menu__options', role: 'list' },
			options.map( ( o, i ) =>
				extra && i >= limit
					? h(
							'li',
							{ hidden: true, 'data-cp-filter-extra': true },
							option( o, pills, section.dots )
						)
					: h( 'li', null, option( o, pills, section.dots ) )
			)
		),
		extra
			? h(
					'button',
					{
						type: 'button',
						class: 'cp-filter-menu__more',
						'data-cp-filter-more': true,
					},
					more( extra )
				)
			: null
	);
}

/**
 * The find box of a long list (10 rows or more, and no "Show N more").
 *
 * @param {string} placeholder Its placeholder and name.
 * @return {HTMLElement} The box.
 */
function findBox( placeholder ) {
	return h(
		'div',
		{ class: 'cp-filter-menu__find' },
		svg(
			'svg',
			{
				class: 'cp-filter-menu__find-icon',
				viewBox: '0 0 24 24',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2.2',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			svg( 'circle', { cx: '11', cy: '11', r: '6.5' } ),
			svg( 'path', { d: 'M20 20l-4.2-4.2' } )
		),
		h( 'input', {
			type: 'search',
			class: 'crm-field__input cp-filter-menu__find-input',
			'data-cp-filter-find': true,
			autocomplete: 'off',
			spellcheck: 'false',
			placeholder,
			'aria-label': placeholder,
		} )
	);
}

/**
 * The menu on its own (not in a column): head, then the sections.
 *
 * @param {Object} menu As filterMenu().
 * @return {HTMLElement} `div.cp-filter-menu`.
 */
function plainMenu( menu ) {
	const w = menu.words;
	const sections = ( menu.sections || [] )
		.map( ( s ) => sectionOf( s, w.more ) )
		.filter( Boolean );
	return h(
		'div',
		{ class: 'cp-filter-menu' },
		h(
			'div',
			{ class: 'cp-filter-menu__head' },
			h( 'span', { class: 'cp-filter-menu__title' }, menu.title ),
			menu.active && menu.clearUrl
				? h(
						'a',
						{ class: 'cp-filter-menu__clear', href: menu.clearUrl },
						w.clear
					)
				: null
		),
		sections.length
			? sections
			: h( 'p', { class: 'cp-filter-menu__empty' }, w.empty )
	);
}

/**
 * A column's filter menu.
 *
 * @param {Object}    menu
 * @param {string}    menu.title    Its title.
 * @param {boolean}   menu.active   A filter of it is in force (Clear shows).
 * @param {string}    menu.clearUrl Where Clear goes.
 * @param {Object[]}  menu.sections Sections (mankai_app_shape_column_filter()).
 * @param {Element[]} menu.tail     What follows the sections (the search box or the date form).
 * @param {Object}    menu.words    { clear, find, none, empty, more( n ) }.
 * @param {boolean}   menu.column   false for the menu on its own (the Filters dialog's): no
 *                                  `--column`, no body wrapper, no find box (filter-menu.php).
 * @return {HTMLElement} `div.cp-filter-menu.cp-filter-menu--column`.
 */
export function filterMenu( menu ) {
	if ( false === menu.column ) {
		return plainMenu( menu );
	}
	const w = menu.words;
	const sections = ( menu.sections || [] )
		.map( ( s ) => sectionOf( s, w.more ) )
		.filter( Boolean );
	const rows = sections.reduce(
		( n, s ) => n + s.querySelectorAll( 'a.cp-filter-menu__option' ).length,
		0
	);
	const hasMore = sections.some( ( s ) =>
		s.querySelector( '[data-cp-filter-more]' )
	);
	const find = rows >= 10 && ! hasMore;
	const tail = menu.tail || [];
	return h(
		'div',
		{ class: 'cp-filter-menu cp-filter-menu--column' },
		h(
			'div',
			{ class: 'cp-filter-menu__head' },
			h( 'span', { class: 'cp-filter-menu__title' }, menu.title ),
			menu.active && menu.clearUrl
				? h(
						'a',
						{ class: 'cp-filter-menu__clear', href: menu.clearUrl },
						w.clear
					)
				: null
		),
		h(
			'div',
			{ class: 'cp-filter-menu__body' },
			find ? findBox( w.find ) : null,
			sections,
			! sections.length && ! tail.length
				? h( 'p', { class: 'cp-filter-menu__empty' }, w.empty )
				: null,
			find
				? h(
						'p',
						{
							class: 'cp-filter-menu__none',
							role: 'status',
							hidden: true,
						},
						w.none
					)
				: null,
			tail
		)
	);
}
