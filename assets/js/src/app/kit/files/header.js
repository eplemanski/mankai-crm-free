/**
 * The Files screens' headers (src/features/studio-storage/page-frame.php): the home's round buttons and the "?",
 * and the full-page header of a screen under the home (mankai_portal_storage_subpage_header(): Close, the name with
 * a size pill, the screen's actions: its search, the list or grid switch, links, the "?").
 *
 * The search folds to an icon and opens into a field (the shared expanding the kit owns, kit/search.js) and its "x"
 * empties it (assets/js/files-search.js on the PHP page): both are bound here to the form the screen drew.
 */
import { h } from '../../shell/dom.js';
import { closeBar } from '../close-bar.js';
import { filtersDialog } from '../filters-dialog.js';
import { bindExpand, setSearchOpen, syncSearch } from '../search.js';
import { filesIcon } from './icons.js';

/**
 * A round header button with an icon.
 *
 * @param {Object} spec { id, label, icon, attrs }.
 * @return {HTMLElement} The button.
 */
export function roundButton( spec ) {
	return h(
		'button',
		Object.assign(
			{
				type: 'button',
				class: 'cp-ap-context-command-bar__item cp-files-header-round',
				id: spec.id,
				'aria-label': spec.label,
				title: spec.label,
			},
			spec.attrs || {}
		),
		filesIcon( spec.icon )
	);
}

/**
 * The "?" and the pop-up it opens: what Files is, said once.
 *
 * @param {Object} ctx The screen's context.
 * @return {HTMLElement} `span.cp-files-help`.
 */
export function helpButton( ctx ) {
	const t = ctx.t;
	const toggle = roundButton( {
		id: 'cp-files-help-toggle',
		label: t( 'help_title' ),
		icon: 'help',
		attrs: {
			'aria-expanded': 'false',
			'aria-controls': 'cp-files-help',
			'aria-haspopup': 'dialog',
		},
	} );
	const lines = [ 1, 2, 3, 4, 5, 6 ].map( ( n ) =>
		h( 'li', null, t( 'help_' + n ) )
	);
	return h(
		'span',
		{ class: 'cp-projects-shell-filters-wrap cp-files-help' },
		toggle,
		filtersDialog( ctx, {
			id: 'cp-files-help',
			titleId: 'cp-files-help-title',
			title: t( 'help_title' ),
			closeLabel: t( 'close' ),
			body: [
				h( 'p', { class: 'cp-files-help__title' }, t( 'help_title' ) ),
				h( 'ul', { class: 'cp-files-help__list' }, lines ),
			],
			toggle,
		} )
	);
}

/**
 * One action of a Files header: a pill with an icon and a label.
 *
 * @param {Object} link { label, url, icon, primary }.
 * @return {HTMLElement} The link.
 */
export function headerLink( link ) {
	return h(
		'a',
		{
			class: [
				'cp-ap-context-command-bar__item cp-files-header-link',
				link.primary ? 'cp-ap-context-command-bar__item--primary' : '',
			],
			href: link.url,
			title: link.title || null,
		},
		link.icon ? filesIcon( link.icon ) : null,
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, link.label )
	);
}

/**
 * The header's search: a round icon that opens into a field, and an "x" that empties it.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} search { action, name, value, placeholder, carry }.
 * @return {HTMLFormElement} The form.
 */
