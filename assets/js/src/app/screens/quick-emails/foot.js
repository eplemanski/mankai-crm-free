/**
 * What follows the templates table: the pages when there are templates, the empty state when there are none
 * (searched: with the way to clear the search), and under the pages a Clear search link when a search is on
 * (renderer.php, mankai_comm_admin_quick_emails_page() and mankai_comm_admin_quick_emails_echo_empty()).
 */
import { h } from '../../shell/dom.js';
import { pager } from '../../kit/pager.js';
import { pagerShape } from '../../kit/pager-shape.js';
import { emptyState } from '../../kit/empty.js';
import { listAddress } from './state.js';

/**
 * The parts under the table, in the order the page prints them.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Object}   list The list answer.
 * @param {Function} mark ( action, control ) => control: notes what the empty state's New button does.
 * @return {Array<HTMLElement|null>} The parts.
 */
export function listFoot( ctx, list, mark ) {
	const t = ctx.t;
	const meta = list.meta;
	if ( list.data.length ) {
		return [
			meta.pager
				? pager( pagerShape( meta, t, t( 'templates' ) ) )
				: null,
			meta.filtered
				? h(
						'div',
						{
							class: 'cp-qem-clear-filters cp-qem-clear-filters--bar',
						},
						h(
							'a',
							{
								class: 'cp-qem-clear-filters__link',
								href: listAddress( ctx.base ),
							},
							t( 'clear_search' )
						)
					)
				: null,
		];
	}
	const extra = 'cp-qem-empty cp-qem-records-empty';
	if ( meta.filtered ) {
		return [
			emptyState( {
				icon: 'search',
				title: t( 'empty_filtered_title' ),
				text: t( 'empty_filtered_text' ),
				cta: {
					url: listAddress( ctx.base ),
					label: t( 'clear_search' ),
				},
				extra,
			} ),
		];
	}
	const empty = emptyState( {
		icon: 'media-text',
		title: t( 'empty_title' ),
		text: t( 'empty_text' ),
		cta: meta.may.add
			? {
					button: true,
					variant: 'primary',
					classes: 'cp-qe-add-btn',
					label: t( 'new' ),
				}
			: null,
		extra,
	} );
	const add = empty.querySelector( 'button.cp-qe-add-btn' );
	if ( add ) {
		mark( 'add', add );
	}
	return [ empty ];
}
