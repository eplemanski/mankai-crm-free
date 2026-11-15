/**
 * One session in the rail (mankai_workspace_sessions_render_row(), src/features/sessions/workspace-provider.php):
 * the date column, the title, the session type's colour dot, the client and the time.
 *
 *   <a class="cp-ws-row" role="listitem" href="{url}" data-ws-row="{id}">
 *     <span class="cp-ws-row__datecol[ cp-ws-row__datecol--empty]" aria-hidden="true">
 *       [<span class="cp-ws-row__dow">{Thu}</span><span class="cp-ws-row__dom">{12}</span>]</span>
 *     <span class="cp-ws-row__body"><span class="cp-ws-row__title">{title}</span>
 *       <span class="cp-ws-row__sub">[<span class="cp-ws-row__dot" style="background:{hex}" aria-hidden="true"></span>]
 *         <span class="cp-ws-row__client">{client}</span>[<span class="cp-ws-row__time">{time}</span>]</span></span>
 *   </a>
 */
import { h } from '../../shell/dom.js';

/**
 * The date column.
 *
 * @param {?Object} date { dow, dom }, or null with no date.
 * @return {HTMLElement} The column.
 */
function dateCol( date ) {
	if ( ! date ) {
		return h( 'span', {
			class: 'cp-ws-row__datecol cp-ws-row__datecol--empty',
			'aria-hidden': 'true',
		} );
	}
	return h(
		'span',
		{ class: 'cp-ws-row__datecol', 'aria-hidden': 'true' },
		h( 'span', { class: 'cp-ws-row__dow' }, date.dow ),
		h( 'span', { class: 'cp-ws-row__dom' }, date.dom )
	);
}

/**
 * The session type's colour (the hex PHP chose), as the PHP row sets it.
 *
 * @param {string} hex The colour, '' for none.
 * @return {?HTMLElement} The dot.
 */
function dot( hex ) {
	if ( ! hex ) {
		return null;
	}
	const el = h( 'span', { class: 'cp-ws-row__dot', 'aria-hidden': 'true' } );
	if ( /^#[0-9a-f]{3,8}$/i.test( hex ) ) {
		// The attribute as PHP prints it (style="background:#hex"), after its class, as the PHP row has it.
		el.setAttribute( 'style', 'background:' + hex );
	}
	return el;
}

/**
 * A row.
 *
 * @param {Object} row { id, url, title, client, time, dot, date }.
 * @return {HTMLElement} `a.cp-ws-row`.
 */
export function sessionRow( row ) {
	return h(
		'a',
		{
			class: 'cp-ws-row',
			role: 'listitem',
			href: row.url,
			'data-ws-row': String( row.id ),
		},
		dateCol( row.date ),
		h(
			'span',
			{ class: 'cp-ws-row__body' },
			h( 'span', { class: 'cp-ws-row__title' }, row.title ),
			h(
				'span',
				{ class: 'cp-ws-row__sub' },
				dot( row.dot ),
				h( 'span', { class: 'cp-ws-row__client' }, row.client ),
				row.time
					? h( 'span', { class: 'cp-ws-row__time' }, row.time )
					: null
			)
		)
	);
}
