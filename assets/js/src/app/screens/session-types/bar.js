/**
 * The Session types hub bar (renderer.php, mankai_portal_admin_render_session_types_list(); bulk-archive.php,
 * mankai_session_types_list_echo_shell_tools()): the search on the left, the title, then Select, the More menu and
 * + New Session Type.
 */
import { h } from '../../shell/dom.js';
import { hubBar } from '../../kit/hub-bar.js';
import { searchForm } from '../../kit/search.js';
import { listSelectToggle } from '../../kit/list-select.js';
import { moreMenu } from '../../kit/more-menu.js';

export const SELECT_BAR_ID = 'cp-session-types-select-bar';

/**
 * The view's other filters, as the search form's hidden fields (list-filters.php,
 * mankai_portal_admin_session_types_echo_filter_carry_fields(): empty ones left out).
 *
 * @param {Object} f The filters in force (meta.filters).
 * @return {Object} name => value.
 */
export function carried( f ) {
	return f.window ? { cp_st_window: f.window } : {};
}

/**
 * The command bar.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function typesBar( ctx, meta ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'session-types',
		context: 'session-types-list',
		prefix: 'st',
		row: 'cp-session-types-shell-heading-row',
		title: t( 'title' ),
		search: searchForm( ctx, {
			action: meta.base,
			carry: carried( meta.filters ),
			name: 'cp_st_search',
			value: meta.filters.search,
			prefix: 'st',
			words: {
				search: t( 'search' ),
				label: t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
			},
		} ),
		actions: [
			listSelectToggle(
				SELECT_BAR_ID,
				{ select: t( 'select' ), cancel: t( 'cancel' ) },
				'' !== meta.empty
			),
			moreMenu( meta.more, t( 'more' ) ),
			h(
				'a',
				{
					href: meta.add_url,
					class: 'cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-ap-session-types-new-btn cp-projects-shell-header-new',
				},
				h(
					'span',
					{ class: 'cp-ap-context-command-bar__label' },
					t( 'new_long' )
				)
			),
		],
	} );
}
