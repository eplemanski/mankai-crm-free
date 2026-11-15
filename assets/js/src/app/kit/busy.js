/**
 * A control while its write is in flight: disabled and aria-busy until the answer, so a double click
 * (or Enter pressed twice) never sends the action twice. The CRM's disabled button look shows it; no
 * spinner, as on the PHP pages, where the page reloads instead.
 */

/**
 * Whether a control's action is in flight.
 *
 * @param {Element|null} control The control.
 * @return {boolean} True while it is.
 */
export function isBusy( control ) {
	return Boolean( control ) && 'true' === control.getAttribute( 'aria-busy' );
}

/**
 * Runs a control's action with the control busy until it settles. A control already busy runs
 * nothing.
 *
 * @param {Element|null} control The control that started it (a button, or null).
 * @param {Function}     run     () => Promise: the action.
 * @return {Promise<*>} The action's answer; undefined when the control was already busy.
 */
export async function busy( control, run ) {
	if ( isBusy( control ) ) {
		return undefined;
	}
	const wasDisabled = control ? control.disabled : false;
	if ( control ) {
		control.setAttribute( 'aria-busy', 'true' );
		control.disabled = true;
	}
	try {
		return await run();
	} finally {
		if ( control ) {
			control.removeAttribute( 'aria-busy' );
			control.disabled = wasDisabled;
		}
	}
}
