/**
 * Clients: what the screen asks the resource `clients` for (src/app/resources/clients.php), and the
 * small rules it shares between its parts. Every address the list links to comes from PHP in the answer.
 */

/** The address keys that open a pane, as the PHP pane script sets and clears them (cp-clients-hub.js). */
export const PANE_KEYS = [
	'cp_user_id',
	'cp_view_lead',
	'cp_edit_user',
	'cp_open_add_client',
];

/**
 * The operations for a view: the list; the drawer named by the address and the words, the first time.
 * A view asked from the list itself (a filter, a page, Clear filters) says so (from_list): a bare one is
 * then the plain list, not the remembered view (src/app/list-memory.php), as on the PHP page.
 *
 * @param {Object}  params   The address's query.
 * @param {boolean} first    The screen's first view: ask for the drawer and the words too.
 * @param {boolean} fromList Asked from the list itself.
 * @return {Object[]} The operations.
 */
export function viewOps( params, first, fromList ) {
	const args = Object.assign( {}, params );
	delete args.mankai_app;
	if ( fromList ) {
		args.from_list = true;
	}
	const ops = [ { id: 'list', resource: 'clients', op: 'list', args } ];
	if ( first ) {
		const open = {};
		PANE_KEYS.forEach( ( key ) => {
			if ( undefined !== params[ key ] ) {
				open[ key ] = params[ key ];
			}
		} );
		ops.push(
			{ id: 'open', resource: 'clients', op: 'open', args: open },
			{ id: 'strings', resource: 'clients', op: 'strings' }
		);
	}
	return ops;
}

/**
 * One operation of the resource.
 *
 * @param {string} op   The operation.
 * @param {Object} args Its arguments.
 * @return {Object} The operation.
 */
export function clientsOp( op, args ) {
	return { id: op, resource: 'clients', op, args };
}

/**
 * A key for what a part of the screen shows: the part is drawn again only when its key changes.
 *
 * @param {*} value What the part is drawn from.
 * @return {string} The key.
 */
export function keyOf( value ) {
	return JSON.stringify( undefined === value ? null : value );
}

/**
 * Whether an address asks for no view of its own (nothing but the route and the pane keys).
 *
 * @param {Object} params The address's query.
 * @return {boolean} True when it is bare.
 */
export function isBare( params ) {
	return ! Object.keys( params ).some(
		( key ) =>
			'mankai_app' !== key &&
			! PANE_KEYS.includes( key ) &&
			'' !== String( params[ key ] )
	);
}

/**
 * The address now with the pane keys set as the PHP pane script sets them (setUrl()): the person whose
 * drawer is open, and New client when it is open.
 *
 * @param {string}  href The address now.
 * @param {string}  kind user, lead or ''.
 * @param {number}  id   The person, or 0.
 * @param {boolean} add  New client is open.
 * @return {string} The address.
 */
export function paneAddress( href, kind, id, add = false ) {
	const url = new URL( href );
	PANE_KEYS.forEach( ( key ) => url.searchParams.delete( key ) );
	if ( 'user' === kind && id ) {
		url.searchParams.set( 'cp_user_id', String( id ) );
	}
	if ( 'lead' === kind && id ) {
		url.searchParams.set( 'cp_view_lead', String( id ) );
	}
	if ( add ) {
		url.searchParams.set( 'cp_open_add_client', '1' );
	}
	return url.href;
}
