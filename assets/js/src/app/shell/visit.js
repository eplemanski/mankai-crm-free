/**
 * What a visit finds in memory instead of waiting for the server (CONTRACT.md section 3, "A move is drawn at once").
 * Nothing here is written to the device: answers live in the store (shell/store.js) until the tab closes.
 *
 * - Ahead of a click (`prefetch`): the `shell.first` operation answers a screen's first operations for its plain address;
 *   they wait in the store as fresh for FRESH_MS and the screen's first read takes them, so a click finds its data
 *   already there or already on its way (one request, never two). A fresh answer is used once; after that it is an
 *   ordinary kept one. An answer nobody used in that time is not shown without a check.
 * - A return visit (and Back): the screen's first read of a visit is answered at once from a kept answer when every
 *   operation of it has one, and the same operations are asked behind the scenes; only when the truth differs is the
 *   screen asked to draw again (its `refresh()`, which then finds the new answers in memory). An answer that holds a
 *   relative time ("3 hours ago", CONTRACT.md section 2, rule 8) or is older than KEPT_MS is never shown without
 *   waiting for the server.
 * - After a write: every kept answer, every answer on its way and every prefetch is dropped, before the write is sent
 *   and again when its answer is back, so nothing a write changed is ever drawn from memory. A write made outside the
 *   door (a hosted or pane script's own handler) does the same, through the request wrapper (shell/build-marker.js).
 * - Money: the answers of the resources the server names in `mankaiApp.fresh` (mankai_app_fresh_resources()) are never
 *   kept, warmed or fetched ahead to be used unchecked: they are always asked for, and a route whose first operations
 *   are all of them (`mankaiApp.freshRoutes`) is not fetched ahead at all.
 *
 * It decides nothing about permissions or money: each answer is the door's, kept as it came.
 */
import { keyOf, hasRelative } from './store.js';
import { isWrite, aborted } from './wire.js';

/** How long an answer fetched ahead of a click is used without a check: a click that follows a hover, a slow answer. */
export const FRESH_MS = 10000;
/** How long an answer fetched in idle time (shell/warm-next.js) is used without a check: the click on a warmed link comes later than a hover's. */
export const WARM_MS = 60000;
/** How old a kept answer may be and still be drawn before the server has answered. */
export const KEPT_MS = 600000;

/**
 * An operation's key: the arguments that mean the same thing to the server give the same key.
 *
 * @param {Object} op { resource, op, args }.
 * @return {string} The key.
 */
export function keyOfOp( op ) {
	const args = Object.assign( {}, op.args || {} );
	delete args.mankai_app; // The renderer switch of the address: the server never reads it as an argument.
	if ( ! args.from_list ) {
		delete args.from_list; // Asked from the list itself or not: only a true one means something.
	}
	return keyOf( { resource: op.resource, op: op.op, args } );
}

/**
 * Whether two answers say the same.
 *
 * @param {Object} a An answer.
 * @param {Object} b Another.
 * @return {boolean} True when the data and meta are equal.
 */
function same( a, b ) {
	return (
		!! a &&
		!! b &&
		JSON.stringify( [ a.ok, a.data, a.meta ] ) ===
			JSON.stringify( [ b.ok, b.data, b.meta ] )
	);
}

/**
 * A copy a screen may change without changing what is kept.
 *
 * @param {Object} answer An answer.
 * @return {Object} The copy.
 */
function copy( answer ) {
	return 'function' === typeof globalThis.structuredClone
		? globalThis.structuredClone( answer )
		: JSON.parse( JSON.stringify( answer ) );
}

/**
 * Whether an answer is one to keep: a successful one that is the answer itself, not "unchanged".
 *
 * @param {Object} answer An answer.
 * @return {boolean} True when it is.
 */
function keepable( answer ) {
	return Boolean(
		answer && answer.ok && ! ( answer.meta && answer.meta.unchanged )
	);
}

/**
 * Waits for an answer, and stops waiting when the screen has gone (as the api does).
 *
 * @param {Promise} promise The answer.
 * @param {Object}  signal  The screen's signal, or undefined.
 * @return {Promise} The answer, or a rejection with an AbortError.
 */
