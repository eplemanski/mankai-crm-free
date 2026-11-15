/**
 * A Settings page as mankai_admin_portal_settings_page() prints it (src/shell/settings.php): the Settings bar
 * with the page's title and Save, then, in the content wrapper, the page (its unsaved-changes guard on it),
 * the one shared form with its hidden fields (or the page's own markup for a page that saves elsewhere), the
 * page's nodes, and the slide-in panels' backdrop.
 */
import { h } from '../../shell/dom.js';
import { contentWrap } from '../../kit/frame.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { settingsBar } from '../../kit/settings-bar.js';
import { settingsNodes } from '../../kit/settings-nodes.js';

/** The shared form's id (Save submits it with form="…"). */
export const FORM_ID = 'cp-portal-settings-form';

const PAGE_CLASSES =
	'cp-settings-portal-page admin-page-layout cp-settings-shell cp-sv-form-shell cp-settings-portal-page--flat';

/**
 * The bar's Save (mankai_portal_admin_register_settings_shell_command_bar()).
 *
 * @param {string} label  "Save settings".
 * @param {string} formId The form it submits: the shared one, or the page's own.
 * @return {HTMLElement} The button.
 */
function saveButton( label, formId ) {
	return h(
		'button',
		{
			type: 'submit',
			form: formId,
			class: 'crm-btn crm-btn--success cp-ap-context-command-bar__save-cta cp-cps-shell-save',
		},
		h( 'span', {
			class: 'dashicons dashicons-saved',
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, label )
	);
}

/**
 * The Login page's on/off switch, left of Save (it is outside the page's form, so it posts with form="…").
 *
 * @param {Object} on { label, checked }.
 * @return {HTMLElement} The switch.
 */
function barSwitch( on ) {
	const box = h( 'input', {
		type: 'checkbox',
		id: 'cps-login-enabled',
		name: 'cps[login_enabled]',
		value: '1',
		form: FORM_ID,
		role: 'switch',
		...( on.checked ? { checked: true } : {} ),
	} );
	return h(
		'label',
		{ class: 'cps-cmdbar-toggle', for: 'cps-login-enabled' },
		h( 'span', { class: 'cps-cmdbar-toggle__label' }, on.label ),
		h( 'input', {
			type: 'hidden',
			name: 'cps[login_enabled]',
			value: '0',
			form: FORM_ID,
		} ),
		box,
		h( 'span', {
			class: 'cps-cmdbar-toggle__track',
			'aria-hidden': 'true',
		} )
	);
}

/**
 * Puts the page's bar in place.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} page The page (`data` of the answer).
 * @param {Object} meta The answer's meta.
 * @return {Element[]} [ spacer, bar ].
 */
export function drawBar( ctx, page, meta ) {
	const t = ctx.t;
	return setCommandBar(
		ctx.root,
		settingsBar( {
			context: 'portal-settings',
			title: page.title,
			back: {
				url: meta.back,
				aria: t( 'back' ),
				full: t( 'back' ),
				short: t( 'back_short' ),
			},
			actions: meta.may.save
				? [
						...( page.bar_switch
							? [ barSwitch( page.bar_switch ) ]
							: [] ),
						saveButton( t( 'save' ), page.form_id || FORM_ID ),
					]
				: [],
		} )
	);
}

/**
 * The shared form's hidden fields (wp_nonce_field(), the action, the page).
 *
 * @param {Object} page The page.
 * @param {Window} win  The window (the referer field holds the address, as wp_referer_field() prints it).
 * @return {HTMLElement[]} The fields.
 */
function hiddenFields( page, win ) {
	const hidden = ( attrs ) =>
		h( 'input', Object.assign( { type: 'hidden' }, attrs ) );
	return [
		hidden( {
			id: 'cp_admin_portal_settings_nonce',
			name: 'cp_admin_portal_settings_nonce',
			value: page.post.nonce,
		} ),
		hidden( {
			name: '_wp_http_referer',
			value: win.location.pathname + win.location.search,
		} ),
		hidden( { name: 'action', value: page.post.action } ),
		hidden( { name: 'cps[_tab]', value: page.page } ),
	];
}

/**
 * Integrations: the form behind "Create a new link", after the settings form
 * (mankai_admin_portal_settings_render_calendar_regen_form()).
 *
 * @param {Object|null} regen What it posts and asks (the answer's `regen`), or null.
 * @param {Window}      win   The window (the referer field holds the address).
 * @return {HTMLElement|null} The form.
 */
function regenForm( regen, win ) {
	if ( ! regen ) {
		return null;
	}
	const hidden = ( attrs ) =>
		h( 'input', Object.assign( { type: 'hidden' }, attrs ) );
	return h(
		'form',
		{
			method: 'post',
			action: regen.url,
			id: 'cps-cal-ics-regen-form',
			hidden: true,
			'data-cp-confirm': regen.confirm,
			'data-cp-confirm-title': regen.title,
			'data-cp-confirm-ok': regen.ok,
		},
		// The router adds it to every admin-post form a staff page prints (mankai_admin_portal_inject_form_referer()).
		hidden( { name: '_cp_admin_portal_referer', value: '1' } ),
		hidden( {
			id: 'cp_cal_regenerate_ics_token_nonce',
			name: 'cp_cal_regenerate_ics_token_nonce',
			value: regen.nonce,
		} ),
		hidden( {
			name: '_wp_http_referer',
			value: win.location.pathname + win.location.search,
		} ),
		hidden( { name: 'action', value: regen.action } ),
		hidden( { name: 'cp_cal_return_url', value: regen.return } )
	);
}

/**
 * Draws the page into the content wrapper and answers it.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} page The page (`data` of the answer).
 * @return {HTMLElement} The page element (the guarded root).
 */
export function drawPage( ctx, page ) {
	const doc = ctx.root.ownerDocument;
	const nodes = settingsNodes( page.nodes, page.icons );
	const body =
		'main' === page.form
			? h(
					'form',
					{
						id: FORM_ID,
						method: 'post',
						action: page.post.url,
						enctype: 'multipart/form-data',
					},
					hiddenFields( page, doc.defaultView ),
					nodes
				)
			: nodes;
	const el = h(
		'div',
		Object.assign(
			{
				class: [
					PAGE_CLASSES,
					'cps-tab-' + page.page,
					'cp-settings-portal-page--shell-command-bar',
				],
			},
			page.guard
		),
		h(
			'div',
			{ class: [ 'cps-page', page.wide && 'cps-page--wide' ] },
			body,
			regenForm( page.regen, doc.defaultView ),
			h( 'div', {
				class: 'cps-drawer-backdrop',
				'data-cps-drawer-backdrop': true,
				hidden: true,
			} )
		)
	);
	contentWrap( ctx.root ).append( el );
	return el;
}
