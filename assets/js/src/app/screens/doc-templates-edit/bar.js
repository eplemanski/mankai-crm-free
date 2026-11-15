/**
 * The editor's command bar (renderer.php, mankai_portal_admin_register_document_template_editor_shell_command_bar()):
 * Close, the heading, and Save template, which submits the editor's form.
 */
import { h } from '../../shell/dom.js';
import { closeBar } from '../../kit/close-bar.js';

/**
 * The heading's words for a title.
 *
 * @param {Object}   data  The editor's data.
 * @param {string}   title The title as typed.
 * @param {Function} t     Words.
 * @return {string} "Create document template", or "Editing: title".
 */
export function barHeading( data, title, t ) {
	if ( ! data.id ) {
		return t( 'title_new' );
	}
	return t( 'editing' ).replace(
		'%s',
		'' === title.trim() ? t( 'untitled_bar' ) : title.trim()
	);
}

/**
 * The bar.
 *
 * @param {Object}   data The editor's data.
 * @param {Object}   meta The editor's meta.
 * @param {Function} t    Words.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function editorBar( data, meta, t ) {
	return closeBar( {
		context: 'doc-template-editor',
		closeUrl: meta.urls.close,
		closeLabel: t( 'close' ),
		title: barHeading( data, data.title, t ),
		classes: 'cp-projects-hub--shell-profile',
		attrs: {
			'data-cp-entity-type': 'document-template',
			'data-cp-entity-id': data.id || '0',
		},
		rightClass: 'cp-fb-shell-actions',
		right: [
			h(
				'button',
				{
					type: 'submit',
					form: 'cp-doc-editor-form',
					class: 'crm-btn crm-btn--success cp-ap-context-command-bar__save-cta',
				},
				h( 'span', {
					class:
						'dashicons ' +
						( data.id ? 'dashicons-saved' : 'dashicons-plus-alt' ),
					'aria-hidden': 'true',
				} ),
				h(
					'span',
					{ class: 'cp-ap-context-command-bar__label' },
					t( 'save' )
				)
			),
		],
	} );
}
