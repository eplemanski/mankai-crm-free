/**
 * How a write went, said the way the money pages' scripts say it (coupons.js, gift-cards.js): a toast titled "Done"
 * with the answer's words, or "Error" with the refusal's. After a save the PHP page reloads, so nothing is focused; the
 * screen leaves focus the same way. A refusal the list on show cannot explain any more (the record changed or went
 * elsewhere) asks for the list again.
 */
import { toast } from './feedback.js';

/**
 * Says how it went.
 *
 * @param {Object}                ctx          The screen's context.
 * @param {Object|null|undefined} answer       The write's answer (null: the screen has gone; undefined: a second press).
 * @param {Object}                spec
 * @param {string}                spec.done    "Done".
 * @param {string}                spec.error   "Error".
 * @param {Function}              spec.success ( answer ) => void: says what a success says (default: the toast with
 *                                             the answer's message).
 * @param {Function}              spec.stale   () => void: asks for the list again.
 */
export function reportWrite( ctx, answer, spec ) {
	if ( ! answer ) {
		return;
	}
	if ( ! answer.ok ) {
		toast( {
			variant: 'error',
			title: spec.error,
			message: answer.error.message,
		} );
		if (
			[ 'conflict', 'not_found' ].includes( answer.error.code ) &&
			spec.stale
		) {
			spec.stale();
		}
		return;
	}
	if ( spec.success ) {
		spec.success( answer );
	} else {
		toast( {
			variant: 'success',
			title: spec.done,
			message: answer.meta.message,
		} );
	}
	const active = ctx.root.ownerDocument.activeElement;
	if ( active && ctx.root.contains( active ) ) {
		active.blur();
	}
}
