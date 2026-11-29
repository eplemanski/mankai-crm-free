/**
 * The New coupon and Edit coupon dialog (renderer.php, mankai_portal_admin_coupons_render_modal_embed() and
 * _render_modal_fields()), filled and opened as the page's own script does it (coupons.js, mankaiCpnOpen() and
 * mankaiCpnEdit()): New empties it (10%, Retainer only, unlimited, Anyone, active), Edit fills it from the row. Save goes
 * through the resource; ×, Cancel, the overlay and Escape ask first when a field was changed (the page's unsaved
 * guard, compare mode: changed means different from when it opened).
 */
import { h } from '../../shell/dom.js';
import { overlayDialog } from '../../kit/overlay-dialog.js';
import { confirm } from '../../kit/feedback.js';

/**
 * A labelled field: `div.cp-cpn-field > label + control [+ small]`.
 *
 * @param {string}  label   The label.
 * @param {Element} control The input or select (its id is the label's `for`).
 * @param {Element} hint    The small line under it, or null.
 * @param {string}  extra   More classes on the field.
 * @return {HTMLElement} The field.
 */
const field = ( label, control, hint = null, extra = '' ) =>
	h(
		'div',
		{ class: [ 'cp-cpn-field', extra ] },
		h( 'label', { for: control.id }, label ),
		control,
		hint
	);

/**
 * "This coupon is active": the CRM's option box around the checkbox.
 *
 * @param {Function} t     Words.
 * @param {Element}  input The checkbox.
 * @return {HTMLElement} `div.cp-cpn-field.cp-cpn-field--active`.
 */
function activeOption( t, input ) {
	return h(
		'div',
		{ class: 'cp-cpn-field cp-cpn-field--active' },
		h(
			'label',
			{ class: 'cp-ste-option', for: 'cpCpnActive' },
			input,
			h(
				'span',
				{ class: 'cp-ste-option__check', 'aria-hidden': 'true' },
				h( 'span', { class: 'cp-ste-option__tick' } )
			),
			h(
				'span',
				{ class: 'cp-ste-option__body' },
				h(
					'span',
					{ class: 'cp-ste-option__title' },
					t( 'active_title' )
				),
				h(
					'span',
					{ class: 'cp-ste-option__hint' },
					t( 'active_hint' )
				)
			)
		)
	);
}

/**
 * The dialog's inputs, by name.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta (show_applies, users).
 * @return {Object} The inputs.
 */
function inputsOf( t, meta ) {
	const show = meta.show_applies;
	return {
		id: h( 'input', { type: 'hidden', id: 'cpCpnId', value: '' } ),
		code: h( 'input', {
			type: 'text',
			id: 'cpCpnCode',
			class: 'cp-cpn-input--code',
			placeholder: t( 'code_placeholder' ),
		} ),
		pct: h( 'input', {
			type: 'number',
			id: 'cpCpnPct',
			min: '1',
			max: '100',
			value: '10',
		} ),
		applies: show
			? h(
					'select',
					{ id: 'cpCpnApplies' },
					[ 'retainer', 'session', 'both' ].map( ( v ) =>
						h( 'option', { value: v }, t( 'applies_' + v ) )
					)
				)
			: h( 'input', {
					type: 'hidden',
					id: 'cpCpnApplies',
					value: 'both',
				} ),
		max: h( 'input', {
			type: 'number',
			id: 'cpCpnMax',
			min: '0',
			value: '0',
		} ),
		user: h(
			'select',
			{ id: 'cpCpnUser' },
			h( 'option', { value: '0' }, t( 'anyone' ) ),
			meta.users.map( ( u ) =>
				h( 'option', { value: String( u.id ) }, u.label )
			)
		),
		active: h( 'input', {
			type: 'checkbox',
			class: 'cp-ste-option__input',
			id: 'cpCpnActive',
			checked: true,
		} ),
	};
}

/**
 * The dialog's fields.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta (show_applies, users).
 * @return {Object} { kids: the body's content, inputs: by name }.
 */
