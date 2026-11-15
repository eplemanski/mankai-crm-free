/**
 * Settings > Communications > Delivery log (route `settings/comm-log`): every email the site tried to send, a page
 * at a time, filtered from the search and the Kind and Status column headers. Drawn from the resource `mail-log`
 * (src/app/resources/mail-log.php) inside the Settings frame (view.js draws its bar and page element); the PHP page
 * it replaces is mankai_comm_settings_render_log_page(). It only reads: the log has no row action.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { h, replaceKids } from '../../shell/dom.js';
import { errorState } from '../../kit/error-state.js';
import { listController } from '../../kit/list-controller.js';
import { focusSpot, refocus } from '../../kit/list-focus.js';
import { contentWrap } from '../../kit/frame.js';
import { drawBar, drawPage } from './view.js';
import { results } from './mail-log-rows.js';

/**
 * A hidden field.
 *
 * @param {string} name  Name.
 * @param {string} value Value.
 * @return {HTMLElement} The input.
 */
const hidden = ( name, value ) => h( 'input', { type: 'hidden', name, value } );

/**
 * The recipient search, a joined form carrying the column filters (mankai_comm_settings_log_echo_search()). The
 * router submits it in place.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta.
 * @return {HTMLElement} `div.cp-comm-log__search`.
 */
function searchForm( t, meta ) {
	const own = new Set( [
		'cp_mail_q',
		'cp_mail_status',
		'cp_mail_event',
		'cp_mail_page',
	] );
	const fromAction = [ ...new URL( meta.base ).searchParams ]
		.filter( ( [ name ] ) => ! own.has( name ) )
		.map( ( [ name, value ] ) => hidden( name, value ) );
	return h(
		'div',
		{ class: 'cp-comm-log__search', role: 'search' },
		h(
			'form',
			{
				method: 'get',
				action: meta.base,
				class: 'cp-admin-filter-search cp-ap-list-search-form cp-ap-list-search-form--joined',
			},
			fromAction,
			[
				[ 'cp_mail_status', meta.filters.status ],
				[ 'cp_mail_event', meta.filters.event ],
			]
				.filter( ( [ , value ] ) => '' !== value )
				.map( ( [ name, value ] ) => hidden( name, value ) ),
			h( 'input', {
				type: 'search',
				name: 'cp_mail_q',
				value: meta.filters.search,
				'aria-label': t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
				class: 'cp-admin-filter-search__input',
			} ),
			h(
				'button',
				{
					type: 'submit',
					class: 'crm-btn crm-btn--secondary cp-ap-list-search-submit cp-ap-list-search-submit--icon',
					'aria-label': t( 'search' ),
				},
				h( 'span', {
					class: 'dashicons dashicons-search cp-ap-list-search-submit__icon',
					'aria-hidden': 'true',
				} ),
				h( 'span', { class: 'screen-reader-text' }, t( 'search' ) )
			)
		)
	);
}

/**
 * The page: the lead and the search, then the region the filters and pages redraw.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta.
 * @return {Object} { root, region }.
 */
function logPage( t, meta ) {
	const region = h( 'div', {
		class: 'cp-comm-log__results',
		id: 'cp-comm-log-results',
		role: 'region',
		'aria-label': t( 'title' ),
	} );
	const search = searchForm( t, meta );
	const root = h(
		'div',
		{ class: 'cp-comm-log', id: 'cp-comm-log' },
		h(
			'div',
			{ class: 'cp-comm-log__head' },
			h( 'p', { class: 'cp-comm-log__lead' }, t( 'lead' ) ),
			search
		),
		region
	);
	return { root, region, search };
}

/**
 * Draws the Settings frame (the bar with its Back link and title, the page element) and the log's page in it.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {Object} { bar, el, page }: what to take away again.
 */
function drawFrame( ctx, meta ) {
	const t = ctx.t;
	const bar = drawBar(
		ctx,
		{ title: t( 'title' ) },
		{ back: meta.back, may: { save: false } }
	);
	const el = drawPage( ctx, {
		page: 'comm-log',
		form: 'none',
		wide: true,
		guard: {},
		nodes: [],
		icons: {},
		regen: null,
		post: {},
	} );
	const page = logPage( t, meta );
	el.querySelector( '.cps-page' ).insertBefore(
		page.root,
		el.querySelector( '[data-cps-drawer-backdrop]' )
	);
	return { bar, el, page };
}

/**
 * A new view in the search drawn before: the filters it carries are the new view's, and its box shows the new words
 * unless someone is typing in it, so an open search keeps focus.
 *
 * @param {Element} search The search (`div.cp-comm-log__search`).
 * @param {Object}  meta   The list's meta.
 */
function syncSearch( search, meta ) {
	const form = search.querySelector( 'form' );
	form.querySelectorAll( 'input[type="hidden"]' ).forEach( ( el ) => {
		if ( [ 'cp_mail_status', 'cp_mail_event' ].includes( el.name ) ) {
			el.remove();
		}
	} );
	const input = form.querySelector( 'input[type="search"]' );
	[
		[ 'cp_mail_status', meta.filters.status ],
		[ 'cp_mail_event', meta.filters.event ],
	]
		.filter( ( [ , value ] ) => '' !== value )
		.forEach( ( [ name, value ] ) =>
			input.before( hidden( name, value ) )
		);
	if ( input !== form.ownerDocument.activeElement ) {
		input.value = meta.filters.search;
	}
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	const parts = { bar: [], el: null, page: null, error: null };
	const failure = ( list ) =>
		errorState( ctx, {
			title: ctx.t( 'load_failed' ),
			text: list.error.message,
			retry: ctx.t( 'retry' ),
			onRetry: () => controller.refresh(),
		} );

	/** Takes the page away. */
	function clear() {
		parts.bar.forEach( ( el ) => el.remove() );
		[ parts.el, parts.error ].forEach( ( el ) => el && el.remove() );
		Object.assign( parts, { bar: [], el: null, page: null, error: null } );
	}

	/**
	 * Draws an answer: the frame with the first good one (a first answer that failed stands on its own, there is
	 * no page to put it in), then what the region holds.
	 *
	 * @param {Object} list The list answer (ok or not).
	 */
	function draw( list ) {
		if ( parts.error ) {
			parts.error.remove();
			parts.error = null;
		}
		if ( ! parts.el && ! list.ok ) {
			parts.error = failure( list );
			contentWrap( ctx.root ).append( parts.error );
			return;
		}
		if ( ! parts.el ) {
			Object.assign( parts, drawFrame( ctx, list.meta ) );
		}
		const region = parts.page.region;
		const spot = focusSpot( region );
		if ( list.ok ) {
			syncSearch( parts.page.search, list.meta );
			replaceKids( region, results( list.data, list.meta, ctx.t ) );
		} else {
			replaceKids( region, failure( list ) );
		}
		refocus( region, spot );
	}

	const controller = listController( ctx, { resource: 'mail-log', draw } );
	controller.start();

	return {
		stop() {
			controller.stop();
			clear();
		},
		update: ( next ) => controller.update( next ),
		refresh: () => controller.refresh(),
	};
}
