/**
 * The editor's module panes, parked in the rail until a card opens one (edit-screen-panes.php): Access, Gallery
 * settings, Booking details and Questionnaire, then the pick names pane. What the old scripts replace with markup the
 * server answers (the expiry field, what an add-on prints into Client options, the questionnaire's answers, the pick
 * names pane) stays server-made.
 */
import { h } from '../../../shell/dom.js';
import { serverNodes } from '../../../kit/pane-host.js';
import { lineIcon } from './icons.js';

/**
 * A pane: its main part, and its footer when it has one.
 *
 * @param {string}    key    The pane's name (`data-pane`).
 * @param {Node[]}    main   The main part's children.
 * @param {Node|null} footer The footer's button, or null.
 * @return {HTMLElement} `div.cp-g-insp-pane`.
 */
function pane( key, main, footer ) {
	return h(
		'div',
		{
			class: 'cp-g-insp-pane',
			id: 'cp-g-insp-' + key,
			'data-pane': key,
		},
		h( 'div', { class: 'cp-g-insp-pane__main' }, main ),
		footer
			? h(
					'div',
					{
						class: 'cp-g-insp-pane__footer cp-pu-form-actions cp-ep-panel-footer',
					},
					footer
				)
			: null
	);
}

/**
 * A section of a pane: a heading and a body.
 *
 * @param {string} title The heading.
 * @param {Node[]} body  The body's children.
 * @return {HTMLElement} `div.cp-g-insp-section`.
 */
function section( title, body ) {
	return h(
		'div',
		{ class: 'cp-g-insp-section' },
		h( 'h3', { class: 'cp-g-insp-section__title' }, title ),
		h( 'div', { class: 'cp-g-insp-section__body' }, body )
	);
}

/**
 * A pane's footer button.
 *
 * @param {string} cls   The button's modifier (`success` or `primary`).
 * @param {Object} attrs The attributes.
 * @param {string} text  The label.
 * @return {HTMLElement} `button`.
 */
function footerButton( cls, attrs, text ) {
	return h(
		'button',
		Object.assign(
			{ type: 'button', class: 'crm-btn crm-btn--' + cls },
			attrs
		),
		text
	);
}

/**
 * The linked session's line, with its Change button (nothing without a linked session).
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} a   The `access` pane's data.
 * @return {HTMLElement|null} `div.cp-g-session-linked`.
 */
function linkedSession( ctx, a ) {
	const t = ctx.t;
	const linked = a.linked_id && a.linked_title;
	return linked
		? h(
				'div',
				{ class: 'cp-g-session-linked', id: 'cp-gs-session-display' },
				h(
					'span',
					{
						class: 'cp-g-session-linked__icon',
						'aria-hidden': 'true',
					},
					lineIcon( 'cal', 15, '2' )
				),
				h(
					'span',
					{ class: 'cp-g-session-linked__text' },
					h(
						'span',
						{ class: 'cp-g-session-linked__title' },
						a.linked_title
					),
					a.linked_date
						? h(
								'span',
								{ class: 'cp-g-session-linked__meta' },
								a.linked_date
							)
						: null
				),
				h(
					'button',
					{
						type: 'button',
						id: 'cp-gs-change-session',
						class: 'crm-btn crm-btn--secondary crm-btn--sm cp-g-session-change-btn',
					},
					t( 'change' )
				)
			)
		: null;
}

/**
 * The picker of sessions to link.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} a   The `access` pane's data.
 * @return {HTMLElement} `div.cp-g-field`.
 */
function sessionPicker( ctx, a ) {
	const t = ctx.t;
	const select = h(
		'select',
		{
			id: 'cp-gs-session',
			name: 'gallery_session_id',
			class: [ 'widefat', { 'cp-g-field-select-hidden': a.linked_id } ],
			'aria-label': a.linked_id ? t( 'linked_session' ) : null,
		},
		h( 'option', { value: '0' }, t( 'no_linked_session' ) ),
		a.options.map( ( one ) =>
			h(
				'option',
				{
					value: String( one.id ),
					selected: one.id === a.linked_id,
				},
				one.label
			)
		)
	);
	return h(
		'div',
		{
			class: [
				'cp-g-field',
				{ 'cp-g-field--session-select': a.linked_id },
			],
		},
		a.linked_id
			? null
			: h(
					'label',
					{ class: 'cp-g-label', for: 'cp-gs-session' },
					t( 'linked_session' )
				),
		select,
		h( 'p', { class: 'cp-g-desc' }, t( 'session_hint' ) )
	);
}

