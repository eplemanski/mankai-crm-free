/**
 * The Products list (route `print-products`; list-view.php, mankai_portal_print_products_list_page()): the command
 * bar, the "no payment processor" notice, the state tabs with their counts, the shops as cards and the select bar, or
 * the empty state when there are no shops. The tabs switch in place and write the address; Select deletes through the
 * resource (`delete_many`) and the list is drawn from the answer, with the toast the select bar's handler's result says.
 */
import { h, append } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { listTabs } from '../../kit/list-tabs.js';
import { listSelect, listSelectBar } from '../../kit/list-select.js';
import { toast } from '../../kit/feedback.js';
import { keyOf } from '../../kit/list-screen.js';
import { listBar } from './list-bar.js';
import { card } from './card.js';

/**
 * The "no payment processor" notice (mankai_portal_print_products_echo_payment_notice()).
 *
 * @param {Object|null} notice { text, link, url }.
 * @return {HTMLElement|null} The notice.
 */
function payNotice( notice ) {
	return notice
		? h(
				'div',
				{
					class: 'notice notice-warning cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--warning cp-print-products-pay-notice',
					role: 'status',
				},
				h(
					'p',
					null,
					notice.text + ' ',
					h(
						'a',
						{
							class: 'cp-hub-inline-notice__link',
							href: notice.url,
						},
						notice.link
					)
				)
			)
		: null;
}

/**
 * The empty state: "Add a print shop" with its button.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta (add).
 * @return {HTMLElement} `div.crm-empty`.
 */
function emptyState( ctx, meta ) {
	return h(
		'div',
		{ class: 'crm-empty crm-empty--ap-list', role: 'status' },
		h( 'p', { class: 'crm-empty__title' }, ctx.t( 'empty_title' ) ),
		h(
			'a',
			{
				href: meta.add.url,
				class: 'crm-btn crm-btn--primary crm-empty__cta',
			},
			ctx.t( 'add' )
		)
	);
}

/**
 * The tabs, the empty line, the cards and the select bar.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Object}   list  The answer.
 * @param {Object}   parts The view's parts (grid and select are set here).
 * @param {Function} onTab ( key ) => void.
 * @return {Array} The elements, in the order the page prints them.
 */
function body( ctx, list, parts, onTab ) {
	const m = list.meta;
	const tabs = m.tabs;
	parts.grid = h(
		'div',
		{ class: 'mk-theme-cpt-grid', id: m.grid },
		list.data.map( ( row ) => card( row, tabs.args.active, ctx ) )
	);
	parts.select = listSelectBar( {
		id: m.select_bar,
		label: ctx.t( 'selection' ),
		data: m.select,
		words: {
			all: ctx.t( 'select_all' ),
			none: ctx.t( 'select_none' ),
			verb: m.select.verb,
		},
	} );
	return [
		listTabs(
			tabs.tabs,
			tabs.counts,
			Object.assign( {}, tabs.args, { ctx, onSelect: onTab } )
		),
		h(
			'p',
			{
				class: 'cp-list-tabs__empty',
				id: tabs.args.empty,
				hidden: tabs.shown > 0,
			},
			ctx.t( 'no_shops' )
		),
		parts.grid,
		parts.select,
	];
}

/**
 * Select mode on the grid: Delete asks, then sends the picked ids to the resource.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Object}   m     The list's meta.
 * @param {Object}   parts The view's parts.
 * @param {Function} run   ( ids, button ) => Promise<boolean>: the delete; true when it was done.
 * @return {Object} The picker (listSelect()).
 */
function bindSelect( ctx, m, parts, run ) {
	const d = m.select;
	return listSelect( ctx, {
		toggle: parts.toggle,
		bar: parts.select,
		list: parts.grid,
		words: {
			all: ctx.t( 'select_all' ),
			clear: ctx.t( 'select_clear' ),
			none: ctx.t( 'select_none' ),
			verb: d.verb,
			working: ctx.t( 'working' ),
			selected: ( n ) => ctx.tn( n, 'selected', [ n ] ),
			ask: ( n ) => ( {
				title: ( 1 === n ? d.one : d.many ).replace(
					'%d',
					String( n )
				),
				message: d.note,
				confirmLabel: d.verb,
				danger: true,
			} ),
		},
		onDelete: run,
	} );
}

/**
 * Makes the list view.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} runner The screen's runner (write(), params).
 * @return {Object} { draw( list ), remove(), page }.
 */
export function createList( ctx, runner ) {
	const parts = { page: null, bar: [], toggle: null };
	let key = null;
	let picker = null;
	let active = '';
	let drawn = [];
	let shown = []; // The rows of the list on show (their versions go with a delete).

	// A tab chosen in place: the address names it, as list-tabs.js writes it on the PHP page.
	const onTab = ( tab ) => {
		const url = new URL( window.location.href );
		if ( tab ) {
			url.searchParams.set( 'cp_shop_state', tab );
		} else {
			url.searchParams.delete( 'cp_shop_state' );
		}
		active = tab;
		ctx.replaceAddress( url.href );
		runner.params = Object.assign( {}, runner.params, {
			cp_shop_state: tab,
		} );
	};

	const remove = async ( ids, button ) => {
		// Each shop's card version, so a shop changed in another tab since the list was drawn is not deleted.
		const versions = ids.map( ( id ) => {
			const row = shown.find( ( r ) => r.id === id );
			return row ? row.version : '';
		} );
		const answer = await runner.write(
			'delete_many',
			{ ids, versions, cp_shop_state: active },
			button
		);
		if ( ! answer ) {
			return false;
		}
		if ( ! answer.ok ) {
			toast( { variant: 'error', title: answer.error.message } );
			return false;
		}
		view.draw( answer );
		const note = answer.meta.deleted;
		toast( {
			variant: note.variant,
			title: note.title,
			message: note.message,
		} );
		return true;
	};

	const view = {
		get page() {
			return parts.page;
		},
		draw( list ) {
			const m = list.meta;
			shown = Array.isArray( list.data ) ? list.data : [];
			active = m.tabs.args.active;
			if ( ! parts.page ) {
				parts.page = pageFrame( ctx.root, {
					classes: 'mk-theme-cpt-wrap',
					title: ctx.t( 'title' ),
				} );
			}
			if ( keyOf( [ list.data, m ] ) === key ) {
				return;
			}
			key = keyOf( [ list.data, m ] );
			if ( picker ) {
				picker.stop();
			}
			if ( ! parts.bar.length ) {
				const made = listBar( ctx, m );
				parts.bar = setCommandBar( ctx.root, made.parts );
				parts.toggle = made.toggle;
			} else {
				parts.toggle.hidden = ! m.has_items;
			}
			parts.grid = null;
			const kids = [ payNotice( m.notice ) ];
			if ( m.has_shops ) {
				kids.push( ...body( ctx, list, parts, onTab ) );
			} else {
				kids.push( emptyState( ctx, m ) );
			}
			// Only what this view drew goes: the page load's notices stay where the heading took them.
			drawn.forEach( ( el ) => el.remove() );
			drawn = kids.filter( Boolean );
			append( parts.page, drawn );
			picker = parts.grid
				? bindSelect( ctx, m, parts, ( ids, button ) =>
						remove( ids, button )
					)
				: null;
		},
		remove() {
			parts.bar.forEach( ( el ) => el.remove() );
			if ( parts.page ) {
				releaseFrame( parts.page );
				parts.page.remove();
			}
		},
	};
	return view;
}
