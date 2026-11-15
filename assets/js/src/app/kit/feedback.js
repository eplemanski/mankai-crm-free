/**
 * The toast and the confirm dialog every staff page already has (cp-portal-toast.js and
 * cp-portal-dialog.js, loaded on every staff page), reached only through shell/legacy.js. The kit draws
 * neither: one owner each.
 */
import {
	showToast,
	confirmChoice,
	offerUndo,
	promptText,
} from '../shell/legacy.js';

/**
 * Offers a delete back (the CRM's Undo toast, cp-undo.js): the toast with Undo the PHP pages show after a delete.
 *
 * @param {Object} offer The write's Undo offer from PHP ({ token, label, seconds }).
 * @return {boolean} Whether it was offered (false: the toast to show instead is the caller's).
 */
export function undoToast( offer ) {
	return offerUndo( offer );
}

/**
 * Shows a toast.
 *
 * @param {Object} spec { variant: success | destructive | error, title, message }.
 */
export function toast( spec ) {
	showToast( spec );
}

/**
 * Asks to confirm, in the CRM's own dialog: the one a PHP link with data-cp-confirm opens.
 *
 * @param {Object} spec { title, message, confirmLabel, danger }.
 * @return {Promise<boolean>} True when confirmed.
 */
export function confirm( spec ) {
	return confirmChoice( spec );
}

/**
 * Asks for a line of text in the CRM's own dialog (a problem note).
 *
 * @param {Object} spec { title, message, placeholder, confirmLabel, cancelLabel }.
 * @return {Promise<string|null>} The text, or null when the person said no.
 */
export function prompt( spec ) {
	return promptText( spec );
}

/**
 * "Reload to continue": the page's nonce was refused (open past its life, or Heartbeat could not keep
 * it fresh). Nothing on screen changes, so what was typed stays; the toast stays until the person
 * reloads or closes it.
 *
 * @param {Object}   spec
 * @param {string}   spec.text     The refusal's words (error_bad_nonce).
 * @param {string}   spec.reload   "Reload".
 * @param {Function} spec.onReload Reloads the page.
 */
export function reloadToContinue( spec ) {
	showToast( {
		variant: 'error',
		title: spec.text,
		actionLabel: spec.reload,
		onAction: spec.onReload,
		durationMs: 0,
	} );
}
