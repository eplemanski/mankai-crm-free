/**
 * The rail's rows (`div#cp-ws-rows`) and its Load more foot, as mankai_workspace_render_list_pane() and
 * mankai_workspace_render_rows() print them and cp-workspace.js keeps them: a heading (`div.cp-ws-group`) before
 * a row that starts one, the next page's offset and last heading on the list, the empty state for a view with
 * no rows, and the lit row.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { illustration } from '../illustration.js';

/**
 * A page of rows with their headings.
 *
 * @param {Array}    rows Row data, each with its `group` ('' when it starts none).
 * @param {Function} draw ( row ) => the row's element.
 * @return {Element[]} The elements.
 */
function drawPage( rows, draw ) {
	const out = [];
	rows.forEach( ( row ) => {
		if ( row.group ) {
			out.push(
				h(
					'div',
					{ class: 'cp-ws-group', role: 'presentation' },
					row.group
				)
			);
		}
		out.push( draw( row ) );
	} );
	return out;
}

/**
 * The empty state of a view with no rows.
 *
 * @param {Object} empty { title, text, image }.
 * @return {HTMLElement} `div.cp-ws-list-empty[role=status]`.
 */
function emptyList( empty ) {
	return h(
		'div',
		{ class: 'cp-ws-list-empty', role: 'status' },
		illustration( empty.image ),
		h( 'p', { class: 'cp-ws-list-empty__title' }, empty.title ),
		h( 'p', { class: 'cp-ws-list-empty__text' }, empty.text )
	);
}

/**
 * The rows and the foot.
 *
 * @param {Object}   spec
 * @param {Function} spec.draw     ( row ) => the row's element.
 * @param {string}   spec.loadMore "Load more".
 * @return {Object} { el, foot, button, show( rows, meta ), add( rows, meta ), mark( id ), rows() }.
 */
export function createRows( spec ) {
	const el = h( 'div', {
		class: 'cp-ws-rows',
		id: 'cp-ws-rows',
		role: 'list',
		'data-last-group': '',
		'data-offset': '0',
	} );
	const button = h(
		'button',
		{ type: 'button', class: 'cp-ws-load-more', id: 'cp-ws-load-more' },
		h( 'span', { class: 'cp-ws-load-more__label' }, spec.loadMore ),
		h( 'span', { class: 'cp-ws-load-more__icon', 'aria-hidden': 'true' } )
	);
	const foot = h(
		'div',
		{ class: 'cp-ws-list__foot', id: 'cp-ws-list-foot' },
		button
	);

	const rowsOf = () => [ ...el.querySelectorAll( '.cp-ws-row' ) ];
	const after = ( meta, more ) => {
		el.setAttribute( 'data-offset', String( meta.next_offset ) );
		el.setAttribute( 'data-last-group', meta.last_group || '' );
		foot.hidden = ! more;
		button.hidden = ! more;
	};

	return {
		el,
		foot,
		button,
		/**
		 * The first page of a view, in place of what was there.
		 *
		 * @param {Array}  rows Row data.
		 * @param {Object} meta The list's meta (next_offset, last_group, has_more, empty).
		 */
		show( rows, meta ) {
			if ( ! rows.length ) {
				replaceKids( el, emptyList( meta.empty ) );
				after( { next_offset: 0, last_group: '' }, false );
				return;
			}
			replaceKids( el, drawPage( rows, spec.draw ) );
			after( meta, meta.has_more );
		},
		/**
		 * The next page, after what is there.
		 *
		 * @param {Array}  rows Row data.
		 * @param {Object} meta The list's meta.
		 */
		add( rows, meta ) {
			el.append( ...drawPage( rows, spec.draw ) );
			after( meta, meta.has_more );
		},
		/**
		 * Lights the open record's row (none for 0).
		 *
		 * @param {number} id The open record.
		 */
		mark( id ) {
			rowsOf().forEach( ( row ) => {
				const on =
					0 !== id &&
					parseInt( row.getAttribute( 'data-ws-row' ), 10 ) === id;
				row.classList.toggle( 'is-active', on );
				if ( on ) {
					row.setAttribute( 'aria-current', 'true' );
				} else {
					row.removeAttribute( 'aria-current' );
				}
			} );
		},
		rows: rowsOf,
	};
}
