/**
 * The one door for data: ask( ops ) sends operations to the dispatcher (CONTRACT.md section 2).
 *
 * - Everything asked in one tick goes in one request: a screen's list, counts and words cost one
 *   WordPress start, not three. Reads from different callers share a request. A call may hold one
 *   write, first, then reads; it goes alone, so another caller's read is never skipped because a
 *   write failed. Which operations write is the server's list (mankaiApp.writes; shell/wire.js).
 * - A write carries a request_id in its args, one per user action (the screen keeps it with
 *   ActionIds across a manual retry of the same action), sent again on every retry, so the server
 *   never writes twice. Versions travel in args too.
 * - At most two requests are in flight; the rest wait in line (a small host answers a burst with
 *   errors). Every attempt has a time limit (reads 20 s, writes 45 s); one that runs out counts as
 *   a lost connection: tried once more (a write with the same request_id), then the error state.
 * - Nonces are kept fresh by WordPress's Heartbeat (refresh(), from boot.js). A bad nonce is not
 *   retried: onBadNonce shows "reload to continue" and nothing on screen is touched. A Heartbeat
 *   naming another person (signed out and in as someone else in another tab) calls onUserChanged.
 * - An answer that is not JSON with status 403, 406 or 501 is a host firewall (blocked): the
 *   request is tried once through the REST door, which then serves the visit.
 * - Signed out: nothing is retried and nothing on screen is touched; onSignedOut is told once, and
 *   every answer until resume() says signed_out.
 * - Every request says which build printed the page (`_app`, `_build`; the REST door `app`, `build`). The door of
 *   another build refuses it before anything runs (`stale_build`), and an answer that names another build is not
 *   drawn either: either way onStale is told once, nothing more is sent from this page (a write included), and
 *   every operation answers `stale_build`. A write is never repeated blindly: the refused request never reached the
 *   dispatcher, so its request_id is unused, and the person's next action after the reload gets a new one
 *   (CONTRACT.md section 3, "A tab left open across an update").
 * - Every failure, of one operation or of the whole request, reaches the caller in one shape:
 *   { ok: false, error: { code, message, fields?, current? } }. ask() itself only rejects when the
 *   caller's signal aborts (with an AbortError, as fetch does).
 */
import {
	failure,
	aborted,
	readBody,
	classify,
	writesFrom,
	isWrite,
	writeFirst,
	wireOp,
} from './wire.js';

export { failure, classify, requestId, ActionIds } from './wire.js';

const MAX_OPS = 20;
const IN_FLIGHT = 2;
const RETRY_DELAY = 900;
export const TIME_LIMIT = { read: 20000, write: 45000 };
/** What a quiet request answers, without telling the shell, when the door refuses it. */
const QUIET_REFUSALS = {
	signed_out: 'signed_out',
	stale_build: 'stale_build',
	bad_nonce: 'bad_nonce',
};

/**
 * A call to ask(): its operations (each with a wire id no other call uses), how to answer it, and
 * whether it only reads.
 *
 * @param {Object|Array} what    One operation or a list.
 * @param {Function}     resolve Answers the caller.
 * @param {Function}     nextId  Gives a fresh wire id.
 * @param {Set<string>}  writes  The server's write names.
 * @param {boolean}      quiet   A request made ahead of a visit that may never come (shell/visit.js).
 * @return {Object} The call.
 */
function makeCall( what, resolve, nextId, writes, quiet = false ) {
	const single = ! Array.isArray( what );
	const list = single ? [ what ] : what;
	const ops = list.map( ( op, i ) => {
		const body = wireOp( op, nextId(), isWrite( writes, op ) );
		return { id: op.id || 'op' + i, wire: body.id, body };
	} );
	return {
		ops,
		single,
		resolve,
		quiet,
		gone: false,
		reads: ! list.some( ( op ) => isWrite( writes, op ) ),
		valid: writeFirst( list, writes ),
		request: null,
		unhook: null,
	};
}

