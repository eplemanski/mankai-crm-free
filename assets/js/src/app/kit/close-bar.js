/**
 * The close command bar of editors and sub-pages (KIT-CATALOG section 4), unified, as
 * mankai_admin_portal_register_close_command_bar() prints it with its motion root. Place it with
 * setCommandBar(). Close is a plain link to a staff route: the router draws it in place when it can.
 */
import { h } from '../shell/dom.js';
import { barSpacer } from './hub-bar.js';

/**
 * A close bar: Close on the left, the heading in the middle, the page's own items on the right.
 *
 * @param {Object}    bar
 * @param {string}    bar.context      data-cp-shell-context.
 * @param {string}    bar.closeUrl     Where Close goes.
 * @param {string}    bar.closeLabel   "Close" (its text and its aria-label).
 * @param {string}    bar.title        The heading.
 * @param {Element[]} bar.right        The right-hand items.
 * @param {boolean}   bar.replacesNav  The bar covers the top navigation.
 * @param {string}    bar.classes      The page's own classes on the bar (quick-emails: its hub and expand-search hooks; the form builder: its profile class; the editors: --one-row; the Files screens' --files and --expand-search).
 * @param {string}    bar.closeAria    The Close link's aria-label when it is not its text.
 * @param {string}    bar.headingBlock More classes on the heading's column.
 * @param {string}    bar.headingId    An id on the heading's text.
 * @param {Object}    bar.headingAttrs More attributes on the heading's text (the workflow builder's name fallback).
 * @param {string}    bar.rightClass   More classes on the right-hand column.
 * @param {Element}   bar.headingAfter Markup beside the title (a pill with a size).
 * @param {Object}    bar.attrs        More attributes on the bar (the document editor's data-cp-entity-type and -id).
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function closeBar( bar ) {
	return [
		barSpacer(),
		h(
			'div',
			{
				class: [
					{
						'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet': true,
						'cp-ap-context-command-bar--replaces-nav':
							bar.replacesNav,
					},
					bar.classes || '',
				],
				'data-cp-unified-chrome': '1',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': bar.context,
				...( bar.attrs || {} ),
			},
			h(
				'div',
				{ class: 'cp-ap-context-command-bar__motion-root' },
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
								class: 'cp-ap-context-command-bar__item cp-nav-back',
								'aria-label': bar.closeAria || bar.closeLabel,
							},
							h( 'span', {
								class: 'dashicons dashicons-no-alt',
								'aria-hidden': 'true',
							} ),
							h(
								'span',
								{ class: 'cp-ap-context-command-bar__label' },
								bar.closeLabel
							)
						)
					),
					h(
						'div',
						{
							class: [
								'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
								bar.headingBlock || '',
							],
							role: 'status',
						},
						h(
							'span',
							{
								class: 'cp-ap-context-command-bar__edit-heading-text',
								id: bar.headingId || null,
								...bar.headingAttrs,
							},
							bar.title
						),
						bar.headingAfter || null
					),
					h(
						'div',
						{
							class: [
								'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right',
								bar.rightClass || '',
							],
						},
						bar.right
					)
				)
			)
		),
	];
}
