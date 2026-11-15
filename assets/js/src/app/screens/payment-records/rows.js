/**
 * A payment's row (mankai_portal_admin_payment_records_echo_row(), list-page-sections.php): date, amount,
 * sales tax, status pill, method with its icon, client with their avatar, source (with the Tip pill) and
 * ID. The row is a button that opens the payment's details (the screen's click, Enter and Space); it keeps
 * the PHP row's hook attribute, which no script reads on this route.
 */
import { h } from '../../shell/dom.js';
import { cell } from '../../kit/cell.js';
import { avatar } from '../../kit/avatar.js';
import { money } from '../../kit/money.js';
import { methodIcon } from './method-icon.js';

/**
 * The Status cell's contents: the pill, or the bare dash when the payment has no status.
 *
 * @param {Object} status { raw, text, variant }.
 * @return {HTMLElement|string} The pill or the dash.
 */
function statusPill( status ) {
	if ( ! status.raw ) {
		return status.text;
	}
	return h(
		'span',
		{
			class: [
				'cp-pr-status cp-admin-status',
				'cp-admin-status--' + status.raw,
				'cp-admin-status--' + status.variant,
			],
		},
		status.text
	);
}

/**
 * The Source cell's contents: the account's title, its kind under it, and the Tip pill.
 *
 * @param {Object} r A payment.
 * @return {Array} The contents.
 */
function source( r ) {
	return [
		h( 'span', { class: 'cp-pr-source-title' }, r.source.title ),
		r.source.meta
			? h( 'span', { class: 'cp-pr-source-meta' }, r.source.meta )
			: null,
		r.tip
			? [
					' ',
					h(
						'span',
						{
							class: 'cp-admin-status cp-admin-status--accent cp-pr-tip',
						},
						r.tip
					),
				]
			: null,
	];
}

/**
 * One payment's row.
 *
 * @param {Object}   r A payment (payment-records.list).
 * @param {Function} t Words.
 * @return {HTMLElement} The `<tr>`.
 */
export function paymentRow( r, t ) {
	return h(
		'tr',
		{
			'data-cp-pay-detail': String( r.id ),
			role: 'button',
			tabindex: '0',
			'aria-label': r.label,
		},
		cell(
			{ label: t( 'col_date' ) },
			h( 'span', { class: 'cp-pr-date' }, r.date )
		),
		cell(
			{ cls: 'cpbk-num cp-pr-amount', label: t( 'col_amount' ) },
			money( r.amount )
		),
		cell(
			{ cls: 'cpbk-num cp-pr-tax', label: t( 'col_tax' ) },
			money( r.tax )
		),
		cell( { label: t( 'col_status' ) }, statusPill( r.status ) ),
		cell(
			{ cls: 'cp-pr-method', label: t( 'col_method' ) },
			h(
				'span',
				{ class: 'cp-pr-method-cell' },
				methodIcon( r.method.icon ),
				h( 'span', { class: 'cp-pr-method-label' }, r.method.text )
			)
		),
		cell(
			{ cls: 'cp-pr-client', label: t( 'col_client' ) },
			h(
				'span',
				{ class: 'cp-pr-client-cell' },
				h(
					'span',
					{ class: 'cp-pr-client-avatar', 'aria-hidden': 'true' },
					avatar( r.client.avatar )
				),
				h( 'span', { class: 'cp-pr-client-name' }, r.client.name )
			)
		),
		cell( { cls: 'cp-pr-source', label: t( 'col_source' ) }, source( r ) ),
		cell(
			{ cls: 'cp-pr-id', label: t( 'col_id' ) },
			h( 'span', { class: 'cpbk-id' }, String( r.id ) )
		)
	);
}
