/**
 * Saving the shell's Record payment form on this screen (src/shared/quick-create-payment-modal.php, its
 * script assets/js/quick-create-payment.js, printed by the shell on every route). The form's script keeps
 * the form (open, fill, Full amount, Change, its own checks) and, before it posts, asks the page whether it
 * saves the payment itself (the cancelable event cp:record-payment-save). This screen does: through
 * `payment-records.record`, the same save function as the form's handler, with a request id the same press
 * keeps until it has a definitive answer. On success the form closes, the toast the PHP page shows after
 * its reload is shown, and the list is asked again in place; a refusal goes back to the form, which shows
 * it as it shows its handler's.
 */
import { busy } from '../../kit/busy.js';
import { toast } from '../../kit/feedback.js';
import { writeOp } from './state.js';

/**
 * Binds the form's hand-off.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   ids     The screen's ActionIds.
 * @param {Function} onSaved Called after a payment was recorded (the list is asked again).
 */
export function bindRecord( ctx, ids, onSaved ) {
	const t = ctx.t;
	const doc = ctx.root.ownerDocument;
	ctx.on( doc, 'cp:record-payment-save', async ( event ) => {
		const detail = event.detail || {};
		const fields = detail.fields || {};
		event.preventDefault();
		const args = {
			project_id: Number( fields.project_id || 0 ),
			amount: String( fields.amount || '' ),
			paid_at: String( fields.paid_at || '' ),
			payment_method: String( fields.payment_method || '' ),
			payment_note: String( fields.payment_note || '' ),
		};
		if ( undefined !== fields.send_receipt ) {
			args.send_receipt = '1' === String( fields.send_receipt );
		}
		const action = JSON.stringify( [ 'record', args ] );
		const answer = await busy( detail.button || null, () =>
			ctx
				.ask( writeOp( 'record', args, ids.of( action ) ) )
				.catch( () => null )
		);
		if ( undefined === answer ) {
			return;
		}
		ids.settle( action, answer );
		if ( answer && answer.ok ) {
			detail.done( { success: true, stay: true, data: answer.data } );
			toast( {
				variant: 'success',
				title: t( 'recorded_title' ),
				message: t( 'recorded' ),
				suggestion: answer.data.clamped
					? t( 'recorded_clamped' )
					: undefined,
			} );
			onSaved();
			return;
		}
		// No answer at all: the form says its own "Request failed." as it does when its handler cannot be reached.
		detail.done( {
			success: false,
			data:
				answer && answer.error ? { message: answer.error.message } : {},
		} );
	} );
}