function abortable( promise, signal ) {
	if ( ! signal ) {
		return promise;
	}
	return new Promise( ( resolve, reject ) => {
		if ( signal.aborted ) {
			reject( aborted() );
			return;
		}
		const stop = () => reject( aborted() );
		signal.addEventListener( 'abort', stop, { once: true } );
		promise
			.then( resolve, reject )
			.finally( () => signal.removeEventListener( 'abort', stop ) );
	} );
}

class Visit {
	constructor( deps ) {
		this.deps = deps;
		this.store = deps.store;
		this.writes = deps.writes;
		this.fresh = deps.fresh || new Set(); // Resources whose answers are always asked for (money).
		this.freshRoutes = deps.freshRoutes || new Set(); // Routes whose first operations are all of them.
		this.epoch = 0;
		this.flying = new Map(); // key => { promise, epoch }: a read on its way.
		this.intents = new Map(); // route => { at, epoch, pending, promise }: a prefetch.
		this.refreshable = new Set(); // Routes whose screen can draw again (refresh()).
		this.routeKeys = new Map(); // route => the keys its screen's last first read asked.
		this.checking = 0; // Checks behind the scenes still on their way.
		this.trace = []; // What the last reads were answered from, for the proofs.
	}

	/**
	 * Whether an operation's answer is always asked for: its resource shows money (mankaiApp.fresh).
	 *
	 * @param {string} key The operation's key.
	 * @return {boolean} True when it is never drawn from memory.
	 */
	alwaysAsked( key ) {
		return this.fresh.has( key.slice( 0, key.indexOf( '/' ) ) );
	}

	/**
	 * What a write may have changed is not known here, so nothing kept survives it.
	 */
	wrote() {
		this.epoch++;
		this.store.clear();
		this.flying.clear();
		this.intents.clear();
	}

	/**
	 * Keeps an answer that arrived, unless a write happened since the request was made.
	 *
	 * @param {string}  key    The key.
	 * @param {Object}  result The answer.
	 * @param {number}  born   The epoch the request was made in.
	 * @param {boolean} fresh  Whether it is to be used once without a check (made ahead of a click or to draw again).
	 * @param {number}  life   How long it may be used so, in ms.
	 */
	keep( key, result, born, fresh, life = FRESH_MS ) {
		if (
			born === this.epoch &&
			keepable( result ) &&
			! this.alwaysAsked( key )
		) {
			this.store.set( key, copy( result ), {
				at: this.deps.now(),
				fresh,
				life,
			} );
		}
	}

	/**
	 * Asks for operations that are not on their way yet, once each, and gives every one's promise.
	 *
	 * @param {Object[]} items   { key, op } for each.
	 * @param {Object}   options { quiet, fresh }: made ahead of a click (quiet), and used once without a check (fresh).
	 * @return {Promise<Object>[]} The answers, in order; never rejects.
	 */
	fetchKeys( items, options = {} ) {
		const todo = items.filter( ( item ) => {
			const rec = this.flying.get( item.key );
			return ! rec || rec.epoch !== this.epoch;
		} );
		if ( todo.length ) {
			const born = this.epoch;
			const call = this.deps.ask(
				todo.map( ( item, n ) => ( {
					id: 'q' + n,
					resource: item.op.resource,
					op: item.op.op,
					args: item.op.args || {},
				} ) ),
				options.quiet ? { quiet: true } : undefined
			);
			todo.forEach( ( item, n ) => {
				const rec = { epoch: born, promise: null };
				rec.promise = call.then(
					( results ) => {
						if ( this.flying.get( item.key ) === rec ) {
							this.flying.delete( item.key );
						}
						this.keep(
							item.key,
							results[ 'q' + n ],
							born,
							Boolean( options.fresh ),
							options.life
						);
						return results[ 'q' + n ];
					},
					() => ( { ok: false, error: { code: 'server' } } )
				);
				this.flying.set( item.key, rec );
			} );
		}
		return items.map( ( item ) => this.flying.get( item.key ).promise );
	}

