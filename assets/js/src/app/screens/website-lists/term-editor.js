/**
 * The add and edit popup of the category managers (taxonomy-manage-sections.php,
 * mankai_website_taxonomy_manage_echo_modal()), filled and opened as the page's own script does it
 * (assets/js/website-taxonomy-modal.js): Add empties it, Edit fills it from the row (parents that would
 * make a loop are disabled). Its form keeps the PHP page's fields (a plain POST would still save), but
 * Save goes through the resource.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { popup } from '../../kit/popup.js';
import { textField, fieldError } from '../../kit/field.js';
import { heroField } from './term-hero.js';

const hidden = ( attrs ) =>
	h( 'input', Object.assign( { type: 'hidden' }, attrs ) );

/**
 * A field wrapper the kit's text field does not cover (a select, a text area).
 *
 * @param {string}  id    The control's id.
 * @param {string}  label The label.
 * @param {Element} input The control.
 * @return {HTMLElement} `div.cp-pe-field.mk-theme-cpt-field`.
 */
const field = ( id, label, input ) =>
	h(
		'div',
		{ class: 'cp-pe-field mk-theme-cpt-field' },
		h( 'label', { for: id }, label ),
		input
	);

/**
 * The Parent dropdown (wp_dropdown_categories() with None first), or null for a flat taxonomy.
 *
 * @param {Function}      t       Words.
 * @param {Object[]|null} parents meta.parents: [ { value, label, level } ].
 * @return {HTMLElement|null} The field.
 */
function parentField( t, parents ) {
	if ( ! parents ) {
		return null;
	}
	const select = h(
		'select',
		{
			title: t( 'parent_title' ),
			name: 'term_parent',
			id: 'mk-tax-modal-parent',
			class: 'cp-pe-field__input mk-theme-cpt-edit__select',
		},
		parentOptions( t, parents )
	);
	return field( 'mk-tax-modal-parent', t( 'parent' ), select );
}

/**
 * The Parent dropdown's options: None, then each term with its level.
 *
 * @param {Function} t       Words.
 * @param {Object[]} parents meta.parents.
 * @return {HTMLElement[]} The options.
 */
function parentOptions( t, parents ) {
	return [
		h( 'option', { value: '-1' }, t( 'parent_none' ) ),
		...parents.map( ( p ) =>
			h(
				'option',
				{ class: 'level-' + p.level, value: p.value },
				p.label
			)
		),
	];
}

/**
 * The Name and Slug row, beside the hero image when the screen has one.
 *
 * @param {Function}    t    Words.
 * @param {Object|null} hero The hero field.
 * @return {HTMLElement} `div.mk-tax-modal-field-row`.
 */
function nameRow( t, hero ) {
	const fields = [
		textField( {
			id: 'mk-tax-modal-name',
			name: 'term_name',
			label: t( 'name' ),
			required: true,
			autocomplete: 'off',
			placeholder: t( 'name_placeholder' ),
		} ),
		textField( {
			id: 'mk-tax-modal-slug',
			name: 'term_slug',
			label: t( 'slug' ),
			autocomplete: 'off',
			placeholder: t( 'slug_placeholder' ),
		} ),
	];
	return h(
		'div',
		{
			class: {
				'mk-tax-modal-field-row': true,
				'mk-tax-modal-field-row--with-hero': Boolean( hero ),
			},
		},
		hero
			? [
					hero.field,
					h( 'div', { class: 'mk-tax-modal-field-col' }, fields ),
				]
			: fields
	);
}

/**
 * The popup's form.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta (form, parents).
 * @param {Object} hero The hero field (term-hero.js), or null when the screen has none.
 * @return {HTMLFormElement} The form.
 */
