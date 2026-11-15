/**
 * The blog post editor's three panels (Details, Taxonomy, Meta), drawn from the model the `open` operation answers.
 * Every field's name is the one the PHP form carries, so reading the form gives what the PHP form would post. The
 * markup is blog-edit-sections.php's.
 */
import { h } from '../../shell/dom.js';
import {
	railField,
	railLabel,
	railHint,
	railText,
	railTextarea,
	railSelect,
} from '../../kit/rail-fields.js';
import { coverCard } from '../../kit/rail-pictures.js';

/**
 * The Details panel: title, status, publish date (shown for a scheduled post), URL slug and featured image.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {Array} The panel's children.
 */
function details( model, t, on ) {
	const f = model.fields;
	const schedule = h(
		'div',
		{
			class: 'cp-doc-editor-rail__field mk-blog-schedule-field',
			id: 'mk-blog-schedule-field',
			hidden: 'future' === f.post_status ? null : true,
		},
		railLabel( t( 'schedule' ), 'mk_blog_schedule' ),
		railText( {
			type: 'datetime-local',
			id: 'mk_blog_schedule',
			name: 'post_schedule',
			value: f.post_schedule,
			autocomplete: 'off',
		} ),
		railHint( model.schedule_hint, 'mk-blog-schedule-hint' )
	);
	return [
		railHint( t( 'details_hint' ) ),
		railField(
			'',
			railLabel( t( 'title' ), 'mk_blog_title' ),
			railText( {
				id: 'mk_blog_title',
				name: 'post_title',
				value: f.post_title,
				placeholder: t( 'title_placeholder' ),
				required: true,
				autocomplete: 'off',
			} )
		),
		railField(
			'',
			railLabel( t( 'status' ), 'mk_blog_status' ),
			railSelect( {
				id: 'mk_blog_status',
				name: 'post_status',
				class: 'cp-doc-editor-rail__control',
				title: t( 'status_title' ),
				value: f.post_status,
				options: model.statuses,
			} )
		),
		schedule,
		railField(
			'',
			railLabel( t( 'slug' ), 'mk_blog_name' ),
			railText( {
				id: 'mk_blog_name',
				name: 'post_name',
				value: f.post_name,
				placeholder: t( 'slug_placeholder' ),
				autocomplete: 'off',
				extra: 'mk-blog-edit-slug mk-blog-slug-field',
			} )
		),
		railField(
			'mk-blog-rail-featured',
			h(
				'span',
				{
					class: 'cp-doc-editor-rail__label',
					id: 'mk-blog-featured-label',
				},
				t( 'featured' )
			),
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
	];
}

/**
 * One category's check box.
 *
 * @param {Object} cat { id, name, checked }.
 * @return {HTMLElement} `label.mk-blog-rail-check`.
 */
function category( cat ) {
	const id = 'mk_blog_cat_' + cat.id;
	return h(
		'label',
		{ class: 'mk-blog-rail-check', for: id },
		h( 'input', {
			type: 'checkbox',
			name: 'post_category[]',
			id,
			value: String( cat.id ),
			checked: cat.checked,
		} ),
		h( 'span', {}, cat.name )
	);
}

/**
 * The Taxonomy panel: the category check boxes and the tags field.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @return {Array} The panel's children.
 */
function taxonomy( model, t ) {
	return [
		railHint( t( 'taxonomy_hint' ) ),
		railField(
			'',
			railLabel( t( 'categories' ) ),
			model.categories.length
				? h(
						'div',
						{ class: 'mk-blog-rail-cat-list', role: 'group' },
						model.categories.map( category )
					)
				: railHint( t( 'no_categories' ) )
		),
		railField(
			'',
			railLabel( t( 'tags' ), 'mk_tags_input' ),
			railText( {
				id: 'mk_tags_input',
				name: 'tags_input',
				value: model.fields.tags_input,
				placeholder: t( 'tags_placeholder' ),
			} )
		),
	];
}

/**
 * The Meta panel: the excerpt.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @return {Array} The panel's children.
 */
function meta( model, t ) {
	return [
		railHint( t( 'meta_hint' ) ),
		railField(
			'',
			railLabel( t( 'excerpt' ), 'mk_blog_excerpt' ),
			railTextarea( {
				id: 'mk_blog_excerpt',
				name: 'post_excerpt',
				rows: '5',
				value: model.fields.post_excerpt,
				placeholder: t( 'excerpt_ph' ),
			} )
		),
	];
}

/**
 * The three panels, by tab.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {Object} tab id => the panel's children.
 */
export function blogPanels( model, t, on ) {
	return {
		details: details( model, t, on ),
		taxonomy: taxonomy( model, t ),
		meta: meta( model, t ),
	};
}
