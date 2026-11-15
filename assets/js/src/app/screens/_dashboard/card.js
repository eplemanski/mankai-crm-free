/**
 * What every Overview card shares: its head (mankai_dashboard_overview_card_head(), overview-sections.php)
 * and the frame a card is drawn in, which shows the kit's error state when its data did not come.
 */
import { h } from '../../shell/dom.js';
import { errorState } from '../../kit/error-state.js';
import { ovIcon } from './icons.js';

/**
 * A card's head: its icon in a circle, the title and the line under it, and what sits on its right.
 *
 * @param {Object}     spec
 * @param {string}     spec.icon     Icon key.
 * @param {string}     spec.tone     The circle's colour ('' for the plain one).
 * @param {string}     spec.title    Title.
 * @param {string}     spec.desc     The line under it ('' for none).
 * @param {Object}     spec.descAttr An attribute the line carries for the page's own script, or none.
 * @param {Array|null} spec.aside    What the right side holds, or null for no right side.
 * @return {HTMLElement} `header.cp-ov-card__head`.
 */
export function cardHead( spec ) {
	return h(
		'header',
		{ class: 'cp-ov-card__head' },
		h(
			'span',
			{
				class: [
					'cp-ov-icon',
					spec.tone ? 'cp-ov-icon--' + spec.tone : '',
				],
			},
			ovIcon( spec.icon )
		),
		h(
			'div',
			{ class: 'cp-ov-card__heading' },
			h( 'h2', { class: 'cp-ov-card__title' }, spec.title ),
			spec.desc
				? h(
						'p',
						{
							class: 'cp-ov-card__desc',
							...( spec.descAttr || {} ),
						},
						spec.desc
					)
				: null
		),
		spec.aside
			? h( 'div', { class: 'cp-ov-card__aside' }, spec.aside )
			: null
	);
}

/**
 * A link on a card's right side with a chevron: Calendar, Full stats, All activity.
 *
 * @param {string} href  Where it goes.
 * @param {string} label Its words.
 * @return {HTMLElement} `a.cp-ov-link`.
 */
export function cardLink( href, label ) {
	return h( 'a', { class: 'cp-ov-link', href }, label, ovIcon( 'chevr' ) );
}

/**
 * A card whose data did not come: a card frame holding the kit's error state, with its way to ask again.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {string}   cls     The card's own class ('' for none).
 * @param {Object}   answer  The refused answer.
 * @param {Function} onRetry Asks again.
 * @return {HTMLElement} `section.cp-ov-card`.
 */
export function cardError( ctx, cls, answer, onRetry ) {
	return h(
		'section',
		{ class: [ 'cp-ov-card', cls ] },
		h(
			'div',
			{ class: 'cp-ov-card__body' },
			errorState( ctx, {
				// The shell's own words when the screen's did not come either.
				title: ctx.t( 'card_error_title' ) || ctx.t( 'load_failed' ),
				text: answer && answer.error ? answer.error.message : '',
				retry: ctx.t( 'retry' ),
				onRetry,
			} )
		)
	);
}
