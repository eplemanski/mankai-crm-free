/**
 * The page frame (KIT-CATALOG section 1). PHP prints `<div class="cp-admin-wrap">` inside the mount
 * (`main#cp-admin-main`), holding the shell's banners and a noscript link (CONTRACT section 1); the
 * screen's page goes inside it, after them, and nothing PHP printed is removed.
 *
 *   <div class="wrap {classes}"><h1 class="screen-reader-text">{title}</h1>[<p class="screen-reader-text">{description}</p>]…</div>
 *
 * WordPress's admin notices are the shell's (shell/notices.js): the frame tells it when a heading is
 * drawn and when a page goes, and draws nothing else.
 */
import { h } from '../shell/dom.js';
import { adoptNotices, releaseNotices } from '../shell/notices.js';

/**
 * The `.cp-admin-wrap` PHP printed in the mount (made when it is missing, as in a test page).
 *
 * @param {Element} root The mount.
 * @return {Element} The wrapper.
 */
export function contentWrap( root ) {
	let wrap = [ ...root.children ].find( ( el ) =>
		el.classList.contains( 'cp-admin-wrap' )
	);
	if ( ! wrap ) {
		wrap = h( 'div', { class: 'cp-admin-wrap' } );
		root.append( wrap );
	}
	return wrap;
}

/**
 * Draws a screen's page into the mount's content wrapper and answers it.
 *
 * @param {Element} root  The mount.
 * @param {Object}  frame { classes: the page's own classes after `wrap`, title, description? }. A page with no
 *                        `title` has no heading (system health: its page prints none, so WordPress's notices stay where
 *                        they were printed).
 * @return {HTMLElement} The page element (`div.wrap …`); append the screen's parts to it.
 */
export function pageFrame( root, frame ) {
	const heading = frame.title
		? h( 'h1', { class: 'screen-reader-text' }, frame.title )
		: null;
	const page = h(
		'div',
		{ class: 'wrap ' + frame.classes },
		heading,
		frame.description
			? h( 'p', { class: 'screen-reader-text' }, frame.description )
			: null
	);
	contentWrap( root ).append( page );
	if ( heading ) {
		adoptNotices( heading );
	}
	return page;
}

/**
 * Takes the page load's notices out of a page about to go, for the next screen's frame.
 *
 * @param {Element} page The page element pageFrame() made.
 */
export function releaseFrame( page ) {
	releaseNotices( page );
}