/**
 * The password field: the placeholder says whether one is set; the password itself never comes here.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} a   The `access` pane's data.
 * @return {HTMLElement} `div.cp-g-field`.
 */
function passwordField( ctx, a ) {
	const t = ctx.t;
	return h(
		'div',
		{ class: 'cp-g-field' },
		h(
			'label',
			{ class: 'cp-g-label', for: 'cp-gs-pass-new' },
			t( 'password' )
		),
		h( 'input', {
			id: 'cp-gs-pass-new',
			type: 'text',
			class: 'widefat',
			name: 'gallery_password_new',
			value: '',
			autocomplete: 'off',
			placeholder: a.has_password
				? t( 'password_set' )
				: t( 'password_optional' ),
		} ),
		a.has_password
			? h(
					'label',
					{
						class: 'cp-g-pass-clear-label',
						for: 'cp-gs-pass-clear',
					},
					h( 'input', {
						type: 'checkbox',
						name: 'gallery_password_clear',
						value: '1',
						id: 'cp-gs-pass-clear',
					} ),
					' ' + t( 'password_remove' )
				)
			: h( 'p', { class: 'cp-g-desc' }, t( 'password_hint' ) )
	);
}

/**
 * The linked session, the picker of sessions, expiry and password.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} a   The `access` pane's data.
 * @return {HTMLElement} The pane.
 */
function accessPane( ctx, a ) {
	const t = ctx.t;
	return pane(
		'access',
		[
			section( t( 'session' ), [
				linkedSession( ctx, a ),
				sessionPicker( ctx, a ),
			] ),
			section( t( 'expiry_password' ), [
				serverNodes( a.expiry.html, ctx.root.ownerDocument ),
				passwordField( ctx, a ),
			] ),
		],
		footerButton(
			'success',
			{ 'data-cp-g-save': 'access' },
			t( 'save_access' )
		)
	);
}

/**
 * One of the four client switches.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} one { field, on }.
 * @return {HTMLElement} `label.cp-g-toggle-row`.
 */
function toggle( ctx, one ) {
	const words = {
		watermark_enabled: 'watermark_enabled',
		protection_enabled: 'protection_enabled',
		selection_enabled: 'selection_enabled',
		print_ordering_enabled: 'print_enabled',
	};
	return h(
		'label',
		{ class: 'cp-g-toggle-row' },
		h(
			'span',
			{ class: 'cp-g-toggle-label' },
			ctx.t( words[ one.field ] )
		),
		h(
			'label',
			{ class: 'cp-g-switch' },
			h( 'input', { type: 'hidden', name: one.field, value: '0' } ),
			h( 'input', {
				type: 'checkbox',
				name: one.field,
				value: '1',
				checked: one.on,
			} ),
			h( 'span', { class: 'cp-g-switch__track' } )
		)
	);
}

/**
 * The Client options section.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} s   The `settings` pane's data.
 * @return {HTMLElement} The section.
 */
function clientOptions( ctx, s ) {
	const t = ctx.t;
	return section( t( 'client_options' ), [
		s.toggles.map( ( one ) => toggle( ctx, one ) ),
		h(
			'div',
			{ class: 'cp-g-included' },
			h(
				'span',
				{ class: 'cp-g-included__label' },
				t( 'included_with' )
			),
			s.has_session && s.included
				? h( 'span', { class: 'cp-g-included__value' }, s.included )
				: h(
						'span',
						{
							class: 'cp-g-included__value cp-g-included__value--muted',
						},
						t( 'no_session_linked' )
					)
		),
		h(
			'div',
			{ class: 'cp-g-client-field' },
			h(
				'label',
				{ class: 'cp-g-label', for: 'cp-gs-sel-limit' },
				t( 'selection_limit' )
			),
			h(
				'div',
				{ class: 'cp-g-num-inline' },
				h( 'input', {
					id: 'cp-gs-sel-limit',
					class: 'cp-g-input-narrow',
					type: 'number',
					min: '0',
					step: '1',
					name: 'selection_limit',
					value: s.selection_limit,
				} ),
				h(
					'span',
					{ class: 'cp-g-desc cp-g-desc--inline' },
					s.has_session
						? t( 'limit_with_session' )
						: t( 'limit_unlimited' )
				)
			)
		),
		h(
			'div',
			{ class: 'cp-g-client-field cp-g-client-field--spaced' },
			h(
				'label',
				{ class: 'cp-g-label', for: 'cp-gs-add-photo-rate' },
				t( 'photo_rate' )
			),
			h( 'input', {
				id: 'cp-gs-add-photo-rate',
				class: 'cp-g-input-rate widefat',
				type: 'number',
				min: '0',
				step: '0.01',
				name: 'additional_photo_rate',
				value: s.rate.value,
				placeholder: s.rate.placeholder,
			} ),
			h( 'p', { class: 'cp-g-desc cp-g-desc--tight-top' }, s.rate.help )
		),
		serverNodes( s.after.html, ctx.root.ownerDocument ),
	] );
}

