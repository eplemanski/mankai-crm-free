/**
 * The Documents list's page: the bar, the page head, the notices a redirect leaves, the records surface (surface.js)
 * and the New template dialog. The bar and the page are made once; the notices and the dialog are drawn again only
 * when what they say changed.
 */
import { setCommandBar } from '../../kit/bar-slot.js';
import { releaseFrame } from '../../kit/frame.js';
import { listPage } from '../../kit/list-page.js';
import { choiceDialog } from '../../kit/choice-dialog.js';
import { focusSpot, refocus } from '../../kit/list-focus.js';
import { keyOf } from '../../kit/list-screen.js';
import { docsBar, syncBar } from './bar.js';
import { notices } from './foot.js';
import { createSurface } from './surface.js';

/** The page's classes after `wrap`. */
const PAGE =
	'cp-doc-page admin-page-layout cp-admin-wrap cp-doc-hub-page cp-ap-list-page cp-doc-templates-list-page cp-doc-templates-rail-page cp-doc-templates-list-page--fullbleed cp-doc-hub-page--portal-shell cp-doc-templates-list-page--portal-shell';

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, onRetry ) {
	const surface = createSurface( ctx, onRetry );
	const keys = { notices: null, dialog: null };
	let bar = [];
	let page = null;
	let shown = [];
	let dialog = null;

	/**
	 * Draws the notices and the dialog, which sit beside the surface and change on their own.
	 *
	 * @param {Object} meta The list's meta.
	 */
	const drawAround = ( meta ) => {
		const noticeKey = keyOf( meta.notices );
		if ( noticeKey !== keys.notices ) {
			shown.forEach( ( el ) => el.remove() );
			shown = notices( ctx, meta.notices );
			page.prepend( ...shown );
			keys.notices = noticeKey;
		}
		const dialogKey = keyOf( meta.start );
		if ( dialogKey !== keys.dialog ) {
			if ( dialog ) {
				dialog.remove();
			}
			dialog = meta.start ? choiceDialog( meta.start ) : null;
			if ( dialog ) {
				page.append( dialog );
			}
			keys.dialog = dialogKey;
		}
	};

	return {
		draw( list ) {
			if ( ! page ) {
				page = listPage( ctx.root, {
					classes: PAGE,
					head: 'cp-ap-list-page-head cp-doc-hub-list-head--portal-shell',
					nest: true,
					title: ctx.t( 'title' ),
					subtitle: ctx.t( 'description' ),
				} );
				page.append( surface.el );
			}
			if ( list.ok ) {
				if ( ! bar.length ) {
					bar = setCommandBar( ctx.root, docsBar( ctx, list.meta ) );
				} else {
					syncBar( ctx, bar[ 1 ], list.meta );
				}
				drawAround( list.meta );
			}
			const spot = focusSpot( surface.el );
			surface.draw( list );
			refocus( surface.el, spot );
		},
		remove() {
			bar.forEach( ( el ) => el.remove() );
			if ( dialog ) {
				dialog.remove();
			}
			if ( page ) {
				releaseFrame( page );
				page.remove();
			}
		},
	};
}
