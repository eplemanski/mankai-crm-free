/**
 * An inline notice after a save (KIT-CATALOG section 24), as the categories page prints it after its
 * redirect, with the dismiss button WordPress's own script adds to an `is-dismissible` notice on a page
 * load (common.js), which is not run for markup drawn later: the kit adds it and owns the click.
 */
import { h } from '../shell/dom.js';

/**
 * The notice's classes and role for its variant.
 *
 * @param {string}  tone    success or error.
 * @param {string}  variant hub (the categories page), page (the session type archive), plain (WordPress's own).
 * @param {boolean} fixed   A notice printed without is-dismissible (no button).
 * @return {Object} { class, role }.
 */
function look( tone, variant, fixed ) {
	const base = 'notice notice-' + tone + ( fixed ? '' : ' is-dismissible' );
	const role = 'error' === tone ? 'alert' : 'status';
	if ( 'plain' === variant ) {
		return { class: base, role: null };
	}
	if ( 'page' === variant ) {
		return {
			class: [
				base + ' cp-portal-notice',
				'success' === tone
					? 'cp-admin-notice cp-admin-notice--success'
					: '',
			],
			role,
		};
	}
	return {
		class: [
			base + ' cp-portal-notice cp-hub-inline-notice cp-admin-notice',
			'cp-admin-notice--' + tone,
		],
		role,
	};
}

/**
 * The notice.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec { tone: success | error, text, dismiss: WordPress's "Dismiss this notice.", look, extra: more classes }.
 *                      look is one of: `hub` (the default: the categories page's inline notice), `page` (the
 *                      session type archive's page notice: no `cp-hub-inline-notice`, and no `cp-admin-notice`
 *                      classes on an error) or `plain` (WordPress's own `notice notice-{tone} is-dismissible`,
 *                      no role, as the website archives print it). `fixed: true` for a notice printed without
 *                      is-dismissible: no dismiss button (Expenses and Payment records).
 * @return {HTMLElement} `div.notice.notice-{tone}.is-dismissible …[role]`.
 */
export function notice( ctx, spec ) {
	const tone = spec.tone || 'success';
	const variant = spec.look || 'hub';
	const close = spec.fixed
		? null
		: h(
				'button',
				{ type: 'button', class: 'notice-dismiss' },
				h( 'span', { class: 'screen-reader-text' }, spec.dismiss )
			);
	const base = look( tone, variant, spec.fixed );
	const box = h(
		'div',
		{
			class: [ base.class, spec.extra || '' ],
			role: base.role,
		},
		h( 'p', null, spec.text ),
		close
	);
	if ( close ) {
		ctx.on( close, 'click', () => box.remove() );
	}
	return box;
}
