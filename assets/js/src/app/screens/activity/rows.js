/**
 * Activity's rows (list-rows.php, mankai_portal_activity_list_row_html()), drawn by id: when the rows
 * are the same events, only a row whose data changed is drawn again; other rows are new rows.
 */
import { h, swap, replaceKids } from '../../shell/dom.js';
import { cell } from '../../kit/cell.js';
import { avatar } from '../../kit/avatar.js';
import { serverHtml } from '../../kit/server-html.js';
import { keyOf } from '../../kit/list-screen.js';

/**
 * One event's row.
 *
 * @param {Object}   r The event (mankai_app_shape_activity_row()).
 * @param {Function} t Words.
 * @return {HTMLElement} The `<tr>`.
 */
export function eventRow( r, t ) {
	const who = r.who;
	const sentence = serverHtml( r.what.html );
	const time = r.when.clock
		? h(
				'time',
				{ datetime: r.when.raw, title: r.when.text },
				h( 'span', { class: 'cp-act-day' }, r.when.day ),
				h( 'span', { class: 'cp-act-clock' }, r.when.clock )
			)
		: '-';
	const name = who.url
		? h( 'a', { class: 'cp-act-who__name', href: who.url }, who.name )
		: h( 'span', { class: 'cp-act-who__name' }, who.name );
	return h(
		'tr',
		null,
		cell( { cls: 'cp-act-when', label: t( 'col_when' ) }, time ),
		cell(
			{ cls: 'cp-act-who', label: t( 'col_who' ) },
			h(
				'span',
				{ class: 'cp-act-who__cell' },
				h(
					'span',
					{ class: 'cp-act-who__avatar', 'aria-hidden': 'true' },
					avatar( who.avatar )
				),
				h(
					'span',
					{ class: 'cp-act-who__text' },
					name,
					who.role
						? h( 'span', { class: 'cp-act-who__role' }, who.role )
						: null
				)
			)
		),
		cell(
			{ cls: 'cp-act-what', label: t( 'col_what' ) },
			r.url
				? h( 'a', { class: 'cp-act-link', href: r.url }, sentence )
				: sentence
		),
		cell( { cls: 'cp-act-kind', label: t( 'col_kind' ) }, r.kind.text ),
		cell(
			{ cls: 'cp-act-open', label: t( 'col_record' ) },
			r.url
				? h(
						'a',
						{ class: 'cp-act-open__link', href: r.url },
						t( 'open' )
					)
				: null
		)
	);
}

/**
 * Draws the rows into the body: the same events keep their rows (a changed one is replaced), other
 * events are drawn new.
 *
 * @param {HTMLElement} tbody The body.
 * @param {Object[]}    drawn What is drawn now: [ { id, key, el } ] (from the last call).
 * @param {Object[]}    rows  The events.
 * @param {Function}    t     Words.
 * @return {Object[]} What is drawn after.
 */
export function drawRows( tbody, drawn, rows, t ) {
	const same =
		drawn.length === rows.length &&
		drawn.every( ( d, i ) => d.id === rows[ i ].id );
	if ( same ) {
		return drawn.map( ( d, i ) => {
			const key = keyOf( rows[ i ] );
			return key === d.key
				? d
				: { id: d.id, key, el: swap( d.el, eventRow( rows[ i ], t ) ) };
		} );
	}
	const next = rows.map( ( r ) => ( {
		id: r.id,
		key: keyOf( r ),
		el: eventRow( r, t ),
	} ) );
	replaceKids(
		tbody,
		next.map( ( d ) => d.el )
	);
	return next;
}