/**
 * Puts a call in a request.
 *
 * @param {Object} request The request.
 * @param {Object} call    The call.
 */
function addCall( request, call ) {
	request.calls.push( call );
	request.ops.push( ...call.ops.map( ( op ) => op.body ) );
	call.request = request;
}

/**
 * A request for some calls.
 *
 * @param {Array}   calls The calls.
 * @param {boolean} reads Whether every operation only reads.
 * @return {Object} The request.
 */
function makeRequest( calls, reads ) {
	const request = {
		calls: [],
		reads,
		// A quiet request (made ahead of a visit that may never come) tells the shell nothing: it leaves a signed-out,
		// refused or stale answer to the request a person's action makes, which then says so as it does today.
		quiet: calls.length > 0 && calls.every( ( call ) => call.quiet ),
		ops: [],
		controller: new AbortController(),
	};
	calls.forEach( ( call ) => addCall( request, call ) );
	return request;
}

/**
 * The client. createApi() makes one; screens only see its ask().
 */
class Client {
	/**
	 * @param {Object}   options
	 * @param {string}   options.url           admin-ajax.php address.
	 * @param {string}   options.restUrl       The REST door's address (…/wp-json/…/app).
	 * @param {string}   options.restNonce     The REST cookie nonce (wp_rest), for the REST door.
	 * @param {string}   options.nonce         The page's nonce (action mankai_app).
	 * @param {number}   options.user          The signed-in person's id (mankaiApp.user).
	 * @param {string}   options.version       The plugin version the page was printed with.
	 * @param {string}   options.build         The id of the app build the page was printed with.
	 * @param {string[]} options.writes        The operations that write ("resource.op").
	 * @param {Function} options.fetch         fetch (a fake in tests).
	 * @param {Function} options.t             Words for failures the browser finds itself.
	 * @param {Function} options.onSignedOut   Told once when the person is signed out.
	 * @param {Function} options.onBadNonce    Told once when the nonce is refused.
	 * @param {Function} options.onUserChanged Told when a Heartbeat names another person.
	 * @param {Function} options.onStale       Told once when the site is on another plugin version or build.
	 * @param {Function} options.onWritten     Told when a request that wrote went through.
	 * @param {Function} options.defer         Runs a function after this tick (default: a microtask).
	 * @param {Function} options.wait          ( ms ) => Promise, before a retry (default: a timer).
	 * @param {Object}   options.limits        { read, write } time limits in ms (default TIME_LIMIT).
	 */
	constructor( options ) {
		this.options = options;
		this.say = options.t || ( () => '' );
		this.defer =
			options.defer || ( ( later ) => Promise.resolve().then( later ) );
		this.wait =
			options.wait ||
			( ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) ) );
		this.limits = Object.assign( {}, TIME_LIMIT, options.limits || {} );
		this.writes = writesFrom( options.writes );
		this.nonce = options.nonce || '';
		this.restNonce = options.restNonce || '';
		this.signedOut = false;
		this.told = false;
		this.badNonceTold = false;
		this.stale = false;
		this.useRest = false;
		this.queue = [];
		this.scheduled = false;
		this.flying = 0;
		this.line = [];
		this.seq = 0;
	}

	/**
	 * A failure the browser found, with its words.
	 *
	 * @param {string} code Error code.
	 * @return {Object} The failure.
	 */
	local( code ) {
		return failure( code, this.say( 'error_' + code ) );
	}

	/**
	 * Fresh nonces from WordPress's Heartbeat (wp_refresh_nonces). Another person's id reloads.
	 *
	 * @param {Object} fresh { nonce, restNonce, user }.
	 */
	refresh( fresh ) {
		if ( ! fresh || 'object' !== typeof fresh ) {
			return;
		}
		const mine = this.options.user;
		if (
			undefined !== fresh.user &&
			null !== fresh.user &&
			undefined !== mine &&
			null !== mine &&
			Number( fresh.user ) !== Number( mine )
		) {
			if ( this.options.onUserChanged ) {
				this.options.onUserChanged();
			}
			return;
		}
		if ( 'string' === typeof fresh.nonce && fresh.nonce ) {
			this.nonce = fresh.nonce;
		}
		if ( 'string' === typeof fresh.restNonce && fresh.restNonce ) {
			this.restNonce = fresh.restNonce;
		}
	}

	/**
	 * What a door is sent: the REST door JSON with the REST nonce, admin-ajax a form.
	 *
	 * @param {Object}  request The request.
	 * @param {boolean} rest    Through the REST door.
	 * @return {Object} fetch's options for the body.
	 */
	bodyFor( request, rest ) {
		if ( rest ) {
			return {
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': this.restNonce,
				},
				body: JSON.stringify( {
					ops: request.ops,
					app: this.options.version || '',
					build: this.options.build || '',
				} ),
			};
		}
		const body = new URLSearchParams();
		body.set( 'action', 'mankai_app' );
		body.set( '_nonce', this.nonce );
		body.set( '_app', this.options.version || '' );
		body.set( '_build', this.options.build || '' );
		body.set( 'ops', JSON.stringify( request.ops ) );
		return { body };
	}

	/**
	 * Posts one set of operations through a door, within a time limit.
	 *
	 * @param {Object}  request The request ({ ops, reads, controller }).
	 * @param {boolean} rest    Through the REST door.
	 * @return {Promise<{kind: string, body: Object}>} What came back.
	 */
	async postOps( request, rest ) {
		const attempt = new AbortController();
		const stop = () => attempt.abort();
		const init = Object.assign(
			{
				method: 'POST',
				credentials: 'same-origin',
				signal: attempt.signal,
			},
			this.bodyFor( request, rest )
		);
		request.controller.signal.addEventListener( 'abort', stop );
		let limit = 0;
		try {
			limit = setTimeout(
				stop,
				request.reads ? this.limits.read : this.limits.write
			);
			const response = await this.options.fetch(
				rest ? this.options.restUrl : this.options.url,
				init
			);
			const data = await readBody( response );
			return { kind: classify( response, data ), body: data };
		} finally {
			clearTimeout( limit );
			request.controller.signal.removeEventListener( 'abort', stop );
		}
	}

	/**
	 * Notes that the person is signed out and tells the shell once.
	 *
	 * @return {Object} The answer for every operation.
	 */
	signOut() {
		this.signedOut = true;
		if ( ! this.told && this.options.onSignedOut ) {
			this.told = true;
			this.options.onSignedOut();
		}
		return { all: this.local( 'signed_out' ) };
	}

	/**
	 * A refused nonce: said once ("reload to continue"), nothing retried.
	 *
	 * @return {Object} The answer for every operation.
	 */
	badNonce() {
		if ( ! this.badNonceTold && this.options.onBadNonce ) {
			this.badNonceTold = true;
			this.options.onBadNonce();
		}
		return { all: this.local( 'bad_nonce' ) };
	}

	/**
	 * The site is on another build than this page: said once, nothing drawn from it, nothing more sent.
	 *
	 * @param {boolean} write Whether the request that found it was a write (it did not run, and the person's change
	 *                        is not saved).
	 * @return {Object} The answer for every operation.
	 */
	staleBuild( write = false ) {
		if (
			this.options.onStale &&
			( ! this.stale || ( write && ! this.staleWrite ) )
		) {
			this.options.onStale( { write } );
		}
		this.stale = true;
		this.staleWrite = this.staleWrite || write;
		return { all: this.local( 'stale_build' ) };
	}

	/**
	 * Reads an accepted answer.
	 *
	 * @param {Object} body    The answer's JSON.
	 * @param {Object} request The request it answers.
	 * @return {Object} { results }, or { all } when the whole request was refused.
	 */
	accepted( body, request ) {
		const { version, build } = this.options;
		if (
			( body.app && version && body.app !== version ) ||
			( body.build && build && body.build !== build )
		) {
			return request.quiet
				? { all: this.local( 'stale_build' ) }
				: this.staleBuild( ! request.reads );
		}
		if ( false === body.ok ) {
			const error = body.error || {};
			const fields = error.fields ? { fields: error.fields } : null;
			return {
				all: failure(
					error.code || 'server',
					error.message || this.say( 'error_server' ),
					fields
				),
			};
		}
		return { results: body.results || {} };
	}

	/**
	 * Sends a request through its retries: one more try after a busy gateway, a dropped connection
	 * or a time limit (a write keeps its request_id, so a second try never writes twice), and one try
	 * through the REST door when a firewall blocks admin-ajax.
	 *
	 * @param {Object} request { ops, reads, controller }.
	 * @return {Promise<Object>} { results } by wire id, or { all } one failure for every operation.
	 */
	async run( request ) {
		const tried = { again: false, rest: false };
		for (;;) {
			if ( this.signedOut ) {
				return { all: this.local( 'signed_out' ) };
			}
			if ( this.stale ) {
				return this.staleBuild( ! request.reads );
			}
			const rest = this.useRest || tried.rest;
			let answer = { kind: 'network', body: null };
			try {
				answer = await this.postOps( request, rest );
			} catch {
				if ( request.controller.signal.aborted ) {
					return { all: this.local( 'server' ) }; // Nobody is waiting for it.
				}
			}
			const kind = answer.kind;
			if ( 'ok' === kind ) {
				this.useRest = rest;
				return this.accepted( answer.body, request );
			}
			if ( request.quiet && QUIET_REFUSALS[ kind ] ) {
				return { all: this.local( QUIET_REFUSALS[ kind ] ) };
			}
			if ( 'signed_out' === kind ) {
				return this.signOut();
			}
			if ( 'stale_build' === kind ) {
				return this.staleBuild( ! request.reads );
			}
			if ( 'bad_nonce' === kind ) {
				return this.badNonce();
			}
			if ( 'blocked' === kind && ! tried.rest && this.options.restUrl ) {
				tried.rest = true;
				continue;
			}
			if ( [ 'retry', 'network' ].includes( kind ) && ! tried.again ) {
				tried.again = true;
				await this.wait( RETRY_DELAY );
				continue;
			}
			return {
				all: this.local(
					[ 'network', 'blocked' ].includes( kind ) ? kind : 'server'
				),
			};
		}
	}

	/**
	 * Hands each caller its own operations' answers, under the ids it used.
	 *
	 * @param {Object} request The request.
	 * @param {Object} answer  From run().
	 */
	settle( request, answer ) {
		request.calls.forEach( ( call ) => {
			if ( call.unhook ) {
				call.unhook();
			}
			if ( call.gone ) {
				return;
			}
			const out = {};
			call.ops.forEach( ( op ) => {
				const result = answer.all || answer.results[ op.wire ];
				out[ op.id ] =
					result && 'object' === typeof result
						? result
						: this.local( 'server' );
			} );
			call.resolve( call.single ? out[ call.ops[ 0 ].id ] : out );
		} );
	}

	/**
	 * Tells the page when a write went through (the Today's Tasks count follows what the write changed).
	 *
	 * @param {Object} request The request.
	 * @param {Object} answer  From run().
	 */
	written( request, answer ) {
		if (
			! request.reads &&
			this.options.onWritten &&
			! answer.all &&
			Object.values( answer.results || {} ).some(
				( result ) => result && true === result.ok
			)
		) {
			this.options.onWritten();
		}
	}

	/**
	 * Starts waiting requests while a slot is free.
	 */
	pump() {
		while ( this.flying < IN_FLIGHT && this.line.length ) {
			const request = this.line.shift();
			if ( request.calls.every( ( call ) => call.gone ) ) {
				continue;
			}
			this.flying++;
			this.run( request )
				.then( ( answer ) => {
					this.settle( request, answer );
					this.written( request, answer );
				} )
				.finally( () => {
					this.flying--;
					this.pump();
				} );
		}
	}

	/**
	 * Packs the calls asked in this tick into requests: reads together (20 operations at most a
	 * request), each call that writes on its own.
	 */
	flush() {
		this.scheduled = false;
		const calls = this.queue.filter( ( call ) => ! call.gone );
		this.queue = [];
		let shared = null;
		calls.forEach( ( call ) => {
			if ( ! call.reads || call.quiet || call.ops.length > MAX_OPS ) {
				this.line.push( makeRequest( [ call ], call.reads ) );
				return;
			}
			if ( ! shared || shared.ops.length + call.ops.length > MAX_OPS ) {
				shared = makeRequest( [], true );
				this.line.push( shared );
			}
			addCall( shared, call );
		} );
		this.pump();
	}

	/**
	 * Asks for one operation or several.
	 *
	 * @param {Object|Array} what     { id, resource, op, args, request_id }, or a list of them (one
	 *                                write at most, first).
	 * @param {Object}       settings { signal } to stop waiting (the screen has gone); { quiet } for a read made ahead of a
	 *                                visit (it goes alone and tells the shell nothing when the door refuses it).
	 * @return {Promise<Object>} One result, or results by id for a list.
	 */
	ask( what, settings = {} ) {
		const signal = settings.signal;
		return new Promise( ( resolve, reject ) => {
			if ( signal && signal.aborted ) {
				reject( aborted() );
				return;
			}
			const call = makeCall(
				what,
				resolve,
				() => 'o' + ++this.seq,
				this.writes,
				Boolean( settings.quiet )
			);
			if ( ! call.ops.length || ! call.valid ) {
				const out = {};
				call.ops.forEach(
					( op ) => ( out[ op.id ] = this.local( 'invalid' ) )
				);
				resolve( call.single ? this.local( 'invalid' ) : out );
				return;
			}
			if ( signal ) {
				// Taken off when the call is answered: a screen open all day keeps no finished calls.
				const leave = () => this.leave( call, reject );
				signal.addEventListener( 'abort', leave, { once: true } );
				call.unhook = () =>
					signal.removeEventListener( 'abort', leave );
			}
			this.queue.push( call );
			if ( ! this.scheduled ) {
				this.scheduled = true;
				this.defer( () => this.flush() );
			}
		} );
	}

	/**
	 * A caller stopped waiting: its answer is dropped, and a request nobody waits for is stopped.
	 *
	 * @param {Object}   call   The call.
	 * @param {Function} reject Rejects the caller's promise.
	 */
	leave( call, reject ) {
		call.gone = true;
		const request = call.request;
		if ( request && request.calls.every( ( other ) => other.gone ) ) {
			request.controller.abort();
		}
		reject( aborted() );
	}
}

/**
 * Makes the client.
 *
 * @param {Object} options See Client.
 * @return {Object} { ask, refresh, resume, nonce, door }.
 */
export function createApi( options ) {
	const client = new Client( options );
	return {
		ask: ( what, settings ) => client.ask( what, settings ),
		/**
		 * Fresh nonces (WordPress's Heartbeat).
		 *
		 * @param {Object} fresh { nonce, restNonce, user }.
		 */
		refresh: ( fresh ) => client.refresh( fresh ),
		/** Heartbeat said this tab is on an old build: the notice, and nothing more is sent (as a stale_build answer). */
		markStale: () => client.staleBuild( false ),
		/** After signing in again: lets requests through once more. */
		resume() {
			client.signedOut = false;
			client.told = false;
		},
		/**
		 * The nonce in use now.
		 *
		 * @return {string} The nonce.
		 */
		nonce: () => client.nonce,
		/**
		 * The door in use: ajax, or rest after a firewall blocked admin-ajax.
		 *
		 * @return {string} ajax or rest.
		 */
		door: () => ( client.useRest ? 'rest' : 'ajax' ),
	};
}
