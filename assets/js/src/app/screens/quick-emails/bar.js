/**
 * Quick responses' command bar: Close (back to Messages), the title with the number of templates, the
 * search and New template (renderer.php, mankai_portal_admin_register_quick_emails_shell_command_bar()).
 */
import { h } from '../../shell/dom.js';
import { closeBar } from '../../kit/close-bar.js';
import { searchForm, setSearchOpen } from '../../kit/search.js';
import { listAddress, ARGS } from './state.js';

/**
 * New template: the bar's primary button, and the one the screen opens the dialog from.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} The button.
 */
function newButton( t ) {
	const label =
		'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--';
	return h(
		'button',
		{
			type: 'button',
			id: 'cp-qe-add-btn',
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-projects-shell-header-new cp-qe-add-btn',
		},
		h( 'span', {
			class: 'dashicons dashicons-plus-alt2',
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: label + 'long' }, t( 'new' ) ),
		h(
			'span',
			{ class: label + 'short', 'aria-hidden': 'true' },
			t( 'new_short' )
		)
	);
}

/**
 * The bar for a list answer.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Object}   meta The list's meta.
 * @param {Function} mark ( action, control ) => control: notes what the New button does.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function quickEmailsBar( ctx, meta, mark ) {
	const t = ctx.t;
	return closeBar( {
		context: 'quick-emails',
		closeUrl: meta.close,
		closeLabel: t( 'close' ),
		title: meta.heading,
		classes:
			'cp-ap-context-command-bar--quick-emails-hub cp-ap-context-command-bar--expand-search',
		replacesNav: true,
		right: [
			h(
				'div',
				{ class: 'cp-qem-hub-search-lead' },
				searchForm( ctx, {
					action: listAddress( ctx.base ),
					carry: {},
					name: ARGS.search,
					value: meta.filters.search,
					prefix: 'qem',
					inputId: 'cp-qe-search',
					labelBy: 'label',
					formClass: 'cp-qem-hub-search',
					autocomplete: 'off',
					words: {
						search: t( 'search' ),
						label: t( 'search' ),
						placeholder: t( 'search_placeholder' ),
					},
				} )
			),
			meta.may.add ? mark( 'add', newButton( t ) ) : null,
		],
	} );
}

/**
 * A new search in the bar drawn before: the box shows the new words unless someone is typing in it, so
 * an open search stays open and focus stays where it is (live-list.js does the same on a PHP page). The
 * heading takes the new count.
 *
 * @param {Element} bar  The bar element (the second part quickEmailsBar() made).
 * @param {Object}  meta The list's meta.
 */
export function syncBar( bar, meta ) {
	const box = bar.querySelector( 'input[type="search"]' );
	if ( box !== box.ownerDocument.activeElement ) {
		box.value = meta.filters.search;
		box.setAttribute( 'value', meta.filters.search );
		// Open while it holds words, folded when it is empty, as the PHP page loads it.
		setSearchOpen( box.form, '' !== meta.filters.search.trim() );
	}
	bar.querySelector(
		'.cp-ap-context-command-bar__edit-heading-text'
	).textContent = meta.heading;
}
