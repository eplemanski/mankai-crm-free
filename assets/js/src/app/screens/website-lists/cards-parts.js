/**
 * The card lists' states without cards (card-grid-sections.php, mankai_website_card_grid_echo_no_posts(), and
 * card-list.php, mankai_website_cpt_list_echo_no_matches()) and the builder banner
 * (builder-explainer.php, mankai_website_render_builder_banner(), drawn from its data).
 */
import { h } from '../../shell/dom.js';
import { offerUndo } from '../../shell/legacy.js';
import { toast } from '../../kit/feedback.js';

/** The empty state's icon by list. */
const ICONS = {
	blog: 'dashicons-admin-post',
	portfolio: 'dashicons-format-gallery',
	'session-offerings': 'dashicons-groups',
};

/**
 * No cards: "No matching items" with Clear filters inside the list's body when a search or filter is on;
 * otherwise the list's empty state with its add button.
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} m   The list's meta.
 * @return {HTMLElement} The state.
 */
export function cardsEmpty( ctx, m ) {
	const t = ctx.t;
	if ( m.filters.active ) {
		return h(
			'div',
			{ class: 'mk-theme-cpt-list-body' },
			h(
				'div',
				{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
				h( 'span', {
					class: 'dashicons dashicons-search crm-empty__icon-dash',
					'aria-hidden': 'true',
				} ),
				h( 'p', { class: 'crm-empty__title' }, t( 'no_match_title' ) ),
				h( 'p', { class: 'crm-empty__text' }, t( 'no_match_text' ) ),
				m.search.action
					? h(
							'a',
							{
								href: m.search.action,
								class: 'crm-btn crm-btn--secondary crm-empty__cta',
							},
							t( 'clear_filters' )
						)
					: null
			)
		);
	}
	return h(
		'div',
		{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
		h( 'span', {
			class:
				'dashicons ' +
				( ICONS[ m.hub ] || 'dashicons-format-quote' ) +
				' crm-empty__icon-dash',
			'aria-hidden': 'true',
		} ),
		h( 'p', { class: 'crm-empty__title' }, t( 'empty_title' ) ),
		h( 'p', { class: 'crm-empty__text' }, t( 'empty_text' ) ),
		m.add.url
			? h(
					'span',
					{ class: 'mk-theme-cpt-empty-actions' },
					h(
						'a',
						{
							href: m.add.url,
							class: 'crm-btn crm-btn--primary crm-empty__cta',
						},
						m.add.label
					)
				)
			: null
	);
}

/**
 * The builder banner the shell prints above the page (a slim note about the page builder).
 *
 * @param {Object} b { state, lead, body, action_label, action_url, action_external }.
 * @return {HTMLElement} `div.mk-builder-banner`.
 */
export function builderBanner( b ) {
	const action =
		b.action_label && b.action_url
			? h(
					'div',
					{ class: 'mk-builder-banner__actions' },
					h(
						'a',
						{
							class: 'mk-builder-banner__btn',
							href: b.action_url,
							target: b.action_external ? '_blank' : null,
							rel: b.action_external
								? 'noopener noreferrer'
								: null,
						},
						b.action_label
					)
				)
			: null;
	return h(
		'div',
		{
			class: 'mk-builder-banner mk-builder-banner--' + b.state,
			role: 'note',
		},
		h(
			'div',
			{ class: 'mk-builder-banner__inner' },
			h(
				'p',
				{ class: 'mk-builder-banner__text' },
				h( 'strong', { class: 'mk-builder-banner__lead' }, b.lead ),
				' ',
				h( 'span', { class: 'mk-builder-banner__body' }, b.body )
			),
			action
		)
	);
}

/**
 * Says what a delete from select mode did (what list-select.js says after its reload): Undo's toast when the
 * delete can be taken back, else the plain toast.
 *
 * @param {Object|undefined} note meta.trashed: { variant, title, message, undo }.
 */
export function tellTrashed( note ) {
	if ( ! note ) {
		return;
	}
	if ( note.undo && offerUndo( note.undo ) ) {
		return;
	}
	toast( {
		variant: note.variant,
		title: note.title,
		message: note.message,
	} );
}
