/**
 * The Quick responses page: the close bar with the search and New template, the frame, the table, the
 * pages or the empty state under it, and the dialog (renderer.php). The rows and the parts under them are
 * drawn again when they changed; the bar and the dialog are made once.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { table, tableWrap } from '../../kit/table.js';
import { headCell } from '../../kit/cell.js';
import { errorState } from '../../kit/error-state.js';
import { quickEmailsBar, syncBar } from './bar.js';
import { listFoot } from './foot.js';
import { templateRow } from './rows.js';
import { keyOf } from './state.js';

const PAGE_CLASSES =
	'admin-page-layout cp-admin-wrap cp-ap-list-page cp-admin-quick-emails cp-comm-qe-page cp-quick-emails-list-page cp-quick-emails-rail-page cp-quick-emails-list-page--fullbleed cp-comm-qe-page--shell-command-bar cp-quick-emails-list-page--portal-shell';

/**
 * The table, with the body the view fills.
 *
 * @param {Function}    t     Words.
 * @param {HTMLElement} tbody The table's body.
 * @return {HTMLElement} The table and its wrappers.
 */
function templatesTable( t, tbody ) {
	const head = h(
		'tr',
		null,
		headCell( 'cp-qem-th-title', t( 'col_template' ) ),
		headCell( 'cp-qem-th-preview', t( 'col_preview' ) ),
		headCell( 'cp-qem-th-actions', t( 'col_actions' ) )
	);
	const tbl = table( {
		classes:
			'cp-ap-card-table cp-ap-card-table--quick-emails cp-qem-table cp-qem-card-table',
		id: 'cp-qe-templates-table',
		head,
	} );
	tbl.append( tbody );
	return tableWrap(
		'cp-qem-table-wrap cp-qem-records-table-wrap',
		'cp-qem-list-body',
		tbl
	);
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx       The screen's context.
 * @param {WeakMap}  controls  Control => { action, row } (filled here, read by index.js).
 * @param {Function} makeModal () => the dialog's overlay, made once, when the first words are in.
 * @param {Function} onRetry   Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, controls, makeModal, onRetry ) {
	const t = ctx.t;
	const tbody = h( 'tbody', { id: 'cp-qe-tbody' } );
	const markFor = ( row ) => ( action, el ) => {
		controls.set( el, { action, row } );
		return el;
	};
	const parts = { page: null, surface: null, bar: [], foot: [], error: null };
	const keys = { rows: null, foot: null };

	const frame = () => {
		parts.page = pageFrame( ctx.root, {
			classes: PAGE_CLASSES,
			title: t( 'title' ),
		} );
		parts.surface = h(
			'div',
			{ class: 'cp-qem-records-surface' },
			templatesTable( t, tbody )
		);
		parts.page.append( parts.surface, makeModal() );
	};

	return {
		draw( list ) {
			if ( ! list.ok ) {
				parts.error = errorState( ctx, {
					title: t( 'load_failed' ),
					text: list.error.message,
					retry: t( 'retry' ),
					onRetry,
				} );
				( parts.page || ctx.root ).append( parts.error );
				return;
			}
			if ( parts.error ) {
				parts.error.remove();
			}
			const meta = list.meta;
			if ( ! parts.page ) {
				frame();
				parts.bar = setCommandBar(
					ctx.root,
					quickEmailsBar( ctx, meta, markFor( null ) )
				);
			} else {
				syncBar( parts.bar[ 1 ], meta );
			}
			if ( keyOf( list.data ) !== keys.rows ) {
				replaceKids(
					tbody,
					list.data.map( ( row ) =>
						templateRow( row, t, markFor( row ) )
					)
				);
				keys.rows = keyOf( list.data );
			}
			const footKey = keyOf( [ meta.pager, meta.page, meta.filtered ] );
			if ( footKey !== keys.foot ) {
				parts.foot.forEach( ( el ) => el && el.remove() );
				parts.foot = listFoot( ctx, list, markFor( null ) );
				parts.foot.forEach(
					( el ) => el && parts.surface.append( el )
				);
				keys.foot = footKey;
			}
		},
		remove() {
			parts.bar.forEach( ( el ) => el.remove() );
			if ( parts.page ) {
				releaseFrame( parts.page );
				parts.page.remove();
			}
		},
	};
}
