/**
 * The category managers kind of the website lists (blog, session group and portfolio categories;
 * src/features/website/blog.php, mankai_website_render_taxonomy_manage_page(), and
 * taxonomy-manage-sections.php): the close bar with + New, the page, the table of terms (Name, Slug,
 * Description, the counts, Edit and Delete), the empty state, and the add and edit popup. Delete keeps
 * the page's own nonced address, so it still works as a plain link; its click is the screen's, and it
 * asks first in the CRM's own dialog, as the page does.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { releaseFrame } from '../../kit/frame.js';
import { table } from '../../kit/table.js';
import { cell, headCell } from '../../kit/cell.js';
import { button, rowActions } from '../../kit/button.js';
import { confirm } from '../../kit/feedback.js';
import { isBusy } from '../../kit/busy.js';
import { managerBar, managerLayout, managerPage } from './parts.js';
import { createTermEditor } from './term-editor.js';
import { keyOf } from './state.js';

/**
 * One term's row.
 *
 * @param {Object}   row  A term (website-lists.list, terms).
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control, row ) => control.
 * @return {HTMLElement} The `<tr>`.
 */
function termRow( row, t, mark ) {
	return h(
		'tr',
		null,
		cell( { cls: 'mk-tax-name' }, row.name ),
		cell(
			{ cls: 'mk-tax-slug' },
			h( 'span', { class: 'cpbk-id' }, row.slug )
		),
		cell( { cls: 'mk-tax-desc' }, row.description ),
		row.counts.map( ( n ) => cell( { cls: 'mk-tax-count' }, String( n ) ) ),
		cell(
			{ cls: 'mk-tax-actions' },
			rowActions(
				mark(
					'edit',
					button( {
						variant: 'secondary',
						small: true,
						label: t( 'edit' ),
						extra: 'mk-tax-open-edit',
					} ),
					row
				),
				mark(
					'delete',
					button( {
						variant: 'danger',
						small: true,
						label: t( 'delete' ),
						href: row.urls.delete,
						extra: 'mk-tax-del',
					} ),
					row
				)
			)
		)
	);
}

/**
 * The column heads: Name, Slug, Description, the counts, Actions.
 *
 * @param {Function} t     Words.
 * @param {boolean}  split Sessions and Portfolio counts instead of one Count.
 * @return {HTMLElement} The header row.
 */
function headRow( t, split ) {
	const counts = split
		? [ 'col_sessions', 'col_portfolio' ]
		: [ 'col_count' ];
	return h(
		'tr',
		null,
		[
			'col_name',
			'col_slug',
			'col_description',
			...counts,
			'col_actions',
		].map( ( k ) => headCell( '', t( k ) ) )
	);
}

/**
 * The bar's + New.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} The button.
 */
function addButton( t ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary mk-tax-open-add',
		},
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, t( 'new' ) )
	);
}

/**
 * What shows under the table when there are no terms, with the same Add as the bar's.
 *
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control, row ) => control.
 * @return {HTMLElement} `div.crm-empty`.
 */
function emptyState( t, mark ) {
	return h(
		'div',
		{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
		h( 'p', { class: 'crm-empty__title' }, t( 'empty_title' ) ),
		h( 'p', { class: 'crm-empty__text' }, t( 'empty_text' ) ),
		mark(
			'add',
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--primary crm-empty__cta mk-tax-open-add',
				},
				t( 'add_title' )
			),
			null
		)
	);
}

/**
 * Makes the category managers view.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Function} mark  ( action, control, row ) => control: notes what a control does.
 * @param {Function} write ( op, args, control ) => Promise: one write (index.js).
 * @return {Object} { draw( list ), remove(), page, act( action, row, el ) }.
 */
export function createTerms( ctx, mark, write ) {
	const t = ctx.t;
	const tbody = h( 'tbody' );
	let page = null;
	let body = null;
	let empty = null;
	let editor = null;
	let bar = [];
	let rowsKey = null;
	let parentsKey = null;

	const frame = ( meta ) => {
		page = managerPage( ctx, '' );
		const tbl = table( {
			lead: 'mk-tax-manage-table',
			classes:
				'cp-ap-card-table mk-tax-card-table' +
				( meta.split ? ' mk-tax-manage-table--session-split' : '' ),
			head: headRow( t, meta.split ),
		} );
		tbl.append( tbody );
		const layout = managerLayout( tbl );
		body = layout.querySelector( '.cp-ap-list-body' );
		editor = createTermEditor( ctx, meta, ( values, control ) =>
			write( 'save', values, control )
		);
		page.append( layout, editor.overlay );
		bar = setCommandBar(
			ctx.root,
			managerBar( ctx, meta, [ mark( 'add', addButton( t ), null ) ] )
		);
		empty = emptyState( t, mark );
	};

	const askDelete = async ( row, el ) => {
		if ( isBusy( el ) ) {
			return;
		}
		const yes = await confirm( {
			title: t( 'delete_title' ),
			message: t( 'delete_confirm' ),
			confirmLabel: t( 'delete' ),
			danger: true,
		} );
		if ( yes ) {
			write( 'delete', { id: row.id, version: row.version }, el );
		}
	};

	return {
		get page() {
			return page;
		},
		act( action, row, el ) {
			if ( 'add' === action || 'edit' === action ) {
				editor.open( row );
			} else if ( 'delete' === action ) {
				askDelete( row, el );
			}
		},
		draw( list ) {
			if ( ! page ) {
				frame( list.meta );
			}
			if ( keyOf( list.meta.parents ) !== parentsKey ) {
				editor.setParents( list.meta.parents );
				parentsKey = keyOf( list.meta.parents );
			}
			if ( keyOf( list.data ) !== rowsKey ) {
				replaceKids(
					tbody,
					list.data.map( ( row ) => termRow( row, t, mark ) )
				);
				if ( list.data.length ) {
					empty.remove();
				} else {
					body.append( empty );
				}
				if ( null !== rowsKey && ! editor.isOpen() ) {
					editor.reset();
				}
				rowsKey = keyOf( list.data );
			}
		},
		remove() {
			bar.forEach( ( el ) => el.remove() );
			if ( editor ) {
				editor.close();
			}
			if ( page ) {
				releaseFrame( page );
				page.remove();
			}
		},
	};
}
