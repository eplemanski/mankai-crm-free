/**
 * WordPress's admin notices on an app page (the shell's, not a screen's). On a page load, wp-admin's
 * common.js moves every `div.updated, div.error, div.notice` (not `.inline` or `.below-h2`) to after the
 * first `.wrap h1`. On an app route there is no heading yet when it runs, so the page frame
 * (kit/frame.js) asks this part to make that move when it draws a heading, and to keep the notices for
 * the next screen when a page goes. The notices a page load printed live here between screens.
 */
const NOTICES = 'div.updated, div.error, div.notice';
const kept = []; // The page load's notices while no screen shows them.
const adopted = new WeakSet();

/**
 * Moves the page load's admin notices after a heading, as common.js would have.
 *
 * @param {Element} heading The page's h1.
 */
export function adoptNotices( heading ) {
	const doc = heading.ownerDocument;
	const found = [ ...doc.querySelectorAll( NOTICES ) ].filter(
		( el ) =>
			! el.matches( '.inline, .below-h2' ) &&
			! el.closest( '.wrap' ) &&
			! adopted.has( el )
	);
	const all = kept.splice( 0 ).concat( found );
	all.forEach( ( el ) => adopted.add( el ) );
	heading.after( ...all );
}

/**
 * For a page with no `.wrap` heading (wp-admin's common.js then leaves the notices where WordPress printed them, at
 * the top of #wpbody-content before the shell): puts back there the notices an earlier screen held.
 *
 * @param {Document} doc The document.
 */
export function restoreNotices( doc ) {
	const shell = doc.querySelector(
		'#wpbody-content > .cp-admin-portal-shell'
	);
	const all = kept.splice( 0 );
	all.forEach( ( el ) => adopted.delete( el ) );
	if ( shell && all.length ) {
		shell.before( ...all );
	}
}

/**
 * Takes the page load's notices out of a page about to go, for the next screen's heading.
 *
 * @param {Element} page The page element.
 */
export function releaseNotices( page ) {
	[ ...page.querySelectorAll( NOTICES ) ]
		.filter( ( el ) => adopted.has( el ) )
		.forEach( ( el ) => {
			el.remove();
			kept.push( el );
		} );
}

/**
 * The links in WordPress's notices: those on the page and those kept between two screens (an in-place
 * visit changes the address while they wait for the next heading).
 *
 * @param {Document} doc The document.
 * @return {Element[]} The links.
 */
export function noticeLinks( doc ) {
	const held = kept.flatMap( ( el ) => [
		...el.querySelectorAll( 'a[href]' ),
	] );
	return [ ...doc.querySelectorAll( '.notice a[href]' ) ].concat( held );
}

/**
 * The frame's rule for every screen (CONTRACT.md section 4, "WordPress's notices"): once a screen is ready, the page
 * load's notices still waiting (at the top of the page, or kept from the screen before) go where wp-admin's common.js
 * puts them on a page load: after the page's `.wp-header-end`, else after its first `.wrap h1` or `.wrap h2`. A
 * screen that drew no such heading has them at the top of the content, where WordPress printed them and common.js
 * leaves them. A screen that placed them itself
 * already (adoptNotices()) has none waiting.
 *
 * @param {Element} mount The mount.
 */
export function placeNotices( mount ) {
	const end =
		mount.querySelector( '.wp-header-end' ) ||
		mount.querySelector( '.wrap h1, .wrap h2' );
	if ( end ) {
		adoptNotices( end );
	} else {
		restoreNotices( mount.ownerDocument );
	}
}
