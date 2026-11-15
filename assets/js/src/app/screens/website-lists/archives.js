/**
 * The Archives kind of the website lists (blog posts, portfolio posts and session groups deleted, kept
 * for restore; src/features/website/archives.php, mankai_website_render_archives_page()): the close bar,
 * the page, the notice after a restore, and the table of deleted items with Restore. Restore keeps the
 * page's own nonced address, so it still works as a plain link; its click is the screen's.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { releaseFrame } from '../../kit/frame.js';
import { table } from '../../kit/table.js';
import { cell, headCell } from '../../kit/cell.js';
import { button, rowActions } from '../../kit/button.js';
import { managerBar, managerLayout, managerPage, showNotice } from './parts.js';
import { keyOf } from './state.js';

/**
 * One deleted item's row: title, when it was deleted, Restore (when this person may).
 *
 * @param {Object}   row  An item (website-lists.list, archives).
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control, row ) => control.
 * @return {HTMLElement} The `<tr>`.
 */
function archivedRow( row, t, mark ) {
	const restore = row.may.restore
		? rowActions(
				mark(
					'restore',
					button( {
						variant: 'secondary',
						small: true,
						label: t( 'restore' ),
						href: row.urls.restore,
					} ),
					row
				)
			)
		: null;
	return h(
		'tr',
		null,
		cell( { cls: 'mk-tax-name' }, row.title ),
		cell( {}, row.deleted.text ),
		cell( { cls: 'mk-tax-actions' }, restore )
	);
}

/**
 * Makes the Archives view.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Function} mark  ( action, control, row ) => control: notes what a control does.
 * @param {Function} write ( op, args, control ) => Promise: one write (index.js).
 * @return {Object} { draw( list ), remove(), page, act( action, row, el ) }.
 */
export function createArchives( ctx, mark, write ) {
	const t = ctx.t;
	const tbody = h( 'tbody' );
	const kept = { el: null };
	let page = null;
	let bar = [];
	let rowsKey = null;

	const frame = ( meta ) => {
		page = managerPage( ctx, 'mk-archives mk-archives--' + ctx.route );
		const tbl = table( {
			lead: 'mk-tax-manage-table',
			classes: 'cp-ap-card-table mk-tax-card-table',
			id: 'cp-archives-table',
			head: h(
				'tr',
				null,
				headCell( '', t( 'col_title' ) ),
				headCell( '', t( 'col_deleted' ) ),
				headCell( '', t( 'col_actions' ) )
			),
		} );
		tbl.append( tbody );
		page.append( managerLayout( tbl ) );
		bar = setCommandBar( ctx.root, managerBar( ctx, meta, [] ) );
	};

	return {
		get page() {
			return page;
		},
		act( action, row, el ) {
			if ( 'restore' === action ) {
				write( 'restore', { id: row.id, version: row.version }, el );
			}
		},
		draw( list ) {
			if ( ! page ) {
				frame( list.meta );
			}
			showNotice( ctx, page, list.meta.notice, kept );
			if ( keyOf( list.data ) !== rowsKey ) {
				replaceKids(
					tbody,
					list.data.length
						? list.data.map( ( row ) =>
								archivedRow( row, t, mark )
							)
						: h(
								'tr',
								{ class: 'mk-tax-empty-row' },
								cell( { colspan: '3' }, t( 'empty' ) )
							)
				);
				rowsKey = keyOf( list.data );
			}
		},
		remove() {
			bar.forEach( ( el ) => el.remove() );
			if ( page ) {
				releaseFrame( page );
				page.remove();
			}
		},
	};
}
