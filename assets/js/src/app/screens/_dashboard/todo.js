/**
 * The To do card (mankai_dashboard_overview_todo_card_html(), overview-todo.php): how much is waiting, the five
 * rows Today's Tasks would take first, and what they leave out. "Open today's tasks" carries the attribute the
 * shell's Today's Tasks script opens its panel for (data-minibrain-open); that script owns the click.
 */
import { h } from '../../shell/dom.js';
import { cardHead } from './card.js';
import { ovIcon } from './icons.js';

/**
 * One row: the whole row is the link.
 *
 * @param {Object} row A row of dashboard.todo.
 * @return {HTMLElement} `li.cp-ov-todo__item`.
 */
function todoRow( row ) {
	return h(
		'li',
		{ class: 'cp-ov-todo__item' },
		h(
			'a',
			{ class: 'cp-ov-todo__row', href: row.url },
			h(
				'span',
				{ class: 'cp-ov-icon cp-ov-icon--sm cp-ov-icon--' + row.tone },
				ovIcon( row.icon )
			),
			h(
				'span',
				{ class: 'cp-ov-todo__main' },
				h( 'span', { class: 'cp-ov-todo__title' }, row.title ),
				row.sub
					? h( 'span', { class: 'cp-ov-todo__sub' }, row.sub )
					: null
			),
			row.pill
				? h(
						'span',
						{
							class: [
								'cp-ov-pill',
								row.pill.tone
									? 'cp-ov-pill--' + row.pill.tone
									: '',
							],
						},
						row.pill.text
					)
				: null,
			ovIcon( 'chevr' )
		)
	);
}

/**
 * The line under the rows: each kind left out, a link to its list or plain words, between dots.
 *
 * @param {Array}    left The kinds (dashboard.todo's left).
 * @param {Function} t    The screen's words.
 * @return {HTMLElement|null} `p.cp-ov-todo__also`, or null when the rows show everything.
 */
function alsoLine( left, t ) {
	if ( ! left.length ) {
		return null;
	}
	const parts = [];
	left.forEach( ( kind, i ) => {
		if ( i ) {
			parts.push( ' ', h( 'span', { 'aria-hidden': 'true' }, '·' ), ' ' );
		}
		parts.push(
			kind.url
				? h( 'a', { href: kind.url }, kind.text )
				: h( 'span', null, kind.text )
		);
	} );
	return h(
		'p',
		{ class: 'cp-ov-todo__also' },
		t( 'also_waiting' ) + ' ',
		parts
	);
}

/**
 * The To do card.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data dashboard.todo's data.
 * @return {HTMLElement} `section.cp-ov-card.cp-ov-card--todo`.
 */
export function todoCard( ctx, data ) {
	const t = ctx.t;
	return h(
		'section',
		{ class: 'cp-ov-card cp-ov-card--todo', 'aria-label': t( 'todo' ) },
		cardHead( {
			icon: 'check',
			tone: 'green',
			title: t( 'todo' ),
			desc: data.desc,
			aside: [
				h(
					'button',
					{
						type: 'button',
						class: 'cp-ov-link',
						'data-minibrain-open': true,
						'aria-haspopup': 'dialog',
					},
					t( 'open_tasks' ),
					ovIcon( 'chevr' )
				),
			],
		} ),
		h(
			'div',
			{ class: 'cp-ov-card__body' },
			data.rows.length
				? h(
						'ul',
						{ class: 'cp-ov-todo__list', role: 'list' },
						data.rows.map( todoRow )
					)
				: h(
						'div',
						{ class: 'cp-ov-todo__empty' },
						h(
							'span',
							{ class: 'cp-ov-icon cp-ov-icon--green' },
							ovIcon( 'check', 2.5 )
						),
						h( 'p', null, t( 'caught_up' ) )
					),
			alsoLine( data.left, t )
		)
	);
}
