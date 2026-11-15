/**
 * What the Documents list shows besides its rows (renderer.php, mankai_portal_admin_render_template_list()): the empty
 * state of a library with no templates (in place of the table), the table's no-match row, the pages, the notices a
 * redirect leaves and the dialog New template opens.
 */
import { h, svg } from '../../shell/dom.js';
import { pager } from '../../kit/pager.js';
import { pagerShape } from '../../kit/pager-shape.js';
import { emptyState } from '../../kit/empty.js';
import { cell } from '../../kit/cell.js';

/** The New template dialog's id on the page (start-choice.php), which its buttons name. */
const START_ID = 'cp-doc-start-choice';

/**
 * The notices are drawn hidden: the page load that follows a save or a delete shows these words as a toast
 * (cp-portal-toast.js reads the flag in the address) and hides the inline copy, as it does on the PHP page.
 */
const HIDDEN = 'display: none;';

/**
 * The state of a library with no templates yet: a button that opens the dialog (and links to the page's own address).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement} The empty state.
 */
export function libraryEmpty( ctx, meta ) {
	const t = ctx.t;
	const state = emptyState( {
		icon: 'media-document',
		title: t( 'empty_title' ),
		text: t( 'empty_text' ),
		extra: 'cp-dt-empty cp-dt-records-empty',
		cta: null,
	} );
	state.append(
		h(
			'a',
			{
				href: meta.urls.new,
				class: 'crm-btn crm-btn--primary crm-btn--sm crm-empty__cta',
				// The page's id, with or without a dialog (without one the link opens a blank document).
				'data-cp-choice-dialog-open': meta.start
					? meta.start.id
					: START_ID,
			},
			t( 'empty_cta' )
		)
	);
	return state;
}

/**
 * The table's row for a search or category that leaves nothing.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement} `tr.cp-dt-empty-row`.
 */
export function noMatchRow( ctx, meta ) {
	const t = ctx.t;
	return h(
		'tr',
		{ class: 'cp-dt-empty-row' },
		cell(
			{ colspan: '4' },
			emptyState( {
				icon: '',
				title: t( 'empty_filtered_title' ),
				text: t( 'empty_filtered_text' ),
				extra: 'cp-dt-empty cp-dt-records-empty',
				cta: { url: meta.urls.clear, label: t( 'clear_filters' ) },
			} )
		)
	);
}

/**
 * The pages under the table, when there are templates in the view.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement|null} The pages, or null.
 */
export function pages( ctx, meta ) {
	return meta.pager
		? h(
				'div',
				null,
				pager( pagerShape( meta, ctx.t, ctx.t( 'templates' ) ) )
			)
		: null;
}

/**
 * The notices a redirect leaves above the page ("Template saved.", "Template deleted.").
 *
 * @param {Object}   ctx   The screen's context.
 * @param {string[]} which Which notices (meta.notices).
 * @return {HTMLElement[]} The notices, in the order the page prints them.
 */
export function notices( ctx, which ) {
	const out = [];
	if ( which.includes( 'saved' ) ) {
		out.push(
			h(
				'div',
				{
					class: 'cp-doc-toast cp-doc-toast--success cp-admin-notice cp-admin-notice--success',
					role: 'status',
					style: HIDDEN,
				},
				svg(
					'svg',
					{
						viewBox: '0 0 24 24',
						width: '16',
						height: '16',
						fill: 'none',
						stroke: 'currentColor',
						'stroke-width': '2.5',
						'stroke-linecap': 'round',
						'stroke-linejoin': 'round',
						'aria-hidden': 'true',
					},
					svg( 'path', { d: 'M20 6L9 17l-5-5' } )
				),
				' ' + ctx.t( 'saved' )
			)
		);
	}
	if ( which.includes( 'deleted' ) ) {
		out.push(
			h(
				'div',
				{
					class: 'cp-doc-toast cp-admin-notice cp-admin-notice--info',
					role: 'status',
					style: HIDDEN,
				},
				h( 'span', {
					class: 'dashicons dashicons-info',
					'aria-hidden': 'true',
				} ),
				' ' + ctx.t( 'deleted' )
			)
		);
	}
	return out;
}
