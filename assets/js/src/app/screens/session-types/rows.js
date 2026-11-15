/**
 * The Session types table's header and rows (renderer.php, mankai_portal_admin_render_session_types_list() and
 * list-filters.php): Session type (with Select's check, the color dot, the name and tagline), Offering (a column
 * filter), Base price, Duration, Location, Booking link (Copy link), Status and Edit. Every word in a row comes from
 * PHP; the controls' clicks are the screen's, known by the map the screen keeps, not by a marker in the markup.
 */
import { h } from '../../shell/dom.js';
import { cell, headCell } from '../../kit/cell.js';
import { button } from '../../kit/button.js';
import { listColumn } from '../../kit/list-column.js';
import { listSelectItemAttrs, listSelectCheck } from '../../kit/list-select.js';

/**
 * The filter menu's words, from the shell's.
 *
 * @param {Function} t Words.
 * @return {Object} { clear, find, none, empty, more( n ) }.
 */
function menuWords( t ) {
	return {
		clear: t( 'kit_filter_clear' ),
		find: t( 'kit_column_find' ),
		none: t( 'kit_filter_none' ),
		empty: t( 'kit_filter_empty' ),
		more: ( n ) => t( 'kit_filter_more', [ n ] ),
	};
}

/**
 * The header row.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta (column).
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( t, meta ) {
	const th = ( cls, text ) => headCell( 'cp-st-th ' + cls, text );
	return h(
		'tr',
		null,
		th( 'cp-admin-col-session-type', t( 'col_type' ) ),
		headCell(
			'cp-st-th cp-st-th--offering cp-admin-col-offering',
			listColumn( meta.column, menuWords( t ) )
		),
		th( 'cp-admin-col-price', t( 'col_price' ) ),
		th( 'cp-admin-col-duration', t( 'col_duration' ) ),
		th( 'cp-admin-col-location', t( 'col_location' ) ),
		th( 'cp-admin-col-booking', t( 'col_booking' ) ),
		th( 'cp-admin-col-status', t( 'col_status' ) ),
		th( 'cp-admin-col-actions', t( 'col_actions' ) )
	);
}

/**
 * The first cell: Select's check, the color dot, the name and the tagline.
 *
 * @param {Object}   row A session type (session-types.list).
 * @param {Function} t   Words.
 * @return {HTMLElement} The cell.
 */
function typeCell( row, t ) {
	const hex = row.color.hex;
	return cell(
		{ cls: 'cp-admin-col-session-type', label: t( 'col_type' ) },
		h(
			'span',
			{ class: 'cp-ap-st-type-wrap' },
			listSelectCheck( row.check, false ),
			h( 'span', {
				class: hex
					? 'cp-st-color-dot'
					: 'cp-st-color-dot cp-st-color-dot--none',
				style: hex ? 'background:' + hex + ';' : null,
				title: hex ? row.color.label : t( 'no_color' ),
				'aria-hidden': 'true',
			} ),
			h(
				'span',
				{ class: 'cp-ap-st-type-cell' },
				h( 'span', { class: 'cp-ap-st-type-name' }, row.label ),
				row.tagline
					? h(
							'span',
							{ class: 'cp-ap-st-type-tagline' },
							row.tagline
						)
					: null
			)
		)
	);
}

/**
 * The price cell: the amount and, under it, the deposit or billing caption.
 *
 * @param {Object}   row A session type.
 * @param {Function} t   Words.
 * @return {HTMLElement} The cell.
 */
function priceCell( row, t ) {
	return cell(
		{ cls: 'cp-admin-col-price', label: t( 'col_price' ) },
		h(
			'span',
			{ class: 'cp-ap-st-price-cell' },
			h( 'span', { class: 'cp-ap-st-price-cell__main' }, row.price.main ),
			row.price.sub
				? h(
						'span',
						{ class: 'cp-ap-st-price-cell__sub' },
						row.price.sub
					)
				: null
		)
	);
}

/**
 * One session type's row.
 *
 * @param {Object}   row  A session type.
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} The `<tr>`.
 */
export function typeRow( row, t, mark ) {
	const booking = row.booking.url
		? mark(
				'copy',
				button( {
					variant: 'secondary',
					small: true,
					label: t( 'copy_link' ),
					extra: 'cp-st-booking-copy',
					ariaLabel: row.booking.label,
					attrs: { title: row.booking.url },
				} )
			)
		: '-';
	return h(
		'tr',
		Object.assign(
			{
				class: row.active ? null : 'cp-ap-st-row--inactive',
				'data-st-color': row.color.key,
			},
			listSelectItemAttrs( row.key )
		),
		typeCell( row, t ),
		cell(
			{ cls: 'cp-admin-col-offering', label: t( 'col_offering' ) },
			h(
				'span',
				{
					class:
						'cp-admin-status cp-admin-status--' + row.offering.tone,
				},
				row.offering.label
			)
		),
		priceCell( row, t ),
		cell(
			{ cls: 'cp-admin-col-duration', label: t( 'col_duration' ) },
			row.duration
		),
		cell(
			{ cls: 'cp-admin-col-location', label: t( 'col_location' ) },
			row.location
		),
		cell(
			{ cls: 'cp-admin-col-booking', label: t( 'col_booking' ) },
			booking
		),
		cell(
			{ cls: 'cp-admin-col-status', label: t( 'col_status' ) },
			h(
				'span',
				{ class: 'cp-admin-status ' + row.status.classes },
				row.status.text
			)
		),
		cell(
			{ cls: 'cp-admin-col-actions', label: t( 'col_actions' ) },
			h(
				'div',
				{ class: 'cp-ap-row-actions cp-st-actions-btns' },
				button( {
					variant: 'primary',
					small: true,
					label: t( 'edit' ),
					href: row.edit_url,
				} )
			)
		)
	);
}
