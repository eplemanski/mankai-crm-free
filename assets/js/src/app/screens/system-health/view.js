/**
 * The System health page: the Settings bar with Force refresh and Copy report, the frame (this page
 * prints no heading of its own), and one stack holding the notices, the summary strip, the report and a
 * panel per group (renderer.php). The stack is drawn again for every answer: it is short, and it holds
 * the notices the address asks for.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { errorState } from '../../kit/error-state.js';
import { systemHealthBar, syncBar } from './bar.js';
import { summaryParts } from './summary.js';
import { groupPanel } from './rows.js';
import { runScripts } from '../../kit/pane-host.js';

const PAGE_CLASSES =
	'admin-page-layout cp-admin-wrap cp-syshealth-page cp-syshealth-page--flat cp-syshealth-page--shell-command-bar';

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( list ), remove() }.
 */
export function createView( ctx, onRetry ) {
	const t = ctx.t;
	const parts = { page: null, stack: null, bar: [], error: null };

	const frame = () => {
		parts.stack = h( 'div', { class: 'cp-syshealth-stack' } );
		parts.page = pageFrame( ctx.root, { classes: PAGE_CLASSES } );
		parts.page.append( parts.stack );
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
					systemHealthBar( ctx, meta )
				);
			} else {
				syncBar( parts.bar[ 1 ], meta );
			}
			replaceKids(
				parts.stack,
				summaryParts( meta ),
				list.data.map( ( group ) => groupPanel( group, meta, t ) )
			);
			// The Move panel's script binds the panel it finds, so it runs once the panel is in the page.
			if ( meta.move && meta.move.scripts.length ) {
				runScripts(
					meta.move.scripts,
					parts.stack,
					ctx.root.ownerDocument
				);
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
