/**
 * One row of a workspace rail for a money record: a date tile, the title and the amount, the client and one
 * status line (mankai_quote_workspace_render_row() and mankai_workspace_invoices_render_row(), the same markup).
 * The row is a link to the record's own address: a plain click opens it in place (kit/workspace.js), any other
 * click is the browser's.
 *
 * Row data (a resource's row shape, src/app/workspace.php):
 *   { id, url, title, client, amount: { raw, currency, text }, line: { text, tone },
 *     tile: { raw: 'YYYY-MM-DD' ('' for none), month, day, year ('' this year) } }
 */
import { h } from '../shell/dom.js';

/**
 * The date tile: short month over the day, the year under it outside this year; a dash with no date.
 *
 * @param {Object} tile { raw, month, day, year }.
 * @return {HTMLElement} The tile.
 */
function dateTile( tile ) {
	if ( ! tile.raw ) {
		return h(
			'span',
			{
				class: 'cp-ws-row__datecol cp-ws-row__datecol--nodate',
				'aria-hidden': 'true',
			},
			h( 'span', { class: 'cp-ws-row__dom' }, '–' )
		);
	}
	return h(
		'span',
		{
			class: [
				'cp-ws-row__datecol',
				tile.year ? 'cp-ws-row__datecol--year' : '',
			],
			'aria-hidden': 'true',
		},
		h( 'span', { class: 'cp-ws-row__dow' }, tile.month ),
		h( 'span', { class: 'cp-ws-row__dom' }, tile.day ),
		tile.year ? h( 'span', { class: 'cp-ws-row__year' }, tile.year ) : null
	);
}

/**
 * A record row.
 *
 * @param {Object} row    The row's data (above).
 * @param {string} entity The row's kind, for its class (`cp-ws-row--quote`, `cp-ws-row--invoice`).
 * @return {HTMLElement} `a.cp-ws-row[role=listitem][data-ws-row]`.
 */
export function recordRow( row, entity ) {
	return h(
		'a',
		{
			class: 'cp-ws-row cp-ws-row--' + entity,
			role: 'listitem',
			href: row.url,
			'data-ws-row': String( row.id ),
		},
		dateTile( row.tile ),
		h(
			'span',
			{ class: 'cp-ws-row__body' },
			h(
				'span',
				{ class: 'cp-ws-row__titlerow' },
				h( 'span', { class: 'cp-ws-row__title' }, row.title ),
				h( 'span', { class: 'cp-ws-row__amount' }, row.amount.text )
			),
			h(
				'span',
				{ class: 'cp-ws-row__sub' },
				h( 'span', { class: 'cp-ws-row__client' }, row.client ),
				h(
					'span',
					{
						class: [
							'cp-ws-row__time',
							row.line.tone
								? 'cp-ws-row__time--' + row.line.tone
								: '',
						],
					},
					row.line.text
				)
			)
		)
	);
}
