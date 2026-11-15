/**
 * System health: what the screen asks for. The list's arguments are the page's own address arguments
 * (cp_cache after Force refresh, cp_job_retry and cp_job_id after a job's Retry), which only decide the
 * notices; the checks are run on the server (src/app/resources/system-health.php), and the browser
 * decides no status.
 */

const RESOURCE = 'system-health';

/** The address arguments the list reads. */
const ARGS = [ 'cp_cache', 'cp_job_retry', 'cp_job_id' ];

/**
 * The operations for a view: the list, and the words the first time.
 *
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} The operations.
 */
export function listOps( params, withWords ) {
	const args = {};
	ARGS.forEach( ( name ) => {
		if ( undefined !== params[ name ] && '' !== params[ name ] ) {
			args[ name ] = params[ name ];
		}
	} );
	const ops = [ { id: 'list', resource: RESOURCE, op: 'list', args } ];
	if ( withWords ) {
		ops.push( { id: 'strings', resource: RESOURCE, op: 'strings' } );
	}
	return ops;
}

/**
 * A connection test: one operation, with the request id of the press it belongs to.
 *
 * @param {string} which     stripe, paypal or smtp.
 * @param {string} requestId The press's request id.
 * @return {Object} The operation.
 */
export function testOp( which, requestId ) {
	return {
		id: 'test',
		resource: RESOURCE,
		op: 'test',
		args: { which, request_id: requestId },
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
