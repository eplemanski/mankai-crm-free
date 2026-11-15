/**
 * While a screen waits for its first answer: a PHP page shows nothing until it arrives either, so the
 * kit shows nothing to the eye and says "Loading…" to a screen reader (the mount's
 * data-mankai-app-state says loading meanwhile).
 */
import { h } from '../shell/dom.js';

/**
 * The loading state.
 *
 * @param {string} text "Loading…" (shell word loading).
 * @return {HTMLElement} `p.screen-reader-text[role=status]`.
 */
export function loadingState( text ) {
	return h(
		'p',
		{ class: 'screen-reader-text cp-app-loading', role: 'status' },
		text
	);
}
