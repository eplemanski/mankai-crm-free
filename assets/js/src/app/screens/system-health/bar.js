/**
 * System health's command bar: the Settings bar with the page's two actions, Force refresh (a link to the
 * admin-post handler, with its nonce) and Copy report (renderer.php,
 * mankai_portal_admin_register_system_health_shell_command_bar()).
 */
import { h } from '../../shell/dom.js';
import { settingsBar } from '../../kit/settings-bar.js';

/**
 * The two actions.
 *
 * @param {Object}   meta The list's meta (refresh_url).
 * @param {Function} t    Words.
 * @return {HTMLElement[]} [ Force refresh, Copy report ].
 */
function actions( meta, t ) {
	const label = 'cp-ap-context-command-bar__label';
	return [
		h(
			'a',
			{
				href: meta.refresh_url,
				class: 'cp-ap-context-command-bar__item',
				title: t( 'refresh_title' ),
			},
			h( 'span', {
				class: 'dashicons dashicons-update',
				'aria-hidden': 'true',
			} ),
			h( 'span', { class: label }, t( 'refresh' ) )
		),
		h(
			'button',
			{
				type: 'button',
				id: 'cp-syshealth-copy',
				class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-ap-context-command-bar__save-cta',
				'data-copied-label': t( 'copied' ),
			},
			h( 'span', {
				class: 'dashicons dashicons-clipboard',
				'aria-hidden': 'true',
			} ),
			h( 'span', { class: label }, t( 'copy' ) )
		),
	];
}

/**
 * The bar for a list answer.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function systemHealthBar( ctx, meta ) {
	const t = ctx.t;
	return settingsBar( {
		context: 'portal-settings',
		title: t( 'tab' ),
		back: {
			url: meta.back,
			aria: t( 'back' ),
			full: t( 'back' ),
			short: t( 'back_short' ),
		},
		actions: actions( meta, t ),
	} );
}

/**
 * A new answer in the bar drawn before: the Force refresh link takes the new nonce.
 *
 * @param {Element} bar  The bar element (the second part systemHealthBar() made).
 * @param {Object}  meta The list's meta.
 */
export function syncBar( bar, meta ) {
	bar.querySelector( 'a.cp-ap-context-command-bar__item' ).setAttribute(
		'href',
		meta.refresh_url
	);
}
