/**
 * The Testimonials command bar (card-list.php, mankai_website_register_testimonials_list_shell_command_bar() and
 * mankai_website_testimonials_echo_shell_tools()): the search on the left (no Filters button: the table's column
 * heads filter), the title in the middle, and Select, the Incentives pill and + New testimonial on the right.
 * + New opens the side panel (`.mk-tm-panel-open`).
 */
import { h } from '../../shell/dom.js';
import { syncSearch } from '../../kit/search.js';
import { moreMenu } from '../../kit/more-menu.js';
import { listSelectToggle } from '../../kit/list-select.js';
import { shellBar, cardsSearch } from './cards-bar.js';

/**
 * The bar.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {Object} { parts: [ spacer, bar ], toggle }.
 */
export function testimonialsBar( ctx, meta ) {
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
		cardsSearch( ctx, meta )
	);
	const add = h(
		'button',
		{
			type: 'button',
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary mk-tm-panel-open',
			'data-mk-tm-id': '0',
		},
		h(
			'span',
			{ class: 'cp-ap-context-command-bar__label' },
			meta.add.label
		)
	);
	const made = shellBar( ctx, meta, lead, [
		toggle,
		moreMenu( meta.more, ctx.t( 'more' ) ),
		add,
	] );
	return { parts: made.parts, toggle };
}

/**
 * A later answer on the bar drawn already: the search follows the new page's filters, and Select shows once
 * there is something to pick.
 *
 * @param {Element} bar  The bar.
 * @param {Object}  meta The new answer's meta.
 */
export function updateTestimonialsBar( bar, meta ) {
	syncSearch( bar, meta.search.carry, meta.search.value );
	const toggle = bar.querySelector( '.cp-list-select-toggle' );
	if ( toggle ) {
		toggle.hidden = ! meta.has_items;
	}
}