	/**
	 * An answer fetched ahead has been taken: from now on it is a kept answer like any other.
	 *
	 * @param {string} key The key.
	 */
	use( key ) {
		const stamp = this.store.stamp( key );
		if ( stamp ) {
			stamp.fresh = false;
		}
	}

	/**
	 * Whether a screen's first read would be drawn from kept answers right now.
	 *
	 * @param {string[]} keys  The operations' keys.
	 * @param {string}   route The route.
	 * @return {boolean} True when every one is kept and usable.
	 */
	canKeep( keys, route ) {
		return (
			keys.length > 0 &&
			keys.every( ( key ) => 'kept' === this.source( key, true, route ) )
		);
	}

	/**
	 * What memory can give an operation now.
	 *
	 * @param {string}  key   The operation's key.
	 * @param {boolean} first Whether this is the first read of a screen's visit.
	 * @param {string}  route The screen's route.
	 * @return {string} fresh, this.flying, kept or net.
	 */
	source( key, first, route ) {
		if ( this.alwaysAsked( key ) ) {
			return 'net';
		}
		const stamp = this.store.stamp( key );
		const age = stamp ? this.deps.now() - stamp.at : Infinity;
		if ( stamp && stamp.fresh && age < ( stamp.life || FRESH_MS ) ) {
			return 'fresh';
		}
		const rec = this.flying.get( key );
		if ( rec && rec.epoch === this.epoch ) {
			return 'flying';
		}
		if (
			stamp &&
			first &&
			this.refreshable.has( route ) &&
			age < KEPT_MS &&
			! hasRelative( this.store.get( key ) )
		) {
			return 'kept';
		}
		return 'net';
	}

	/**
	 * Checks what was drawn from memory against the server and has the screen draw again when it differs.
	 *
	 * @param {Object[]} items  { key, op } of the kept answers that were drawn.
	 * @param {Object}   signal The screen's signal.
	 */
	revalidate( items, signal ) {
		const before = items.map( ( item ) => this.store.get( item.key ) );
		const born = this.epoch;
		this.checking++;
		Promise.all( this.fetchKeys( items ) ).then( ( results ) => {
			this.checking--;
			if ( born !== this.epoch ) {
				return;
			}
			let differs = false;
			results.forEach( ( result, n ) => {
				const key = items[ n ].key;
				if ( ! keepable( result ) ) {
					this.store.forget( key ); // A refusal or an error: nothing kept stands in for it.
					differs = true;
				} else if ( ! same( before[ n ], result ) ) {
					const stamp = this.store.stamp( key );
					if ( stamp ) {
						stamp.fresh = true; // The redraw takes it without asking again.
						stamp.life = FRESH_MS;
						stamp.at = this.deps.now();
					}
					differs = true;
				}
			} );
			if ( differs && ! signal.aborted ) {
				this.deps.redraw( signal );
			}
		} );
	}

	/**
	 * Keeps what a first read got from the door, for the next visit.
	 *
	 * @param {Object[]} items   { op, key, id } of the operations asked.
	 * @param {Object}   results The answers by id.
	 * @param {number}   born    The epoch the request was made in.
	 * @param {string}   route   The screen's route.
	 */
	remember( items, results, born, route ) {
		this.routeKeys.set(
			route,
			items.map( ( item ) => item.key )
		);
		items.forEach( ( item ) =>
			this.keep( item.key, results[ item.id ], born, false )
		);
	}

