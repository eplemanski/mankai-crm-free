/**
 * Quick responses: what the screen asks for, and the address its links go to. The list's arguments are the
 * page's own address arguments (cp_qe_search, cp_qe_page), read by the resource as the PHP page reads its
 * address (src/app/resources/quick-emails.php). Every write goes through the same resource, which calls the
 * functions the PHP page's save and delete handlers call, and answers the list for the view it was made from.
 */
import { routeAddress } from '../../shell/address.js';

const RESOURCE = 'quick-emails';

/** The address arguments a view is made of. */
export const ARGS = { search: 'cp_qe_search', paged: 'cp_qe_page' };

/**
 * The view's arguments out of an address's query (the renderer switch is not one).
 *
 * @param {Object} params The address's query.
 * @return {Object} cp_qe_search and cp_qe_page, as far as the address has them.
 */
export function viewArgs( params ) {
	const args = {};
	Object.values( ARGS ).forEach( ( name ) => {
		if ( undefined !== params[ name ] && '' !== params[ name ] ) {
			args[ name ] = params[ name ];
		}
	} );
	return args;
}

/**
 * The operations for a view: the list, and the words the first time.
 *
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} The operations.
 */
export function listOps( params, withWords ) {
	const ops = [
		{
			id: 'list',
			resource: RESOURCE,
			op: 'list',
			args: viewArgs( params ),
		},
	];
	if ( withWords ) {
		ops.push( { id: 'strings', resource: RESOURCE, op: 'strings' } );
	}
	return ops;
}

/**
 * A write: one operation, with the request id of the user action it belongs to (kept across a manual
 * retry of the same action, shell/api.js ActionIds), made from the view it is made on.
 *
 * @param {string} op        save or delete.
 * @param {Object} args      Its arguments (id, version, title, body).
 * @param {Object} params    The address's query: the view the answer is for.
 * @param {string} requestId The action's request id.
 * @return {Object} The operation.
 */
export function writeOp( op, args, params, requestId ) {
	return {
		id: 'write',
		resource: RESOURCE,
		op,
		args: Object.assign( {}, viewArgs( params ), args, {
			request_id: requestId,
		} ),
	};
}

/**
 * A key for what a part shows: drawn again only when it changes.
 *
 * @param {*} value What it is drawn from.
 * @return {string} The key.
 */
export function keyOf( value ) {
	return JSON.stringify( undefined === value ? null : value );
}

/**
 * The list without its search (Clear search).
 *
 * @param {string} base mankaiApp.base.
 * @return {string} The address.
 */
export function listAddress( base ) {
	return routeAddress( base, 'quick-emails' );
}
