/**
 * Frame parts with more than a mark to set (shell/frame.js): the masthead (the workspace's view tabs in the
 * header, added and taken away rather than marked, as mankai_admin_portal_masthead_tabs_html() prints them and
 * mankai_app_frame_apply_header() redraws them) and the Settings rail (its current row lit and the parent
 * holding it open, as mankai_app_frame_apply_rail() marks it).
 */
import { h } from './dom.js';

const TABS = 'nav.cp-ap-workspace-tabs--masthead';

/**
 * Draws the masthead: the view tabs after the header's page title, the header and shell classes that
 * go with them.
 *
 * @param {Document}    doc      The document.
 * @param {Object|null} masthead { label, aria, tabs: [ { label, url, current } ] }, or null for none.
 */
export function drawMasthead( doc, masthead ) {
	const on = null !== masthead && 'object' === typeof masthead;
	doc.querySelectorAll( '.cp-admin-portal-header' ).forEach( ( header ) =>
		header.classList.toggle( 'cp-admin-portal-header--with-tabs', on )
	);
	doc.querySelectorAll( '.cp-admin-portal-shell' ).forEach( ( shell ) =>
		shell.classList.toggle(
			'cp-admin-portal-shell--with-masthead-tabs',
			on
		)
	);
	doc.querySelectorAll( '.cp-admin-portal-header__lead' ).forEach(
		( lead ) => {
			lead.querySelectorAll( TABS ).forEach( ( el ) => el.remove() );
			if ( ! on ) {
				return;
			}
			lead.append(
				h(
					'nav',
					{
						class: 'cp-ap-workspace-tabs cp-ap-workspace-tabs--masthead',
						'aria-label': masthead.aria,
					},
					masthead.tabs.map( ( tab ) =>
						h(
							'a',
							{
								href: tab.url,
								class: [
									'cp-ap-workspace-tabs__link',
									tab.current && 'is-active',
								],
								'aria-current': tab.current ? 'page' : null,
							},
							tab.label
						)
					)
				)
			);
		}
	);
}

/**
 * The Settings rail: the row whose id is `frame.rail` lit (is-active, aria-current), the parent holding it
 * open (the open attribute, is-open on its summary), every other row and parent as a page load leaves them.
 *
 * @param {Document} doc   The document.
 * @param {Object}   frame The frame ({ rail: row id, '' for none }).
 */
export function drawRail( doc, frame ) {
	const active = frame.rail || '';
	const rows = '[data-cp-side-panel] a.cp-settings-item[data-settings-id]';
	doc.querySelectorAll( rows ).forEach( ( a ) => {
		const on = '' !== active && a.dataset.settingsId === active;
		a.classList.toggle( 'is-active', on );
		if ( on ) {
			a.setAttribute( 'aria-current', 'page' );
		} else {
			a.removeAttribute( 'aria-current' );
		}
	} );
	doc.querySelectorAll(
		'[data-cp-side-panel] details.cp-settings-disclosure[data-settings-id]'
	).forEach( ( details ) => {
		const open =
			'' !== active &&
			( details.dataset.settingsId === active ||
				[ ...details.querySelectorAll( 'a[data-settings-id]' ) ].some(
					( a ) => a.dataset.settingsId === active
				) );
		details.open = open;
		details
			.querySelectorAll( ':scope > summary' )
			.forEach( ( summary ) =>
				summary.classList.toggle( 'is-open', open )
			);
	} );
}
