/**
 * What a screen shows when its data did not come (a `server`, `network` or `blocked` answer): the empty
 * state's look, announced as an alert, with the answer's own message and a way to try again. A PHP page
 * has no such state (it fails as a whole page), so this is the kit's own (CONTRACT section 5).
 */
import { h } from '../shell/dom.js';

/**
 * The error state.
 *
 * @param {Object}   ctx          The screen's context (the retry listener goes through ctx.on()).
 * @param {Object}   spec
 * @param {string}   spec.title   "This page could not be loaded." (shell word loadFailed).
 * @param {string}   spec.text    The answer's message.
 * @param {string}   spec.retry   "Try again" (shell word retry).
 * @param {Function} spec.onRetry Asks again.
 * @param {string}   spec.extra   The page's own classes.
 * @return {HTMLElement} `div.crm-empty.crm-empty--ap-list.cp-app-error[role=alert]`.
 */
export function errorState( ctx, spec ) {
	const again = h(
		'button',
		{ type: 'button', class: 'crm-btn crm-btn--secondary crm-empty__cta' },
		spec.retry
	);
	ctx.on( again, 'click', () => spec.onRetry() );
	return h(
		'div',
		{
			class: [
				'crm-empty crm-empty--ap-list cp-app-error',
				spec.extra || '',
			],
			role: 'alert',
		},
		h( 'span', {
			class: 'dashicons dashicons-warning crm-empty__icon-dash',
			'aria-hidden': 'true',
		} ),
		h( 'p', { class: 'crm-empty__title' }, spec.title ),
		spec.text ? h( 'p', { class: 'crm-empty__text' }, spec.text ) : null,
		again
	);
}