function searchForm( ctx, search ) {
	const t = ctx.t;
	const open = '' !== search.value.trim();
	const own = new Set( [ search.name, ...Object.keys( search.carry ) ] );
	const hidden = ( name, value ) =>
		h( 'input', { type: 'hidden', name, value } );
	const input = h( 'input', {
		type: 'search',
		class: 'cp-files-search__input',
		name: search.name,
		value: search.value,
		placeholder: search.placeholder,
		'aria-label': search.placeholder,
		autocomplete: 'off',
	} );
	const clear = h(
		'button',
		{
			type: 'button',
			class: 'cp-files-search__clear',
			'aria-label': t( 'clear_search' ),
			title: t( 'clear_search' ),
			hidden: ! open,
		},
		filesIcon( 'close' )
	);
	const form = h(
		'form',
		{
			method: 'get',
			action: search.action,
			class: [
				'cp-files-search cp-hub-expand-search',
				open ? 'is-open' : '',
			],
			role: 'search',
			'data-cp-hub-search-open': open ? '1' : '0',
		},
		[ ...new URL( search.action, 'http://x.invalid/' ).searchParams ]
			.filter( ( [ name ] ) => ! own.has( name ) )
			.map( ( [ name, value ] ) => hidden( name, value ) ),
		Object.keys( search.carry ).map( ( name ) =>
			hidden( name, search.carry[ name ] )
		),
		h(
			'button',
			{
				type: 'submit',
				class: 'cp-files-search__go',
				'aria-expanded': open ? 'true' : 'false',
				'aria-label': t( 'search' ),
				title: t( 'search' ),
			},
			filesIcon( 'search' )
		),
		input,
		clear
	);
	bindExpand( ctx, form, input );
	// What the list was last asked for: emptying a search that is in force asks again without it.
	let applied = search.value.trim();
	ctx.on( input, 'input', () => {
		clear.hidden = '' === input.value;
	} );
	ctx.on( form, 'submit', () => {
		applied = input.value.trim();
	} );
	ctx.on( clear, 'click', () => {
		const was = applied;
		input.value = '';
		clear.hidden = true;
		if ( '' === was ) {
			input.focus();
			return;
		}
		// An empty field is left out of the address rather than sent as "q=".
		input.disabled = true;
		form.requestSubmit();
		input.disabled = false;
		// Nothing to keep it open for: it folds back to its icon.
		input.blur();
		setSearchOpen( form, false );
	} );
	return form;
}

/**
 * The list or grid switch.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} views { list, grid, view }.
 * @return {HTMLElement} `span.cp-files-views`.
 */
function viewSwitch( ctx, views ) {
	const t = ctx.t;
	return h(
		'span',
		{
			class: 'cp-files-views',
			role: 'group',
			'aria-label': t( 'layout' ),
		},
		[ 'list', 'grid' ].map( ( key ) => {
			const on = key === views.view;
			const label = t( 'view_' + key );
			return h(
				'a',
				{
					class: [ 'cp-files-view', on ? 'is-on' : '' ],
					href: views[ key ],
					'aria-label': label,
					title: label,
					'aria-current': on ? 'true' : null,
				},
				filesIcon( key )
			);
		} )
	);
}

/**
 * The full-page header of a screen under the home.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} header The answer's `header`: { title, close, pill, links, search, views }.
 * @param {Object} more   { extra: Element[] } more items between the links and the "?" (a screen's own controls).
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function subpageBar( ctx, header, more = {} ) {
	return closeBar( {
		context: 'studio-storage-sub',
		closeUrl: header.close,
		closeLabel: ctx.t( 'close' ),
		title: header.title,
		replacesNav: true,
		classes:
			'cp-ap-context-command-bar--one-row cp-ap-context-command-bar--files cp-ap-context-command-bar--expand-search',
		headingAfter: header.pill
			? h( 'span', { class: 'cp-files-header-pill' }, header.pill )
			: null,
		right: h(
			'div',
			{ class: 'cp-files-header-actions' },
			header.search ? searchForm( ctx, header.search ) : null,
			header.views ? viewSwitch( ctx, header.views ) : null,
			header.links.map( headerLink ),
			more.extra || null,
			helpButton( ctx )
		),
	} );
}

/**
 * A new view in a header drawn before, as the list that loads in place does it on the PHP page (live-list.js, syncForms()
 * and the Export link's sync): the size pill and the Export address are the new view's, the search form carries the new
 * view's other choices, and its box shows the new words unless someone is typing in it. The bar itself stays, so an open
 * search stays open and focus stays where it is.
 *
 * @param {Element} bar    The bar element (the second part subpageBar() made).
 * @param {Object}  header The answer's `header`.
 */
export function syncSubpageBar( bar, header ) {
	const pill = bar.querySelector( '.cp-files-header-pill' );
	if ( pill ) {
		pill.textContent = header.pill;
	}
	if ( header.search ) {
		syncSearch( bar, header.search.carry, header.search.value );
		const input = bar.querySelector( '.cp-files-search__input' );
		const clear = bar.querySelector( '.cp-files-search__clear' );
		if ( input && clear && input !== input.ownerDocument.activeElement ) {
			clear.hidden = '' === input.value;
		}
	}
	const links = bar.querySelectorAll( 'a.cp-files-header-link' );
	header.links.forEach( ( link, i ) => {
		if ( links[ i ] ) {
			links[ i ].setAttribute( 'href', link.url );
		}
	} );
}
