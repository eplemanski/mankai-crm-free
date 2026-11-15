/**
 * The old scripts a screen hosts, as far as an update is concerned (CONTRACT.md section 3, "A tab left open across an
 * update"): each hosted screen adds the stop it already has when it starts its scripts and takes it off when it stops
 * them, and the shell calls every stop still on the list when the server says this tab is on an old build. The
 * stops are the ones the screens use when the person leaves, so nothing about a script changes; after them no hosted
 * script is listening, polling or able to post.
 */

/**
 * Makes a list of stops.
 *
 * @return {{add: Function, stopAll: Function, size: Function}} add( stop ) returns a function that takes it off again;
 *                                                           stopAll() calls each stop once and empties the list.
 */
export function createHostedList() {
	const stops = new Set();
	return {
		add( stop ) {
			stops.add( stop );
			return () => stops.delete( stop );
		},
		stopAll() {
			const all = [ ...stops ];
			stops.clear();
			all.forEach( ( stop ) => {
				try {
					stop();
				} catch {
					// A script that fails to stop must not keep the others running.
				}
			} );
		},
		size: () => stops.size,
	};
}

/** The one list the shell and the hosted screens share. */
export const hostedScripts = createHostedList();
