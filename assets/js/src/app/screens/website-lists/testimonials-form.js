/**
 * The Testimonials side panel's form, drawn from the data the resource's `pane` read answers
 * (mankai_website_testimonial_panel_data(): every value, default and option the PHP form,
 * mankai_website_render_testimonial_panel_form(), prints from). The same element ids, classes, names and order as the
 * PHP form, so its styles and the panel's behaviour (testimonials-panel.js) apply to it unchanged.
 */
import { h } from '../../shell/dom.js';

/**
 * A select with the data's options, one chosen.
 *
 * @param {Object}   attrs   id and name of the select.
 * @param {Object[]} options { value, label } each.
 * @param {string}   chosen  The chosen value.
 * @return {HTMLElement} `select`.
 */
function select( attrs, options, chosen ) {
	return h(
		'select',
		Object.assign(
			{ class: 'mk-theme-cpt-edit__select cp-pe-field__input' },
			attrs
		),
		options.map( ( o ) =>
			h(
				'option',
				{ value: o.value, selected: String( chosen ) === o.value },
				o.label
			)
		)
	);
}

/**
 * A labelled field of a form row.
 *
 * @param {string}      mod   The field's modifier ('' for none).
 * @param {string}      id    The control's id.
 * @param {string}      label The label.
 * @param {HTMLElement} input The control.
 * @return {HTMLElement} `div.mk-tm-panel-form__field`.
 */
function field( mod, id, label, input ) {
	return h(
		'div',
		{
			class:
				'mk-tm-panel-form__field' +
				( mod ? ' mk-tm-panel-form__field--' + mod : '' ),
		},
		h( 'label', { class: 'mk-tm-panel-form__label', for: id }, label ),
		input
	);
}

/**
 * A text input as the form prints it.
 *
 * @param {Object} attrs The input's attributes.
 * @return {HTMLElement} `input`.
 */
function text( attrs ) {
	return h(
		'input',
		Object.assign(
			{ type: 'text', class: 'regular-text cp-pe-field__input' },
			attrs
		)
	);
}

/**
 * The client photo tile and its Remove button.
 *
 * @param {Object}   d The form's data.
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `div.mk-tm-photo-field`.
 */
function photoField( d, t ) {
	const url = d.photo.url;
	return h(
		'div',
		{ class: 'mk-tm-photo-field' },
		h(
			'button',
			{
				type: 'button',
				id: 'mk-client-photo-upload',
				class: 'mk-tm-photo-tile' + ( url ? ' is-filled' : '' ),
				'aria-label': t( 'f_photo' ),
			},
			h(
				'span',
				{
					id: 'mk-client-photo-preview',
					class: 'mk-tm-photo-tile__preview',
				},
				url
					? h( 'img', {
							src: url,
							alt: '',
							id: 'mk-client-photo-img',
							class: 'mk-tm-photo-tile__img',
							width: '96',
							height: '96',
							loading: 'lazy',
							decoding: 'async',
						} )
					: null
			),
			h(
				'span',
				{ class: 'mk-tm-photo-tile__placeholder' },
				h( 'span', {
					class: 'mk-tm-photo-tile__icon dashicons dashicons-camera',
					'aria-hidden': 'true',
				} ),
				h(
					'span',
					{ class: 'mk-tm-photo-tile__label' },
					t( 'f_photo_add' )
				)
			),
			h(
				'span',
				{ class: 'mk-tm-photo-tile__overlay' },
				t( 'f_photo_change' )
			)
		),
		h(
			'button',
			{
				type: 'button',
				id: 'mk-client-photo-remove',
				class:
					'mk-tm-photo-tile__remove' +
					( d.photo.id ? '' : ' is-hidden' ),
				'aria-label': t( 'f_photo_remove' ),
			},
			t( 'f_photo_remove_b' )
		)
	);
}

/**
 * The quote field with its resize grip.
 *
 * @param {Object}   d The form's data.
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `div.mk-tm-panel-form__field`.
 */
function quoteField( d, t ) {
	return h(
		'div',
		{ class: 'mk-tm-panel-form__field' },
		h(
			'label',
			{ class: 'mk-tm-panel-form__label', for: 'mk_quote_text' },
			t( 'f_quote' )
		),
		h(
			'div',
			{ class: 'mk-tm-resize' },
			h(
				'textarea',
				{
					id: 'mk_quote_text',
					name: '_mankai_quote_text',
					rows: '4',
					class: 'large-text cp-pe-field__input',
					placeholder: t( 'f_quote_ph' ),
				},
				d.quote
			),
			h( 'button', {
				type: 'button',
				class: 'mk-tm-resize__grip',
				'aria-label': t( 'f_quote_grip' ),
			} )
		)
	);
}

/**
 * The Featured switch.
 *
 * @param {Object}   d The form's data.
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `label.mk-tm-featured`.
 */
