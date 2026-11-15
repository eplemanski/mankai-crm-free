/**
 * The session view's Activity card (mankai_portal_session_render_activity_card(), src/features/sessions/
 * view-parts.php): the newest rows and, when there are more, a button that opens them all in the activity panel.
 *
 *   <section class="cp-sv-side-card cp-sv-side-card--activity" aria-labelledby="cp-sv-side-activity-heading">
 *     <div class="cp-sv-side-card__head"><h2 id="…" class="cp-sv-side-card__title">Activity</h2>
 *       [<button class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel="activity"
 *          data-cp-panel-title="Activity">View all (7)</button>]</div>
 *     <div class="cp-sv-side-card__body"><ul class="cp-sv-side-activity" role="list"><li class="cp-sv-side-activity__row">
 *       <span class="cp-sv-side-activity__icon cp-sv-side-activity__icon--{family}" aria-hidden="true">
 *         <span class="dashicons {icon}"></span></span>
 *       <div class="cp-sv-side-activity__main"><p …__title>…</p>[<p …__time>…</p>][<p …__desc>…</p>]</div></li>…</ul></div>
 *   </section>
 */
import { h } from '../../../shell/dom.js';

/**
 * One row.
 *
 * @param {Object} row { title, time, desc, icon, family }.
 * @return {HTMLElement} The row.
 */
function activityRow( row ) {
	return h(
		'li',
		{ class: 'cp-sv-side-activity__row' },
		h(
			'span',
			{
				class:
					'cp-sv-side-activity__icon cp-sv-side-activity__icon--' +
					row.family,
				'aria-hidden': 'true',
			},
			h( 'span', { class: 'dashicons ' + row.icon } )
		),
		h(
			'div',
			{ class: 'cp-sv-side-activity__main' },
			h( 'p', { class: 'cp-sv-side-activity__title' }, row.title ),
			'' !== row.time
				? h( 'p', { class: 'cp-sv-side-activity__time' }, row.time )
				: null,
			'' !== row.desc
				? h( 'p', { class: 'cp-sv-side-activity__desc' }, row.desc )
				: null
		)
	);
}

/**
 * The button that opens the whole log, when there is more than the card shows.
 *
 * @param {string}   label The button's text ('' for none).
 * @param {Function} t     The screen's words.
 * @return {?HTMLElement} The button.
 */
function viewAll( label, t ) {
	if ( '' === label ) {
		return null;
	}
	return h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger',
			'data-cp-panel': 'activity',
			'data-cp-panel-title': t( 'activity_title' ),
		},
		label
	);
}

/**
 * Draws the card.
 *
 * @param {Object}   data { rows, all_label }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function activityCard( data, t ) {
	return h(
		'section',
		{
			class: 'cp-sv-side-card cp-sv-side-card--activity',
			'aria-labelledby': 'cp-sv-side-activity-heading',
		},
		h(
			'div',
			{ class: 'cp-sv-side-card__head' },
			h(
				'h2',
				{
					id: 'cp-sv-side-activity-heading',
					class: 'cp-sv-side-card__title',
				},
				t( 'activity_title' )
			),
			viewAll( data.all_label, t )
		),
		h(
			'div',
			{ class: 'cp-sv-side-card__body' },
			0 === data.rows.length
				? h(
						'p',
						{ class: 'cp-sv-side-card__muted' },
						t( 'activity_none' )
					)
				: h(
						'ul',
						{ class: 'cp-sv-side-activity', role: 'list' },
						...data.rows.map( activityRow )
					)
		)
	);
}
