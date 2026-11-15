/**
 * The Portfolio editor's three panels (Details, Gallery, Page), drawn from the model the `open` operation answers.
 * Every field's name is the one the PHP form carries, so reading the form gives what the PHP form would post. The
 * markup is portfolio-edit-sections.php's.
 */
import { h } from '../../shell/dom.js';
import {
	railField,
	railLabel,
	railHint,
	railText,
	railTextarea,
	statusSwitch,
	railChecks,
} from '../../kit/rail-fields.js';
import { coverCard, pictureList } from '../../kit/rail-pictures.js';

/**
 * The Details panel: the published switch, the cover, the title and the session types.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {Array} The panel's children.
 */
function details( model, t, on ) {
	const f = model.fields;
	const types = model.types.length
		? railChecks( 'tax_mankai_session_type[]', model.types )
		: railHint( t( 'no_types' ) );
	return [
		railField(
			'mk-session-rail-status-flag',
			statusSwitch(
				{ status: f.post_status, hidden: 'mk_pf_status', t },
				on
			)
		),
		railField(
			'mk-session-rail-image-card mk-portfolio-rail-featured',
			railLabel( t( 'cover' ) ),
			coverCard(
				{
					id: model.cover.id,
					url: model.cover.url,
					name: '_thumbnail_id',
					inputId: 'mk_thumbnail_id',
					t: {
						add: t( 'cover_add' ),
						change: t( 'cover_change' ),
						remove: t( 'cover_remove' ),
						title: t( 'cover_media_title' ),
						button: t( 'cover_media_btn' ),
					},
				},
				on
			)
		),
		railField(
			'',
			railLabel( t( 'title' ), 'mk_pf_title' ),
			railText( {
				id: 'mk_pf_title',
				name: 'post_title',
				value: f.post_title,
				placeholder: t( 'title_placeholder' ),
				required: true,
				autocomplete: 'off',
			} )
		),
		railField(
			'',
			railLabel( t( 'session_type' ) ),
			h(
				'div',
				{
					class: 'mk-session-offering-session-types mk-session-rail-types',
				},
				types
			)
		),
	];
}

/**
 * The layout switch at the head of the gallery: two radio options, Masonry and Grid.
 *
 * @param {string}   layout The stored layout.
 * @param {Function} t      The screen's words.
 * @return {HTMLElement} `div.mk-portfolio-rail-layout`.
 */
function layoutSwitch( layout, t ) {
	const option = ( value ) =>
		h(
			'label',
			{ class: 'mk-portfolio-layout-seg__opt' },
			h( 'input', {
				type: 'radio',
				name: '_mankai_gallery_layout',
				value,
				checked: layout === value,
			} ),
			h( 'span', {}, t( value ) )
		);
	return h(
		'div',
		{ class: 'mk-portfolio-rail-layout', id: 'mk-pf-rail-panel-display' },
		h(
			'div',
			{
				class: 'mk-portfolio-layout-seg',
				role: 'radiogroup',
				'aria-label': t( 'arrangement' ),
			},
			option( 'masonry' ),
			option( 'grid' )
		)
	);
}

/**
 * The Gallery panel: the picture list with the layout switch in its head. The thumbnails follow the layout.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {Array} The panel's children.
 */
function gallery( model, t, on ) {
	const layout = model.fields._mankai_gallery_layout;
	const head = layoutSwitch( layout, t );
	const list = pictureList(
		{
			name: '_mankai_gallery_images',
			raw: model.fields._mankai_gallery_images,
			items: model.gallery,
			t: {
				add: t( 'add' ),
				clear: t( 'clear' ),
				hint: model.exposed
					? t( 'gallery_hint_on' )
					: t( 'gallery_hint' ),
				add_images: t( 'add_images' ),
				remove: t( 'remove' ),
				remove_image: t( 'remove_image' ),
				pick_title: t( 'pick_title' ),
				pick_button: t( 'pick_button' ),
			},
			ids: {
				input: 'mk_gallery_images',
				box: 'mk-gallery-thumbs',
				add: 'mk-gallery-add',
				clear: 'mk-gallery-clear',
			},
			field: {
				class: 'mk-portfolio-editor-gallery',
				attr: 'data-mk-portfolio-gallery-card',
			},
			box: {
				tag: 'ul',
				class: 'mk-gallery-thumbs--' + layout,
				attrs: { 'data-mk-gallery-cols': '3' },
			},
			item: 'li',
			shaped: true,
			head,
			sizes: [ 'medium', 'large' ],
		},
		on
	);
	const box = list.querySelector( '#mk-gallery-thumbs' );
	on( head, 'change', () => {
		const chosen = head.querySelector( 'input:checked' );
		const grid = chosen && 'grid' === chosen.value;
		box.classList.toggle( 'mk-gallery-thumbs--grid', grid );
		box.classList.toggle( 'mk-gallery-thumbs--masonry', ! grid );
	} );
	return [ list ];
}

