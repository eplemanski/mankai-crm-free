/**
 * The frame of a list page whose heading sits in a page head (KIT-CATALOG section 1, the Coupons and Gift cards
 * lists, renderer.php in src/features/coupons/ and gift-cards/): PHP prints `<div class="cp-admin-wrap">` inside the
 * mount (CONTRACT section 1); the page goes inside it, after the shell's banners.
 *
 *   <div class="wrap {classes}">
 *     <div class="crm-page-head cp-ap-list-page-head {head}"><div class="cp-ap-list-title-line">
 *       <div class="cp-ap-list-title-stack"><h1 class="crm-page-head__title screen-reader-text">{title}</h1></div>
 *     </div></div>
 *     …
 *   </div>
 *
 * WordPress's admin notices go after the heading, where common.js puts them on a page load (shell/notices.js);
 * a page that goes gives them back with releaseFrame() (kit/frame.js).
 */
import { h } from '../shell/dom.js';
import { adoptNotices } from '../shell/notices.js';
import { contentWrap } from './frame.js';

/**
 * Draws the page into the mount's content wrapper and answers it.
 *
 * @param {Element} root           The mount.
 * @param {Object}  frame
 * @param {string}  frame.classes  The page's own classes after `wrap`.
 * @param {string}  frame.head     The page head's own classes.
 * @param {string}  frame.title    The heading (read by screen readers only).
 * @param {string}  frame.subtitle Optional line under it (read by screen readers only).
 * @return {HTMLElement} The page element (`div.wrap …`); append the screen's parts to it.
 */
export function listFrame( root, frame ) {
	const heading = h(
		'h1',
		{ class: 'crm-page-head__title screen-reader-text' },
		frame.title
	);
	const page = h(
		'div',
		{ class: 'wrap ' + frame.classes },
		h(
			'div',
			{ class: 'crm-page-head cp-ap-list-page-head ' + frame.head },
			h(
				'div',
				{ class: 'cp-ap-list-title-line' },
				h(
					'div',
					{ class: 'cp-ap-list-title-stack' },
					heading,
					frame.subtitle
						? h(
								'p',
								{
									class: 'crm-page-head__subtitle screen-reader-text',
								},
								frame.subtitle
							)
						: null
				)
			)
		)
	);
	contentWrap( root ).append( page );
	adoptNotices( heading );
	return page;
}
