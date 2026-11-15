/**
 * The frame around the mount on an in-place visit (CONTRACT section 5c, "The frame"): the parts outside
 * <main> that differ between two routes sharing a shell, redrawn from the target screen's `frame` as a
 * page load of that route prints them. The rules are the PHP side's mankai_app_frame_apply()
 * (src/app/frame.php), by the contract's selector table; everything else outside <main> is the same on
 * both routes and left alone. Modals are never redrawn: routes that keep other modals have other keys.
 *
 *   frame = { title, nav: { current, active, childActive, related, expanded, forced }, masthead:
 *             { label, aria, tabs } | null, noPageChrome, settingsLayout, dock, settings, rail, modals }
 *
 * Each fact is one small function in FRAME_PARTS ( doc, frame ) => void. A new fact PHP adds to the frame
 * is one more function in that list; the router only calls applyFrame().
 */
import { drawMasthead, drawRail } from './frame-parts.js';
import { noticeLinks } from './notices.js';

const LINKS =
	'#cp-admin-portal-sidebar a[data-cp-nav-key]:not(.cp-admin-portal-mobile-nav-link)';
const ON = 'cp-admin-portal-nav-link--active';

/**
 * Sets a class and aria-current="page" together.
 *
 * @param {Element} el      The element.
 * @param {string}  name    The class ('' for none).
 * @param {boolean} on      Whether it is on.
 * @param {boolean} current Whether aria-current goes with it.
 */
function mark( el, name, on, current ) {
	if ( name ) {
		el.classList.toggle( name, on );
	}
	if ( current && on ) {
		el.setAttribute( 'aria-current', 'page' );
	} else if ( current ) {
		el.removeAttribute( 'aria-current' );
	}
}

const each = ( doc, selector, run ) =>
	doc.querySelectorAll( selector ).forEach( run );
const listed = ( frame, list, key ) =>
	( ( frame.nav || {} )[ list ] || [] ).includes( key );

/**
 * Page title: the header's text.
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame.
 */
function pageTitle( doc, frame ) {
	each( doc, '.cp-admin-portal-header__page-title', ( el ) => {
		el.textContent = frame.title || '';
	} );
}

/**
 * Masthead: the view tabs and the header and shell classes that go with them.
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame.
 */
function masthead( doc, frame ) {
	drawMasthead( doc, frame.masthead || null );
}

/**
 * Shell classes: no page chrome, settings layout.
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame.
 */
function shellClasses( doc, frame ) {
	each( doc, '.cp-admin-portal-shell', ( shell ) => {
		shell.classList.toggle(
			'cp-admin-portal-shell--no-page-chrome',
			Boolean( frame.noPageChrome )
		);
		shell.classList.toggle(
			'cp-admin-portal-shell--settings-layout',
			Boolean( frame.settingsLayout )
		);
	} );
}

/**
 * Top nav: each keyed link's marks, and its row's parent item (the link's grandparent).
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame.
 */
function topNav( doc, frame ) {
	each( doc, LINKS, ( link ) => {
		const key = link.getAttribute( 'data-cp-nav-key' );
		link.classList.toggle( ON, listed( frame, 'active', key ) );
		link.classList.toggle(
			'cp-admin-portal-nav-link--related',
			listed( frame, 'related', key )
		);
		mark( link, '', listed( frame, 'current', key ), true );
		const item = link.parentElement && link.parentElement.parentElement;
		if ( item && 'LI' === item.tagName ) {
			item.classList.toggle(
				'cp-admin-portal-nav-item--child-active',
				listed( frame, 'childActive', key )
			);
		}
	} );
}

/**
 * Submenus: which are open, and which are held open.
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame.
 */
function submenus( doc, frame ) {
	each( doc, '[data-ap-subnav]', ( list ) => {
		list.hidden = ! listed(
			frame,
			'expanded',
			list.getAttribute( 'data-ap-subnav' )
		);
	} );
	each( doc, '[data-ap-subnav-toggle]', ( button ) => {
		const key = button.getAttribute( 'data-ap-subnav-toggle' );
		button.setAttribute(
			'aria-expanded',
			listed( frame, 'expanded', key ) ? 'true' : 'false'
		);
		if ( listed( frame, 'forced', key ) ) {
			button.setAttribute( 'data-ap-forced', '1' );
		} else {
			button.removeAttribute( 'data-ap-forced' );
		}
	} );
}

