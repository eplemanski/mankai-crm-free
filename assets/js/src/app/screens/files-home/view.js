/**
 * The Files home's page: the bar, the frame, the counting strip, the tiles and the three cards
 * (home-page.php: mankai_portal_storage_home_page()).
 */
import { h } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { errorState } from '../../kit/error-state.js';
import { homeBar } from './bar.js';
import { storageTile, kindTile } from './tiles.js';
import { cleanCard, recentCard, foldersCard } from './cards.js';

/**
 * The strip across the top while a count is running: the figures below grow until it is done.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} count The home's `count`.
 * @return {HTMLElement} `div.cp-files-counting`.
 */
function countingStrip( ctx, count ) {
	return h(
		'div',
		{ class: 'cp-files-counting', id: 'cp-files-counting', role: 'status' },
		h(
			'span',
			{
				class: 'cp-files-counting__words',
				id: 'cp-files-counting-words',
			},
			count.words
		),
		h(
			'span',
			{ class: 'cp-files-counting__say' },
			ctx.t( 'counting_say' )
		),
		h(
			'span',
			{ class: 'cp-files-bar', 'aria-hidden': 'true' },
			h( 'i', {
				class: 'cp-files-tone--photo',
				id: 'cp-files-counting-bar',
				style: '--cp-files-share:' + count.percent + '%',
			} )
		)
	);
}

/**
 * Makes the view.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Function} onRetry Asks again after an error.
 * @return {Object} { draw( answer ), remove() }.
 */
export function createView( ctx, onRetry ) {
	let bar = [];
	let page = null;

	return {
		/**
		 * Draws the home, or the error state.
		 *
		 * @param {Object} answer The home answer.
		 * @return {Object|null} { page, home } for the screen to bind; null when the answer was an error.
		 */
		draw( answer ) {
			if ( page ) {
				releaseFrame( page );
				page.remove();
			}
			page = pageFrame( ctx.root, {
				classes: 'admin-page-layout cp-admin-wrap cp-files-home-page',
				title: ctx.t( 'title' ),
			} );
			if ( ! answer.ok || ! answer.data || ! answer.data.count ) {
				page.append(
					errorState( ctx, {
						title: ctx.t( 'load_failed' ),
						text: answer.error ? answer.error.message : '',
						retry: ctx.t( 'retry' ),
						onRetry,
					} )
				);
				return null;
			}
			const home = answer.data;
			bar.forEach( ( el ) => el.remove() );
			bar = setCommandBar( ctx.root, homeBar( ctx, home ) );
			if ( home.count.running ) {
				page.append( countingStrip( ctx, home.count ) );
			}
			page.append(
				h(
					'div',
					{ class: 'cp-files-home' },
					h(
						'section',
						{
							class: 'cp-files-tiles',
							'aria-label': ctx.t( 'space_goes' ),
						},
						storageTile( ctx, home ),
						home.kinds.map( kindTile )
					),
					cleanCard( ctx, home ),
					recentCard( ctx, home ),
					foldersCard( ctx, home )
				)
			);
			return { page, home };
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