function fields( t, meta ) {
	const show = meta.show_applies;
	const inputs = inputsOf( t, meta );
	const kids = [
		inputs.id,
		field(
			t( 'code_label' ),
			inputs.code,
			h( 'small', null, t( 'code_hint' ) )
		),
		h(
			'div',
			{ class: 'cp-cpn-row' },
			field(
				t( 'pct_label' ),
				inputs.pct,
				null,
				show ? '' : 'cp-cpn-field--full'
			),
			show ? field( t( 'applies_label' ), inputs.applies ) : null
		),
		show ? null : inputs.applies,
		h(
			'div',
			{ class: 'cp-cpn-row' },
			field(
				t( 'max_label' ),
				inputs.max,
				h( 'small', null, t( 'max_hint' ) )
			),
			field(
				t( 'user_label' ),
				inputs.user,
				h(
					'small',
					{ title: t( 'user_hint_title' ) },
					t( 'user_hint' )
				)
			)
		),
		activeOption( t, inputs.active ),
	];
	return { kids, inputs };
}

/**
 * Makes the dialog.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   meta   The list's meta (show_applies, users).
 * @param {Function} onSave ( values, button ) => Promise<Object|null|undefined>: the write's answer.
 * @return {Object} { overlay, open( row|null ), close(), dirty() }.
 */
export function createEditor( ctx, meta, onSave ) {
	const t = ctx.t;
	const { kids, inputs } = fields( t, meta );
	const cancel = h(
		'button',
		{ type: 'button', class: 'crm-btn crm-btn--secondary' },
		t( 'cancel' )
	);
	const save = h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--success',
			id: 'cpCpnSaveBtn',
		},
		t( 'create' )
	);
	let editing = null;
	let start = '';
	const state = () =>
		[ 'code', 'pct', 'applies', 'max', 'user' ]
			.map( ( k ) => inputs[ k ].value )
			.concat( inputs.active.checked )
			.join( '\u0001' );
	const dirty = () => box.isOpen() && state() !== start;
	const box = overlayDialog( ctx, {
		id: 'cp-cpn-overlay',
		family: 'cpn',
		titleId: 'cp-cpn-modal-title',
		title: t( 'new_title' ),
		lede: t( 'lede' ),
		closeLabel: t( 'close' ),
		body: kids,
		footer: [ cancel, save ],
		mayClose: () =>
			dirty()
				? confirm( {
						title: t( 'guard_title' ),
						message: t( 'guard_message' ),
						confirmLabel: t( 'guard_leave' ),
						cancelLabel: t( 'guard_stay' ),
						danger: true,
					} )
				: Promise.resolve( true ),
	} );

	/**
	 * Fills the dialog for a coupon, or empties it for a new one (coupons.js, mankaiCpnEdit() and mankaiCpnOpen()).
	 *
	 * @param {Object|null} row The coupon, or null.
	 */
	function fill( row ) {
		editing = row;
		const f = row ? row.form : null;
		const isSelect = 'SELECT' === inputs.applies.tagName;
		inputs.id.value = row ? row.id : '';
		inputs.code.value = f ? f.code : '';
		inputs.pct.value = f ? f.discount_pct : '10';
		inputs.applies.value =
			( f && f.applies_to ) || ( isSelect ? 'retainer' : 'both' );
		inputs.max.value = f ? f.max_uses : '0';
		inputs.user.value = f ? f.assigned_user : '0';
		inputs.active.checked = f ? f.active : true;
		box.setTitle( t( row ? 'edit_title' : 'new_title' ) );
		save.textContent = t( row ? 'save_changes' : 'create' );
		start = state();
	}

	ctx.on( cancel, 'click', () => box.requestClose() );
	ctx.on( save, 'click', async () => {
		const answer = await onSave(
			{
				id: editing ? editing.id : '',
				code: inputs.code.value.trim(),
				discount_pct: inputs.pct.value,
				applies_to: inputs.applies.value,
				max_uses: inputs.max.value,
				assigned_user: inputs.user.value,
				active: inputs.active.checked,
				version: editing ? editing.version : '',
			},
			save
		);
		if ( answer && answer.ok ) {
			box.close();
		} else if ( answer && answer.error && answer.error.current ) {
			fill( answer.error.current ); // Changed elsewhere: the next Save is made on the coupon as it now is.
		}
	} );

	return {
		overlay: box.overlay,
		open( row ) {
			fill( row );
			box.open();
		},
		close: () => box.close(),
		dirty,
	};
}
