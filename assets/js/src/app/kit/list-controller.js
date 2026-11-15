/**
 * What a paged list screen with writes does between its view and its resource (the Coupons and Gift cards screens):
 * the first draw from the answers PHP printed with the page, a new view asked in place (from the list itself, so the
 * remembered view is not applied: src/app/list-memory.php), the remembered view written into the address after a
 * plain visit, and a write sent first in a request with the list after it, so one request saves and redraws.
 *
 * A write keeps its request id until a definitive answer (a retry of the same action never writes twice) and the
 * control that started it is busy until then (a second press sends nothing; kit/busy.js). A refused nonce or a
 * signed-out answer leaves what is on screen as it is: the shell says what to do.
 */
import { busy } from './busy.js';
import { ActionIds } from '../shell/api.js';

/**
 * Whether an answer leaves the screen as it is: signed out, or a refused nonce.
 *
 * @param {Object} answer An operation's answer.
 * @return {boolean} True when it does.
 */
function keepsScreen( answer ) {
	const code = answer && ! answer.ok && answer.error ? answer.error.code : '';
	return 'signed_out' === code || 'bad_nonce' === code;
}

/**
 * The address of the view a list answered with (meta.params, in the order PHP writes them), keeping the renderer
 * switch the address had.
 *
 * @param {string} base   The list's address (meta.base).
 * @param {Object} view   meta.params.
 * @param {Object} params The address's query now.
 * @return {string} The address.
 */
function viewAddress( base, view, params ) {
	const url = new URL( base, window.location.href );
	Object.keys( view ).forEach( ( name ) =>
		url.searchParams.set( name, view[ name ] )
	);
	if ( undefined !== params.mankai_app ) {
		url.searchParams.set( 'mankai_app', params.mankai_app );
	}
	return url.href;
}

/**
 * The controller, one per screen.
 */
class ListController {
	/**
	 * @param {Object}   ctx           The screen's context.
	 * @param {Object}   spec
	 * @param {string}   spec.resource The resource (its list and strings operations).
	 * @param {Function} spec.draw     ( list ) => void: draws a list answer (ok or not).
	 */
	constructor( ctx, spec ) {
		this.ctx = ctx;
		this.spec = spec;
		this.params = ctx.params;
		this.asked = 0;
		this.haveWords = false;
		this.fromList = false;
		this.drawn = false;
		this.ids = new ActionIds();
	}

	/**
	 * The list operation for the view on show.
	 *
	 * @param {boolean} onList Asked from the list itself (no remembered view is applied).
	 * @return {Object} The operation.
	 */
	listOp( onList ) {
		const args = Object.assign( {}, this.params );
		delete args.mankai_app;
		if ( onList ) {
			args.from_list = true;
		}
		return { id: 'list', resource: this.spec.resource, op: 'list', args };
	}

	/**
	 * Draws a list answer and says how it went; after a plain visit answered with the remembered view, the address
	 * says so, as the PHP page's does (list-memory.js puts the restored address in place).
	 *
	 * @param {Object} list The list answer.
	 */
	show( list ) {
		const ctx = this.ctx;
		if ( keepsScreen( list ) && this.drawn ) {
			ctx.setState( 'ready' );
			return;
		}
		this.drawn = true;
		this.spec.draw( list );
		const meta = list.ok ? list.meta : null;
		const params = this.params;
		const bare = ! Object.keys( params ).some(
			( k ) => 'mankai_app' !== k && '' !== String( params[ k ] )
		);
		if (
			meta &&
			bare &&
			meta.params &&
			Object.keys( meta.params ).length
		) {
			ctx.replaceAddress( viewAddress( meta.base, meta.params, params ) );
			this.params = Object.assign( {}, meta.params );
			if ( undefined !== params.mankai_app ) {
				this.params.mankai_app = params.mankai_app;
			}
		}
		ctx.redrawn();
		ctx.setState( list.ok ? 'ready' : 'error' );
	}

	/**
	 * Asks for the view (and the words, the first time) and draws the answer.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async load( first ) {
		const id = ++this.asked;
		this.ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			const ops = [ this.listOp( this.fromList ) ];
			if ( ! this.haveWords ) {
				ops.push( {
					id: 'strings',
					resource: this.spec.resource,
					op: 'strings',
				} );
			}
			try {
				results = await this.ctx.ask( ops );
			} catch {
				return; // The screen was left: nothing to draw.
			}
		}
		if ( id !== this.asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			this.ctx.addStrings( results.strings.data );
			this.haveWords = true;
		}
		this.show( results.list );
	}

	start() {
		const first = this.ctx.first;
		return this.load( first && first.list ? first : null );
	}

	stop() {
		this.asked++;
	}

	update( next ) {
		this.params = next;
		this.fromList = true; // A new view of this list, asked on the list itself.
		return this.load( null );
	}

	refresh() {
		return this.load( null );
	}

	/**
	 * One write, then the list as it now is, in one request.
	 *
	 * @param {string}       op      The write operation.
	 * @param {Object}       args    Its arguments.
	 * @param {Element|null} control The control that started it.
	 * @param {Object}       options { plain: the list after it is the plain one, as a page that redirects to its list
	 *                               after a write shows it: no filter, the remembered view applied }.
	 * @return {Promise<Object|null|undefined>} The write's answer; null when the screen has gone; undefined when the
	 *                                          control was already busy.
	 */
	async write( op, args, control, options = {} ) {
		const action = JSON.stringify( [ op, args ] );
		const write = {
			id: 'write',
			resource: this.spec.resource,
			op,
			args: Object.assign( {}, args, {
				request_id: this.ids.of( action ),
			} ),
		};
		// The list on show after it, asked from itself: no remembered view is applied.
		const plain = Boolean( options.plain );
		const before = this.params;
		if ( plain ) {
			this.params =
				undefined === before.mankai_app
					? {}
					: { mankai_app: before.mankai_app };
		}
		const ops = [ write, this.listOp( ! plain ) ];
		// The mount says `loading` until the answer is drawn, as for any other request.
		const results = await busy( control, () => {
			this.ctx.setState( 'loading' );
			return this.ctx.ask( ops ).catch( () => null );
		} );
		if ( undefined === results || ! results ) {
			this.params = before;
		}
		if ( undefined === results ) {
			return results; // A second press: nothing was sent.
		}
		if ( ! results ) {
			this.ctx.setState( 'ready' );
			return results;
		}
		this.ids.settle( action, results.write );
		if ( results.write.ok ) {
			this.asked++;
			this.show( results.list );
		} else {
			this.params = before;
			this.ctx.setState( 'ready' );
		}
		return results.write;
	}
}

/**
 * The controller for a screen.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec { resource, draw( list ) }.
 * @return {ListController} { start(), stop(), update( params ), refresh(), write( op, args, control ) }.
 */
export function listController( ctx, spec ) {
	return new ListController( ctx, spec );
}