/**
 * A labelled single-line field of the call to action.
 *
 * @param {string} id    The input's id.
 * @param {string} name  The input's name.
 * @param {string} label The label's words.
 * @param {string} value Its value.
 * @param {string} hint  Its placeholder.
 * @param {string} type  `text` or `url`.
 * @return {HTMLElement} The field.
 */
function textField( id, name, label, value, hint, type ) {
	return railField(
		'',
		railLabel( label, id ),
		railText( { id, name, value, placeholder: hint, type } )
	);
}

/**
 * The call to action: background picture, eyebrow, headline, button and link. It stays in the form, hidden, when the
 * studio's theme does not show it.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {HTMLElement} `div.mk-portfolio-rail-cta`.
 */
function ctaBlock( model, t, on ) {
	const f = model.fields;
	return h(
		'div',
		{
			class: 'mk-portfolio-rail-block mk-portfolio-rail-cta',
			id: 'mk-pf-rail-panel-cta',
			hidden: model.show_theme_cta ? null : true,
		},
		h( 'span', { class: 'mk-portfolio-rail-block__title' }, t( 'cta' ) ),
		railField(
			'mk-session-rail-image-card mk-portfolio-rail-cta-image',
			railLabel( t( 'cta_background' ) ),
			coverCard(
				{
					id: model.cta_image.id,
					url: model.cta_image.url,
					name: '_mankai_gallery_cta_image',
					inputId: 'mk_gallery_cta_image',
					ids: {
						preview: 'mk-cta-image-preview',
						set: 'mk-set-cta-image',
						remove: 'mk-remove-cta-image',
					},
					attrs: {
						card: 'data-mk-cta-image-card',
						label: 'data-mk-cta-image-cta',
					},
					t: {
						add: t( 'cta_add' ),
						change: t( 'cta_change' ),
						remove: t( 'cta_remove' ),
						title: t( 'cta_media_title' ),
						button: t( 'cta_media_btn' ),
					},
				},
				on
			)
		),
		textField(
			'mk_gallery_cta_eyebrow',
			'_mankai_gallery_cta_eyebrow',
			t( 'cta_eyebrow' ),
			f._mankai_gallery_cta_eyebrow,
			t( 'cta_eyebrow_ph' )
		),
		textField(
			'mk_gallery_cta_heading',
			'_mankai_gallery_cta_heading',
			t( 'cta_heading' ),
			f._mankai_gallery_cta_heading,
			t( 'cta_heading_ph' )
		),
		h(
			'div',
			{ class: 'mk-portfolio-rail-field-row' },
			textField(
				'mk_gallery_cta_text',
				'_mankai_gallery_cta_text',
				t( 'cta_button' ),
				f._mankai_gallery_cta_text,
				t( 'cta_button_ph' )
			),
			textField(
				'mk_gallery_cta_url',
				'_mankai_gallery_cta_url',
				t( 'cta_link' ),
				f._mankai_gallery_cta_url,
				t( 'cta_link_ph' ),
				'url'
			)
		)
	);
}

/**
 * The project facts: a label and a value per row. They stay in the form, hidden, when the studio's theme shows the
 * call to action instead.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @return {HTMLElement} `div.mk-portfolio-rail-facts`.
 */
function factsBlock( model, t ) {
	return h(
		'div',
		{
			class: 'mk-portfolio-rail-block mk-portfolio-rail-facts',
			id: 'mk-pf-rail-panel-facts',
			hidden: model.show_facts ? null : true,
		},
		h( 'span', { class: 'mk-portfolio-rail-block__title' }, t( 'facts' ) ),
		model.facts.map( ( row, i ) =>
			h(
				'div',
				{ class: 'mk-portfolio-rail-field-row' },
				textField(
					'mk_pf_fact_label_' + i,
					`_mankai_project_facts[${ i }][label]`,
					t( 'fact_label' ),
					row.label,
					t( 'fact_label_ph' )
				),
				textField(
					'mk_pf_fact_value_' + i,
					`_mankai_project_facts[${ i }][value]`,
					t( 'fact_value' ),
					row.value,
					t( 'fact_value_ph' )
				)
			)
		)
	);
}

/**
 * The Page panel: the description, the call to action and the project facts.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {Array} The panel's children.
 */
function pagePanel( model, t, on ) {
	return [
		railField(
			'',
			railLabel( t( 'description' ), 'mk_gallery_description' ),
			railTextarea( {
				id: 'mk_gallery_description',
				name: '_mankai_gallery_description',
				rows: '6',
				value: model.fields._mankai_gallery_description,
				placeholder: t( 'description_ph' ),
			} )
		),
		ctaBlock( model, t, on ),
		factsBlock( model, t ),
	];
}

/**
 * The three panels.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {Object} id => the panel's children.
 */
export function portfolioPanels( model, t, on ) {
	return {
		details: details( model, t, on ),
		gallery: gallery( model, t, on ),
		copy: pagePanel( model, t, on ),
	};
}
