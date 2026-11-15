/**
 * What the website content editors' pages share around their form: the form the PHP editor prints (its hidden
 * fields, the heading for screen readers, the desk) and the busy state of the bar's Save button.
 */
import { h } from '../../shell/dom.js';

/**
 * The form the PHP editor prints: its hidden fields (the handler's own; the door needs none of them), the heading for
 * screen readers and the desk.
 *
 * @param {Object}      ctx     The screen's context.
 * @param {Object}      model   The model.
 * @param {HTMLElement} h1      The heading.
 * @param {HTMLElement} desk    The desk.
 * @param {Object}      profile The editor's profile.
 * @return {HTMLFormElement} The form.
 */
export function editorForm( ctx, model, h1, desk, profile ) {
	const hidden = ( name, value, id ) =>
		h( 'input', { type: 'hidden', name, value, id: id || null } );
	return h(
		'form',
		{
			method: 'post',
			action: new URL( 'admin-post.php', ctx.base ).href,
			class: profile.formClass,
			id: profile.formId,
			'data-cp-unsaved-guard': '1',
			'data-cp-guard-save-event': '1',
			'data-cp-guard-compare': profile.guardCompare ? '1' : null,
		},
		hidden( '_cp_admin_portal_referer', '1' ),
		hidden( profile.nonce, '', profile.nonce ),
		hidden( '_wp_http_referer', '' ),
		hidden( 'action', profile.action ),
		hidden( 'post_id', String( model.id ) ),
		h1,
		desk
	);
}

/**
 * Shows the bar's Save button as busy (its label says Saving while the save is out) or ready again, as the PHP page's
 * script does.
 *
 * @param {string}   formId The editor's form.
 * @param {boolean}  on     Busy.
 * @param {Function} t      The screen's words.
 */
export function saveBusy( formId, on, t ) {
	document
		.querySelectorAll( `button[form="${ formId }"]` )
		.forEach( ( button ) => {
			button.disabled = on;
			const label = button.querySelector(
				'.cp-ap-context-command-bar__label'
			);
			if ( label ) {
				// As the PHP page's script does: it keeps the button's own words on the label while it says Saving.
				if ( on && ! label.getAttribute( 'data-mk-save-label' ) ) {
					label.setAttribute(
						'data-mk-save-label',
						label.textContent || t( 'save' )
					);
				}
				label.textContent = on
					? t( 'saving' )
					: label.getAttribute( 'data-mk-save-label' ) || t( 'save' );
			}
		} );
}