function featured( d, t ) {
	return h(
		'label',
		{ class: 'mk-tm-featured', for: 'mk_featured' },
		h( 'input', {
			type: 'checkbox',
			class: 'mk-tm-featured__input',
			id: 'mk_featured',
			name: '_mankai_featured',
			value: '1',
			checked: d.featured,
		} ),
		h( 'span', { class: 'mk-tm-featured__check', 'aria-hidden': 'true' } ),
		h(
			'span',
			{ class: 'mk-tm-featured__copy' },
			h( 'span', { class: 'mk-tm-featured__title' }, t( 'f_featured' ) ),
			h(
				'span',
				{ class: 'mk-tm-featured__hint' },
				t( 'f_featured_hint' )
			)
		)
	);
}

/**
 * The portal submission read-out: who sent it, for which session, what became of the reward.
 *
 * @param {Object|null} block { heading, rows: [ { text, warn } ] }.
 * @return {HTMLElement|null} `div.mk-tm-incentive-staff`, or null when there is none.
 */
function incentive( block ) {
	if ( ! block ) {
		return null;
	}
	return h(
		'div',
		{ class: 'mk-tm-incentive-staff' },
		h( 'p', { class: 'mk-tm-panel-form__label' }, block.heading ),
		block.rows.map( ( row ) =>
			h(
				'p',
				{
					class:
						'mk-tm-incentive-staff__row' +
						( row.warn ? ' mk-tm-incentive-staff__row--warn' : '' ),
				},
				row.text
			)
		)
	);
}

/**
 * The stack of fields: photo, title and status, client name and subtitle, quote, source and rating, Featured and the
 * portal submission read-out.
 *
 * @param {Object}   d The form's data.
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `div.mk-tm-panel-form__stack`.
 */
function fieldStack( d, t ) {
	const o = d.options;
	return h(
		'div',
		{ class: 'mk-tm-panel-form__stack' },
		photoField( d, t ),
		h(
			'div',
			{ class: 'mk-tm-panel-form__row' },
			field(
				'grow',
				'mk_tm_title',
				t( 'f_title' ),
				text( {
					name: 'post_title',
					id: 'mk_tm_title',
					value: d.title,
					placeholder: t( 'f_title_ph' ),
					required: true,
				} )
			),
			field(
				'status',
				'mk_tm_status',
				t( 'f_status' ),
				select(
					{ name: 'post_status', id: 'mk_tm_status' },
					o.status,
					d.status
				)
			)
		),
		h(
			'div',
			{ class: 'mk-tm-panel-form__row' },
			field(
				'grow',
				'mk_client_name',
				t( 'f_client' ),
				text( {
					id: 'mk_client_name',
					name: '_mankai_client_name',
					value: d.client_name,
					placeholder: t( 'f_client_ph' ),
				} )
			),
			field(
				'grow',
				'mk_subtitle',
				t( 'f_subtitle' ),
				text( {
					id: 'mk_subtitle',
					name: '_mankai_subtitle',
					value: d.subtitle,
					placeholder: t( 'f_subtitle_ph' ),
				} )
			)
		),
		quoteField( d, t ),
		h(
			'div',
			{ class: 'mk-tm-panel-form__row' },
			field(
				'grow',
				'mk_source',
				t( 'f_source' ),
				select(
					{ id: 'mk_source', name: '_mankai_source' },
					o.source,
					d.source
				)
			),
			field(
				'rating',
				'mk_rating',
				t( 'f_rating' ),
				select(
					{ id: 'mk_rating', name: '_mankai_rating' },
					o.rating,
					d.rating
				)
			)
		),
		featured( d, t ),
		incentive( d.incentive )
	);
}

/**
 * The form.
 *
 * @param {Object}   d The pane's `form` data.
 * @param {Function} t The screen's words, t( key ).
 * @return {HTMLFormElement} `form#mk-tm-panel-form`.
 */
export function testimonialForm( d, t ) {
	return h(
		'form',
		{
			id: 'mk-tm-panel-form',
			class: 'mk-tm-panel-form',
			method: 'post',
			action: '#',
		},
		h( 'input', {
			type: 'hidden',
			name: 'post_id',
			id: 'mk-tm-panel-post-id',
			value: String( d.post_id ),
		} ),
		h( 'input', {
			type: 'hidden',
			id: 'mk_client_photo',
			name: '_mankai_client_photo',
			value: String( d.photo.id ),
		} ),
		fieldStack( d, t ),
		h(
			'div',
			{ class: 'mk-tm-panel-form__footer' },
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--secondary mk-tm-panel-cancel',
				},
				t( 'f_cancel' )
			),
			h(
				'button',
				{
					type: 'submit',
					class: 'crm-btn crm-btn--success mk-tm-panel-save',
				},
				t( d.post_id < 1 ? 'f_create' : 'f_save' )
			)
		)
	);
}
