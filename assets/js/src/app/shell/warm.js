/**
 * Warming the screens' shell facts: a page printed after an update carries the facts (stylesheet, body classes, shell
 * key) of only a few screens, and a visit to a screen without them is a page load (CONTRACT.md section 3, "Getting
 * ready"). Once the first screen is usable and the browser is idle, this asks the `shell` resource for the next few,
 * one request at a time, and puts what comes back into the screens' table, until none is missing. It never touches the
 * screen on show, and it stops at the first failure (a page that is out of date is refused, so nothing more is sent) or when an answer brings nothing new (the click that needs a
 * screen's facts is a page load, as before).
 */

/** More requests than there are screens would only mean something is wrong. */
const MAX_ROUNDS = 40;

/**
 * The routes whose shell key is not known yet.
 *
 * @param {Object} screens mankaiApp.screens.
 * @return {string[]} The routes.
 */
export function missingFacts( screens ) {
	return Object.keys( screens || {} ).filter(
		( route ) => ! screens[ route ] || ! screens[ route ].shell
	);
}

/**
 * Asks for the facts that are missing until there are none.
 *
 * @param {Object}   deps
 * @param {Object}   deps.screens mankaiApp.screens (entries are filled in place, where the router reads them).
 * @param {Function} deps.ask     ( op ) => Promise<Object>: the door's answer to one operation.
 * @param {Function} deps.idle    ( fn ) => void: runs fn when the browser is idle.
 * @return {Promise<Object>} { asked, filled } for the proofs.
 */
export async function warmFacts( deps ) {
	const result = { asked: 0, filled: 0 };
	if ( ! missingFacts( deps.screens ).length ) {
		return result;
	}
	await new Promise( ( go ) => deps.idle( go ) );
	while ( result.asked < MAX_ROUNDS && missingFacts( deps.screens ).length ) {
		result.asked++;
		let answer;
		try {
			answer = await deps.ask( {
				id: 'facts',
				resource: 'shell',
				op: 'facts',
			} );
		} catch {
			return result;
		}
		if ( ! answer || ! answer.ok || ! answer.data ) {
			return result;
		}
		let gained = 0;
		for ( const route of missingFacts( deps.screens ) ) {
			const entry = answer.data[ route ];
			if ( entry && entry.shell && deps.screens[ route ] ) {
				Object.assign( deps.screens[ route ], entry );
				gained++;
			}
		}
		result.filled += gained;
		if ( ! gained ) {
			return result;
		}
	}
	return result;
}

/**
 * Asks for one screen's facts at once: a visit is about to be decided and the page was printed without them. The
 * `facts` operation works that screen out first and alone, so this costs one request and a shell drawn once, not a
 * page load (CONTRACT.md section 3, "Getting ready"). The entry goes into the table where the router reads it.
 *
 * @param {Object}   deps
 * @param {Object}   deps.screens mankaiApp.screens.
 * @param {Function} deps.ask     ( op ) => Promise<Object>: the door's answer to one operation.
 * @param {string}   route        The screen's route.
 * @return {Promise<boolean>} Whether the screen now has its shell key.
 */
export async function learnFacts( deps, route ) {
	const entry = deps.screens[ route ];
	if ( ! entry || entry.shell ) {
		return !! entry;
	}
	let answer;
	try {
		answer = await deps.ask( {
			id: 'facts-' + route,
			resource: 'shell',
			op: 'facts',
			args: { route },
		} );
	} catch {
		return false;
	}
	const got =
		answer && answer.ok && answer.data ? answer.data[ route ] : null;
	if ( ! got || ! got.shell ) {
		return false;
	}
	Object.assign( entry, got );
	return true;
}
