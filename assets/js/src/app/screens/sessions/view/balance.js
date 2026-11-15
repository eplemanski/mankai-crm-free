/**
 * The Balance group of the session view's Booking details card (mankai_portal_session_balance_data(),
 * src/features/sessions/booking-balance.php): the header row (what is owed, or what was paid, with its pill) and the
 * rows under it (the retainer and the remainder, or one row per phase). Every row is drawn by the booking row (row.js)
 * from the data PHP made; every amount, word and date arrives as the text the page shows, so nothing here adds,
 * formats or compares a number. The header opens the choice dialog PHP prints after the group (the row keeps its
 * `data-cp-choice-dialog-open`), and a phase row's Invoice link keeps its address.
 *
 *   <div class="cp-sv-bd-group cp-sv-bd-group--balance" role="group" aria-label="Balance due" data-cp-calc-remaining="120">
 *     [header row]
 *     <div class="cp-sv-bd-subrows">[rows]</div>
 *   </div>
 */
import { h } from '../../../shell/dom.js';
import { bookingRow } from './row.js';

/**
 * Draws the group.
 *
 * @param {Object} data mankai_app_shape_sessions_part_balance(): { label, calc_remaining, head, rows }.
 * @return {HTMLElement} The group.
 */
export function balanceGroup( data ) {
	return h(
		'div',
		{
			class: 'cp-sv-bd-group cp-sv-bd-group--balance',
			role: 'group',
			'aria-label': data.label,
			'data-cp-calc-remaining': data.calc_remaining,
		},
		bookingRow( data.head ),
		data.rows.length
			? h(
					'div',
					{ class: 'cp-sv-bd-subrows' },
					...data.rows.map( bookingRow )
				)
			: null
	);
}
