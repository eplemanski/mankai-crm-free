/**
 * What the family's managers share (archives and category pages, src/features/website/archives.php and
 * taxonomy-manage-sections.php): the full-bleed page wrapper, the close bar back to the list, the page
 * layout and records surface around the table, and the notice a redirect leaves.
 */
import { h } from '../../shell/dom.js';
import { closeBar } from '../../kit/close-bar.js';
import { pageFrame } from '../../kit/frame.js';
import { tableWrap } from '../../kit/table.js';
import { notice } from '../../kit/notice.js';

/** The classes after `wrap` of a manager page drawn under the shell's bar. */
const MANAGER =
	'cp-admin-wrap mk-theme-cpt-wrap mk-tax-manage {own} admin-page-layout cp-ap-list-page cp-ap-list-page--fullbleed mk-tax-manage--portal-shell mk-tax-manage--fullbleed';

/**
 * The page: `div.wrap …` with its screen-reader heading and description.
 *
 * @param {Object} ctx The screen's context.
 * @param {string} own The page's own classes (mk-archives mk-archives--{route}).
 * @return {HTMLElement} The page.
 */
export function managerPage( ctx, own ) {
	return pageFrame( ctx.root, {
		classes: MANAGER.replace( ' {own}', own ? ' ' + own : '' ),
		title: ctx.t( 'title' ),
		description: ctx.t( 'description' ),
	} );
}

/**
 * The close bar: Close back to the list, the title, and the page's own items on the right.
 *
 * @param {Object}    ctx   The screen's context.
 * @param {Object}    meta  The list's meta (close, and bar: { context, class } when the page registers its
 *                          bar with its own context and class).
 * @param {Element[]} right The right-hand items.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function managerBar( ctx, meta, right ) {
	const bar = meta.bar || { context: ctx.route, class: '' };
	const parts = closeBar( {
		context: bar.context,
		closeUrl: meta.close,
		closeLabel: ctx.t( 'close' ),
		title: ctx.t( 'title' ),
		right,
		replacesNav: true,
	} );
	if ( bar.class ) {
		parts[ 1 ].classList.add( bar.class );
	}
	return parts;
}

/**
 * The layout and records surface around a manager's table
 * (mankai_website_echo_portal_page_layout_open() and the full-bleed records table).
 *
 * @param {HTMLElement} table The table.
 * @param {...Element}  after What follows the table's surface inside the layout (an empty state).
 * @return {HTMLElement} The layout.
 */
export function managerLayout( table, ...after ) {
	return h(
		'div',
		{ class: 'mk-portal-page-layout mk-portal-page-layout--no-aside' },
		h(
			'div',
			{ class: 'mk-portal-page-layout__main' },
			h(
				'div',
				{ class: 'mk-tax-records-surface mk-tax-list-surface' },
				tableWrap( 'mk-tax-records-table-wrap', '', table )
			),
			after
		)
	);
}

/**
 * Shows the notice a redirect leaves, where a page load ends up with it (wp-admin's common.js moves
 * every notice after the first heading of `.wrap`).
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} page The page.
 * @param {Object|null} spec { tone, text } or null for none.
 * @param {Object}      kept { el }: the notice drawn before, replaced.
 */
export function showNotice( ctx, page, spec, kept ) {
	if ( kept.el ) {
		kept.el.remove();
		kept.el = null;
	}
	if ( ! spec ) {
		return;
	}
	kept.el = notice( ctx, {
		tone: spec.tone,
		text: spec.text,
		dismiss: ctx.t( 'kit_notice_dismiss' ),
		look: 'plain',
	} );
	// After the heading and any admin notice moved there, before the description.
	const description = page.querySelector( ':scope > p.screen-reader-text' );
	if ( description ) {
		description.before( kept.el );
	} else {
		page.append( kept.el );
	}
}
