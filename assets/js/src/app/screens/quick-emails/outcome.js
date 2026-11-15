/**
 * What a write says when it is answered: the toast the PHP page shows for a save or a delete (its own
 * words, from the resource's strings), and the toast and fields for a refusal (assets/js/quick-emails.js
 * showError()).
 */
import { toast } from '../../kit/feedback.js';

/**
 * The toast for a write that went through.
 *
 * @param {Function} t     Words.
 * @param {string}   saved What it did: added, saved or deleted.
 */
export function saidDone( t, saved ) {
	if ( 'deleted' === saved ) {
		toast( {
			variant: 'destructive',
			title: t( 'toast_deleted' ),
			message: t( 'deleted_message' ),
		} );
		return;
	}
	toast( {
		variant: 'success',
		title: t( 'toast_saved' ),
		message: t( 'saved_message' ),
	} );
}

/**
 * A refused write: says why in a toast and answers what the dialog and the list need.
 *
 * @param {Function} t      Words.
 * @param {Object}   answer The refusal ({ ok: false, error }).
 * @return {Object} The refusal's fields, with `current` (the template as it now is) after a conflict.
 */
export function refusal( t, answer ) {
	toast( {
		variant: 'error',
		title: t( 'toast_error' ),
		message: answer.error.message,
	} );
	const fields = Object.assign( {}, answer.error.fields || {} );
	if ( answer.error.current ) {
		fields.current = answer.error.current;
	}
	return fields;
}
