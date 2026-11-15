/**
 * The session view's value card (mankai_portal_session_render_value_card(), src/features/sessions/value-card.php): the
 * client on the left (avatar, name, how to reach them, View client and Message client) and what the session is worth
 * on the right (the headline amount and its pill, how it is billed, the lines that add up to it, Edit value, the
 * invoice link and the add-ons not yet billed). Every amount is the finished text PHP formatted in the session's
 * currency: nothing here adds, rounds or formats a figure. Edit value keeps `.cp-sv-panel-trigger[data-cp-panel]`, so
 * kit/side-panel.js opens its panel by delegation. The Add to balance dialog and its write are ./value-bill.js.
 *
 *   <section class="cp-sv-summary" aria-label="Client and session value">
 *     <div class="cp-sv-summary__client">{avatar + body | "No client linked"}</div>
 *     <div class="cp-sv-summary__value">{value-top, mode, rows, unbilled | "No session value yet" + Edit value}</div>
 *   </section>
 */
import { h, svg } from '../../../shell/dom.js';
import { avatar } from '../../../kit/avatar.js';
import { partUrl } from '../../../kit/part-attrs.js';
import { billAddons } from './value-bill.js';

const NEW_TAB_ICON = {
	viewBox: '0 0 24 24',
	width: '12',
	height: '12',
	fill: 'none',
	stroke: 'currentColor',
	'stroke-width': '2.2',
	'stroke-linecap': 'round',
	'stroke-linejoin': 'round',
	'aria-hidden': 'true',
};

/**
 * The contact line: the email, then the phone as a call link, a dot between them.
 *
 * @param {Object} client The client's data.
 * @return {?HTMLElement} The line, or null when there is neither.
 */
function contact( client ) {
	const bits = [];
	if ( '' !== client.email ) {
		bits.push( h( 'span', null, client.email ) );
	}
	if ( '' !== client.phone ) {
		bits.push(
			h( 'a', { href: partUrl( client.tel_url ) }, client.phone )
		);
	}
	if ( ! bits.length ) {
		return null;
	}
	const sep = h(
		'span',
		{ class: 'cp-sv-summary__sep', 'aria-hidden': 'true' },
		'·'
	);
	return h(
		'p',
		{ class: 'cp-sv-summary__contact' },
		...( 2 === bits.length
			? [ bits[ 0 ], ' ', sep, ' ', bits[ 1 ] ]
			: bits )
	);
}

/**
 * View client and Message client.
 *
 * @param {Object}   client The client's data.
 * @param {Function} t      The screen's words.
 * @return {?HTMLElement} The row of buttons, or null when there is neither address.
 */
function clientActions( client, t ) {
	if ( '' === client.profile_url && '' === client.message_url ) {
		return null;
	}
	return h(
		'div',
		{ class: 'cp-sv-summary__client-actions' },
		'' !== client.profile_url
			? h(
					'a',
					{
						class: 'crm-btn crm-btn--secondary crm-btn--sm',
						href: partUrl( client.profile_url ),
					},
					t( 'value_view_client' )
				)
			: null,
		'' !== client.message_url
			? h(
					'a',
					{
						class: 'crm-btn crm-btn--secondary crm-btn--sm cp-sv-summary__message-btn',
						href: partUrl( client.message_url ),
						target: '_blank',
						rel: 'noopener noreferrer',
						'aria-label': t( 'value_message_label' ),
					},
					t( 'value_message' )
				)
			: null
	);
}

/**
 * The client half.
 *
 * @param {?Object}  client The client's data, or null for none.
 * @param {Function} t      The screen's words.
 * @return {HTMLElement} `div.cp-sv-summary__client`.
 */
function clientHalf( client, t ) {
	if ( ! client ) {
		return h(
			'div',
			{ class: 'cp-sv-summary__client' },
			h( 'p', { class: 'cp-sv-summary__empty' }, t( 'value_no_client' ) )
		);
	}
	return h(
		'div',
		{ class: 'cp-sv-summary__client' },
		h(
			'div',
			{ class: 'cp-sv-summary__avatar' },
			client.avatar ? avatar( client.avatar ) : null
		),
		h(
			'div',
			{ class: 'cp-sv-summary__client-body' },
			'' !== client.profile_url
				? h(
						'a',
						{
							class: 'cp-sv-summary__name',
							href: partUrl( client.profile_url ),
						},
						client.name
					)
				: h( 'p', { class: 'cp-sv-summary__name' }, client.name ),
			contact( client ),
			clientActions( client, t )
		)
	);
}

