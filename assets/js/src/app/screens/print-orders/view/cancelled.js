/**
 * The print order view's cancelled note (mankai_workspace_porders_render_cancelled_note(), src/features/print-orders/
 * view-parts.php): a card holding one sentence, which PHP words.
 *
 *   <div class="crm-card cp-ws-pod__card"><div class="crm-card__body"><p class="cp-ws-pod__cancelled-note">…</p></div></div>
 */
import { h } from '../../../shell/dom.js';

/**
 * Draws the card.
 *
 * @param {Object} data { text }.
 * @return {HTMLElement} The card.
 */
export function cancelledNote( data ) {
	return h(
		'div',
		{ class: 'crm-card cp-ws-pod__card' },
		h(
			'div',
			{ class: 'crm-card__body' },
			h( 'p', { class: 'cp-ws-pod__cancelled-note' }, data.text )
		)
	);
}
