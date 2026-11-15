/**
 * The Documents group of the session view's Booking details card (mankai_portal_session_documents_data(),
 * src/features/sessions/booking-documents.php): the header row, one row per document, and the line shown when
 * there are none. Every row is drawn by the booking row (row.js) from the data PHP made, so a document that opens a
 * side panel keeps its `.cp-sv-panel-trigger` and `data-cp-panel*` attributes (kit/side-panel.js opens it by
 * delegation, once per press) and a link keeps the address PHP made. Titles and state words are set as text.
 *
 *   <div class="cp-sv-bd-group cp-sv-bd-group--documents" role="group" aria-label="Documents">
 *     [header row]
 *     <div class="cp-sv-bd-subrows">[document rows] or <p class="cp-sv-bd-empty">No documents sent yet.</p></div>
 *   </div>
 */
import { h } from '../../../shell/dom.js';
import { bookingRow } from './row.js';

/**
 * Draws the group.
 *
 * @param {Object} data mankai_app_shape_sessions_part_documents(): { label, head, rows, empty }.
 * @return {HTMLElement} The group.
 */
export function documentsGroup( data ) {
	return h(
		'div',
		{
			class: 'cp-sv-bd-group cp-sv-bd-group--documents',
			role: 'group',
			'aria-label': data.label,
		},
		bookingRow( data.head ),
		h(
			'div',
			{ class: 'cp-sv-bd-subrows' },
			...data.rows.map( bookingRow ),
			data.empty
				? h( 'p', { class: 'cp-sv-bd-empty' }, data.empty )
				: null
		)
	);
}
