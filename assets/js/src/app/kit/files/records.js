/**
 * What every screen under the Files home shares below the header (page-frame.php): the line that says where you are
 * and what is here, the records table (flat on the page, hairline rows, sortable headings), the pages under it, the
 * empty line, a client in a cell, a status pill, and a moment as the lists say it.
 */
import { h, svg } from '../../shell/dom.js';
import { pager } from '../pager.js';
import { avatar } from '../avatar.js';
import { filesIcon } from './icons.js';

/**
 * The nodes of a fact: text, a bold figure, a link, or a status pill; adjacent plain text is one text node.
 *
 * @param {Array<{text: string, bold: boolean, url: string, tone: string}>} parts The fact's nodes.
 * @return {Array<string|HTMLElement>} Text and elements.
 */
function factNodes( parts ) {
	const nodes = [];
	parts.forEach( ( part ) => {
		if ( part.tone ) {
			nodes.push( statusPill( part.text, part.tone ) );
		} else if ( part.url ) {
			nodes.push(
				h(
					'a',
					{ class: 'cp-files-summary__link', href: part.url },
					part.text
				)
			);
		} else if ( part.bold ) {
			nodes.push( h( 'b', null, part.text ) );
		} else if ( 'string' === typeof nodes[ nodes.length - 1 ] ) {
			nodes[ nodes.length - 1 ] += part.text;
		} else {
			nodes.push( part.text );
		}
	} );
	return nodes;
}

/**
 * A small solid status pill.
 *
 * @param {string} text The words.
 * @param {string} tone Its tone.
 * @return {HTMLElement} `span.cp-admin-status`.
 */
export function statusPill( text, tone ) {
	return h(
		'span',
		{
			class: `cp-admin-status cp-admin-status--sm cp-admin-status--solid cp-admin-status--${ tone }`,
		},
		text
	);
}

/**
 * The line under the header: where you are, then what is here.
 *
 * @param {Object} summary { path: [ { label, url } ], facts: [ [ node ] ] }.
 * @return {HTMLElement} `p.cp-files-summary`.
 */
export function summaryLine( summary ) {
	return h(
		'p',
		{ class: 'cp-files-summary' },
		summary.path.length
			? h(
					'span',
					{ class: 'cp-files-summary__path' },
					summary.path.map( ( level ) => [
						h(
							'a',
							{ class: 'cp-files-summary__up', href: level.url },
							level.label
						),
						filesIcon( 'chevron' ),
					] )
				)
			: null,
		summary.facts.map( ( fact ) =>
			h( 'span', { class: 'cp-files-summary__fact' }, factNodes( fact ) )
		)
	);
}

/**
 * A column heading's content: a link that sorts, words, or words only screen readers read.
 *
 * @param {Object} column { key, label, num, sr, sort: { on, dir, url } | null, node }: node is a ready-made heading (a column filter).
 * @return {Array<string|Element>} The heading's content.
 */
function headingContent( column ) {
	if ( column.node ) {
		return [ column.node ];
	}
	if ( column.sort ) {
		return [
			h(
				'a',
				{
					class: [
						'cp-records-table__sort',
						column.sort.on ? 'is-on is-' + column.sort.dir : '',
					],
					href: column.sort.url,
				},
				column.label,
				svg(
					'svg',
					{
						class: 'cp-records-table__sort-arrow',
						viewBox: '0 0 24 24',
						width: '12',
						height: '12',
						fill: 'none',
						stroke: 'currentColor',
						'stroke-width': '2.4',
						'stroke-linecap': 'round',
						'stroke-linejoin': 'round',
						'aria-hidden': 'true',
						focusable: 'false',
					},
					svg( 'path', { d: 'M12 5v14M6 13l6 6 6-6' } )
				)
			),
		];
	}
	return column.sr
		? [ h( 'span', { class: 'screen-reader-text' }, column.label ) ]
		: [ column.label ];
}

/**
 * The records table: flat on the page, hairline rows.
 *
 * @param {Object} spec { label, columns, rows: Element[] }.
 * @return {HTMLElement} `div.cp-records`.
 */
export function recordsTable( spec ) {
	return h(
		'div',
		{ class: 'cp-records' },
		h(
			'table',
			{ class: 'cp-records-table', 'aria-label': spec.label },
			h(
				'thead',
				null,
				h(
					'tr',
					null,
					spec.columns.map( ( column ) =>
						h(
							'th',
							{
								scope: 'col',
								class: [
									'cp-records-table__th cp-records-table__th--' +
										column.key.replace(
											/[^A-Za-z0-9_-]/g,
											''
										),
									column.num ? 'is-num' : '',
								],
							},
							headingContent( column )
						)
					)
				)
			),
			h( 'tbody', null, spec.rows )
		)
	);
}

/**
 * The pages under a records table.
 *
 * @param {Object} shape The answer's `pager`.
 * @return {HTMLElement} `div.cp-files-pages`.
 */
export function pagesBlock( shape ) {
	return h( 'div', { class: 'cp-files-pages' }, pager( shape ) );
}

/**
 * The one line a screen says when it has nothing to list.
 *
 * @param {string} text The words.
 * @return {HTMLElement} `p.cp-files-empty`.
 */
export function emptyLine( text ) {
	return h( 'p', { class: 'cp-files-empty' }, text );
}

/**
 * A client in a table cell: the shared avatar and the name, a link to the client when there is one.
 *
 * @param {Object|null} client { name, url, avatar } or null.
 * @param {string}      none   "No client".
 * @return {HTMLElement} The cell's content.
 */
export function clientCell( client, none ) {
	if ( ! client ) {
		return h( 'span', { class: 'cp-files-quiet' }, none );
	}
	return h(
		'span',
		{ class: 'cp-files-who' },
		avatar( client.avatar ),
		h(
			client.url ? 'a' : 'span',
			{ class: 'cp-files-who__name', href: client.url || null },
			client.name
		)
	);
}

/**
 * A moment as a lists' time element: the day, and the time when the cell has room.
 *
 * @param {Object}  when  { raw, text, day, time }.
 * @param {boolean} clock Show the time under the day, in a `cp-files-where` element.
 * @return {HTMLElement|null} `time`, or null for no moment.
 */
export function whenCell( when, clock ) {
	if ( ! when.day ) {
		return null;
	}
	return clock
		? h(
				'time',
				{
					class: 'cp-files-where',
					datetime: when.raw,
					title: when.text,
				},
				h( 'span', null, when.day ),
				h( 'span', { class: 'cp-files-where__area' }, when.time )
			)
		: h( 'time', { datetime: when.raw, title: when.text }, when.day );
}

/**
 * A size with a smaller line under it.
 *
 * @param {string} size  The size.
 * @param {string} extra The smaller line ('' for none).
 * @return {HTMLElement} `span.cp-files-where`.
 */
export function sizeCell( size, extra ) {
	return h(
		'span',
		{ class: 'cp-files-where' },
		h( 'span', { class: 'cp-files-strong' }, size ),
		extra ? h( 'span', { class: 'cp-files-where__area' }, extra ) : null
	);
}
