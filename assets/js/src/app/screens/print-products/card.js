/**
 * One print shop card (list-view.php, mankai_portal_print_products_list_echo_card()): the shop's picture (or the empty
 * tile) with its select check, the name and state pill, then the delivery time and Edit.
 */
import { h } from '../../shell/dom.js';
import { listTabsItemAttrs } from '../../kit/list-tabs.js';
import { listSelectItemAttrs, listSelectCheck } from '../../kit/list-select.js';

/**
 * The picture linked to the editor, or the empty tile.
 *
 * @param {Object} row A card (print-products.list).
 * @return {HTMLElement} `div.mk-theme-cpt-card__media`.
 */
function media( row ) {
	return h(
		'div',
		{
			class: {
				'mk-theme-cpt-card__media': true,
				'mk-theme-cpt-card__media--empty': ! row.thumb,
			},
		},
		listSelectCheck( row.select_label, true ),
		row.thumb
			? h(
					'a',
					// The title's link goes to the same place and says where: the picture's is skipped by keys and readers.
					{
						href: row.urls.edit,
						tabindex: '-1',
						'aria-hidden': 'true',
					},
					h( 'img', { src: row.thumb, alt: '', loading: 'lazy' } )
				)
			: h( 'a', {
					href: row.urls.edit,
					class: 'mk-theme-cpt-card__media-ph',
					'aria-label': row.name,
				} )
	);
}

/**
 * A card.
 *
 * @param {Object} row    A card.
 * @param {string} active The chosen state tab ('' for All).
 * @param {Object} ctx    The screen's context.
 * @return {HTMLElement} `div.mk-theme-cpt-card`.
 */
export function card( row, active, ctx ) {
	return h(
		'div',
		Object.assign(
			{ class: 'mk-theme-cpt-card' },
			listTabsItemAttrs( row.state.group, active ),
			listSelectItemAttrs( row.id )
		),
		media( row ),
		h(
			'div',
			{ class: 'mk-theme-cpt-card__head' },
			h(
				'h2',
				{ class: 'mk-theme-cpt-card__title' },
				h(
					'a',
					{
						class: 'mk-theme-cpt-card__title-link',
						href: row.urls.edit,
					},
					row.name
				)
			),
			h(
				'span',
				{
					class: 'cp-admin-status cp-admin-status--' + row.state.tone,
					title: row.state.next,
				},
				row.state.label
			)
		),
		h(
			'div',
			{ class: 'mk-theme-cpt-card__footer' },
			h( 'span', { class: 'mk-theme-cpt-meta' }, row.eta ),
			h(
				'span',
				{ class: 'mk-theme-cpt-card__actions' },
				h(
					'a',
					{
						href: row.urls.edit,
						class: 'crm-btn crm-btn--primary crm-btn--sm',
					},
					ctx.t( 'edit' )
				)
			)
		)
	);
}