/**
 * The Edit value button: it opens the value panel.
 *
 * @param {Function} t The screen's words.
 * @return {HTMLElement} The button.
 */
function editButton( t ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger cp-sv-summary__edit-btn',
			'data-cp-panel': 'value',
			'data-cp-panel-title': t( 'value_edit' ),
		},
		t( 'value_edit' )
	);
}

/**
 * Edit value, then the invoice link (a new tab) when the session has an invoice.
 *
 * @param {string}   invoice The invoice address, or ''.
 * @param {Function} t       The screen's words.
 * @return {HTMLElement} `div.cp-sv-summary__value-actions`.
 */
function valueActions( invoice, t ) {
	return h(
		'div',
		{ class: 'cp-sv-summary__value-actions' },
		editButton( t ),
		'' !== invoice
			? h(
					'a',
					{
						class: 'crm-btn crm-btn--secondary crm-btn--sm cp-sv-summary__invoice-btn',
						href: partUrl( invoice ),
						target: '_blank',
						rel: 'noopener',
						'aria-label': t( 'value_invoice_label' ),
						title: t( 'value_invoice_label' ),
					},
					t( 'value_invoice' ),
					svg(
						'svg',
						NEW_TAB_ICON,
						svg( 'path', {
							d: 'M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6',
						} ),
						svg( 'polyline', { points: '15 3 21 3 21 9' } ),
						svg( 'line', { x1: '10', y1: '14', x2: '21', y2: '3' } )
					)
				)
			: null
	);
}

/**
 * The lines that add up to the amount, each with its note when it has one.
 *
 * @param {Array} rows { label, figure, note } each.
 * @return {HTMLElement} `div.cp-sv-summary__rows`.
 */
function rowsOf( rows ) {
	return h(
		'div',
		{ class: 'cp-sv-summary__rows' },
		...rows.map( ( row ) => [
			h(
				'div',
				{ class: 'cp-sv-summary__row' },
				h( 'span', null, row.label ),
				h( 'span', null, row.figure )
			),
			'' !== row.note
				? h( 'p', { class: 'cp-sv-summary__note' }, row.note )
				: null,
		] )
	);
}

/**
 * The value half.
 *
 * @param {?Object}  value The value's data, or null for no money.
 * @param {Function} t     The screen's words.
 * @return {HTMLElement} `div.cp-sv-summary__value`.
 */
function valueHalf( value, t ) {
	if ( ! value ) {
		return h(
			'div',
			{ class: 'cp-sv-summary__value' },
			h(
				'div',
				{ class: 'cp-sv-summary__value-top' },
				h( 'p', { class: 'cp-sv-summary__empty' }, t( 'value_none' ) ),
				editButton( t )
			)
		);
	}
	return h(
		'div',
		{ class: 'cp-sv-summary__value' },
		h(
			'div',
			{ class: 'cp-sv-summary__value-top' },
			h(
				'div',
				{ class: 'cp-sv-summary__value-main' },
				h( 'p', { class: 'cp-sv-summary__amount' }, value.amount ),
				h(
					'span',
					{
						class:
							'cp-admin-status cp-admin-status--' +
							value.pill.tone,
						'data-cp-value-tone': value.tone,
					},
					value.pill.label
				)
			),
			valueActions( value.invoice_url, t )
		),
		'' !== value.mode
			? h( 'p', { class: 'cp-sv-summary__mode' }, value.mode )
			: null,
		rowsOf( value.rows ),
		value.unbilled ? billAddons( value.unbilled, t ) : null
	);
}

/**
 * Draws the card.
 *
 * @param {Object}   data { client, value }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function valueCard( data, t ) {
	return h(
		'section',
		{
			class: 'cp-sv-summary',
			'aria-label': t( 'value_label' ),
		},
		clientHalf( data.client, t ),
		valueHalf( data.value, t )
	);
}
