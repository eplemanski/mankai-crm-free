/**
 * The blog post editor's canvas: the formatting toolbar with its two media buttons, the paper (eyebrow, title, status,
 * date, slug) and the surface the hosted body editor (cp-doc-tiptap-editor.js) starts on, as
 * mankai_website_blog_edit_echo_canvas() prints them (src/features/website/blog-edit-sections.php). The hosted editor is the
 * one the document template editor hosts (../doc-templates-edit/host.js); the screen makes the root, the mount and the
 * textarea it keeps in step. The `+ Image` and `+ Gallery` buttons choose from WordPress's library (kit/media-picker.js)
 * and hand the pictures to the hosted editor's own insert functions, as cp-website-blog-editor.js does on the PHP page.
 */
import { h } from '../../shell/dom.js';
import { mediaPicker } from '../../kit/media-picker.js';
import { toolbar } from '../doc-templates-edit/toolbar.js';

/** The columns of a gallery block the body editor inserts (the PHP page's script: mankaiBlogEditor.galleryColumns). */
const GALLERY_COLUMNS = 3;

/**
 * One of the toolbar's media buttons.
 *
 * @param {string} id    The button's id.
 * @param {string} title Its title and aria-label.
 * @param {string} label The words on it.
 * @return {HTMLElement} `button.mk-blog-tiptap-media-btn`.
 */
function mediaButton( id, title, label ) {
	return h(
		'button',
		{
			type: 'button',
			id,
			class: 'cp-doc-tiptap-btn mk-blog-tiptap-media-btn',
			title,
			'aria-label': title,
		},
		h( 'span', { class: 'mk-blog-tiptap-media-btn__label' }, label )
	);
}

/**
 * The toolbar of the blog editor.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} The toolbar.
 */
function blogToolbar( t ) {
	return toolbar( t, {
		formatId: 'mk-blog-tiptap-format',
		more: [
			h( 'span', {
				class: 'cp-doc-tiptap-sep mk-blog-tiptap-toolbar-spacer',
				'aria-hidden': 'true',
			} ),
			mediaButton(
				'mk-blog-filebase-trigger',
				t( 'add_image' ),
				t( 'add_image_btn' )
			),
			mediaButton(
				'mk-blog-gallery-trigger',
				t( 'add_gallery' ),
				t( 'add_gallery_btn' )
			),
		],
	} );
}

/**
 * The paper's head: the eyebrow, the title, the status chip, the date, the slug and the rule.
 *
 * @param {Object}   model The model.
 * @param {Function} t     Words.
 * @return {HTMLElement} `div.cp-doc-editor-paper-chrome`.
 */
function paperHead( model, t ) {
	const paper = model.paper;
	const meta = [
		h(
			'span',
			{
				class: 'mk-blog-paper-meta__status',
				id: 'mk-blog-paper-status',
				'data-mk-status': model.fields.post_status,
			},
			model.status_label
		),
	];
	if ( paper.updated ) {
		meta.push(
			h( 'span', { class: 'mk-blog-paper-meta__updated' }, paper.updated )
		);
	}
	meta.push(
		h(
			'span',
			{ class: 'mk-blog-paper-meta__slug' },
			'/',
			h( 'span', { id: 'mk-blog-paper-slug' }, paper.slug ),
			'/'
		)
	);
	return h(
		'div',
		{ class: 'cp-doc-editor-paper-chrome' },
		h( 'p', { class: 'cp-doc-editor-paper__eyebrow' }, t( 'eyebrow' ) ),
		h(
			'h1',
			{
				class: [
					'cp-doc-editor-paper__title mk-blog-paper-heading',
					{ 'is-placeholder': paper.placeholder },
				],
				id: 'mk-blog-paper-title',
			},
			paper.title
		),
		h( 'div', { class: 'mk-blog-paper-meta' }, meta ),
		h( 'hr', { class: 'cp-doc-editor-paper__rule' } )
	);
}

/**
 * The canvas.
 *
 * @param {Object}   model The model.
 * @param {Function} t     Words.
 * @return {HTMLElement} `main.cp-doc-editor-canvas`; its root is `[data-cp-tiptap-root]`.
 */
export function blogCanvas( model, t ) {
	return h(
		'main',
		{ class: 'cp-doc-editor-canvas' },
		h(
			'div',
			{
				class: 'cp-doc-editor-wysiwyg cp-doc-tiptap is-paper-ready mk-blog-tiptap',
				'data-cp-tiptap-root': '1',
				'data-cp-macros': '[]',
				'data-cp-placeholder': t( 'canvas_ph' ),
				'data-cp-body-label': t( 'body_label' ),
				'data-cp-link-prompt': t( 'link_prompt' ),
				'data-cp-label-bold': t( 'bold' ),
				'data-cp-label-italic': t( 'italic' ),
				'data-cp-label-link': t( 'link' ),
				'data-cp-label-unlink': t( 'unlink' ),
				'data-cp-label-bubble': t( 'bubble' ),
			},
			blogToolbar( t ),
			h(
				'div',
				{ class: 'cp-doc-editor-canvas__scroll' },
				h(
					'div',
					{ class: 'cp-doc-editor-sheet mk-blog-editor-sheet' },
					paperHead( model, t ),
					h( 'div', {
						class: 'cp-doc-tiptap-surface mk-blog-tiptap-surface',
						'data-cp-tiptap-mount': '',
					} )
				)
			),
			h(
				'textarea',
				{
					name: 'post_content',
					id: 'mk_blog_content',
					class: 'cp-doc-tiptap-input screen-reader-text',
					rows: '12',
					'aria-hidden': 'true',
					tabindex: '-1',
				},
				model.fields.post_content
			)
		)
	);
}

/**
 * Makes the two media buttons work: each opens WordPress's library and hands what was chosen to the body editor.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} root `[data-cp-tiptap-root]`.
 */
export function wireMediaButtons( ctx, root ) {
	const t = ctx.t;
	const choose = ( title ) =>
		mediaPicker( {
			title,
			button: t( 'insert' ),
			multiple: true,
			type: 'image',
			sizes: [ 'large', 'medium_large', 'medium' ],
		} );
	const images = choose( t( 'picker_title' ) );
	const gallery = choose( t( 'gallery_title' ) );
	ctx.on(
		root.querySelector( '#mk-blog-filebase-trigger' ),
		'click',
		async ( event ) => {
			event.preventDefault();
			const items = await images.open();
			const api = window.MankaiDocTiptap;
			if ( items.length && api && api.insertImages ) {
				api.insertImages(
					items.map( ( item ) => ( {
						id: item.id,
						url: item.url,
						alt: item.title || item.filename || '',
					} ) ),
					root
				);
			}
		}
	);
	ctx.on(
		root.querySelector( '#mk-blog-gallery-trigger' ),
		'click',
		async ( event ) => {
			event.preventDefault();
			const items = await gallery.open();
			const api = window.MankaiDocTiptap;
			if ( items.length && api && api.insertGallery ) {
				api.insertGallery( items, { cols: GALLERY_COLUMNS, root } );
			}
		}
	);
}
