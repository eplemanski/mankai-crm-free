/**
 * The Clients command bar: the search, the title (Clients or Leads) and + New client
 * (list-hub.php, mankai_admin_portal_render_clients_hub()). The search carries the type and the order,
 * as PHP's does (mankai_admin_portal_clients_hub_echo_search()).
 */
import { h } from '../../shell/dom.js';
import { hubBar } from '../../kit/hub-bar.js';
import { searchForm } from '../../kit/search.js';

/**
 * The search form for a list answer.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} meta  The list's meta.
 * @param {Object} words { search, label, placeholder }, or {} for a form whose words are not shown.
 * @return {HTMLFormElement} The form.
 */
function search( ctx, meta, words ) {
	return searchForm( ctx, {
		action: meta.search.action,
		carry: meta.search.carry,
		name: 'cp_search',
		value: meta.filters.search,
		prefix: 'cl',
		words,
	} );
}

/**
 * The bar for a list answer.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Object}   meta  The list's meta.
 * @param {Function} onNew Opens New client.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function clientsBar( ctx, meta, onNew ) {
	const t = ctx.t;
	const add = h(
		'button',
		{
			type: 'button',
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-cl-new-btn',
			id: 'cp-cl-new',
		},
		h(
			'span',
			{ class: 'cp-ap-context-command-bar__label' },
			t( 'new_client' )
		)
	);
	ctx.on( add, 'click', ( event ) => {
		event.stopPropagation();
		onNew();
	} );
	return hubBar( {
		hub: 'clients',
		context: 'clients-list',
		prefix: 'cl',
		row: 'cp-session-types-shell-heading-row',
		title: meta.heading,
		search: search( ctx, meta, {
			search: t( 'search' ),
			label: t( 'search_label' ),
			placeholder: t( 'search_placeholder' ),
		} ),
		actions: [ add ],
	} );
}

/**
 * A new view in the bar drawn before, as the list that loads in place does it today (live-list.js:
 * the title is a live region, and syncForms() gives the search form the new view's hidden fields and
 * words unless someone is typing in it). The bar itself stays, so focus stays where it is.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} bar  The bar element (the second part clientsBar() made).
 * @param {Object}      meta The list's meta.
 */
export function syncBar( ctx, bar, meta ) {
	bar.querySelector(
		'.cp-ap-context-command-bar__edit-heading-text'
	).textContent = meta.heading;
	const form = bar.querySelector( 'form[role="search"]' );
	const made = search( ctx, meta, {} );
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
}
