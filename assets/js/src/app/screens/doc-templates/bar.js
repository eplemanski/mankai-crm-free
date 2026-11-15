/**
 * The Documents list's command bar: the search, the title and the New template button
 * (renderer.php, mankai_portal_admin_register_document_templates_list_shell_command_bar()). The search carries the
 * chosen category (and the session the page was opened for), as the page's does.
 */
import { h } from '../../shell/dom.js';
import { hubBar } from '../../kit/hub-bar.js';
import { searchForm } from '../../kit/search.js';

/** The New template dialog's id on the page (start-choice.php), which its buttons name. */
const START_ID = 'cp-doc-start-choice';

/**
 * The search's spec for a list answer.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @param {Object} t    Words, or {} to leave them out (a bar already drawn).
 * @return {Object} What searchForm() takes.
 */
function searchSpec( ctx, meta, t ) {
	return {
		action: meta.urls.page,
		carry: meta.carry,
		name: 'cp_doc_search',
		value: meta.filters.search,
		prefix: 'dt',
		words: t,
	};
}

/**
 * New template: opens the How do you want to start? dialog (its script, choice-dialog.js, hears the attribute); the
 * address is the page's own, for a page without the script.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement} The link.
 */
function newButton( ctx, meta ) {
	return h(
		'a',
		{
			href: meta.urls.new,
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-doc-templates-new-btn cp-projects-shell-header-new',
			// The page's id, with or without a dialog (without one the link opens a blank document).
			'data-cp-choice-dialog-open': meta.start ? meta.start.id : START_ID,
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
			ctx.t( 'new' )
		),
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short',
				'aria-hidden': 'true',
			},
			ctx.t( 'new_short' )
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
export function docsBar( ctx, meta ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'doc-templates',
		context: 'doc-templates-hub',
		prefix: 'dt',
		title: t( 'title' ),
		classes: 'cp-ap-context-command-bar--has-mobile-action-sheet',
		motion: true,
		search: searchForm(
			ctx,
			searchSpec( ctx, meta, {
				search: t( 'search' ),
				label: t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
			} )
		),
		actions: [ newButton( ctx, meta ) ],
	} );
}

/**
 * A new view in the bar drawn before, as the list that loads in place does it today (live-list.js, syncForms()): the
 * search form's hidden fields are the new view's, its box shows the new words unless someone is typing in it, and New
 * template takes the page's address. The bar itself stays, so an open search stays open and focus stays where it is.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} bar  The bar element (the second part docsBar() made).
 * @param {Object}      meta The list's meta.
 */
export function syncBar( ctx, bar, meta ) {
	const form = bar.querySelector( 'form[role="search"]' );
	const made = searchForm( ctx, searchSpec( ctx, meta, {} ) );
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
	bar.querySelector( '.cp-doc-templates-new-btn' ).setAttribute(
		'href',
		meta.urls.new
	);
}
