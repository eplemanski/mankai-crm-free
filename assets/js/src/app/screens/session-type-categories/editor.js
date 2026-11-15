/**
 * The add and edit popup (renderer.php, the cp-stc-modal markup), filled and opened as the page's own
 * script does it (session-types-list.js): Add clears it and hides the link key, Edit fills the name, the
 * read-only link key and Shown. Its form keeps the PHP page's fields (a plain POST would still save),
 * but Save goes through the resource, and a refused name gets its message at the field.
 */
import { h } from '../../shell/dom.js';
import { popup } from '../../kit/popup.js';
import { textField, fieldError } from '../../kit/field.js';
import { checkbox } from '../../kit/checkbox.js';

/**
 * A hidden field.
 *
 * @param {Object} attrs Its attributes.
 * @return {HTMLElement} The input.
 */
const hidden = ( attrs ) =>
	h( 'input', Object.assign( { type: 'hidden' }, attrs ) );

/**
 * The popup's form.
 *
 * @param {Function} t    Words.
 * @param {Object}   form meta.form: { action, nonce }.
 * @return {HTMLFormElement} The form.
 */
function editorForm( t, form ) {
	const path =
		window.location.pathname +
		window.location.search
			.replace( /([?&])mankai_app=[^&]*&?/, '$1' )
			.replace( /[?&]$/, '' );
	return h(
		'form',
		{ id: 'cp-stc-modal-form', method: 'post', action: form.action },
		hidden( { name: '_cp_admin_portal_referer', value: '1' } ),
		h(
			'div',
			{ class: 'cp-shell-popup__body' },
			hidden( {
				id: 'cp_stc_nonce',
				name: 'cp_stc_nonce',
				value: form.nonce,
			} ),
			hidden( { name: '_wp_http_referer', value: path } ),
			hidden( {
				name: 'action',
				value: 'mankai_session_type_categories_save',
			} ),
			hidden( { name: 'cp_stc_action', value: 'save' } ),
			hidden( { name: 'cp_stc_key', id: 'cp-stc-modal-key', value: '' } ),
			h(
				'div',
				{ class: 'cp-shell-popup__fields', role: 'group' },
				textField( {
					id: 'cp-stc-modal-name',
					name: 'cp_stc_name',
					label: t( 'name' ),
					required: true,
					autocomplete: 'off',
					placeholder: t( 'name_placeholder' ),
				} ),
				textField( {
					id: 'cp-stc-modal-slug',
					label: t( 'link_key' ),
					readOnly: true,
					hint: t( 'link_key_hint' ),
					wrapId: 'cp-stc-modal-key-field',
					hidden: true,
				} ),
				checkbox( {
					legend: t( 'shown' ),
					id: 'cp-stc-modal-active',
					name: 'cp_stc_active',
					label: t( 'show_on_booking' ),
					checked: true,
				} )
			)
		),
		h(
			'div',
			{ class: 'cp-shell-popup__footer' },
			h(
				'button',
				{ type: 'button', class: 'crm-btn crm-btn--secondary' },
				t( 'cancel' )
			),
			h(
				'button',
				{ type: 'submit', class: 'crm-btn crm-btn--success' },
				t( 'save' )
			)
		)
	);
}

/**
 * Makes the editor.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   meta   The list's meta (the form's address and nonce).
 * @param {Function} onSave ( { key, name, active, version }, button ) => Promise: the refusal's
 *                          fields (current: the record as it now is), null when saved, undefined
 *                          when a save was already in flight.
 * @return {Object} { overlay, open( row|null ), close(), dirty() }.
 */
export function createEditor( ctx, meta, onSave ) {
	const t = ctx.t;
	const form = editorForm( t, meta.form );
	const box = popup( ctx, {
		id: 'cp-stc-modal-overlay',
		titleId: 'cp-stc-modal-title',
		title: t( 'add_title' ),
		lede: t( 'lede' ),
		closeLabel: t( 'close' ),
		content: form,
	} );
	const field = ( id ) => form.querySelector( '#' + id );
	let editing = null;
	let filled = '';
	const state = () =>
		[
			field( 'cp-stc-modal-name' ).value,
			field( 'cp-stc-modal-active' ).checked,
		].join( '\u0001' );

	/**
	 * Fills the form for a category, or empties it for a new one (session-types-list.js, fill()).
	 *
	 * @param {Object|null} row The category, or null.
	 */
	function fill( row ) {
		editing = row;
		box.setTitle( row ? t( 'edit_title' ) : t( 'add_title' ) );
		field( 'cp-stc-modal-key' ).value = row ? row.key : '';
		field( 'cp-stc-modal-name' ).value = row ? row.name : '';
		// A refusal from an earlier try belongs to that try (it would block the next Save).
		field( 'cp-stc-modal-name' ).setCustomValidity( '' );
		field( 'cp-stc-modal-slug' ).value = row ? row.key : '';
		field( 'cp-stc-modal-key-field' ).hidden = ! row;
		field( 'cp-stc-modal-active' ).checked = row
			? Boolean( row.active )
			: true;
		filled = state();
	}

	ctx.on(
		form.querySelector( '.cp-shell-popup__footer button[type="button"]' ),
		'click',
		() => box.close()
	);
	ctx.on( form, 'submit', async ( event ) => {
		event.preventDefault();
		const name = field( 'cp-stc-modal-name' );
		const refused = await onSave(
			{
				key: editing ? editing.key : '',
				name: name.value,
				active: field( 'cp-stc-modal-active' ).checked,
				version: editing ? editing.version : '',
			},
			form.querySelector( 'button[type="submit"]' )
		);
		if ( undefined === refused ) {
			return; // Already saving: the second press sent nothing.
		}
		if ( refused && refused.current ) {
			// Changed elsewhere: the popup shows the category as it is now, and the next Save is made
			// on that version.
			fill( refused.current );
		} else if ( refused && refused.name ) {
			fieldError( ctx, name, refused.name );
		} else if ( ! refused ) {
			box.close();
			fill( null ); // As the PHP page after its reload: an empty Add form.
		}
	} );

	return {
		overlay: box.overlay,
		open( row ) {
			fill( row );
			box.open();
		},
		close: () => box.close(),
		dirty: () => box.isOpen() && state() !== filled,
	};
}
