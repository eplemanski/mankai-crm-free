/**
 * Counting the files (assets/js/files-home.js on the PHP page): "Count again" starts a whole count; a count that
 * is still running when the page opens carries on. Each step is one short write that does a slice of the count
 * and says how far it is; when the last folder is counted the screen asks for the home again.
 */
import { writeOp } from '../../kit/list-screen.js';
import { ActionIds } from '../../shell/api.js';

const RESOURCE = 'files';

/**
 * Makes the counter.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} parts { say( percent ), start(), stop( failed ), done() }: how the screen shows it.
 * @return {Object} { run( start ), running() }.
 */
export function createCounter( ctx, parts ) {
	const ids = new ActionIds();
	let busy = false;
	let step = 0;

	/**
	 * One step, then the next until the count is done.
	 *
	 * @param {boolean} start Begin a whole count first.
	 * @return {Promise<void>} Resolves when the count is done, or has stopped.
	 */
	async function walk( start ) {
		const key = 'count:' + ++step;
		const answer = await ctx
			.ask( writeOp( RESOURCE, 'count', { start }, ids.of( key ) ) )
			.catch( () => null );
		if ( ! answer ) {
			throw new Error( 'count' ); // The screen was left, or the request failed.
		}
		ids.settle( key, answer );
		if ( ! answer.ok ) {
			throw new Error( 'count' );
		}
		if ( answer.data.running ) {
			parts.say( answer.data.percent );
			return walk( false );
		}
		return null;
	}

	return {
		running: () => busy,
		async run( start ) {
			if ( busy ) {
				return;
			}
			busy = true;
			parts.start();
			parts.say( 0 );
			try {
				await walk( start );
				busy = false;
				parts.done();
			} catch {
				busy = false;
				parts.stop();
			}
		},
	};
}
