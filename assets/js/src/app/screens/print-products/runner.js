/**
 * What the print catalog's two views share: asking the resource for the screen (and its words, the first time),
 * drawing the answer or the error state, and one write at a time with the request id of the user action kept across
 * a retry.
 */
import { busy } from '../../kit/busy.js';
import { errorState } from '../../kit/error-state.js';
import { writeOp } from '../../kit/list-screen.js';
import { ActionIds } from '../../shell/api.js';

/**
 * The runner of one screen.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} cfg { resource, read (the read operation and its result id), readArgs( params ) }.
 * @return {Object} { cfg, params, view, load( first ), write( op, args, control ), stop() }. The view is set by the
 *                  caller: { draw( answer ), fail( answer ), remove() }.
 */
export function createRunner( ctx, cfg ) {
	const ids = new ActionIds();
	let asked = 0;
	let haveWords = false;
	let failed = null;
	const runner = { cfg, params: ctx.params, view: null };

	const readOps = () => {
		const ops = [
			{
				id: cfg.read,
				resource: cfg.resource,
				op: cfg.read,
				args: cfg.readArgs( runner.params ),
			},
		];
		if ( ! haveWords ) {
			ops.push( {
				id: 'strings',
				resource: cfg.resource,
				op: 'strings',
			} );
		}
		return ops;
	};

	/**
	 * Draws a read's answer, or the error state.
	 *
	 * @param {Object} answer The read's answer.
	 */
	const show = ( answer ) => {
		if ( failed ) {
			failed.remove();
			failed = null;
		}
		if ( answer.ok ) {
			runner.view.draw( answer );
			ctx.setState( 'ready' );
			return;
		}
		if ( runner.view.fail && runner.view.fail( answer ) ) {
			return;
		}
		failed = errorState( ctx, {
			title: ctx.t( 'load_failed' ),
			text: answer.error.message,
			retry: ctx.t( 'retry' ),
			onRetry: () => runner.load( null ),
		} );
		( runner.view.page || ctx.root ).append( failed );
		ctx.setState( 'error' );
	};

	runner.load = async ( first ) => {
		const id = ++asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( readOps() );
			} catch {
				return;
			}
		}
		if ( id === asked ) {
			if ( results.strings && results.strings.ok ) {
				ctx.addStrings( results.strings.data );
				haveWords = true;
			}
			show( results[ cfg.read ] );
		}
	};

	/**
	 * One write. The control is busy until the answer; the action keeps its request id until a definitive answer.
	 *
	 * @param {string}  op      The write operation.
	 * @param {Object}  args    Its arguments.
	 * @param {Element} control The control that started it.
	 * @return {Promise<Object|undefined>} The answer, or undefined when the control was busy or the screen has gone
	 *                                     (a lost answer: undefined, so the same action can be tried again).
	 */
	runner.write = async ( op, args, control ) => {
		const action = JSON.stringify( [ op, args ] );
		const answer = await busy( control, () =>
			ctx
				.ask( writeOp( cfg.resource, op, args, ids.of( action ) ) )
				.catch( () => null )
		);
		if ( undefined === answer || null === answer ) {
			return undefined;
		}
		ids.settle( action, answer );
		asked++;
		return answer;
	};

	runner.stop = () => {
		asked++;
		if ( runner.view ) {
			runner.view.remove();
		}
	};
	return runner;
}