function termForm( ctx, meta, hero ) {
	const t = ctx.t;
	const path =
		window.location.pathname +
		window.location.search
			.replace( /([?&])mankai_app=[^&]*&?/, '$1' )
			.replace( /[?&]$/, '' );
	return h(
		'form',
		{ id: 'mk-tax-modal-form', method: 'post', action: meta.form.action },
		hidden( { name: '_cp_admin_portal_referer', value: '1' } ),
		h(
			'div',
			{ class: 'cp-shell-popup__body' },
			hidden( {
				id: 'cp_website_term_nonce',
				name: 'cp_website_term_nonce',
				value: meta.form.nonce,
			} ),
			hidden( { name: '_wp_http_referer', value: path } ),
			hidden( { name: 'action', value: 'mankai_website_save_term' } ),
			hidden( { name: 'redirect_route', value: ctx.route } ),
			hidden( { name: 'taxonomy', value: meta.form.taxonomy } ),
			hidden( {
				name: 'term_id',
				id: 'mk-tax-modal-term-id',
				value: '0',
			} ),
			h(
				'div',
				{ class: 'cp-shell-popup__fields', role: 'group' },
				nameRow( t, hero ),
				parentField( t, meta.parents ),
				field(
					'mk-tax-modal-description',
					t( 'description_label' ),
					h( 'textarea', {
						name: 'term_description',
						id: 'mk-tax-modal-description',
						class: 'large-text cp-pe-field__input',
						rows: '3',
						cols: '40',
						placeholder: t( 'description_placeholder' ),
					} )
				)
			)
		),
		h(
			'div',
			{ class: 'cp-shell-popup__footer' },
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--secondary mk-tax-modal-cancel',
				},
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
 * Puts the Parent dropdown on a parent and disables the parents that would make a loop
 * (website-taxonomy-modal.js, setParDis() and setParVal()).
 *
 * @param {HTMLSelectElement|null} select  The dropdown.
 * @param {number}                 parent  The parent (below 1: None).
 * @param {number[]}               exclude Parents not allowed.
 */
function setParent( select, parent, exclude ) {
	if ( ! select ) {
		return;
	}
	const out = new Set( ( exclude || [] ).map( String ) );
	[ ...select.options ].forEach( ( opt ) => {
		opt.disabled =
			! [ '-1', '', '0' ].includes( opt.value ) && out.has( opt.value );
	} );
	const want = parent > 0 ? String( parent ) : '-1';
	const index = [ ...select.options ].findIndex( ( o ) => o.value === want );
	select.selectedIndex = Math.max( 0, index );
}

/**
 * What Save sends.
 *
 * @param {Function}    el      ( id ) => the form's element.
 * @param {Object|null} editing The term being edited, or null for a new one.
 * @param {Object|null} hero    The hero field.
 * @return {Object} { id, name, slug, description, parent, version, hero? }.
 */
function formValues( el, editing, hero ) {
	const parent = el( 'mk-tax-modal-parent' );
	return {
		id: editing ? editing.id : 0,
		name: el( 'mk-tax-modal-name' ).value,
		slug: el( 'mk-tax-modal-slug' ).value,
		description: el( 'mk-tax-modal-description' ).value,
		parent: parent ? Number( parent.value ) : 0,
		version: editing ? editing.version : '',
		...( hero ? { hero: hero.value() } : {} ),
	};
}

/**
 * Makes the editor.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   meta   The list's meta.
 * @param {Function} onSave ( values, button ) => Promise: the refusal's fields, null when saved,
 *                          undefined when a save was already in flight.
 * @return {Object} { overlay, open( row|null ), close(), reset(), setParents( parents ) }.
 */
export function createTermEditor( ctx, meta, onSave ) {
	const t = ctx.t;
	const hero = meta.hero ? heroField( ctx ) : null;
	const form = termForm( ctx, meta, hero );
	const box = popup( ctx, {
		dialogClass: hero ? 'cp-shell-popup--wide' : '',
		id: 'mk-tax-modal-overlay',
		titleId: 'mk-tax-modal-title',
		title: t( 'add_title' ),
		lede: t( 'lede' ),
		closeLabel: t( 'close' ),
		closeClass: 'mk-tax-modal-cancel',
		// As website-taxonomy-modal.js: while WordPress's media chooser is open, Escape is its.
		keepOnEscape: () =>
			Boolean( hero && hero.choosing() ) ||
			form.ownerDocument.body.classList.contains( 'cp-fbp-open' ) ||
			Boolean( form.ownerDocument.querySelector( '.cp-fbp' ) ),
		content: form,
	} );
	const el = ( id ) => form.querySelector( '#' + id );
	let editing = null;

	/**
	 * Fills the form for a term (row.edit), or empties it for a new one.
	 *
	 * @param {Object|null} row The term's row, or null.
	 */
	function fill( row ) {
		editing = row;
		const d = row ? row.edit : {};
		box.setTitle( row ? t( 'edit_title' ) : t( 'add_title' ) );
		el( 'mk-tax-modal-term-id' ).value = row ? String( d.id ) : '0';
		el( 'mk-tax-modal-name' ).value = d.name || '';
		el( 'mk-tax-modal-name' ).setCustomValidity( '' );
		el( 'mk-tax-modal-slug' ).value = d.slug || '';
		el( 'mk-tax-modal-description' ).value = d.description || '';
		setParent(
			el( 'mk-tax-modal-parent' ),
			Number( d.parent ) || 0,
			d.excludeParents
		);
		if ( hero ) {
			hero.apply( d.heroImageId || 0, d.heroImageUrl || '' );
		}
	}

	ctx.on(
		form.querySelector( '.cp-shell-popup__footer .mk-tax-modal-cancel' ),
		'click',
		() => box.close()
	);
	const api = {
		overlay: box.overlay,
		open( row ) {
			fill( row );
			box.open();
		},
		close: () => box.close(),
		isOpen: () => box.isOpen(),
		// The page after a write is a page load on PHP: the popup as a page load leaves it.
		reset() {
			fill( null );
			if ( hero ) {
				hero.reset();
			}
		},
		// The terms changed (a save or delete): the Parent dropdown lists them as they now are.
		setParents( parents ) {
			const select = el( 'mk-tax-modal-parent' );
			if ( select && parents ) {
				replaceKids( select, parentOptions( t, parents ) );
			}
		},
	};
	ctx.on( form, 'submit', async ( event ) => {
		event.preventDefault();
		const refused = await onSave(
			formValues( el, editing, hero ),
			form.querySelector( 'button[type="submit"]' )
		);
		if ( refused && refused.current ) {
			fill( refused.current );
		} else if ( refused && refused.name ) {
			fieldError( ctx, el( 'mk-tax-modal-name' ), refused.name );
		} else if ( null === refused ) {
			box.close();
			api.reset(); // As the PHP page after its reload: an empty Add form, as a page load leaves it.
		}
	} );
	return api;
}
