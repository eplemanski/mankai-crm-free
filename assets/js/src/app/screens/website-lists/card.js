/**
 * One card of the website card lists (card-list.php, mankai_website_cpt_list_echo_card()): the cover (or the
 * empty tile), its select check, the title and status pill, the excerpt, then the updated line and the buttons:
 * the paid card actions' slot first (the hook mankai_website_cpt_list_card_actions fires there on the PHP page),
 * View for a published post, and Edit. Every link goes to the PHP editor or the public page.
 */
import { h } from '../../shell/dom.js';
import { listTabsItemAttrs } from '../../kit/list-tabs.js';
import { listSelectItemAttrs, listSelectCheck } from '../../kit/list-select.js';

/**
 * The cover: the picture linked to the editor, or the empty tile.
 *
 * @param {Object} row A card (website-lists.list, cards).
 * @param {Object} t   Words.
 * @return {HTMLElement} `div.mk-theme-cpt-card__media`.
 */
function media( row, t ) {
	return h(
		'div',
		{
			class: {
				'mk-theme-cpt-card__media': true,
				'mk-theme-cpt-card__media--empty': ! row.thumb,
			},
			'data-cp-media-ph-label': row.thumb ? t( 'add_image' ) : null,
		},
		listSelectCheck( row.select_label, true ),
		row.thumb
			? // The title's link goes to the same place and says where: the picture's is skipped by keys and readers.
				h(
					'a',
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
					'aria-label': t( 'add_image' ),
				} )
	);
}

/**
 * A card.
 *
 * @param {Object} row    A card.
 * @param {string} active The chosen status tab ('' for All).
 * @param {Object} ctx    The screen's context (t).
 * @return {HTMLElement} `div.mk-theme-cpt-card`.
 */
export function card( row, active, ctx ) {
	const t = ctx.t;
	return h(
		'div',
		Object.assign(
			{ class: 'mk-theme-cpt-card' },
			listTabsItemAttrs( row.status.key, active ),
			listSelectItemAttrs( row.id )
		),
		media( row, t ),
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
					row.title
				)
			),
			h(
				'span',
				{
					class: [
						'cp-admin-status cp-admin-status--' + row.status.tone,
						row.status.solid ? 'cp-admin-status--solid' : '',
					],
					'data-mk-status': row.status.key,
				},
				row.status.label
			)
		),
		h(
			'div',
			{ class: 'mk-theme-cpt-card__body' },
			row.excerpt
				? h( 'p', { class: 'mk-theme-cpt-card__excerpt' }, row.excerpt )
				: null
		),
		h(
			'div',
			{ class: 'mk-theme-cpt-card__footer' },
			h( 'span', { class: 'mk-theme-cpt-meta' }, row.meta ),
			h(
				'span',
				{ class: 'mk-theme-cpt-card__actions' },
				( row.actions || [] ).map( ( one ) =>
					h(
						'a',
						{
							href: one.href,
							class: 'crm-btn crm-btn--secondary crm-btn--sm',
						},
						one.label
					)
				),
				row.urls.view
					? h(
							'a',
							{
								href: row.urls.view,
								class: 'crm-btn crm-btn--secondary crm-btn--sm',
								target: '_blank',
								rel: 'noopener noreferrer',
							},
							t( 'view' )
						)
					: null,
				h(
					'a',
					{
						href: row.urls.edit,
						class: 'crm-btn crm-btn--primary crm-btn--sm',
					},
					t( 'edit' )
				)
			)
		)
	);
}
