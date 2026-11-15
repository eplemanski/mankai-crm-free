/**
 * The Clients hub's three panes, as the page prints their shells (list-hub.php,
 * mankai_admin_portal_clients_hub_echo_panes()): the details drawer, New client and Edit. Their insides
 * are drawn by drawer.js and forms.js. New client and Edit carry the unsaved-changes guard's attributes
 * (mankai_portal_unsaved_guard_panel_attrs()); the guard (cp-portal-unsaved-guard.js) is bound to them
 * once they are on the page.
 */
import { h } from '../../shell/dom.js';
import { guardUnsaved } from '../../shell/legacy.js';

/**
 * The guard's attributes for a pane: its Cancel and its scrim leave it, Escape closes it, and it is
 * dirty only while a field differs from where it was.
 *
 * @param {string} name add or edit.
 * @return {Object} Attributes.
 */
function guardAttrs( name ) {
	return {
		'data-cp-unsaved-guard': '1',
		'data-cp-guard-exit': '#cp-cl-' + name + '-cancel',
		'data-cp-guard-backdrop': '#cp-cl-' + name + '-scrim',
		'data-cp-guard-esc': '1',
		'data-cp-guard-compare': '1',
	};
}

/**
 * A form pane (New client, Edit).
 *
 * @param {string}      name  add or edit.
 * @param {HTMLElement} title Its h2.
 * @param {HTMLElement} meta  Its line under the title.
 * @param {string}      save  Its save button's words.
 * @param {Function}    t     Words.
 * @return {Object} { root, scrim, body, title, cancel, save }.
 */
function formPane( name, title, meta, save, t ) {
	const scrim = h( 'div', { id: 'cp-cl-' + name + '-scrim' } );
	const body = h( 'div', {
		class: 'cp-cl-pane__body',
		id: 'cp-cl-' + name + '-body',
	} );
	const cancel = h(
		'button',
		{
			type: 'button',
			class: 'cp-cl-cancel',
			id: 'cp-cl-' + name + '-cancel',
		},
		t( 'cancel' )
	);
	const saveBtn = h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--success',
			id: 'cp-cl-' + name + '-save',
		},
		save
	);
	const root = h(
		'div',
		Object.assign(
			{ id: 'cp-cl-' + name + '-root', 'aria-hidden': 'true' },
			guardAttrs( name )
		),
		scrim,
		h(
			'aside',
			{
				id: 'cp-cl-' + name,
				class: 'cp-cl-pane',
				role: 'dialog',
				'aria-labelledby': 'cp-cl-' + name + '-title',
			},
			h(
				'div',
				{ class: 'cp-cl-pane__head' },
				h(
					'div',
					{ class: 'cp-cl-pane__head-row' },
					h( 'div', null, title, meta )
				)
			),
			body,
			h( 'div', { class: 'cp-cl-pane__foot is-on' }, cancel, saveBtn )
		)
	);
	return { root, scrim, body, title, cancel, save: saveBtn };
}

/**
 * The details drawer.
 *
 * @param {Function} t Words.
 * @return {Object} { root, scrim, close, photo, title, pills, email, phone, body, foot }.
 */
function drawerPane( t ) {
	const d = {
		scrim: h( 'div', { id: 'cp-cl-scrim' } ),
		close: h(
			'button',
			{
				type: 'button',
				class: 'cp-cl-close',
				id: 'cp-cl-drawer-close',
				'aria-label': t( 'close' ),
			},
			'×'
		),
		photo: h( 'span', {
			class: 'cp-cl-cell__photo cp-cl-id__photo',
			id: 'cp-cl-drawer-photo',
			'data-ini': '',
		} ),
		title: h( 'h2', { id: 'cp-cl-drawer-title' }, t( 'client' ) ),
		pills: h( 'div', {
			class: 'cp-cl-pane__pills',
			id: 'cp-cl-drawer-pills',
		} ),
		email: h( 'p', { class: 'cp-cl-id__line', id: 'cp-cl-drawer-email' } ),
		phone: h( 'p', {
			class: 'cp-cl-id__line',
			id: 'cp-cl-drawer-phone',
			hidden: true,
		} ),
		body: h( 'div', {
			class: 'cp-cl-pane__body',
			id: 'cp-cl-drawer-body',
		} ),
		foot: h( 'div', { class: 'cp-cl-pane__foot', id: 'cp-cl-foot' } ),
	};
	d.root = h(
		'div',
		{ id: 'cp-cl-drawer-root', 'aria-hidden': 'true' },
		d.scrim,
		h(
			'aside',
			{
				id: 'cp-cl-drawer',
				class: 'cp-cl-pane',
				role: 'dialog',
				'aria-labelledby': 'cp-cl-drawer-title',
			},
			h(
				'div',
				{ class: 'cp-cl-pane__head' },
				h(
					'div',
					{ class: 'cp-cl-pane__head-row' },
					h( 'p', { class: 'cp-cl-pane__kicker' }, t( 'details' ) ),
					d.close
				),
				h(
					'div',
					{ class: 'cp-cl-id' },
					d.photo,
					h(
						'div',
						{ class: 'cp-cl-id__text' },
						h(
							'div',
							{ class: 'cp-cl-id__name-row' },
							d.title,
							d.pills
						),
						d.email,
						d.phone
					)
				)
			),
			d.body,
			d.foot
		)
	);
	return d;
}

/**
 * Draws the three panes after the page, in the mount's content wrapper, and binds the guard to them.
 *
 * @param {Element}  page The page element (the panes follow it).
 * @param {Function} t    Words.
 * @return {Object} { view, add, edit, remove() }.
 */
export function mountPanes( page, t ) {
	const view = drawerPane( t );
	const add = formPane(
		'add',
		h( 'h2', { id: 'cp-cl-add-title' }, t( 'new_title' ) ),
		h( 'p', { class: 'cp-cl-pane__meta' }, t( 'new_meta' ) ),
		t( 'create' ),
		t
	);
	const edit = formPane(
		'edit',
		h( 'h2', { id: 'cp-cl-edit-title' }, t( 'edit' ) ),
		h(
			'p',
			{ class: 'cp-cl-pane__meta', id: 'cp-cl-edit-meta' },
			t( 'edit_meta' )
		),
		t( 'save' ),
		t
	);
	page.after( view.root, add.root, edit.root );
	guardUnsaved();
	return {
		view,
		add,
		edit,
		remove() {
			[ view.root, add.root, edit.root ].forEach( ( el ) => el.remove() );
		},
	};
}
