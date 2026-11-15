/**
 * Expense Records' command bar (mankai_portal_admin_expenses_page(), renderer.php): the search, the title,
 * Export CSV and New expense. The search carries the other filters and Export CSV the list's view, both as
 * PHP made them.
 */
import { h } from '../../shell/dom.js';
import { hubBar } from '../../kit/hub-bar.js';
import { searchForm } from '../../kit/search.js';

/**
 * The search form.
 *
 * @param {Object}  ctx   The screen's context.
 * @param {Object}  meta  The list's meta.
 * @param {boolean} words With its words (a form made only for its hidden fields needs none).
 * @return {HTMLFormElement} The form.
 */
function search( ctx, meta, words ) {
	const t = ctx.t;
	return searchForm( ctx, {
		action: meta.search.action,
		carry: meta.search.carry,
		name: 'cp_ex_search',
		value: meta.search.value,
		prefix: 'ex',
		words: words
			? {
					search: t( 'search' ),
					label: t( 'search_label' ),
					placeholder: t( 'search_placeholder' ),
				}
			: {},
	} );
}

/**
 * The bar for a list answer.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function expensesBar( ctx, meta ) {
	const t = ctx.t;
	const label = ( extra, text, hidden ) =>
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label' + extra,
				'aria-hidden': hidden ? 'true' : null,
			},
			text
		);
	const icon = ( name ) =>
		h( 'span', {
			class: 'dashicons dashicons-' + name,
			'aria-hidden': 'true',
		} );
	return hubBar( {
		hub: 'expenses',
		context: 'expenses',
		prefix: 'ex',
		title: t( 'title' ),
		search: search( ctx, meta, true ),
		actions: [
			h(
				'a',
				{
					href: meta.export_url,
					class: 'cp-ap-context-command-bar__item cp-ex-export-csv',
					title: t( 'export_title' ),
				},
				icon( 'download' ),
				label( '', t( 'export' ) )
			),
			h(
				'button',
				{
					type: 'button',
					class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-ex-open-new-expense cp-projects-shell-header-new cp-ex-new-expense',
				},
				icon( 'plus-alt2' ),
				label( ' cp-ap-context-command-bar__label--long', t( 'new' ) ),
				label(
					' cp-ap-context-command-bar__label--short',
					t( 'new_short' ),
					true
				)
			),
			ctx.slots.get( 'bar-actions' ),
		],
	} );
}

/**
 * A new view in the bar drawn before (as live-list.js does on the PHP page): the search form's hidden fields,
 * its box unless someone is typing in it, and the Export address.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} bar  The bar element.
 * @param {Object}      meta The list's meta.
 */
export function syncExpensesBar( ctx, bar, meta ) {
	const form = bar.querySelector( 'form[role="search"]' );
	const made = search( ctx, meta, false );
	form.querySelectorAll( 'input[type="hidden"]' ).forEach( ( el ) =>
		el.remove()
	);
	const first = form.firstChild;
	made.querySelectorAll( 'input[type="hidden"]' ).forEach( ( el ) =>
		form.insertBefore( el, first )
	);
	const box = form.querySelector( 'input[type="search"]' );
	if ( box !== box.ownerDocument.activeElement ) {
		box.value = meta.search.value;
	}
	bar.querySelector( '.cp-ex-export-csv' ).setAttribute(
		'href',
		meta.export_url
	);
}
