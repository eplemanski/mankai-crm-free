/**
 * A list hub bar's "New" item (KIT-CATALOG section 2, the action column): a primary command bar button with the plus
 * icon, a long label and a short one for narrow bars (the Coupons and Gift cards bars). What it opens is the screen's.
 *
 *   <button type="button" class="cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-projects-shell-header-new {extra}">
 *     <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
 *     <span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--long">{long}</span>
 *     <span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short" aria-hidden="true">{short}</span>
 *   </button>
 */
import { h } from '../shell/dom.js';

/**
 * The item.
 *
 * @param {Object} spec
 * @param {string} spec.extra The page's own class (cp-cpn-new-coupon).
 * @param {string} spec.long  The label ("New coupon").
 * @param {string} spec.short The narrow bar's label ("+ New").
 * @param {string} spec.href  Where it goes, for a bar whose New is a link (Workflows, the Emails bar's New email
 *                            template): drawn as an `a`, not a button.
 * @return {HTMLElement} The button, or the link.
 */
export function barNewItem( spec ) {
	const props = {
		class: [
			'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-projects-shell-header-new',
			spec.extra,
		],
	};
	return h(
		spec.href ? 'a' : 'button',
		spec.href
			? Object.assign( { href: spec.href }, props )
			: Object.assign( { type: 'button' }, props ),
		h( 'span', {
			class: 'dashicons dashicons-plus-alt2',
			'aria-hidden': 'true',
		} ),
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--long',
			},
			spec.long
		),
		h(
			'span',
			{
				class: 'cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short',
				'aria-hidden': 'true',
			},
			spec.short
		)
	);
}
