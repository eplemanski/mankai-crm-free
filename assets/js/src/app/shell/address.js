/**
 * Reading CRM addresses: which route an address opens and with what query. Nothing here touches
 * the page, so it is tested in Node (tests/js/address.test.mjs).
 *
 * A CRM address is the base (…/wp-admin/admin.php?page=mankai) plus route=<route> and the
 * screen's own query: admin.php?page=mankai&route=activity&cp_act_kind=money. The Overview's route is
 * the empty one (the base with no route); its screen is named HOME_SCREEN, as PHP names it
 * (mankai_app_home_screen(), src/app/switch.php).
 */

/** The Overview's screen name: the screen an address without a route opens. */
export const HOME_SCREEN = '_dashboard';

/**
 * The route and query of an address, when it is a CRM page on this site.
 *
 * @param {string} href An address, absolute or relative to `from`.
 * @param {string} base The CRM's base address (mankaiApp.base).
 * @param {string} from The address it is relative to (the page's).
 * @return {{url: URL, route: string, params: Object}|null} null for anything else.
 */
export function readAddress( href, base, from ) {
	let url;
	let home;
	try {
		url = new URL( href, from );
		home = new URL( base, from );
	} catch {
		return null;
	}
	if ( url.origin !== home.origin || url.pathname !== home.pathname ) {
		return null;
	}
	if ( url.searchParams.get( 'page' ) !== home.searchParams.get( 'page' ) ) {
		return null;
	}
	const params = {};
	url.searchParams.forEach( ( value, name ) => {
		if ( 'page' !== name && 'route' !== name ) {
			params[ name ] = value;
		}
	} );
	return {
		url,
		route: url.searchParams.get( 'route' ) || HOME_SCREEN,
		params,
	};
}

/**
 * A route that carries a record's number (conversations/12) is its screen, with the number as the query key the screen
 * says it stands for (screens[route].pathParam): the same visit as conversations with conversation=12.
 *
 * @param {{url: URL, route: string, params: Object}} read    The address as read.
 * @param {Object}                                    screens mankaiApp.screens.
 * @return {{url: URL, route: string, params: Object}} The address, with the number moved into the query.
 */
function numberedRoute( read, screens ) {
	const found = /^([a-z0-9_-]+)\/(\d+)$/i.exec( read.route );
	const key =
		found && screens[ found[ 1 ] ] ? screens[ found[ 1 ] ].pathParam : '';
	if ( ! key ) {
		return read;
	}
	return {
		url: read.url,
		route: found[ 1 ],
		params: { ...read.params, [ key ]: found[ 2 ] },
	};
}

/**
 * A route that PHP only redirects to another (communications is the Messages list; the phone dock and the record pages
 * link to it) is that route's screen: the address the redirect would end at, so the visit is drawn in place and the
 * address bar shows the route PHP would have sent the person to. Its other query keys are carried as the redirect carries
 * them, and a key the target screen does not read is a page load as for any address (mayVisit()).
 *
 * @param {{url: URL, route: string, params: Object}} read    The address as read.
 * @param {Object}                                    aliases mankaiApp.aliases: route => the route it redirects to.
 * @param {Object}                                    screens mankaiApp.screens.
 * @return {{url: URL, route: string, params: Object}} The address at the route it redirects to.
 */
function aliasedRoute( read, aliases, screens ) {
	const to = Object.prototype.hasOwnProperty.call( aliases, read.route )
		? aliases[ read.route ]
		: '';
	if ( ! to || ! Object.prototype.hasOwnProperty.call( screens, to ) ) {
		return read;
	}
	const url = new URL( read.url.href );
	url.searchParams.set( 'route', to );
	return { url, route: to, params: read.params };
}

/**
 * The address a link would open in place, or null when it must be an ordinary page load: another
 * site or page, a route without a screen, a link to a spot on the same page.
 *
 * @param {string} href    The address.
 * @param {Object} config  { base, screens }.
 * @param {string} current The page's address now.
 * @return {{url: URL, route: string, params: Object}|null} The visit.
 */
export function inPlace( href, config, current ) {
	const screens = config.screens || {};
	const found = readAddress( href, config.base, current );
	const read = found
		? numberedRoute(
				aliasedRoute( found, config.aliases || {}, screens ),
				screens
			)
		: null;
	if (
		! read ||
		! read.route ||
		! Object.prototype.hasOwnProperty.call(
			config.screens || {},
			read.route
		)
	) {
		return null;
	}
	const now = new URL( current );
	// Only the #fragment differs: the browser scrolls, nothing is drawn.
	if (
		read.url.hash &&
		read.url.href.split( '#' )[ 0 ] === now.href.split( '#' )[ 0 ]
	) {
		return null;
	}
	return read;
}

/**
 * The address a GET form submits to: its action with the form's fields in place of the same
 * names, the action's other arguments kept (page, route), as a browser would build it.
 *
 * @param {string}       action  The form's action ('' for the page's own address).
 * @param {Array<Array>} fields  [ name, value ] pairs in the form's order.
 * @param {string}       current The page's address.
 * @return {string} The address.
 */
export function formAddress( action, fields, current ) {
	const url = new URL( action || current, current );
	url.hash = '';
	// A browser drops the action's query for a GET form; the CRM's forms carry page and route as
	// hidden fields, and when they do not, the action's own arguments stand.
	fields.forEach( ( [ name ] ) => url.searchParams.delete( name ) );
	fields.forEach( ( [ name, value ] ) =>
		url.searchParams.append( name, String( value ) )
	);
	return url.href;
}

/**
 * A value encoded as PHP's rawurlencode() writes it (the CRM's own addresses use it), so an
 * address built here is the same text as the one the PHP page prints.
 *
 * @param {string} value The value.
 * @return {string} The encoded value.
 */
export function rawEncode( value ) {
	return encodeURIComponent( String( value ) ).replace(
		/[!'()*]/g,
		( c ) => '%' + c.charCodeAt( 0 ).toString( 16 ).toUpperCase()
	);
}

/**
 * A CRM address for a route and a query, arguments in the order given, as the PHP page writes it.
 *
 * @param {string} base   mankaiApp.base (…/admin.php?page=mankai).
 * @param {string} route  The route.
 * @param {Array}  params [ name, value ] pairs; '', null, undefined and 0 are left out.
 * @return {string} The address.
 */
export function routeAddress( base, route, params = [] ) {
	let href =
		HOME_SCREEN === route ? base : base + '&route=' + rawEncode( route );
	params.forEach( ( [ name, value ] ) => {
		if (
			'' !== value &&
			null !== value &&
			undefined !== value &&
			0 !== value
		) {
			href += '&' + rawEncode( name ) + '=' + rawEncode( value );
		}
	} );
	return href;
}
