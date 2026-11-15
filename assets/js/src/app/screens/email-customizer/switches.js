/**
 * The Emails list's on/off switches (assets/js/email-list-toggles.js on the PHP page): a change saves at once, says so
 * in a toast, and a save that fails puts the switch back and says why. One save at a time per switch: a second flip while
 * the first is on its way is undone. The list is not drawn again after a save, as the page does not reload: the switch
 * is where the person left it and the row takes the version the write answered with.
 */
import { ActionIds } from '../../shell/api.js';
import { toast } from '../../kit/feedback.js';
import { isBusy } from '../../kit/busy.js';

const RESOURCE = 'email-customizer';

/**
 * The switches of a screen.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onStale () => void: asks for the list again (the email changed or went elsewhere).
 * @return {Object} { watch( row ) => ( input ) => input, bind() }.
 */
export function createSwitches( ctx, onStale ) {
	const switches = new WeakMap();
	const ids = new ActionIds();
	const t = ctx.t;

	const failed = ( input, on, message ) => {
		input.checked = ! on;
		toast( {
			variant: 'error',
			title: t( 'error_title' ),
			message: message || t( on ? 'still_off' : 'still_on' ),
		} );
	};

	const save = async ( row, input ) => {
		const on = input.checked;
		const action = JSON.stringify( [ row.key, row.wp, on ] );
		input.setAttribute( 'aria-busy', 'true' );
		let answer = null;
		try {
			answer = await ctx.ask( {
				id: 'toggle',
				resource: RESOURCE,
				op: 'toggle',
				args: {
					key: row.key,
					wp: row.wp,
					enabled: on,
					version: row.version,
					request_id: ids.of( action ),
				},
			} );
		} catch {
			return; // The screen was left.
		} finally {
			input.removeAttribute( 'aria-busy' );
		}
		ids.settle( action, answer );
		if ( answer.ok ) {
			Object.assign( row, answer.data );
			toast( {
				variant: 'success',
				title: t( on ? 'on' : 'off' ),
				message: answer.meta.message,
			} );
			return;
		}
		failed( input, on, '' );
		if ( [ 'conflict', 'not_found' ].includes( answer.error.code ) ) {
			onStale();
		}
	};

	return {
		/**
		 * Notes that a switch is an email's.
		 *
		 * @param {Object} row The email.
		 * @return {Function} ( input ) => input.
		 */
		watch: ( row ) => ( input ) => {
			switches.set( input, row );
			return input;
		},
		/** Listens for a change of any switch on the screen. */
		bind() {
			ctx.on( ctx.root, 'change', ( event ) => {
				const input =
					event.target instanceof Element ? event.target : null;
				const row = input && switches.get( input );
				if ( ! row ) {
					return;
				}
				if ( isBusy( input ) ) {
					input.checked = ! input.checked;
					return;
				}
				save( row, input );
			} );
		},
	};
}