	/**
	 * The answers of a call, from memory where it has them and from the door for the rest.
	 *
	 * @param {Object|Object[]} what     What the caller asked.
	 * @param {Object}          settings { signal }.
	 * @param {boolean}         first    The first read of a screen's visit.
	 * @param {string}          route    The route.
	 * @return {Promise<Object>} What ask() gives.
	 */
	async answer( what, settings, first, route ) {
		const single = ! Array.isArray( what );
		const list = single ? [ what ] : what;
		const born = this.epoch;
		const items = list.map( ( op, n ) => ( {
			op,
			id: op.id || 'op' + n,
			key: keyOfOp( op ),
		} ) );
		let how = items.map( ( item ) =>
			this.source( item.key, first, route )
		);
		if ( how.includes( 'net' ) ) {
			how = how.map( ( kind ) => ( 'kept' === kind ? 'net' : kind ) );
		}
		this.trace.push( route + ' first=' + first + ' ' + how.join( ',' ) );
		this.trace.splice( 0, this.trace.length - 40 );
		const netItems = items.filter( ( item, n ) => 'net' === how[ n ] );
		if ( netItems.length === items.length ) {
			const got = await this.deps.ask( what, settings );
			if ( first ) {
				this.remember(
					items,
					single ? { [ items[ 0 ].id ]: got } : got,
					born,
					route
				);
			}
			return got;
		}
		const out = {};
		const asking = netItems.length
			? this.deps.ask(
					netItems.map( ( item ) =>
						Object.assign( {}, item.op, { id: item.id } )
					),
					settings
				)
			: null;
		const pulled = [];
		const waits = [];
		items.forEach( ( item, n ) => {
			if ( 'fresh' === how[ n ] ) {
				this.use( item.key ); // Used: from now on a kept answer like any other.
				out[ item.id ] = copy( this.store.get( item.key ) );
			} else if ( 'kept' === how[ n ] ) {
				out[ item.id ] = copy( this.store.get( item.key ) );
				pulled.push( item );
			} else if ( 'flying' === how[ n ] ) {
				waits.push(
					this.flying.get( item.key ).promise.then( ( got ) => {
						this.use( item.key );
						out[ item.id ] = copy( got );
					} )
				);
			}
		} );
		if ( pulled.length ) {
			this.revalidate( pulled, settings.signal || { aborted: false } );
		}
		await Promise.all( waits );
		if ( asking ) {
			const got = await asking;
			netItems.forEach( ( item ) => ( out[ item.id ] = got[ item.id ] ) );
			if ( first ) {
				this.remember( netItems, got, born, route );
			}
		}
		return single ? out[ items[ 0 ].id ] : out;
	}

	/**
	 * A call that writes: what it may have changed is forgotten before it is sent and again when its answer is back. The
	 * one write that changes nothing a screen draws but its own one-time notice, `notices_seen`, forgets only its
	 * resource's answers (CONTRACT.md section 3).
	 *
	 * @param {Object[]}        writing The write operations of the call.
	 * @param {Object|Object[]} what    What the caller asked.
	 * @param {Object}          options { signal }.
	 * @return {Promise<Object>} What ask() gives.
	 */
	write( writing, what, options ) {
		const notices = writing.every( ( op ) => 'notices_seen' === op.op );
		const forget = () =>
			notices
				? writing.forEach( ( op ) =>
						this.forgetResource( op.resource )
					)
				: this.wrote();
		forget();
		return this.deps.ask( what, options ).then( ( result ) => {
			forget();
			return result;
		} );
	}

	/**
	 * Forgets what is kept or on its way for one resource.
	 *
	 * @param {string} resource The resource.
	 */
	forgetResource( resource ) {
		this.store.forget( resource + '/' );
		[ ...this.flying.keys() ]
			.filter( ( key ) => key.startsWith( resource + '/' ) )
			.forEach( ( key ) => this.flying.delete( key ) );
		this.routeKeys.clear();
	}

	/**
	 * The ask a screen gets as ctx.ask: reads may come from memory; a write clears it.
	 *
	 * @param {string} route  The screen's route.
	 * @param {Object} signal The screen's signal.
	 * @return {Function} ask( what, settings ).
	 */
	forScreen( route, signal ) {
		let first = true;
		return ( what, settings = {} ) => {
			const options = Object.assign( { signal }, settings );
			const list = Array.isArray( what ) ? what : [ what ];
			const writing = list.filter( ( op ) => isWrite( this.writes, op ) );
			if ( writing.length ) {
				return this.write( writing, what, options );
			}
			const starts = first;
			first = false;
			if (
				! list.length ||
				list.some(
					( op ) => op.args && undefined !== op.args.if_version
				)
			) {
				return this.deps.ask( what, options ); // A screen's own check of its version: not ours to answer.
			}
			// A prefetch still on its way is waited for, unless a kept answer can be drawn now (it is checked behind the
			// scenes either way): the wait would only delay a screen that can be drawn at once.
			const waitFor =
				starts &&
				! this.canKeep(
					list.map( ( op ) => keyOfOp( op ) ),
					route
				)
					? this.intents.get( route )
					: null;
			const run = () => this.answer( what, options, starts, route );
			return abortable(
				waitFor && waitFor.pending && waitFor.epoch === this.epoch
					? waitFor.promise.then( run )
					: run(),
				options.signal
			);
		};
	}

