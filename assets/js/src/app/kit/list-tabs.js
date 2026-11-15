/**
 * List tabs with counts (KIT-CATALOG section 12; src/shell/list-tabs.php,
 * mankai_admin_portal_list_tabs_html() and mankai_admin_portal_list_tabs_item_attrs()). The kit owns the
 * switching (list-tabs.js is not on the reuse list): a tab shows the target's items whose `data-cp-tab`
 * matches, the "nothing here" line when none is left, marks itself, and tells the screen, which writes
 * the address (the router's, not history.replaceState behind its back). A modified click, or a tab with
 * no target, follows its link.
 */
import { h } from '../shell/dom.js';

/**
 * The tabs.
 *
 * @param {Object} tabs   key => { label, tone } in order (All is added first unless args.all is false).
 * @param {Object} counts key => count, or { text } when PHP has formatted it; '' is All's (else the sum).
 * @param {Object} args   { param, active, base_url, urls: key => href (PHP's; else built from base_url),
 *                        target, empty, label, all, all_label, ctx, onSelect( key ) }.
 * @return {HTMLElement} `nav.cp-list-tabs`.
 */
export function listTabs( tabs, counts, args ) {
	const all =
		false === args.all ? {} : { '': { label: args.all_label, tone: '' } };
	const raw = ( key ) => {
		const c = counts[ key ];
		return Number( c && 'object' === typeof c ? c.raw : c ) || 0;
	};
	const text = ( key ) => {
		const c = counts[ key ];
		if ( c && 'object' === typeof c ) {
			return c.text;
		}
		return String(
			undefined === c && '' === key
				? Object.keys( tabs ).reduce( ( n, k ) => n + raw( k ), 0 )
				: raw( key )
		);
	};
	const url = ( key ) => {
		if ( args.urls && undefined !== args.urls[ key ] ) {
			return args.urls[ key ];
		}
		const u = new URL( args.base_url, 'http://x.invalid' );
		if ( key ) {
			u.searchParams.set( args.param, key );
		} else {
			u.searchParams.delete( args.param );
		}
		return u.href.replace( 'http://x.invalid', '' );
	};
	const items = Object.entries( Object.assign( {}, all, tabs ) )
		.filter(
			( [ key ] ) => '' === key || raw( key ) > 0 || key === args.active
		)
		.map( ( [ key, tab ] ) => {
			const on = key === ( args.active || '' );
			return h(
				'li',
				null,
				h(
					'a',
					{
						class: { 'cp-list-tabs__tab': true, 'is-active': on },
						href: url( key ),
						'data-tab': key,
						'aria-current': on ? 'page' : null,
					},
					h( 'span', { class: 'cp-list-tabs__label' }, tab.label ),
					h(
						'span',
						{
							class: [
								'cp-list-tabs__count',
								tab.tone
									? 'cp-admin-status cp-admin-status--' +
										tab.tone
									: '',
							],
						},
						text( key )
					)
				)
			);
		} );
	const nav = h(
		'nav',
		{
			class: 'cp-list-tabs',
			'data-cp-list-tabs': '',
			'data-param': args.param,
			'data-target': args.target || '',
			'data-empty': args.empty || '',
			'aria-label': args.label || '',
		},
		h( 'ul', { class: 'cp-list-tabs__list' }, items )
	);
	if ( args.ctx ) {
		args.ctx.on( nav, 'click', ( event ) => choose( nav, event, args ) );
	}
	return nav;
}

/**
 * A plain click on a tab: switch in place (list-tabs.js, select()).
 *
 * @param {HTMLElement} nav   The tabs.
 * @param {MouseEvent}  event The click.
 * @param {Object}      args  The tabs' args (onSelect).
 */
function choose( nav, event, args ) {
	const tab = event.target.closest
		? event.target.closest( '.cp-list-tabs__tab' )
		: null;
	const doc = nav.ownerDocument;
	const target = doc.getElementById(
		nav.getAttribute( 'data-target' ) || ''
	);
	if (
		! tab ||
		! target ||
		0 !== event.button ||
		event.metaKey ||
		event.ctrlKey ||
		event.shiftKey ||
		event.altKey
	) {
		return;
	}
	event.preventDefault();
	const key = tab.getAttribute( 'data-tab' ) || '';
	let shown = 0;
	target.querySelectorAll( '[data-cp-tab]' ).forEach( ( item ) => {
		const on = '' === key || item.getAttribute( 'data-cp-tab' ) === key;
		item.hidden = ! on;
		shown += on ? 1 : 0;
	} );
	const empty = doc.getElementById( nav.getAttribute( 'data-empty' ) || '' );
	if ( empty ) {
		empty.hidden = shown > 0;
	}
	nav.querySelectorAll( '.cp-list-tabs__tab' ).forEach( ( other ) => {
		other.classList.toggle( 'is-active', other === tab );
		other.toggleAttribute( 'aria-current', other === tab );
		if ( other === tab ) {
			other.setAttribute( 'aria-current', 'page' );
		}
	} );
	target.dispatchEvent(
		new CustomEvent( 'cp:list-tabs-change', {
			bubbles: true,
			detail: { tab: key },
		} )
	);
	if ( args.onSelect ) {
		args.onSelect( key );
	}
}

/**
 * An item's attributes under the tabs (mankai_admin_portal_list_tabs_item_attrs()): its tab, and hidden
 * when another tab is chosen.
 *
 * @param {string} key    The item's tab.
 * @param {string} active The chosen tab ('' for All).
 * @return {Object} Attributes for h().
 */
export function listTabsItemAttrs( key, active ) {
	return {
		'data-cp-tab': key,
		hidden: ! ( '' === active || key === active ),
	};
}
