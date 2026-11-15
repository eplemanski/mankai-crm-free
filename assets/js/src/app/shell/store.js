/**
 * Answers kept in memory for this visit only: they make Back and a return to a screen instant,
 * are checked against the collection's version when shown again, and are gone when the tab
 * closes. Nothing is written to the device (CONTRACT.md section 4).
 */

const LIMIT = 60;

/**
 * Whether an answer holds a relative time ({ raw, text, relative: true }, "3 hours ago"): its text
 * is stale once kept, so it is asked for again before it is shown (CONTRACT.md section 2, rule 8).
 *
 * @param {*}      value An answer or part of one.
 * @param {number} depth How deep to look.
 * @return {boolean} True when it holds one.
 */
export function hasRelative( value, depth = 0 ) {
	if ( ! value || 'object' !== typeof value || depth > 8 ) {
		return false;
	}
	if ( true === value.relative ) {
		return true;
	}
	return Object.keys( value ).some( ( key ) =>
		hasRelative( value[ key ], depth + 1 )
	);
}

/**
 * A stable key for an operation: the same resource, operation and arguments give the same key
 * whatever order the arguments were written in.
 *
 * @param {Object} op { resource, op, args }.
 * @return {string} The key.
 */
export function keyOf( op ) {
	const args = op.args || {};
	const sorted = {};
	Object.keys( args )
		.sort()
		.forEach( ( name ) => {
			sorted[ name ] = args[ name ];
		} );
	return op.resource + '/' + op.op + '?' + JSON.stringify( sorted );
}

/**
 * Makes a store.
 *
 * @param {number} limit How many answers to keep; the oldest goes first.
 * @return {Object} { get, set, forget, clear, size, revalidate }.
 */
export function createStore( limit = LIMIT ) {
	const kept = new Map();
	const stamps = new Map(); // key => what the keeper noted with it (shell/visit.js: when it arrived, whether it is fresh).

	const store = {
		/**
		 * A kept answer.
		 *
		 * @param {string} key The key.
		 * @return {Object|undefined} The answer ({ ok, data, meta }).
		 */
		get( key ) {
			if ( ! kept.has( key ) ) {
				return undefined;
			}
			const value = kept.get( key );
			kept.delete( key );
			kept.set( key, value ); // Most recently used last.
			return value;
		},
		/**
		 * Keeps an answer. Only a successful one is kept.
		 *
		 * @param {string} key    The key.
		 * @param {Object} answer The answer.
		 * @param {Object} stamp  What to note with it (optional).
		 */
		set( key, answer, stamp ) {
			if ( ! answer || ! answer.ok ) {
				return;
			}
			kept.delete( key );
			kept.set( key, answer );
			stamps.set( key, stamp || {} );
			while ( kept.size > limit ) {
				const oldest = kept.keys().next().value;
				kept.delete( oldest );
				stamps.delete( oldest );
			}
		},
		/**
		 * What was noted with a kept answer.
		 *
		 * @param {string} key The key.
		 * @return {Object|undefined} The note (changeable in place), or undefined when nothing is kept.
		 */
		stamp: ( key ) => stamps.get( key ),
		/**
		 * Forgets every answer whose key starts with a prefix (a resource after a save).
		 *
		 * @param {string} prefix Key prefix, e.g. 'activity/'.
		 */
		forget( prefix ) {
			[ ...kept.keys() ].forEach( ( key ) => {
				if ( key.startsWith( prefix ) ) {
					kept.delete( key );
					stamps.delete( key );
				}
			} );
		},
		/** Forgets everything (signing out). */
		clear() {
			kept.clear();
			stamps.clear();
		},
		/**
		 * How many answers are kept.
		 *
		 * @return {number} The count.
		 */
		size: () => kept.size,
		/**
		 * A kept answer now, and the current one when it arrives: the operation is asked with the
		 * kept version, and an "unchanged" answer gives back the kept one. An answer holding a
		 * relative time is never given from the store: kept is then undefined.
		 *
		 * @param {Function} ask     The api's ask.
		 * @param {Object}   op      The operation.
		 * @param {Object}   options { signal }.
		 * @return {{ kept: (Object|undefined), fresh: Promise<Object> }} Both answers.
		 */
		revalidate( ask, op, options ) {
			const key = keyOf( op );
			const held = store.get( key );
			// A kept answer with a relative time is not shown, and not reused as "unchanged".
			const before = hasRelative( held ) ? undefined : held;
			const version =
				before && before.meta ? before.meta.version : undefined;
			const asked =
				undefined !== version
					? Object.assign( {}, op, {
							args: Object.assign( {}, op.args, {
								if_version: version,
							} ),
						} )
					: op;
			const fresh = ask( asked, options ).then( ( answer ) => {
				if (
					answer &&
					answer.ok &&
					answer.meta &&
					answer.meta.unchanged &&
					before
				) {
					return before;
				}
				store.set( key, answer );
				return answer;
			} );
			return { kept: before, fresh };
		},
	};
	return store;
}
