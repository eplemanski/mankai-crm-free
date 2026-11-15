/**
 * The Storage tile's "Plan size" (assets/js/files-home.js on the PHP page): the CRM's shared question with one
 * field. The server reads what was typed; saved, the home is asked for again with what is left of the plan.
 */
import { writeOp } from '../../kit/list-screen.js';
import { ActionIds } from '../../shell/api.js';
import { promptValue, alertMessage } from '../../shell/legacy.js';

const RESOURCE = 'files';

/**
 * Binds the button.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {HTMLElement} button The Plan size button.
 * @param {Object}      plan   The home's `plan` ({ set, value }).
 * @param {Function}    saved  Called when the size was saved (asks for the home again).
 */
export function bindPlan( ctx, button, plan, saved ) {
	const t = ctx.t;
	const ids = new ActionIds();
	const failed = ( message ) =>
		alertMessage( {
			title: t( 'plan_hint' ),
			message: String( message || t( 'plan_failed' ) ),
		} );

	/**
	 * Saves what was typed.
	 *
	 * @param {string} typed The size.
	 * @return {Promise<void>} Resolves when answered.
	 */
	async function save( typed ) {
		const key = JSON.stringify( [ 'plan', typed ] );
		const answer = await ctx
			.ask( writeOp( RESOURCE, 'plan', { size: typed }, ids.of( key ) ) )
			.catch( () => null );
		if ( ! answer ) {
			return;
		}
		ids.settle( key, answer );
		if ( answer.ok ) {
			saved();
		} else {
			failed( answer.error && answer.error.message );
		}
	}

	if ( ! promptValue ) {
		return;
	}
	ctx.on( button, 'click', () => {
		const asked = promptValue( {
			title: t( 'plan_hint' ),
			message: t( 'plan_message' ),
			placeholder: t( 'plan_example' ),
			value: plan.value || '',
			confirmLabel: t( 'plan_save' ),
			cancelLabel: t( 'plan_cancel' ),
		} );
		if ( ! asked ) {
			return;
		}
		asked.then( ( typed ) => {
			if ( null !== typed && undefined !== typed ) {
				save( String( typed ) );
			}
		} );
	} );
}
