/**
 * The website content lists: what a screen of the family asks for and writes. Every operation goes to
 * the one resource `website-lists` (src/app/resources/website-lists.php) and names the route it serves.
 */

const RESOURCE = 'website-lists';

/**
 * The operations for a page: the list (with the address's own arguments), and the words the first time.
 *
 * @param {string}  route     The route.
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} The operations.
 */
export function listOps( route, params, withWords ) {
	const ops = [
		{
			id: 'list',
			resource: RESOURCE,
			op: 'list',
			args: Object.assign( {}, params, { route } ),
		},
	];
	if ( withWords ) {
		ops.push( {
			id: 'strings',
			resource: RESOURCE,
			op: 'strings',
			args: { route },
		} );
	}
	return ops;
}

/**
 * A write: one operation, with the request id of the user action it belongs to.
 *
 * @param {string} route     The route.
 * @param {string} op        The operation (restore, ...).
 * @param {Object} args      Its arguments (id, version, ...).
 * @param {string} requestId The action's request id.
 * @return {Object} The operation.
 */
export function writeOp( route, op, args, requestId ) {
	return {
		id: 'write',
		resource: RESOURCE,
		op,
		args: Object.assign( {}, args, { route, request_id: requestId } ),
	};
}

/**
 * The address a write leaves, as the PHP page's redirect leaves it: the list's flags cleared and the
 * answer's own set (meta.flag, meta.flags). '' when the answer names no flag.
 *
 * @param {string} href The address now.
 * @param {Object} meta The answer's meta.
 * @return {string} The new address, or ''.
 */
export function addressAfter( href, meta ) {
	if ( ! meta || ! meta.flag ) {
		return '';
	}
	const url = new URL( href );
	( meta.flags || [] ).forEach( ( name ) => url.searchParams.delete( name ) );
	url.searchParams.set( meta.flag, '1' );
	return url.href;
}

/**
 * The address's query as a screen's params (everything but page and route).
 *
 * @param {string} href An address.
 * @return {Object} Its params.
 */
export function paramsOf( href ) {
	const params = {};
	new URL( href ).searchParams.forEach( ( value, name ) => {
		if ( 'page' !== name && 'route' !== name ) {
			params[ name ] = value;
		}
	} );
	return params;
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
