/**
 * The Archived chats page: the close bar, the page head, the table with the pages under it, or the empty state
 * (staff-archive.php, mankai_conv_staff_archive_page()). The table is drawn again only when the page of chats
 * changed.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { closeBar } from '../../kit/close-bar.js';
import { contentWrap, releaseFrame } from '../../kit/frame.js';
import { adoptNotices } from '../../shell/notices.js';
import { table } from '../../kit/table.js';
import { pager } from '../../kit/pager.js';
import { pagerShape } from '../../kit/pager-shape.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { keyOf } from '../../kit/list-screen.js';
import { headRow, chatRow } from './rows.js';

const PAGE_CLASSES =
	'wrap admin-page-layout cp-admin-wrap cp-ap-list-page cp-conv-archive-page cp-conv-archive-page--fullbleed';

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, onRetry ) {
	const t = ctx.t;
	const parts = { page: null, records: null, bar: [], error: null };
	let drawn = null;

	const frame = () => {
		const heading = h(
			'h1',
			{ class: 'crm-page-head__title screen-reader-text' },
			t( 'title' )
		);
		parts.records = h( 'div', { class: 'cp-conv-archive-records' } );
		parts.page = h(
			'div',
			{ class: PAGE_CLASSES },
			h(
				'div',
				{
					class: 'crm-page-head cp-ap-list-page-head cp-conv-archive-head',
				},
				heading
			),
			parts.records
		);
		contentWrap( ctx.root ).append( parts.page );
		adoptNotices( heading );
	};

	const content = ( list ) => {
		const meta = list.meta;
		if ( ! meta.total ) {
			return [
				emptyState( {
					icon: 'archive',
					title: t( 'empty_title' ),
					text: t( 'empty_text' ),
					cta: { url: meta.close, label: t( 'back_to_messages' ) },
					extra: 'cp-conv-archive-empty',
				} ),
			];
		}
		return [
			table( {
				classes: 'cp-conv-archive-table',
				head: headRow( t ),
				rows: list.data.map( ( row ) => chatRow( row, t ) ),
			} ),
			pager( pagerShape( meta, t, t( 'chats' ) ) ),
		];
	};

	return {
		draw( list ) {
			if ( parts.error ) {
				parts.error.remove();
				parts.error = null;
			}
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
			if ( ! parts.page ) {
				frame();
				parts.bar = setCommandBar(
					ctx.root,
					closeBar( {
						context: 'conversations-archive',
						closeUrl: list.meta.close,
						closeLabel: t( 'close' ),
						title: t( 'title' ),
						right: [],
						replacesNav: true,
					} )
				);
			}
			const key = keyOf( [ list.data, list.meta ] );
			if ( key !== drawn ) {
				replaceKids( parts.records, content( list ) );
				drawn = key;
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
