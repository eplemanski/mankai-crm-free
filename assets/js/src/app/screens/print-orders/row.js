/**
 * One print order in the rail (mankai_workspace_porders_render_row(), the production card): the first
 * product's thumbnail (the plugin's own signed address, as the resource sends it), the client and the order
 * number with the amount, the product line with the date, then the status pill, the flags and the story
 * line. The row is a link to the order's own address: a plain click opens it in place (kit/workspace.js).
 *
 * Row data (src/app/resources/print-orders.php, mankai_app_shape_print_orders_row()):
 *   { id, url, thumb, client, amount: { raw, currency, text }, sub, date: { raw, text },
 *     status: { key, label, tones }, flags: [ { key, label } ], story: { text, tone }, group }
 */
import { h } from '../../shell/dom.js';
import { statusPill } from '../../kit/status-pill.js';

/**
 * The thumbnail, or the image glyph when the order has none.
 *
 * @param {string} src The image's address ('' for none).
 * @return {HTMLElement} The thumbnail.
 */
function thumb( src ) {
	if ( ! src ) {
		return h(
			'span',
			{
				class: 'cp-ws-row__thumb cp-ws-row__thumb--empty',
				'aria-hidden': 'true',
			},
			h( 'span', { class: 'dashicons dashicons-format-image' } )
		);
	}
	return h(
		'span',
		{ class: 'cp-ws-row__thumb', 'aria-hidden': 'true' },
		h( 'img', { src, alt: '', loading: 'lazy' } )
	);
}

/**
 * A print order row.
 *
 * @param {Object} row The row's data (above).
 * @return {HTMLElement} `a.cp-ws-row.cp-ws-row--porder[role=listitem][data-ws-row]`.
 */
export function printOrderRow( row ) {
	return h(
		'a',
		{
			class: 'cp-ws-row cp-ws-row--porder',
			role: 'listitem',
			href: row.url,
			'data-ws-row': String( row.id ),
		},
		thumb( row.thumb ),
		h(
			'span',
			{ class: 'cp-ws-row__body' },
			h(
				'span',
				{ class: 'cp-ws-row__titlerow' },
				h(
					'span',
					{ class: 'cp-ws-row__title' },
					row.client + ' ',
					h( 'span', { class: 'cp-ws-row__ref' }, '#' + row.id )
				),
				h( 'span', { class: 'cp-ws-row__amount' }, row.amount.text )
			),
			h(
				'span',
				{ class: 'cp-ws-row__sub' },
				h( 'span', { class: 'cp-ws-row__client' }, row.sub ),
				h( 'span', { class: 'cp-ws-row__time' }, row.date.text )
			),
			h(
				'span',
				{ class: 'cp-ws-row__bottom' },
				statusPill( {
					label: row.status.label,
					tones: row.status.tones,
				} ),
				row.flags.map( ( flag ) =>
					h(
						'span',
						{
							class:
								'cp-ws-row__flag cp-ws-row__flag--' + flag.key,
						},
						flag.label
					)
				),
				h(
					'span',
					{
						class:
							'cp-ws-row__story cp-ws-row__story--' +
							row.story.tone,
					},
					row.story.text
				)
			)
		)
	);
}
