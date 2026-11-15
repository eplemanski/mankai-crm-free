/**
 * Expenses: what the screen asks for. Every read and write goes through the resource
 * `expenses` (src/app/resources/expenses.php and the files it reads), which reads and saves
 * through the PHP page's own functions. The list's arguments are the page's own address arguments; every
 * address the list links to is made by PHP.
 */

export const RESOURCE = 'expenses';

/**
 * The operations for a view: the list, and the dialog's data and the words the first time. A view asked from the list itself
 * says so (from_list), so a bare one is the plain list, not the remembered view (src/app/list-memory.php).
 *
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @param {boolean} fromList  Asked from the list itself.
 * @return {Object[]} The operations.
 */
export function viewOps( params, withWords, fromList ) {
	const args = Object.assign( {}, params );
	delete args.mankai_app;
	if ( fromList ) {
		args.from_list = true;
	}
	const ops = [ { id: 'list', resource: RESOURCE, op: 'list', args } ];
	if ( withWords ) {
		// The Add and Edit dialog's data comes once, with the words (the page prints both with the list).
		ops.push(
			{
				id: 'editor',
				resource: RESOURCE,
				op: 'editor',
				args: {
					cp_ex_edit: params.cp_ex_edit || '',
					cp_ex_account: Number( params.cp_ex_account || 0 ),
					cp_ex_client: params.cp_ex_client || '',
				},
			},
			{ id: 'strings', resource: RESOURCE, op: 'strings' }
		);
	}
	return ops;
}

/**
 * One read operation.
 *
 * @param {string} op   get or form.
 * @param {Object} args Its arguments.
 * @return {Object[]} The operations.
 */
export function readOp( op, args ) {
	return [ { id: op, resource: RESOURCE, op, args } ];
}

/**
 * A write: one operation, with the request id of the person's action (kept across a manual retry of the
 * same action, shell/wire.js ActionIds).
 *
 * @param {string} op        save or delete.
 * @param {Object} args      Its arguments.
 * @param {string} requestId The action's request id.
 * @return {Object} The operation.
 */
export function writeOp( op, args, requestId ) {
	return {
		id: 'write',
		resource: RESOURCE,
		op,
		args: Object.assign( {}, args, { request_id: requestId } ),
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
 * Whether an address asks for no view of its own (nothing but the route).
 *
 * @param {Object} params The address's query.
 * @return {boolean} True when it is bare.
 */
export function isBare( params ) {
	return ! Object.keys( params ).some(
		( key ) => 'mankai_app' !== key && '' !== String( params[ key ] )
	);
}
