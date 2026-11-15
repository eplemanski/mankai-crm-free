/**
 * The page frame of a hub list that prints its heading inside `div.crm-page-head` (the Forms hub, the Documents
 * list; KIT-CATALOG section 1). pageFrame() is the plain form, a bare screen-reader heading; this is the page head
 * those pages print under the shell's bar:
 *
 *   <div class="wrap {classes}">
 *     <div class="crm-page-head {head}">[<div class="cp-ap-list-title-line"><div class="cp-ap-list-title-stack">]
 *       <h1 class="crm-page-head__title screen-reader-text">{title}</h1>
 *       <p class="crm-page-head__subtitle screen-reader-text">{subtitle}</p>
 *     [</div></div>]</div>
 *   </div>
 *
 * Release it with releaseFrame() (kit/frame.js) when the screen stops.
 */
import { h } from '../shell/dom.js';
import { contentWrap } from './frame.js';
import { adoptNotices } from '../shell/notices.js';

/**
 * Draws the page into the mount's content wrapper and answers it.
 *
 * @param {Element} root          The mount.
 * @param {Object}  page
 * @param {string}  page.classes  The page's classes after `wrap`.
 * @param {string}  page.head     The page head's classes after `crm-page-head`.
 * @param {boolean} page.nest     The title sits in the list's title line and stack (the Documents list).
 * @param {string}  page.title    The heading.
 * @param {string}  page.subtitle The line under it.
 * @return {HTMLElement} The page element; append the screen's parts to it.
 */
export function listPage( root, page ) {
	const heading = h(
		'h1',
		{ class: 'crm-page-head__title screen-reader-text' },
		page.title
	);
	const lines = [
		heading,
		h(
			'p',
			{ class: 'crm-page-head__subtitle screen-reader-text' },
			page.subtitle
		),
	];
	const el = h(
		'div',
		{ class: 'wrap ' + page.classes },
		h(
			'div',
			{ class: 'crm-page-head ' + page.head },
			page.nest
				? h(
						'div',
						{ class: 'cp-ap-list-title-line' },
						h( 'div', { class: 'cp-ap-list-title-stack' }, lines )
					)
				: lines
		)
	);
	contentWrap( root ).append( el );
	adoptNotices( heading );
	return el;
}
