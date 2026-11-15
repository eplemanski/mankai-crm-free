/**
 * Coming up: seven day buttons, then the chosen day's sessions (mankai_dashboard_overview_render_coming_up()).
 * A day button shows that day's sessions in place, the way the PHP page's script does (dashboard-board.js,
 * showDay): every row is hidden, the day's first rows (up to the list's limit) are shown, the day's head is
 * filled, and the list ends with the day's "Nothing booked" line or its "N more" line. Every word comes from
 * the answer; nothing is counted or formatted here.
 */
import { h } from '../../shell/dom.js';
import { cardHead, cardLink } from './card.js';
import { ovIcon } from './icons.js';
import { noteRow } from './remind.js';

/**
 * One session row.
 *
 * @param {Object}   row The session (dashboard.coming_up's sessions).
 * @param {Function} t   The screen's words.
 * @return {HTMLElement} `a.cp-ov-session`.
 */
function sessionRow( row, t ) {
	const sub = [];
	if ( row.length ) {
		sub.push( h( 'span', null, row.length ) );
	}
	if ( row.place ) {
		sub.push(
			row.length ? h( 'span', { 'aria-hidden': 'true' }, '·' ) : null,
			ovIcon( 'pin' ),
			h( 'span', null, row.place )
		);
	}
	if ( row.golden ) {
		sub.push(
			row.length || row.place
				? h( 'span', { 'aria-hidden': 'true' }, '·' )
				: null,
			h(
				'span',
				{ class: 'cp-ov-session__gh' },
				ovIcon( 'sun' ),
				t( 'golden_hour' )
			)
		);
	}
	const ready = row.ready.length
		? h(
				'span',
				{ class: 'cp-ov-ready' },
				row.ready.map( ( chip ) =>
					h(
						'span',
						{ class: 'cp-ov-ready__item' },
						h(
							'span',
							{
								class:
									'cp-ov-icon cp-ov-icon--xs cp-ov-icon--' +
									( chip.done ? 'green' : 'amber' ),
							},
							ovIcon( chip.done ? 'check' : 'bang', 3 )
						),
						chip.label
					)
				)
			)
		: null;
	return h(
		'a',
		{
			class: 'cp-ov-session',
			'data-day': row.day,
			href: row.url,
			hidden: row.hidden,
		},
		h(
			'span',
			{
				class: [
					'cp-ov-session__time',
					row.next ? 'cp-ov-session__time--next' : '',
				],
			},
			h( 'b', { class: 'cp-ov-session__clock' }, row.clock ),
			row.ampm
				? h( 'small', { class: 'cp-ov-session__ampm' }, row.ampm )
				: null
		),
		h(
			'span',
			{ class: 'cp-ov-session__main' },
			h( 'span', { class: 'cp-ov-session__title' }, row.title ),
			h(
				'span',
				{ class: 'cp-ov-session__meta' },
				h( 'span', { class: 'cp-ov-session__sub' }, sub ),
				ready
			)
		),
		h(
			'span',
			{ class: 'cp-ov-session__right' },
			row.pill
				? h(
						'span',
						{ class: 'cp-ov-pill cp-ov-pill--' + row.pill.tone },
						row.pill.text
					)
				: null,
			ovIcon( 'chevr' )
		)
	);
}

/**
 * The line that ends a day's list: "Nothing booked today." or "2 more sessions this day · View all".
 *
 * @param {Object}   day The day.
 * @param {string}   cal The calendar's address.
 * @param {Function} t   The screen's words.
 * @return {HTMLElement|null} The line, or null when the day's sessions all fit.
 */
function dayFoot( day, cal, t ) {
	if ( ! day.count ) {
		return h( 'p', { class: 'cp-ov-empty' }, day.empty );
	}
	return day.more
		? h(
				'p',
				{ class: 'cp-ov-more' },
				day.more + ' · ',
				h( 'a', { href: cal }, t( 'view_all' ) )
			)
		: null;
}

/**
 * One day button.
 *
 * @param {Object} day A day of dashboard.coming_up.
 * @return {HTMLElement} `button.cp-ov-day`.
 */
