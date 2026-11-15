/**
 * The print order's tracking, shipping address and problem panels (mankai_portal_admin_print_order_render_panel_form(),
 * src/features/print-orders/edit-panels.php): a heading, a line of words, text fields and a save button. The form is
 * saved by actions.js (`form[data-cp-porder-panel]`, the order from its `cp_porder_id` field and the values from its
 * `cp_pof_*` fields) through the screen's own write, so the page's save nonce and admin-ajax address are not drawn.
 *
 *   <div class="cp-entity-panel-embed cp-entity-panel-embed--basics cp-entity-panel-embed--print-order-{panel}">
 *     <div class="cp-ep-basics-panel"><header class="cp-ep-basics-panel__header"><h2 class="cp-ep-basics-panel__title">…</h2></header>
 *       <form id class="cp-pu-update-shell cp-pu-update-shell--embed cp-pe-job-panel-form" method="post" data-cp-porder-panel>
 *         <input type="hidden" name="cp_pof_panel"><input type="hidden" name="cp_porder_id"><p class="cp-ep-panel-lede">…</p>
 *         <div class="cp-pe-job-panel-fields">{<div class="cp-ep-field"><label class="cp-ep-field__label">…</label><input class="cp-ep-input"></div>}</div>
 *         <div class="cp-pu-form-actions cp-ep-panel-footer"><button type="submit" class="crm-btn crm-btn--success">…</button></div>
 *       </form></div></div>
 */
import { h } from '../../../shell/dom.js';

/**
 * One text field.
 *
 * @param {Object} field { id, name, label, value, placeholder }.
 * @return {HTMLElement} `div.cp-ep-field`.
 */
function textField( field ) {
	return h(
		'div',
		{ class: 'cp-ep-field' },
		h(
			'label',
			{ class: 'cp-ep-field__label', for: field.id },
			field.label
		),
		h( 'input', {
			type: 'text',
			id: field.id,
			class: 'cp-ep-input',
			name: field.name,
			value: field.value,
			placeholder: field.placeholder,
		} )
	);
}

/**
 * Draws the panel.
 *
 * @param {Object} data { panel, order_id, title, lede, fields, submit }.
 * @return {HTMLElement} The panel.
 */
export function panelForm( data ) {
	const panel = String( data.panel );
	return h(
		'div',
		{
			class:
				'cp-entity-panel-embed cp-entity-panel-embed--basics cp-entity-panel-embed--print-order-' +
				panel,
		},
		h(
			'div',
			{ class: 'cp-ep-basics-panel' },
			h(
				'header',
				{ class: 'cp-ep-basics-panel__header' },
				h( 'h2', { class: 'cp-ep-basics-panel__title' }, data.title )
			),
			h(
				'form',
				{
					id: 'cp-pof-panel-' + panel + '-form',
					class: 'cp-pu-update-shell cp-pu-update-shell--embed cp-pe-job-panel-form',
					method: 'post',
					'data-cp-porder-panel': panel,
				},
				h( 'input', {
					type: 'hidden',
					name: 'cp_pof_panel',
					value: panel,
				} ),
				h( 'input', {
					type: 'hidden',
					name: 'cp_porder_id',
					value: String( data.order_id ),
				} ),
				'' !== data.lede
					? h( 'p', { class: 'cp-ep-panel-lede' }, data.lede )
					: null,
				h(
					'div',
					{ class: 'cp-pe-job-panel-fields' },
					data.fields.map( textField )
				),
				h(
					'div',
					{ class: 'cp-pu-form-actions cp-ep-panel-footer' },
					h(
						'button',
						{
							type: 'submit',
							class: 'crm-btn crm-btn--success',
						},
						data.submit
					)
				)
			)
		)
	);
}
