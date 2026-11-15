/**
 * The archive page: the close bar, the frame, the notice after a restore or delete, and the table
 * (renderer.php, mankai_portal_admin_render_session_type_archive()). The rows are drawn again when the list
 * changed.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { closeBar } from '../../kit/close-bar.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { notice } from '../../kit/notice.js';
import { errorState } from '../../kit/error-state.js';
import { archiveRow, emptyRow } from './rows.js';
import { keyOf, controlMarker, taxTableLayout } from '../../kit/list-screen.js';

/**
 * Makes the view.
 *
 * @param {Object}   ctx      The screen's context.
 * @param {WeakMap}  controls Control => { action, row } (filled here, read by actions.js).
 * @param {Function} onRetry  Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, controls, onRetry ) {
	const t = ctx.t;
	const tbody = h( 'tbody' );
	const mark = controlMarker( controls );
	const parts = { page: null, bar: [], notice: null, error: null };
	const keys = { rows: null, bar: null };

	const frame = () => {
		parts.page = pageFrame( ctx.root, {
			classes:
				'cp-admin-wrap mk-theme-cpt-wrap mk-tax-manage mk-archives mk-archives--session-type-archive admin-page-layout cp-ap-list-page cp-ap-list-page--fullbleed mk-tax-manage--portal-shell mk-tax-manage--fullbleed',
			title: t( 'title' ),
			description: t( 'description' ),
		} );
		parts.page.append(
			taxTableLayout( {
				id: 'cp-st-archive-table',
				columns: [
					'name',
					'category',
					'price',
					'archived',
					'actions',
				].map( t ),
				tbody,
			} )
		);
	};

	const showNotice = ( shown ) => {
		if ( parts.notice ) {
			parts.notice.remove();
			parts.notice = null;
		}
		if ( shown ) {
			parts.notice = notice( ctx, {
				tone: shown.tone,
				text: shown.text,
				dismiss: t( 'kit_notice_dismiss' ),
				look: 'page',
			} );
			// Where the page's own notice ends up on a page load: after the admin notices, before the
			// description (wp-admin's common.js moves every notice after the heading).
			parts.page
				.querySelector( ':scope > p.screen-reader-text' )
				.before( parts.notice );
		}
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
			}
			if ( keyOf( meta.close ) !== keys.bar ) {
				parts.bar = setCommandBar(
					ctx.root,
					closeBar( {
						context: 'session-type-archive',
						closeUrl: meta.close,
						closeLabel: t( 'close' ),
						title: t( 'title' ),
						right: [],
						replacesNav: true,
					} )
				);
				keys.bar = keyOf( meta.close );
			}
			showNotice( meta.notice );
			if ( keyOf( list.data ) !== keys.rows ) {
				replaceKids(
					tbody,
					list.data.length
						? list.data.map( ( row ) =>
								archiveRow( row, t, mark( row ) )
							)
						: emptyRow( t )
				);
				keys.rows = keyOf( list.data );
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