function dayButton( day ) {
	return h(
		'button',
		{
			type: 'button',
			class: [
				'cp-ov-day',
				day.count ? 'has-items' : '',
				day.on ? 'is-on' : '',
			],
			'data-day': day.ymd,
			'data-label': day.label,
			'data-name': day.name,
			'data-date': day.date,
			'data-count': day.count_text,
			'aria-pressed': day.on ? 'true' : 'false',
		},
		h( 'small', { class: 'cp-ov-day__dow' }, day.dow ),
		h( 'b', { class: 'cp-ov-day__num' }, day.day )
	);
}

/**
 * Shows a day, as dashboard-board.js showDay() does: its button pressed, every row hidden and then the day's
 * first rows (up to the limit) shown, the day's head filled, the list's last line replaced.
 *
 * @param {Object}   parts { buttons, rows, list, name, date, count, foot }.
 * @param {Object}   data  dashboard.coming_up's data.
 * @param {number}   index The day.
 * @param {Function} t     The screen's words.
 */
function showDay( parts, data, index, t ) {
	const day = data.days[ index ];
	parts.buttons.forEach( ( button, i ) => {
		button.classList.toggle( 'is-on', i === index );
		button.setAttribute( 'aria-pressed', i === index ? 'true' : 'false' );
	} );
	let shown = 0;
	parts.rows.forEach( ( row, i ) => {
		row.hidden = true;
		if ( data.sessions[ i ].day === day.ymd ) {
			row.hidden = shown >= data.limit;
			shown++;
		}
	} );
	if ( parts.foot ) {
		parts.foot.remove();
	}
	parts.name.textContent = day.name;
	parts.date.textContent = day.date;
	parts.count.textContent = day.count_text;
	parts.count.hidden = ! day.count;
	parts.foot = dayFoot( day, data.calendar_url, t );
	if ( parts.foot ) {
		parts.list.append( parts.foot );
	}
}

/**
 * The Coming up card: the days, the day's sessions, then under them the Golden hour note while it is due (the PHP
 * page's mankai_dashboard_overview_coming_up_footer action) and the `coming-up-footer` slot.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data dashboard.coming_up's data.
 * @return {HTMLElement} `section.cp-ov-card.cp-ov-card--coming`.
 */
export function comingUpCard( ctx, data ) {
	const t = ctx.t;
	const chosen = data.days.find( ( day ) => day.on ) || data.days[ 0 ];
	const parts = {
		buttons: data.days.map( dayButton ),
		rows: data.sessions.map( ( row ) => sessionRow( row, t ) ),
		name: h( 'b', { 'data-dayhead-name': true }, chosen.name ),
		date: h( 'span', { 'data-dayhead-date': true }, chosen.date ),
		count: h(
			'span',
			{
				class: 'cp-ov-count',
				'data-dayhead-count': true,
				hidden: ! chosen.count,
			},
			chosen.count_text
		),
		foot: dayFoot( chosen, data.calendar_url, t ),
	};
	parts.list = h(
		'div',
		{
			class: 'cp-ov-sessions',
			'data-limit': String( data.limit ),
			'data-cal': data.calendar_url,
		},
		parts.rows,
		parts.foot
	);
	parts.buttons.forEach( ( button, i ) =>
		ctx.on( button, 'click', () => showDay( parts, data, i, t ) )
	);
	return h(
		'section',
		{ class: 'cp-ov-card cp-ov-card--coming' },
		cardHead( {
			icon: 'calendar',
			tone: '',
			title: t( 'coming_up' ),
			desc: data.desc,
			aside: [ cardLink( data.calendar_url, t( 'calendar' ) ) ],
		} ),
		h(
			'div',
			{ class: 'cp-ov-card__body' },
			h(
				'div',
				{
					class: 'cp-ov-days',
					role: 'group',
					'aria-label': t( 'pick_day' ),
				},
				parts.buttons
			),
			h(
				'div',
				{ class: 'cp-ov-dayhead' },
				parts.name,
				parts.date,
				parts.count
			),
			parts.list,
			data.note ? noteRow( data.note ) : null,
			ctx.slots ? ctx.slots.get( 'coming-up-footer' ) : null
		)
	);
}