/**
 * The Gallery pane: title, delivery mode and the client options.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} s   The `settings` pane's data.
 * @return {HTMLElement} The pane.
 */
function settingsPane( ctx, s ) {
	const t = ctx.t;
	return pane(
		'settings',
		[
			section( t( 'name' ), [
				h(
					'div',
					{ class: 'cp-g-field cp-g-field--last' },
					h(
						'label',
						{ class: 'cp-g-label', for: 'cp-gs-title' },
						t( 'title_label' )
					),
					h( 'input', {
						id: 'cp-gs-title',
						class: 'widefat',
						type: 'text',
						name: 'gallery_title',
						value: s.title,
					} )
				),
			] ),
			section( t( 'delivery' ), [
				h(
					'div',
					{ class: 'cp-g-field cp-g-field--last' },
					h(
						'div',
						{ class: 'cp-g-label-row' },
						h(
							'label',
							{ class: 'cp-g-label', for: 'cp-gs-mode' },
							t( 'gallery_mode' )
						),
						h(
							'button',
							{
								type: 'button',
								class: 'cp-g-info-btn',
								id: 'cp-gs-mode-info',
								'aria-label': t( 'about_modes' ),
							},
							lineIcon( 'info', 15, '2', {
								'aria-hidden': 'true',
							} )
						)
					),
					h(
						'select',
						{
							id: 'cp-gs-mode',
							name: 'gallery_mode',
							class: 'widefat',
						},
						h(
							'option',
							{
								value: 'soft_proof',
								selected: 'soft_proof' === s.mode,
							},
							t( 'mode_proofing' )
						),
						h(
							'option',
							{
								value: 'standard',
								selected: 'standard' === s.mode,
							},
							t( 'mode_finished' )
						)
					),
					h( 'p', {
						class: 'cp-g-desc cp-g-mode-hint',
						id: 'cp-gs-mode-hint',
						'aria-live': 'polite',
					} )
				),
			] ),
			clientOptions( ctx, s ),
		],
		footerButton( 'success', { 'data-cp-g-save': 'settings' }, t( 'save' ) )
	);
}

/**
 * One row of the booking list (a button when it opens a nested pane).
 *
 * @param {Object} row { title, sub, status, amount, nested, key }.
 * @return {HTMLElement} The row.
 */
function bookingRow( row ) {
	const icons = {
		questionnaire: 'form',
		contract: 'contract',
		payment: 'card',
	};
	const button = '' !== row.nested;
	return h(
		button ? 'button' : 'div',
		{
			class: [ 'cp-g-bd-row', { 'cp-g-bd-row--btn': button } ],
			type: button ? 'button' : null,
			'data-cp-g-nested': button ? row.nested : null,
		},
		h(
			'span',
			{ class: 'cp-g-bd-row__icon', 'aria-hidden': 'true' },
			lineIcon( icons[ row.key ], 16, '1.8' )
		),
		h(
			'span',
			{ class: 'cp-g-bd-row__text' },
			h( 'span', { class: 'cp-g-bd-row__title' }, row.title ),
			row.sub ? h( 'span', { class: 'cp-g-bd-row__sub' }, row.sub ) : null
		),
		row.status.label
			? h(
					'span',
					{ class: 'cp-admin-status ' + row.status.class },
					row.status.label
				)
			: null,
		row.amount
			? h( 'span', { class: 'cp-g-bd-row__amount' }, row.amount )
			: null,
		h(
			'span',
			{ class: 'cp-g-bd-row__chev', 'aria-hidden': 'true' },
			button ? '›' : ''
		)
	);
}

/**
 * A client or session fact with its icon.
 *
 * @param {string}           icon The icon.
 * @param {...(Node|string)} kids The fact's content.
 * @return {HTMLElement} `div.cp-g-bd-fact`.
 */
