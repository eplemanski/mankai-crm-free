/**
 * The wire shape of the one door (CONTRACT.md section 2), for shell/api.js: what an operation sends,
 * what an answer means, and which operations write.
 *
 * Which operations write is the server's to say: PHP prints them in mankaiApp.writes (resource =>
 * [ op ]), from the resource map's write flags. The browser keeps no list of its own.
 */

/**
 * A failure in the shape every answer has.
 *
 * @param {string} code    Error code.
 * @param {string} message Display text.
 * @param {Object} extra   More fields (fields: per-field messages, current: the record as it is now).
 * @return {Object} { ok: false, error }.
 */
export function failure( code, message, extra ) {
	return {
		ok: false,
		error: Object.assign( { code, message: message || '' }, extra || {} ),
	};
}

/**
 * An abort, as fetch reports one.
 *
 * @return {Error} An AbortError.
 */
export function aborted() {
	const error = new Error( 'Aborted' );
	error.name = 'AbortError';
	return error;
}

/**
 * A random id for a user action.
 *
 * @return {string} The id.
 */
export function requestId() {
	const bytes = new Uint8Array( 16 );
	globalThis.crypto.getRandomValues( bytes );
	return [ ...bytes ]
		.map( ( b ) => b.toString( 16 ).padStart( 2, '0' ) )
		.join( '' );
}

/**
 * Reads an answer body: JSON, or null when the server sent something else (a PHP fatal's HTML,
 * WordPress's bare -1, a firewall's page).
 *
 * @param {Response} response The answer.
 * @return {Promise<Object|null>} The body.
 */
export async function readBody( response ) {
	try {
		return JSON.parse( await response.text() );
	} catch {
		return null;
	}
}

/**
 * What a request's answer means, before its operations are read.
 *
 * @param {Response}    response The answer.
 * @param {Object|null} body     Its JSON.
 * @return {string} ok, signed_out, stale_build, bad_nonce, blocked (not JSON, with a status a firewall answers),
 *                  retry (a busy gateway) or server.
 */
export function classify( response, body ) {
	const code = body && body.error ? body.error.code : '';
	if ( 401 === response.status || 'signed_out' === code ) {
		return 'signed_out';
	}
	if ( 'stale_build' === code ) {
		return 'stale_build';
	}
	if ( 'bad_nonce' === code || -1 === body ) {
		return 'bad_nonce';
	}
	if ( ! body && [ 403, 406, 501 ].includes( response.status ) ) {
		return 'blocked';
	}
	if ( [ 502, 503, 504 ].includes( response.status ) ) {
		return 'retry';
	}
	return body && 'object' === typeof body ? 'ok' : 'server';
}

/**
 * The write names the server printed (mankaiApp.writes: resource => [ op ], from the resource map's
 * write flags), as a set of "resource.op". A list of "resource.op" names is read too.
 *
 * @param {Object|string[]|undefined} printed The server's list.
 * @return {Set<string>} The set.
 */
export function writesFrom( printed ) {
	if ( Array.isArray( printed ) ) {
		return new Set( printed.map( String ) );
	}
	const out = new Set();
	if ( printed && 'object' === typeof printed ) {
		Object.keys( printed ).forEach( ( resource ) =>
			( Array.isArray( printed[ resource ] )
				? printed[ resource ]
				: []
			).forEach( ( op ) => out.add( resource + '.' + op ) )
		);
	}
	return out;
}

/**
 * Whether an operation writes.
 *
 * @param {Set<string>} writes From writesFrom().
 * @param {Object}      op     { resource, op }.
 * @return {boolean} True when it does.
 */
export function isWrite( writes, op ) {
	return writes.has( op.resource + '.' + op.op );
}

/**
 * Whether a list of operations holds at most one write, and that one first.
 *
 * @param {Array}       list   The operations.
 * @param {Set<string>} writes From writesFrom().
 * @return {boolean} True when it does.
 */
export function writeFirst( list, writes ) {
	const found = list.filter( ( op ) => isWrite( writes, op ) );
	return (
		0 === found.length || ( 1 === found.length && found[ 0 ] === list[ 0 ] )
	);
}

/**
 * One operation as it is sent: id, resource, op and args, nothing else. Everything an operation
 * carries (a record's version, if_version, a write's request_id) travels inside args.
 *
 * @param {Object}  op     { resource, op, args, request_id? }.
 * @param {string}  wire   Its wire id.
 * @param {boolean} writes Whether it writes.
 * @return {Object} The body.
 */
export function wireOp( op, wire, writes ) {
	const args = Object.assign( {}, op.args || {} );
	if ( writes ) {
		args.request_id = op.request_id || args.request_id || requestId();
	}
	return { id: wire, resource: op.resource, op: op.op, args };
}

/**
 * Error codes that prove a write was not made: the action may get a new request_id next time.
 * Anything else (a lost answer, a timeout, a server error) may have written, so a retry of the
 * same action keeps its id and the server answers it from the replay store.
 */
const REFUSED = [
	'invalid',
	'conflict',
	'not_found',
	'forbidden',
	'bad_nonce',
	'signed_out',
];

/**
 * A stable text for an action's arguments: keys sorted at every depth, request_id left out.
 *
 * @param {*} value The arguments.
 * @return {string} The text.
 */
export function signature( value ) {
	const sort = ( v ) => {
		if ( Array.isArray( v ) ) {
			return v.map( sort );
		}
		if ( v && 'object' === typeof v ) {
			return Object.keys( v )
				.filter( ( k ) => 'request_id' !== k )
				.sort()
				.reduce( ( out, k ) => {
					out[ k ] = sort( v[ k ] );
					return out;
				}, {} );
		}
		return v;
	};
	return JSON.stringify( sort( value ) );
}

/**
 * request_ids by user action: the same action (a Save of one record, a Delete of one row) keeps
 * its id until it gets a definitive answer, so pressing Save again after a lost answer never
 * writes twice.
 */
export class ActionIds {
	constructor() {
		this.ids = new Map();
	}

	/**
	 * The id for an action. An action is its name and what it sends: the same Save of the same content keeps its id
	 * until it gets a definitive answer, and a Save of changed content (more words typed after a lost answer) is a new
	 * action with a new id, so the server never answers it with the first one's kept answer.
	 *
	 * @param {string} key  Names the action (operation and record).
	 * @param {Object} args What it sends (request_id aside); left out, the name alone.
	 * @return {string} Its id.
	 */
	of( key, args ) {
		const sig = undefined === args ? '' : signature( args );
		const had = this.ids.get( key );
		if ( ! had || had.sig !== sig ) {
			this.ids.set( key, { id: requestId(), sig } );
		}
		return this.ids.get( key ).id;
	}

	/**
	 * Notes an action's answer: a save, or a refusal that wrote nothing, ends the action.
	 *
	 * @param {string} key    Names the action.
	 * @param {Object} answer Its answer.
	 */
	settle( key, answer ) {
		const code = answer && answer.error ? answer.error.code : '';
		if ( ( answer && answer.ok ) || REFUSED.includes( code ) ) {
			this.ids.delete( key );
		}
	}
}