	/**
	 * Whether an operation's answer is already on its way or fresh.
	 *
	 * @param {string} key The key.
	 * @return {boolean} True when asking again would be a second request.
	 */
	fetching( key ) {
		const stamp = this.store.stamp( key );
		const flying = this.flying.get( key );
		return Boolean(
			( flying && flying.epoch === this.epoch ) ||
			( stamp &&
				stamp.fresh &&
				this.deps.now() - stamp.at < ( stamp.life || FRESH_MS ) )
		);
	}

	/**
	 * The operation that gives a screen's reused scripts (src/app/screen-scripts.php).
	 *
	 * @param {string} route The route.
	 * @return {Object} { key, op }.
	 */
	scriptsItem( route ) {
		const op = { resource: 'shell', op: 'scripts', args: { route } };
		return { key: keyOfOp( op ), op };
	}

	/**
	 * Asks ahead of a click for a screen's reused scripts, once per FRESH_MS.
	 *
	 * @param {string} route The route.
	 * @param {number} life  How long what is fetched may be used without a check (FRESH_MS, or WARM_MS in idle time).
	 * @return {Promise<Object>|null} The answer, or null when nothing was asked.
	 */
	prefetchScripts( route, life = FRESH_MS ) {
		const item = this.scriptsItem( route );
		if ( this.deps.saveData() || this.fetching( item.key ) ) {
			return null;
		}
		return this.fetchKeys( [ item ], {
			quiet: true,
			fresh: true,
			life,
		} )[ 0 ];
	}

	/**
	 * A screen's reused scripts for an arrival: the answer fetched ahead when there is one, else asked now.
	 *
	 * @param {string} route The route.
	 * @return {Promise<Object>} The door's answer.
	 */
	readScripts( route ) {
		const item = this.scriptsItem( route );
		const how = this.source( item.key, false, route );
		if ( 'fresh' === how ) {
			this.use( item.key );
			return Promise.resolve( copy( this.store.get( item.key ) ) );
		}
		if ( 'flying' === how ) {
			return this.flying.get( item.key ).promise.then( ( got ) => {
				this.use( item.key );
				return copy( got );
			} );
		}
		return this.deps.ask( { id: 'scripts', ...item.op } );
	}

