/**
 * The workspace's state and its address, as cp-workspace.js reads and writes them (hydrateFromLocation(),
 * buildUrl()): the view, a status or attention filter, the search, and the open record. Nothing here
 * touches the page, so it is tested in Node (tests/js/workspace-address.test.mjs).
 */

/** The address keys a workspace list reads, besides its record key. */
export const FILTER_KEYS = {
	view: 'cp_view',
	status: 'cp_filter_status',
	attention: 'cp_filter_action',
	search: 'cp_search',
};

/**
 * The state an address gives: a record named by the entity's key, and with no filter at all the default
 * view; any filter without a view is "all".
 *
 * @param {Object} params The address's query.
 * @param {Object} spec   { idParam, defaultView }.
 * @return {Object} { id, mode, view, status, attention, search }.
 */
export function stateOf( params, spec ) {
	const id = parseInt( params[ spec.idParam ] || '0', 10 ) || 0;
	const next = {
		id,
		mode: id ? 'view' : '',
		view: params.cp_view || '',
		status: params.cp_filter_status || '',
		attention: params.cp_filter_action || '',
		search: params.cp_search || '',
	};
	if ( ! next.view && ! next.status && ! next.attention && ! next.search ) {
		next.view = spec.defaultView;
	}
	if ( ! next.view ) {
		next.view = 'all';
	}
	return next;
}

/**
 * Whether two states show the same rows (the record aside).
 *
 * @param {Object} a A state.
 * @param {Object} b Another.
 * @return {boolean} True when the filters are the same.
 */
export function sameFilters( a, b ) {
	return Object.keys( FILTER_KEYS ).every( ( key ) => a[ key ] === b[ key ] );
}

/**
 * The address of a state: the list's own address with the view (unless it is the default), the filters,
 * the search and the record, in cp-workspace.js's order. The renderer switch (mankai_app) the page was
 * opened with stays, so the address keeps opening this screen.
 *
 * @param {Object} state The state.
 * @param {Object} spec  { base, route, idParam, defaultView }.
 * @param {string} here  The page's address now.
 * @return {string} The address.
 */
export function addressOf( state, spec, here ) {
	const url = new URL( spec.base, here );
	url.searchParams.set( 'route', spec.route );
	if ( state.view && state.view !== spec.defaultView ) {
		url.searchParams.set( FILTER_KEYS.view, state.view );
	}
	[ 'status', 'attention', 'search' ].forEach( ( key ) => {
		if ( state[ key ] ) {
			url.searchParams.set( FILTER_KEYS[ key ], state[ key ] );
		}
	} );
	if ( state.id ) {
		url.searchParams.set( spec.idParam, String( state.id ) );
	}
	return carrySwitch( url.href, here );
}

/**
 * An address with the page's renderer switch (mankai_app) carried over, when the page has one.
 *
 * @param {string} href An address.
 * @param {string} here The page's address now.
 * @return {string} The address.
 */
export function carrySwitch( href, here ) {
	const from = new URL( here ).searchParams.get( 'mankai_app' );
	const url = new URL( href, here );
	if ( null !== from && ! url.searchParams.has( 'mankai_app' ) ) {
		url.searchParams.set( 'mankai_app', from );
	}
	return url.href;
}

/**
 * The arguments of a `list` or `pane` operation for a state.
 *
 * @param {Object} state   The state.
 * @param {string} idParam The record key.
 * @param {Object} more    More arguments (offset, last_group, from_list).
 * @return {Object} The arguments.
 */
export function argsOf( state, idParam, more = {} ) {
	const args = {};
	Object.keys( FILTER_KEYS ).forEach( ( key ) => {
		args[ FILTER_KEYS[ key ] ] = state[ key ] || '';
	} );
	if ( state.id ) {
		args[ idParam ] = state.id;
	}
	return Object.assign( args, more );
}
