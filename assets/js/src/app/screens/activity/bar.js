/**
 * Activity's command bar: the search, the title and Export CSV (activity-page.php,
 * mankai_portal_activity_set_command_bar()). The search carries the other filters, as PHP's does.
 */
import { h } from '../../shell/dom.js';
import { routeAddress } from '../../shell/address.js';
import { hubBar } from '../../kit/hub-bar.js';
import { searchForm } from '../../kit/search.js';
import { ARGS, carried } from './state.js';

/**
 * Export CSV: the address (with its nonce and the view's filters) comes from PHP.
 *
 * @param {string}   url The CSV address.
 * @param {Function} t   Words.
 * @return {HTMLElement} The link.
 */
function exportLink( url, t ) {
	return h(
		'a',
		{
			href: url,
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-projects-shell-header-new cp-act-export',
			title: t( 'export_title' ),
		},
		h( 'span', {
			class: 'dashicons dashicons-download',
			'aria-hidden': 'true',
		} ),
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--long',
			},
			t( 'export' )
		),
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short',
				'aria-hidden': 'true',
			},
			t( 'export_short' )
		)
	);
}

/**
 * The bar for a list answer.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function activityBar( ctx, meta ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'activity',
		context: 'activity',
		prefix: 'act',
		title: t( 'title' ),
		search: searchForm( ctx, {
			action: routeAddress( ctx.base, 'activity' ),
			carry: carried( meta.filters, [
				'from',
				'to',
				'kind',
				'by',
				'client',
			] ),
			name: ARGS.search,
			value: meta.filters.search,
			prefix: 'act',
			words: {
				search: t( 'search' ),
				label: t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
			},
		} ),
		actions: [ exportLink( meta.export_url, t ) ],
	} );
}

/**
 * A new view in the bar drawn before, as the list that loads in place does it today (live-list.js,
 * syncForms() and the Export link's sync): the search form's hidden fields are the new view's, its box
 * shows the new words unless someone is typing in it, and Export CSV takes the new address. The bar
 * itself stays, so an open search stays open and focus stays where it is.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} bar  The bar element (the second part activityBar() made).
 * @param {Object}      meta The list's meta.
 */
export function syncBar( ctx, bar, meta ) {
	const form = bar.querySelector( 'form[role="search"]' );
	const made = searchForm( ctx, {
		action: routeAddress( ctx.base, 'activity' ),
		carry: carried( meta.filters, [
			'from',
			'to',
			'kind',
			'by',
			'client',
		] ),
		name: ARGS.search,
		value: meta.filters.search,
		prefix: 'act',
		words: {},
	} );
	form.querySelectorAll( 'input[type="hidden"]' ).forEach( ( el ) =>
		el.remove()
	);
	const first = form.firstChild;
	made.querySelectorAll( 'input[type="hidden"]' ).forEach( ( el ) =>
		form.insertBefore( el, first )
	);
	const box = form.querySelector( 'input[type="search"]' );
	if ( box !== box.ownerDocument.activeElement ) {
		box.value = meta.filters.search;
	}
	bar.querySelector( '.cp-act-export' ).setAttribute(
		'href',
		meta.export_url
	);
}
