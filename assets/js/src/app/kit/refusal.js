/**
 * What a screen shows a person the door refuses (`forbidden` on its first answer): the words and markup the PHP
 * page printed for that person, drawn into the page's content wrapper. PHP sends the words with the refusal (the
 * operation's `refusal`, src/app/dispatch.php), so the browser decides nothing and knows no money rule. Two looks, as
 * the PHP pages have two: `card` (the shell's own empty card: `div.cp-admin-card > p`, Invoices) and `die`
 * (WordPress's `div.wp-die-message`, Money review).
 */
import { h } from '../shell/dom.js';
import { contentWrap } from './frame.js';

/**
 * Whether an answer is the door's refusal of a person.
 *
 * @param {Object|undefined} answer An operation's result.
 * @return {boolean} True for `forbidden`.
 */
export function isRefusal( answer ) {
	return (
		!! answer &&
		! answer.ok &&
		!! answer.error &&
		'forbidden' === answer.error.code
	);
}

/**
 * Draws the refusal.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} answer The refusal (its error message is the PHP page's words).
 * @param {string} look   `card` or `die`.
 * @return {HTMLElement} What was drawn (the screen removes it when it stops or draws again).
 */
export function drawRefusal( ctx, answer, look ) {
	const words = answer.error.message;
	const el =
		'die' === look
			? h( 'div', { class: 'wp-die-message' }, words )
			: h( 'div', { class: 'cp-admin-card' }, h( 'p', null, words ) );
	contentWrap( ctx.root ).append( el );
	return el;
}
