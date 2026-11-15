/**
 * The editor's canvas: the formatting toolbar, the paper (its eyebrow, title and rule) and the surface the hosted body
 * editor (cp-doc-tiptap-editor.js) starts on (renderer.php, mankai_portal_admin_render_template_editor()). The app
 * makes the root, the mount and the textarea the hosted editor keeps in step; host.js starts it.
 */
import { h } from '../../shell/dom.js';
import { toolbar } from './toolbar.js';

/**
 * The words on the paper for a title and a category.
 *
 * @param {Object}   data  The editor's data.
 * @param {string}   title The title as typed.
 * @param {string}   cat   The category's key.
 * @param {Function} t     Words.
 * @return {Object} { eyebrow, title, placeholder }.
 */
export function paperWords( data, title, cat, t ) {
	const found = data.categories.find( ( c ) => c.key === cat );
	const label = found ? found.label : t( 'general' );
	const blank = '' === title.trim();
	return {
		eyebrow: t( 'eyebrow' ).replace( '%s', label ),
		title: blank ? t( 'untitled' ) : title,
		placeholder: blank,
	};
}

/**
 * The canvas.
 *
 * @param {Object}   data The editor's data.
 * @param {Function} t    Words.
 * @return {HTMLElement} `main.cp-doc-editor-canvas`.
 */
export function canvas( data, t ) {
	const paper = paperWords( data, data.title, data.category, t );
	return h(
		'main',
		{ class: 'cp-doc-editor-canvas' },
		h(
			'div',
			{
				class: 'cp-doc-editor-wysiwyg cp-doc-tiptap is-paper-ready',
				'data-cp-tiptap-root': '1',
				'data-cp-macros': JSON.stringify(
					data.macros.map( ( macro ) => macro.key )
				),
				'data-cp-doc-eyebrow': paper.eyebrow,
				'data-cp-doc-title': paper.title,
				'data-cp-body-label': t( 'body_label' ),
				'data-cp-link-prompt': t( 'link_prompt' ),
				'data-cp-label-bold': t( 'bold' ),
				'data-cp-label-italic': t( 'italic' ),
				'data-cp-label-link': t( 'link' ),
				'data-cp-label-unlink': t( 'unlink' ),
				'data-cp-label-bubble': t( 'bubble' ),
			},
			toolbar( t ),
			h(
				'div',
				{ class: 'cp-doc-editor-canvas__scroll' },
				h(
					'div',
					{ class: 'cp-doc-editor-sheet' },
					h(
						'div',
						{ class: 'cp-doc-editor-paper-chrome' },
						h(
							'p',
							{
								class: 'cp-doc-editor-paper__eyebrow',
								id: 'cp-doc-paper-eyebrow',
							},
							paper.eyebrow
						),
						h(
							'h1',
							{
								class: [
									'cp-doc-editor-paper__title',
									paper.placeholder && 'is-placeholder',
								],
								id: 'cp-doc-paper-title',
							},
							paper.title
						),
						h( 'hr', { class: 'cp-doc-editor-paper__rule' } )
					),
					h( 'div', {
						class: 'cp-doc-tiptap-surface',
						'data-cp-tiptap-mount': '',
					} )
				)
			),
			h(
				'textarea',
				{
					name: 'body',
					id: 'cp_doc_body_editor',
					class: 'cp-doc-tiptap-input',
					rows: '12',
					hidden: true,
				},
				data.body
			)
		)
	);
}
