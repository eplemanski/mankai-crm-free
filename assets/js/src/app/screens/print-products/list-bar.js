/**
 * The Products list's command bar (list-view.php, mankai_portal_print_products_list_command_bar()): the title in the
 * middle, Select and + Add print shop on the right. There is no search or filter on this list.
 */
import { h } from '../../shell/dom.js';
import { barSpacer } from '../../kit/hub-bar.js';
import { listSelectToggle } from '../../kit/list-select.js';

/**
 * The bar.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta (add, has_items, select_bar).
 * @return {Object} { parts: [ spacer, bar ], toggle }.
 */
export function listBar( ctx, meta ) {
	const toggle = listSelectToggle(
		meta.select_bar,
		{ select: ctx.t( 'select' ), cancel: ctx.t( 'cancel' ) },
		! meta.has_items
	);
	const bar = h(
		'div',
		{
			class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--print-products-hub cp-projects-hub--shell-profile',
			'data-cp-unified-chrome': '1',
			id: 'cp-ap-context-command-bar',
			'data-cp-shell-context': 'print-products',
		},
		h(
			'div',
			{
				class: 'cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked',
			},
			h(
				'div',
				{ class: 'cp-hub-shell-row cp-hub-shell-row--title' },
				h(
					'div',
					{ class: 'cp-projects-shell-title-rail' },
					h( 'div', { class: 'cp-projects-shell-title-rail__lead' } ),
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
							role: 'status',
						},
						h(
							'span',
							{ class: 'cp-projects-shell-heading-row' },
							h(
								'span',
								{ class: 'cp-print-catalog-shell-heading-row' },
								h(
									'span',
									{
										class: 'cp-ap-context-command-bar__edit-heading-text',
									},
									ctx.t( 'title' )
								)
							)
						)
					),
					h(
						'div',
						{
							class: 'cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions',
						},
						h(
							'div',
							{ class: 'cp-print-catalog-shell-actions' },
							toggle,
							h(
								'a',
								{
									href: meta.add.url,
									class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary',
								},
								h( 'span', {
									class: 'dashicons dashicons-plus-alt2',
									'aria-hidden': 'true',
								} ),
								h(
									'span',
									{
										class: 'cp-ap-context-command-bar__label',
									},
									ctx.t( 'add' )
								)
							)
						)
					)
				)
			)
		)
	);
	return { parts: [ barSpacer(), bar ], toggle };
}
