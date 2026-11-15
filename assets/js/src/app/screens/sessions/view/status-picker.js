/**
 * The session's status pill in the Booking details header (mankai_portal_session_render_status_picker(),
 * src/features/sessions/status-picker.php): the status now as a pill that opens the list of statuses. Drawn from the
 * data PHP made; picking one is screens/sessions/status.js (the resource's `status` write).
 *
 *   <div class="cp-sv-status-bar" data-cp-session-status-picker data-session-id data-status>
 *     <details class="cp-sv-status-picker"><summary class="cp-sv-status-picker__current">[pill][chevron]</summary>
 *       <ul class="cp-sv-status-picker__list" role="listbox"><li><button class="cp-sv-status-picker__opt" data-status>[pill]</button></li>…</ul>
 *     </details></div>
 */
import { h, svg } from '../../../shell/dom.js';
import { statusPill } from '../../../kit/status-pill.js';

/**
 * The small chevron after the current status.
 *
 * @return {HTMLElement} `span.cp-sv-status-picker__chevron`.
 */
function chevron() {
	return h(
		'span',
		{ class: 'cp-sv-status-picker__chevron', 'aria-hidden': 'true' },
		svg(
			'svg',
			{
				viewBox: '0 0 24 24',
				width: '12',
				height: '12',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2.2',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
			},
			svg( 'polyline', { points: '6 9 12 15 18 9' } )
		)
	);
}

/**
 * Draws the picker.
 *
 * @param {Object} data mankai_app_shape_sessions_part_status_picker(): { session, status, label, tone, aria, options }.
 * @return {HTMLElement} The status bar.
 */
export function statusPicker( data ) {
	return h(
		'div',
		{
			class: 'cp-sv-status-bar',
			'data-cp-session-status-picker': true,
			'data-session-id': data.session,
			'data-status': data.status,
		},
		h(
			'details',
			{ class: 'cp-sv-status-picker' },
			h(
				'summary',
				{
					class: 'cp-sv-status-picker__current',
					'aria-label': data.aria,
				},
				statusPill( { label: data.label, tones: [ data.tone ] } ),
				chevron()
			),
			h(
				'ul',
				{ class: 'cp-sv-status-picker__list', role: 'listbox' },
				data.options.map( ( option ) =>
					h(
						'li',
						{},
						h(
							'button',
							{
								type: 'button',
								class: 'cp-sv-status-picker__opt',
								'data-status': option.key,
								role: 'option',
								'aria-selected': option.selected
									? 'true'
									: 'false',
							},
							statusPill( {
								label: option.label,
								tones: [ option.tone ],
							} )
						)
					)
				)
			)
		)
	);
}
