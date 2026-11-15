/**
 * The print order view's Activity card (mankai_workspace_porders_render_activity_card(), src/features/print-orders/
 * view-parts.php): each event with its icon, its title and one line holding when it happened (as PHP worded it) and
 * its detail.
 *
 *   <section class="cp-po-side-card cp-po-side-card--activity" aria-labelledby="cp-po-side-activity-heading">
 *     <div class="cp-po-side-card__head"><h2 id="…" class="cp-po-side-card__title">Activity</h2></div>
 *     <div class="cp-po-side-card__body"><ul class="cp-po-side-activity" role="list"><li class="cp-po-side-activity__row">
 *       <span class="cp-po-side-activity__icon cp-po-side-activity__icon--{family}" aria-hidden="true">
 *         <span class="dashicons {icon}"></span></span>
 *       <div class="cp-po-side-activity__main"><p …__title>…</p>[<p …__time>…</p>]</div></li>…</ul></div>
 *   </section>
 */
import { h } from '../../../shell/dom.js';

/**
 * One event.
 *
 * @param {Object} row { title, meta, icon, family }.
 * @return {HTMLElement} The row.
 */
function activityRow( row ) {
	return h(
		'li',
		{ class: 'cp-po-side-activity__row' },
		h(
			'span',
			{
				class:
					'cp-po-side-activity__icon cp-po-side-activity__icon--' +
					row.family,
				'aria-hidden': 'true',
			},
			h( 'span', { class: 'dashicons ' + row.icon } )
		),
		h(
			'div',
			{ class: 'cp-po-side-activity__main' },
			h( 'p', { class: 'cp-po-side-activity__title' }, row.title ),
			'' !== row.meta
				? h( 'p', { class: 'cp-po-side-activity__time' }, row.meta )
				: null
		)
	);
}

/**
 * Draws the card.
 *
 * @param {Object}   data { rows }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function activityCard( data, t ) {
	return h(
		'section',
		{
			class: 'cp-po-side-card cp-po-side-card--activity',
			'aria-labelledby': 'cp-po-side-activity-heading',
		},
		h(
			'div',
			{ class: 'cp-po-side-card__head' },
			h(
				'h2',
				{
					id: 'cp-po-side-activity-heading',
					class: 'cp-po-side-card__title',
				},
				t( 'activity_title' )
			)
		),
		h(
			'div',
			{ class: 'cp-po-side-card__body' },
			0 === data.rows.length
				? h(
						'p',
						{ class: 'cp-po-side-card__muted' },
						t( 'activity_none' )
					)
				: h(
						'ul',
						{ class: 'cp-po-side-activity', role: 'list' },
						...data.rows.map( activityRow )
					)
		)
	);
}
