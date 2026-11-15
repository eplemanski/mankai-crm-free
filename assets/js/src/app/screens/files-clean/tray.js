/**
 * Clean out's tray (clean-page.php: mankai_portal_storage_clean_echo_tray()): the bar that says what is ticked, with
 * Untick all and Delete. Hidden until something is ticked.
 */
import { h } from '../../shell/dom.js';
import { filesIcon } from '../../kit/files/icons.js';

/**
 * The tray.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} `div.cp-files-tray`.
 */
export function tray( t ) {
	return h(
		'div',
		{
			class: 'cp-files-tray',
			id: 'cp-files-tray',
			role: 'region',
			'aria-label': t( 'tray_label' ),
			hidden: true,
		},
		h( 'span', {
			class: 'cp-files-tray__say',
			id: 'cp-files-tray-say',
			role: 'status',
		} ),
		h(
			'button',
			{
				type: 'button',
				class: 'cp-files-tray__button',
				id: 'cp-files-tray-clear',
			},
			t( 'untick_all' )
		),
		h(
			'button',
			{
				type: 'button',
				class: 'cp-files-tray__button cp-files-tray__button--delete',
				id: 'cp-files-tray-delete',
			},
			filesIcon( 'trash' ),
			t( 'delete_dots' )
		)
	);
}
