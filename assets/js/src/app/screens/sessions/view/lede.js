/**
 * The sentence at the top of the session view's Booking details card (mankai_portal_session_render_booking_lede(),
 * src/features/sessions/booking-lede.php): "This session is 1 hour on Saturday, … at …", with each fact in its own
 * span. It opens the Reschedule panel through the shared panel trigger.
 *
 *   <button type="button" class="cp-sv-booking-lede cp-sv-panel-trigger[ cp-sv-booking-lede--empty]" data-cp-panel="reschedule" data-cp-panel-title="…">
 *     This session is <span class="cp-sv-booking-lede__fact">1 hour</span> on …</button>
 */
import { h } from '../../../shell/dom.js';

/**
 * Draws the lede.
 *
 * @param {Object} data { segments: [ { text, fact } ], empty, panel }.
 * @return {HTMLElement} The button.
 */
export function bookingLede( data ) {
	return h(
		'button',
		{
			type: 'button',
			class:
				'cp-sv-booking-lede cp-sv-panel-trigger' +
				( data.empty ? ' cp-sv-booking-lede--empty' : '' ),
			'data-cp-panel': 'reschedule',
			'data-cp-panel-title': data.panel,
		},
		...data.segments.map( ( segment ) =>
			segment.fact
				? h(
						'span',
						{ class: 'cp-sv-booking-lede__fact' },
						segment.text
					)
				: segment.text
		)
	);
}
