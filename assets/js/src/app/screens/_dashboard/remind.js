/**
 * The row at the bottom of a card that asks the studio to switch something on or deal with a note: an icon, a title
 * and one line, then what sits at the right. One drawing for the payment reminders row under Quick actions and the
 * Golden hour note under Coming up, as mankai_dashboard_overview_render_remind_row() is for the PHP page
 * (src/features/dashboard/overview-page.php).
 */
import { h } from '../../shell/dom.js';
import { ovIcon } from './icons.js';

/**
 * The row.
 *
 * @param {Object}      row   { id, icon, title, desc }.
 * @param {HTMLElement} atEnd What sits at the right (a form, or the `div.cp-ov-remind__actions` of links).
 * @return {HTMLElement} `div.cp-ov-remind`.
 */
export function remindRow( row, atEnd ) {
	return h(
		'div',
		{ class: 'cp-ov-remind', id: row.id },
		h( 'span', { class: 'cp-ov-remind__icon' }, ovIcon( row.icon, 1.8 ) ),
		h(
			'div',
			{ class: 'cp-ov-remind__text' },
			h( 'p', { class: 'cp-ov-remind__title' }, row.title ),
			h( 'p', { class: 'cp-ov-remind__desc' }, row.desc )
		),
		atEnd
	);
}

/**
 * The Golden hour note's row: its buttons are links (the settings page, and Dismiss, which the server answers
 * and sends the person back from).
 *
 * @param {Object} note dashboard.coming_up's note: { id, icon, title, desc, actions: [ { label, url, variant } ] }.
 * @return {HTMLElement} `div.cp-ov-remind`.
 */
export function noteRow( note ) {
	return remindRow(
		note,
		h(
			'div',
			{ class: 'cp-ov-remind__actions' },
			note.actions.map( ( action ) =>
				h(
					'a',
					{
						class:
							'crm-btn crm-btn--' +
							action.variant +
							' crm-btn--sm',
						href: action.url,
					},
					action.label
				)
			)
		)
	);
}
