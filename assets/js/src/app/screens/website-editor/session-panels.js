/**
 * The Session group editor's four panels (Details, Gallery, Copy, Packages), drawn from the model the `open` operation
 * answers. Every field's name is the one the PHP form carries, so reading the form gives what the PHP form would post.
 * The markup is offering-edit-sections.php's.
 */
import { h } from '../../shell/dom.js';
import {
	railField,
	railLabel,
	railHint,
	railText,
	railTextarea,
	railSelect,
	railSwitch,
	statusSwitch,
	railChecks,
} from '../../kit/rail-fields.js';
import { coverCard, pictureList } from '../../kit/rail-pictures.js';
import { packagesField } from './packages.js';

/**
 * The text of a price the way the PHP page's script keeps it: digits get a dollar sign, anything else is left.
 *
 * @param {string} value What was typed.
 * @return {string} The price.
 */
export function formatPrice( value ) {
	const v = String( value || '' ).trim();
	const core = v.replace( /\$/g, '' ).replace( /\s/g, '' ).trim();
	if ( ! v || ! core ) {
		return '';
	}
	return /^[\d.,]+$/.test( core ) ? '$' + core : v;
}

/**
 * The cover card field.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {HTMLElement} The field.
 */
function coverField( model, t, on ) {
	return railField(
		'mk-session-rail-image-card mk-session-rail-featured',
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
	);
}

/**
 * The portfolio select with its hint.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @return {HTMLElement} The field.
 */
function portfolioField( model, t ) {
	const f = model.fields;
	return railField(
		'',
		railLabel( t( 'portfolio' ), 'mk_portfolio_gallery_id' ),
		h(
			'div',
			{ class: 'mk-portfolio-gallery-picker' },
			railSelect( {
				id: 'mk_portfolio_gallery_id',
				name: '_mankai_portfolio_gallery_id',
				class: 'cp-doc-editor-rail__control mk-portfolio-gallery-picker__select widefat',
				title: t( 'portfolio_title' ),
				value: f._mankai_portfolio_gallery_id,
				options: [
					{ value: '', label: t( 'portfolio_none' ) },
					...model.portfolio,
				],
			} ),
			h(
				'p',
				{
					class: 'description mk-portfolio-gallery-picker__hint',
				},
				model.exposed ? t( 'portfolio_hint_on' ) : t( 'portfolio_hint' )
			)
		)
	);
}

/**
 * The Details panel: the published and featured switches, the cover, title, starting price, portfolio and session
 * types.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @param {Function} on    The screen's listener adder.
 * @return {Array} The panel's children.
 */
function details( model, t, on ) {
	const f = model.fields;
	const price = railText( {
		id: 'mk_price_from',
		name: '_mankai_price_from',
		value: f._mankai_price_from,
		placeholder: t( 'price_placeholder' ),
	} );
	on( price, 'blur', () => {
		const next = formatPrice( price.value );
		if ( next !== price.value ) {
			price.value = next;
		}
	} );
	const types = model.types.length
		? railChecks( 'tax_mankai_session_type[]', model.types )
		: railHint( t( 'no_types' ) );
	return [
		railField(
			'mk-session-rail-vis-card',
			h(
				'div',
				{ class: 'mk-session-rail-vis-card__inner' },
				statusSwitch( { status: f.post_status, t }, on ),
				h(
					'div',
					{ class: 'mk-session-rail-featured-flag' },
					railSwitch( {
						id: 'mk_featured',
						name: '_mankai_featured',
						checked: f._mankai_featured,
						title: t( 'featured' ),
						hint: t( 'featured_hint' ),
					} )
				)
			)
		),
		coverField( model, t, on ),
		railField(
			'',
			railLabel( t( 'title' ), 'mk_post_title' ),
			railText( {
				id: 'mk_post_title',
				name: 'post_title',
				value: f.post_title,
				placeholder: t( 'title_placeholder' ),
				required: true,
				autocomplete: 'off',
			} )
		),
		railField( '', railLabel( t( 'price' ), 'mk_price_from' ), price ),
		portfolioField( model, t ),
		railField(
			'',
			railLabel( t( 'session_types' ) ),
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
 * The Copy panel: the intro and the four text fields.
 *
 * @param {Object}   model The model.
 * @param {Function} t     The screen's words.
 * @return {Array} The panel's children.
 */
function copy( model, t ) {
	const f = model.fields;
	return [
		railHint( t( 'copy_intro' ), 'mk-session-rail-copy-intro' ),
		railField(
			'',
			railLabel( t( 'summary' ), 'mk_post_excerpt' ),
			railTextarea( {
				id: 'mk_post_excerpt',
				name: 'post_excerpt',
				rows: '2',
				value: f.post_excerpt,
				placeholder: t( 'summary_ph' ),
			} )
		),
		railField(
			'',
			railLabel( t( 'description' ), 'mk_post_content' ),
			railTextarea( {
				id: 'mk_post_content',
				name: 'post_content',
				rows: '6',
				value: f.post_content,
				placeholder: t( 'description_ph' ),
			} )
		),
		railField(
			'',
			railLabel( t( 'heading2' ), 'mk_story_label' ),
			railText( {
				id: 'mk_story_label',
				name: '_mankai_story_label',
				value: f._mankai_story_label,
				placeholder: t( 'heading2_ph' ),
			} )
		),
		railField(
			'',
			railLabel( t( 'text2' ), 'mk_session_story' ),
			railTextarea( {
				id: 'mk_session_story',
				name: '_mankai_session_story',
				rows: '4',
				value: f._mankai_session_story,
				placeholder: t( 'text2_ph' ),
			} )
		),
	];
}

/**
 * The four panels.
 *
 * @param {Object}   model   The model.
 * @param {Function} t       The screen's words.
 * @param {Function} on      The screen's listener adder.
 * @param {Function} changed Called when a part that is not a plain field changed the form.
 * @return {Object} id => the panel's children.
 */
export function sessionPanels( model, t, on, changed ) {
	return {
		details: details( model, t, on ),
		gallery: [
			pictureList(
				{
					name: '_mankai_session_gallery',
					raw: model.fields._mankai_session_gallery,
					items: model.gallery,
					t: {
						images: t( 'images' ),
						add: t( 'add' ),
						clear: t( 'clear' ),
						hint: t( 'gallery_hint' ),
						add_images: t( 'add_images' ),
						remove: t( 'remove' ),
						remove_image: t( 'remove_image' ),
						pick_title: t( 'pick_title' ),
						pick_button: t( 'pick_button' ),
					},
				},
				on
			),
		],
		story: copy( model, t ),
		packages: [
			h( 'input', {
				type: 'hidden',
				name: '_mankai_st_packages_active',
				value: '1',
			} ),
			packagesField( model, t, on, changed ),
		],
	};
}
