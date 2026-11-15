/**
 * The print order's internal notes panel (mankai_portal_render_entity_internal_notes_markup(), src/features/clients/
 * entity-panel-ajax.php): a heading, a line of words and a textarea with Save notes. actions.js saves it
 * (`.cp-inline-notes-save`, the order from `data-cp-notes-entity-id`, the text from `.cp-inline-notes-field`) through the
 * screen's own write, so the page's save nonce is not drawn.
 *
 *   <div class="cp-entity-panel-embed cp-entity-panel-embed--notes" data-cp-notes-root data-cp-notes-entity-type="print_order" data-cp-notes-entity-id>
 *     <div class="cp-ep-notes-panel"><header class="cp-ep-notes-panel__header"><h2 class="cp-ep-notes-panel__title">…</h2></header>
 *       <div class="cp-pu-update-shell cp-pu-update-shell--embed"><p class="cp-ep-panel-lede cp-ep-notes-panel__lead">…</p>
 *         <div class="cp-ep-field cp-ep-notes-panel__field"><label class="cp-ep-field__label">…</label><textarea class="cp-inline-notes-field cp-ep-input cp-ep-textarea" rows="8"></textarea></div>
 *         <p class="cp-inline-notes-msg cp-ep-notes-panel__msg" aria-live="polite"></p>
 *         <div class="cp-pu-form-actions cp-ep-panel-footer"><button type="button" class="crm-btn crm-btn--success cp-inline-notes-save" data-cp-shortcut-save>…</button></div>
 *       </div></div></div>
 */
import { h } from '../../../shell/dom.js';

/**
 * Draws the panel.
 *
 * @param {Object} data { order_id, title, lede, label, value, placeholder, submit }.
 * @return {HTMLElement} The panel.
 */
export function panelNotes( data ) {
	const id = String( data.order_id );
	const area = 'cp-inline-notes-' + id;
	return h(
		'div',
		{
			class: 'cp-entity-panel-embed cp-entity-panel-embed--notes',
			'data-cp-notes-root': true,
			'data-cp-notes-entity-type': 'print_order',
			'data-cp-notes-entity-id': id,
		},
		h(
			'div',
			{ class: 'cp-ep-notes-panel' },
			h(
				'header',
				{ class: 'cp-ep-notes-panel__header' },
				h( 'h2', { class: 'cp-ep-notes-panel__title' }, data.title )
			),
			h(
				'div',
				{ class: 'cp-pu-update-shell cp-pu-update-shell--embed' },
				h(
					'p',
					{ class: 'cp-ep-panel-lede cp-ep-notes-panel__lead' },
					data.lede
				),
				h(
					'div',
					{ class: 'cp-ep-field cp-ep-notes-panel__field' },
					h(
						'label',
						{ class: 'cp-ep-field__label', for: area },
						data.label
					),
					h(
						'textarea',
						{
							id: area,
							class: 'cp-inline-notes-field cp-ep-input cp-ep-textarea',
							rows: '8',
							placeholder: data.placeholder,
						},
						data.value
					)
				),
				h( 'p', {
					class: 'cp-inline-notes-msg cp-ep-notes-panel__msg',
					'aria-live': 'polite',
				} ),
				h(
					'div',
					{ class: 'cp-pu-form-actions cp-ep-panel-footer' },
					h(
						'button',
						{
							type: 'button',
							class: 'crm-btn crm-btn--success cp-inline-notes-save',
							'data-cp-shortcut-save': true,
						},
						data.submit
					)
				)
			)
		)
	);
}
