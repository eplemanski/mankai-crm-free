/**
 * The three-pane workspace's work chrome (mankai_workspace_render_sessions_work_chrome(),
 * src/features/workspace/workspace-shell.php): the bar above the open record with its title, its status pill and
 * its controls. The controls are the record's own, server-made (they hold rows paid modules add): when a pane
 * arrives they are moved out of its hidden toolbar into the bar, with the record's panel context, as
 * cp-workspace.js syncUnifiedChrome() moves them on the PHP page.
 *
 *   <div class="cp-job-chrome cp-ws-work-chrome" id="cp-ws-work-chrome">
 *     <div class="cp-ws-work-chrome__lead">
 *       <h2 class="cp-ws-work-chrome__title" id="cp-ws-chrome-title" data-cp-chrome-ws-title
 *           data-cp-chrome-default-title="{route title}">{title}</h2>
 *       <span id="cp-sv-chrome-status" class="cp-admin-status[ cp-admin-status--{tone}]" role="status"[ hidden]>{label}</span>
 *     </div>
 *     <div class="cp-job-chrome__acts cp-ws-work-chrome__acts" id="cp-ws-chrome-primary" data-cp-chrome-ws-primary
 *         [data-cp-ws-entity-ctx data-cp-entity-panel-nonce data-cp-entity-type data-cp-entity-id]>{controls}</div>
 *   </div>
 */
import { h, replaceKids } from '../shell/dom.js';

/** The panel context a record's toolbar carries, copied to the bar. */
const CTX = [
	'data-cp-entity-panel-nonce',
	'data-cp-entity-type',
	'data-cp-entity-id',
];

/**
 * The work chrome.
 *
 * @param {Object} spec
 * @param {string} spec.route The route's title (the bar's title with no record open).
 * @return {Object} { el, show( chrome, body ), clear() }.
 */
export function workChrome( spec ) {
	const title = h(
		'h2',
		{
			class: 'cp-ws-work-chrome__title',
			id: 'cp-ws-chrome-title',
			'data-cp-chrome-ws-title': true,
			'data-cp-chrome-default-title': spec.route,
		},
		spec.route
	);
	const status = h( 'span', {
		id: 'cp-sv-chrome-status',
		class: 'cp-admin-status',
		role: 'status',
		hidden: true,
	} );
	const acts = h( 'div', {
		class: 'cp-job-chrome__acts cp-ws-work-chrome__acts',
		id: 'cp-ws-chrome-primary',
		'data-cp-chrome-ws-primary': true,
	} );
	const el = h(
		'div',
		{ class: 'cp-job-chrome cp-ws-work-chrome', id: 'cp-ws-work-chrome' },
		h( 'div', { class: 'cp-ws-work-chrome__lead' }, title, status ),
		acts
	);

	/**
	 * The status pill: its words and its tone, hidden with none.
	 *
	 * @param {Object} pill { label, tone }.
	 */
	const setStatus = ( pill ) => {
		status.className =
			'cp-admin-status' +
			( pill.tone ? ' cp-admin-status--' + pill.tone : '' );
		status.textContent = pill.label;
		status.hidden = ! pill.label;
	};

	return {
		el,
		/**
		 * A record's pane arrived: its title and status, and its toolbar's controls moved into the bar.
		 *
		 * @param {Object}  chrome { title, status: { label, tone } } (the pane answer's meta.chrome).
		 * @param {Element} body   The pane.
		 */
		show( chrome, body ) {
			title.textContent = chrome.title || spec.route;
			setStatus( chrome.status );
			const bar = body.querySelector( '.cp-ws-ptoolbar' );
			if ( ! bar ) {
				replaceKids( acts );
				return;
			}
			CTX.forEach( ( name ) => {
				if ( bar.hasAttribute( name ) ) {
					acts.setAttribute( name, bar.getAttribute( name ) );
				}
			} );
			acts.setAttribute( 'data-cp-ws-entity-ctx', '' );
			const menus = bar.querySelector( '.cp-ws-split-menus' );
			if ( menus ) {
				replaceKids( acts, menus );
			}
			bar.setAttribute( 'hidden', 'hidden' );
			bar.style.display = 'none';
		},
		/**
		 * No record: the route's title, no status, no controls.
		 */
		clear() {
			title.textContent = spec.route;
			setStatus( { label: '', tone: '' } );
			replaceKids( acts );
		},
	};
}
