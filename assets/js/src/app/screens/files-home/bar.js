/**
 * The Files home's header (home-page.php: mankai_portal_storage_home_command_bar()): the title, then on the right
 * when the files were counted, Count again, the "?" and All files.
 */
import { h } from '../../shell/dom.js';
import { hubBar } from '../../kit/hub-bar.js';
import { roundButton, helpButton } from '../../kit/files/header.js';

/**
 * The home's bar.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} home The home answer.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function homeBar( ctx, home ) {
	const t = ctx.t;
	const actions = [
		h(
			'span',
			{ class: 'cp-files-counted', id: 'cp-files-counted' },
			home.count.words
		),
		roundButton( {
			id: 'cp-files-recount',
			label: t( 'count_again' ),
			icon: 'refresh',
		} ),
		helpButton( ctx ),
	];
	if ( home.all_url ) {
		actions.push(
			h(
				'a',
				{
					class: 'cp-ap-context-command-bar__item cp-files-header-link cp-ap-context-command-bar__item--primary',
					href: home.all_url,
				},
				h(
					'span',
					{ class: 'cp-ap-context-command-bar__label' },
					t( 'all_files' )
				)
			)
		);
	}
	return hubBar( {
		hub: 'files',
		context: 'studio-storage',
		prefix: 'files',
		title: t( 'title' ),
		search: null,
		actions,
	} );
}
