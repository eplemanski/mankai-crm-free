/**
 * The blog post editor's command bar: what mankai_website_register_blog_edit_shell_command_bar()
 * (src/features/website/blog.php) prints. It is not the other editors' bar (kit/editor-frame.js `editorBar`): its
 * left column is a back link with an arrow and a full and a short word; the heading and the green Save are the same, and
 * there are no links. (The shell's script adds the unified-chrome class and attribute to the PHP page's bar after load,
 * so they are drawn here from the start.)
 */
import { h } from '../../shell/dom.js';
import { barSpacer } from '../../kit/hub-bar.js';

/**
 * The bar.
 *
 * @param {Object} bar
 * @param {number} bar.entityId   The post's id.
 * @param {string} bar.closeUrl   The blog list's address.
 * @param {string} bar.closeLabel "Cancel and go back".
 * @param {string} bar.closeShort "Cancel".
 * @param {string} bar.heading    The heading's words.
 * @param {string} bar.formId     The editor's form (the Save button submits it).
 * @param {string} bar.saveLabel  "Save changes".
 * @return {HTMLElement[]} [ spacer, bar ]; place it with setCommandBar().
 */
export function blogBar( bar ) {
	const word = ( mode, text ) =>
		h(
			'span',
			{
				class: `cp-ap-context-command-bar__back-text cp-ap-context-command-bar__back-text--${ mode }`,
			},
			text
		);
	return [
		barSpacer(),
		h(
			'div',
			{
				class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--website-blog-edit',
				'data-cp-unified-chrome': '1',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': 'website-blog-edit',
				'data-cp-entity-type': 'post',
				'data-cp-entity-id': String( bar.entityId ),
			},
			h(
				'div',
				{ class: 'cp-ap-context-command-bar__inner' },
				h(
					'div',
					{
						class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left',
					},
					h(
						'a',
						{
							href: bar.closeUrl,
							class: 'cp-ap-context-command-bar__back',
							'aria-label': bar.closeLabel,
						},
						h( 'span', {
							class: 'dashicons dashicons-arrow-left-alt2',
							'aria-hidden': 'true',
						} ),
						h(
							'span',
							{ class: 'cp-ap-context-command-bar__back-label' },
							word( 'full', bar.closeLabel ),
							word( 'short', bar.closeShort )
						)
					)
				),
				h(
					'div',
					{
						class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
						role: 'status',
					},
					h(
						'span',
						{
							class: 'cp-ap-context-command-bar__edit-heading-text',
						},
						bar.heading
					)
				),
				h(
					'div',
					{
						class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right',
					},
					h(
						'button',
						{
							type: 'submit',
							form: bar.formId,
							class: 'crm-btn crm-btn--success cp-ap-context-command-bar__save-cta',
						},
						h( 'span', {
							class: 'dashicons dashicons-saved',
							'aria-hidden': 'true',
						} ),
						h(
							'span',
							{ class: 'cp-ap-context-command-bar__label' },
							bar.saveLabel
						)
					)
				)
			)
		),
	];
}