/**
 * Dock and the phone list in the sidebar: the current item, by key.
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame.
 */
function dock( doc, frame ) {
	const key = frame.dock || '';
	each( doc, 'a.cp-admin-portal-dock__item[data-cp-nav-key]', ( el ) =>
		mark(
			el,
			'is-active',
			el.getAttribute( 'data-cp-nav-key' ) === key,
			true
		)
	);
	each( doc, 'a.cp-admin-portal-mobile-nav-link[data-cp-nav-key]', ( el ) =>
		mark( el, ON, el.getAttribute( 'data-cp-nav-key' ) === key, true )
	);
}

/**
 * The Settings tool: current or not.
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame.
 */
function settingsTool( doc, frame ) {
	each( doc, 'a.cp-admin-portal-sidebar__dock-tool--settings', ( el ) =>
		mark(
			el,
			'cp-admin-portal-sidebar__dock-tool--active',
			Boolean( frame.settings ),
			true
		)
	);
}

/** The frame's facts, in the order mankai_app_frame_apply() draws them. */
export const FRAME_PARTS = [
	pageTitle,
	masthead,
	shellClasses,
	topNav,
	submenus,
	dock,
	settingsTool,
	drawRail,
];

/**
 * Draws a screen's frame for an in-place visit.
 *
 * @param {Document}    doc   The document.
 * @param {Object|null} frame The target screen's frame (null: nothing to draw).
 * @param {Function[]}  parts The facts to draw (default FRAME_PARTS).
 * @return {boolean} Whether a frame was drawn (false: the caller marks the top bar by route).
 */
export function applyFrame( doc, frame, parts = FRAME_PARTS ) {
	if ( ! frame ) {
		return false;
	}
	parts.forEach( ( part ) => part( doc, frame ) );
	return true;
}

/** What mankai_admin_portal_account_panel_return_url() takes off the address. */
const NOT_RETURNED = [
	'cp_account',
	'cp_mobile_account_saved',
	'cp_mobile_avatar_saved',
	'cp_mobile_avatar_removed',
	'cp_mobile_avatar_error',
];

/**
 * The account panel's return field: the address a save in the panel comes back to, as
 * mankai_admin_portal_account_panel_return_url() makes it (the address without the panel's own
 * arguments, then cp_account=1 last so the panel opens again; the Overview for an account-settings
 * address).
 *
 * @param {Document} doc  The document.
 * @param {string}   href The address.
 * @param {string}   home The Overview's address (mankaiApp.base).
 */
export function setReturnAddress( doc, href, home ) {
	let url = new URL( href, doc.location.href );
	url.hash = '';
	NOT_RETURNED.forEach( ( key ) => url.searchParams.delete( key ) );
	if ( home && url.href.includes( '/account-settings' ) ) {
		url = new URL( home, doc.location.href );
	}
	url.searchParams.append( 'cp_account', '1' );
	each( doc, 'input[name="cp_mkportal_return_url"]', ( input ) => {
		input.value = url.href;
		input.setAttribute( 'value', url.href );
	} );
}

/**
 * What outside the mount was built from the address follows it when it changes without a page load:
 * links WordPress built with add_query_arg() on the request (a notice's Dismiss) get the new address's
 * query with their own additions kept, and the account panel's return field names the new address.
 *
 * @param {Document} doc  The document.
 * @param {string}   from The address the page showed until now.
 * @param {string}   to   The new address.
 * @param {string}   home The Overview's address (mankaiApp.base).
 */
export function carryAddress( doc, from, to, home ) {
	const old = new URL( from, doc.location.href );
	const next = new URL( to, doc.location.href );
	if ( old.href === next.href ) {
		return;
	}
	noticeLinks( doc ).forEach( ( link ) => {
		const url = new URL( link.getAttribute( 'href' ), doc.location.href );
		const own = [ ...url.searchParams ].filter(
			( [ key, value ] ) => old.searchParams.get( key ) !== value
		);
		const built =
			url.origin === old.origin &&
			url.pathname === old.pathname &&
			[ ...old.searchParams ].every(
				( [ key, value ] ) => url.searchParams.get( key ) === value
			);
		if ( ! built || ! own.length ) {
			return;
		}
		const out = new URL( next.href );
		out.hash = url.hash;
		own.forEach( ( [ key, value ] ) => out.searchParams.set( key, value ) );
		link.setAttribute( 'href', out.pathname + out.search + out.hash );
	} );
	setReturnAddress( doc, to, home );
}