	/**
	 * Asks ahead of a click for what a screen's first read will want. One request per route in FRESH_MS.
	 *
	 * @param {string}  route       The route.
	 * @param {boolean} withScripts Also ask for the scripts the arrival reuses, in the same request.
	 * @param {number}  life        How long what is fetched may be used without a check (FRESH_MS, or WARM_MS in idle time).
	 * @return {Promise<void>|null} Settles when its answer is in memory; null when nothing was asked.
	 */
	prefetch( route, withScripts = false, life = FRESH_MS ) {
		const prior = this.intents.get( route );
		const kept = this.routeKeys.get( route );
		if (
			this.deps.saveData() ||
			// Every first operation shows money: nothing fetched ahead would be used.
			this.freshRoutes.has( route ) ||
			// The screen would be drawn from what is kept and checked behind the scenes: a request ahead would double it.
			( kept && this.canKeep( kept, route ) ) ||
			( prior &&
				prior.epoch === this.epoch &&
				this.deps.now() - prior.at < prior.life )
		) {
			return null;
		}
		const born = this.epoch;
		const rec = {
			at: this.deps.now(),
			life,
			epoch: born,
			pending: true,
			promise: null,
		};
		// The scripts the arrival will need go in the same request when they are wanted and not already on their way.
		const item = this.scriptsItem( route );
		const scripts = withScripts && ! this.fetching( item.key );
		const ops = [
			{ id: 'first', resource: 'shell', op: 'first', args: { route } },
		];
		if ( scripts ) {
			ops.push( { id: 'scripts', ...item.op } );
		}
		const call = this.deps.ask( ops, { quiet: true } );
		if ( scripts ) {
			const flight = { epoch: born, promise: null };
			flight.promise = call.then(
				( results ) => {
					if ( this.flying.get( item.key ) === flight ) {
						this.flying.delete( item.key );
					}
					this.keep( item.key, results.scripts, born, true, life );
					return results.scripts;
				},
				() => ( { ok: false, error: { code: 'server' } } )
			);
			this.flying.set( item.key, flight );
		}
		rec.promise = call.then(
			( results ) => {
				rec.pending = false;
				const result = results.first;
				const data = keepable( result ) ? result.data : null;
				if ( ! data || ! Array.isArray( data.ops ) || ! data.results ) {
					return;
				}
				data.ops.forEach( ( op ) =>
					this.keep(
						keyOfOp( op ),
						data.results[ op.id ],
						born,
						true,
						life
					)
				);
			},
			() => {
				rec.pending = false;
			}
		);
		this.intents.set( route, rec );
		return rec.promise;
	}
}

/**
 * Makes the visit memory.
 *
 * @param {Object}   deps
 * @param {Function} deps.ask         The api's ask( what, settings ).
 * @param {Object}   deps.store       The store (shell/store.js).
 * @param {Set}      deps.writes      The server's write names (wire.js writesFrom()).
 * @param {Set}      deps.fresh       Resources whose answers are always asked for (mankaiApp.fresh).
 * @param {Set}      deps.freshRoutes Routes whose first operations are all such resources (mankaiApp.freshRoutes).
 * @param {Function} deps.redraw      ( signal ) => boolean: the screen that holds the signal draws again; false when it has gone.
 * @param {Function} deps.now         Milliseconds, from any start.
 * @param {Function} deps.saveData    Whether the person asked the browser to save data.
 * @return {Object} { forScreen, prefetch, wrote, shown, counts }.
 */
export function createVisit( deps ) {
	const visit = new Visit( deps );
	return {
		forScreen: ( route, signal ) => visit.forScreen( route, signal ),
		prefetchScripts: ( route, life ) =>
			visit.prefetchScripts( route, life ),
		readScripts: ( route ) => visit.readScripts( route ),
		prefetch: ( route, withScripts, life ) =>
			visit.prefetch( route, withScripts, life ),
		wrote: () => visit.wrote(),
		/**
		 * A screen started and answered what it can do: one that can draw again may be shown from memory next time.
		 *
		 * @param {string} route  The route.
		 * @param {Object} screen What start() answered.
		 */
		shown( route, screen ) {
			if ( screen && 'function' === typeof screen.refresh ) {
				visit.refreshable.add( route );
			}
		},
		/**
		 * What is held, for the proofs.
		 *
		 * @return {{kept: number, flying: number, intents: number}} Counts.
		 */
		counts: () => ( {
			kept: visit.store.size(),
			flying: visit.flying.size,
			intents: visit.intents.size,
			checking: visit.checking,
			trace: visit.trace.slice(),
		} ),
	};
}

/**
 * What draws the screen on show again, for the visit memory: the router's current screen when it is the one whose
 * ask the signal belongs to, and it can ( `refresh()` ).
 *
 * @param {Function} getRouter () => the router.
 * @return {Function} ( signal ) => boolean.
 */
export function redrawBy( getRouter ) {
	return ( signal ) => {
		const router = getRouter();
		const entry = router ? router.current() : null;
		if (
			! entry ||
			entry.controller.signal !== signal ||
			signal.aborted ||
			'function' !== typeof entry.screen.refresh
		) {
			return false;
		}
		entry.screen.refresh();
		return true;
	};
}