function fact( icon, ...kids ) {
	return h(
		'div',
		{ class: 'cp-g-bd-fact' },
		h(
			'span',
			{ class: 'cp-g-bd-fact__ico', 'aria-hidden': 'true' },
			lineIcon( icon, 16, '1.8' )
		),
		kids
	);
}

/**
 * The client block of the booking pane.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} c   The client.
 * @return {HTMLElement|null} `div.cp-g-bd-client`, or null with nothing to show.
 */
function clientBlock( ctx, c ) {
	if ( ! c.name && ! c.email && ! c.phone ) {
		return null;
	}
	const row = ( icon, text ) =>
		h(
			'div',
			{ class: 'cp-g-bd-client__row' },
			h(
				'span',
				{ class: 'cp-g-bd-client__ico', 'aria-hidden': 'true' },
				lineIcon( icon, 16, '1.8' )
			),
			h( 'span', null, text )
		);
	return h(
		'div',
		{ class: 'cp-g-bd-client' },
		c.name ? h( 'div', { class: 'cp-g-bd-client__name' }, c.name ) : null,
		c.email ? row( 'mail', c.email ) : null,
		c.phone ? row( 'phone', c.phone ) : null,
		c.url
			? h(
					'button',
					{
						type: 'button',
						class: 'cp-g-bd-client__btn',
						'data-cp-g-href': c.url,
					},
					ctx.t( 'view_client' )
				)
			: null
	);
}

/**
 * The Booking details pane.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} b   The `booking` pane's data.
 * @return {HTMLElement} The pane.
 */
function bookingPane( ctx, b ) {
	const t = ctx.t;
	if ( ! b.has_session ) {
		return pane(
			'booking',
			[
				h(
					'p',
					{ class: 'cp-g-desc cp-g-desc--lead' },
					t( 'booking_none' )
				),
			],
			footerButton(
				'primary',
				{ 'data-cp-g-open': 'access' },
				t( 'link_session' )
			)
		);
	}
	const s = b.session;
	const session = h(
		'div',
		{ class: 'cp-g-bd-session' },
		h(
			'div',
			{ class: 'cp-g-bd-session__title' },
			h( 'span', { class: 'cp-g-bd-dot', 'aria-hidden': 'true' } ),
			h( 'span', null, s.title )
		),
		s.day ? fact( 'cal', h( 'span', null, s.day ) ) : null,
		s.when || s.status.label
			? fact(
					'clock',
					s.when ? h( 'span', null, s.when ) : null,
					s.status.label
						? h(
								'span',
								{ class: 'cp-admin-status ' + s.status.class },
								s.status.label
							)
						: null
				)
			: null,
		s.location ? fact( 'pin', h( 'span', null, s.location ) ) : null,
		s.included_fact
			? fact( 'mode', h( 'span', null, s.included_fact ) )
			: null,
		s.notes ? h( 'p', { class: 'cp-g-bd-note' }, s.notes ) : null
	);
	return pane(
		'booking',
		[
			h(
				'div',
				{ class: 'cp-g-bd' },
				clientBlock( ctx, b.client ),
				session,
				h( 'div', { class: 'cp-g-bd-list' }, b.rows.map( bookingRow ) )
			),
		],
		b.session_url
			? footerButton(
					'primary',
					{ 'data-cp-g-href': b.session_url },
					t( 'view_session' )
				)
			: null
	);
}

/**
 * The Questionnaire pane: the client's answers, or why there are none.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} q   The `questionnaire` pane's data.
 * @return {HTMLElement} The pane.
 */
function questionnairePane( ctx, q ) {
	let body;
	if ( 'answers' === q.state ) {
		body = serverNodes( q.html, ctx.root.ownerDocument );
	} else {
		body = h(
			'p',
			{ class: 'cp-g-desc cp-g-desc--lead' },
			ctx.t( 'waiting' === q.state ? 'q_waiting' : 'q_none' )
		);
	}
	return pane( 'questionnaire', [ body ], null );
}

/**
 * The panes, in the order the page parks them.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data The rail's `panes` part.
 * @return {Node[]} The panes.
 */
export function panes( ctx, data ) {
	return [
		accessPane( ctx, data.access ),
		settingsPane( ctx, data.settings ),
		bookingPane( ctx, data.booking ),
		questionnairePane( ctx, data.questionnaire ),
		serverNodes( data.pick_names.html, ctx.root.ownerDocument ),
	];
}
