/**
 * The workspace rail's head (mankai_workspace_render_list_rail_chrome(), src/features/workspace/workspace-shell.php):
 * the title and the compose link, the views as tabs with their counts, and the search field. Drawn once; the
 * counts and the lit tab change in place, as cp-workspace.js changes them (applyCounts(), syncFilterControls()).
 */
import { h, svg } from '../../shell/dom.js';

/**
 * The compose link's plus.
 *
 * @return {SVGElement} The icon.
 */
function plus() {
	return svg(
		'svg',
		{
			viewBox: '0 0 20 20',
			width: '15',
			height: '15',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '1.8',
			'stroke-linecap': 'round',
			'aria-hidden': 'true',
		},
		svg( 'path', { d: 'M10 4v12M4 10h12' } )
	);
}

/**
 * The search field's lens.
 *
 * @return {SVGElement} The icon.
 */
function lens() {
	return svg(
		'svg',
		{
			class: 'cp-ws-rail__search-icon',
			viewBox: '0 0 20 20',
			width: '14',
			height: '14',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '1.7',
			'stroke-linecap': 'round',
			'aria-hidden': 'true',
		},
		svg( 'circle', { cx: '9', cy: '9', r: '5.5' } ),
		svg( 'path', { d: 'm13.4 13.4 3.2 3.2' } )
	);
}

/**
 * One view tab.
 *
 * @param {Object} view { key, label, count: { text }, active }.
 * @return {HTMLElement} The `li`.
 */
function tab( view ) {
	return h(
		'li',
		null,
		h(
			'button',
			{
				type: 'button',
				class: [ 'cp-ws-rail__bucket', view.active ? 'is-active' : '' ],
				'data-ws-view': view.key,
				'aria-pressed': view.active ? 'true' : 'false',
			},
			h( 'span', { class: 'cp-ws-rail__bucket-label' }, view.label ),
			h(
				'span',
				{
					class: 'cp-ws-rail__bucket-count',
					'data-ws-count': 'view:' + view.key,
				},
				view.count.text
			)
		)
	);
}

/**
 * Draws the rail's head.
 *
 * @param {Object} spec
 * @param {string} spec.title   The route's title.
 * @param {Object} spec.compose { url, label, extra (more classes), attrs }.
 * @param {Array}  spec.views   [ { key, label, count: { raw, text }, active } ].
 * @param {string} spec.label   The search field's words (its placeholder and label).
 * @param {string} spec.search  The search in force.
 * @param {?Node}  spec.after   What the rail holds after its search field (the sessions rail's choice dialog).
 * @return {Object} { el, title, strip, wrap, input }.
 */
export function drawRail( spec ) {
	const title = h( 'h2', { class: 'cp-ws-rail__title' }, spec.title );
	const strip = h(
		'ul',
		{ class: 'cp-ws-rail__buckets' },
		spec.views.map( tab )
	);
	const wrap = h(
		'div',
		{ class: 'cp-ws-rail__buckets-wrap is-at-start' },
		strip
	);
	const input = h( 'input', {
		type: 'text',
		role: 'searchbox',
		inputmode: 'search',
		id: 'cp-ws-search',
		value: spec.search,
		placeholder: spec.label,
		autocomplete: 'off',
	} );
	const compose = h(
		'a',
		Object.assign(
			{
				href: spec.compose.url,
				class: [ 'cp-ws-rail__compose', spec.compose.extra || '' ],
			},
			spec.compose.attrs || {}
		),
		plus(),
		h( 'span', null, spec.compose.label )
	);
	const el = h(
		'div',
		{ class: 'cp-ws-rail' },
		h( 'div', { class: 'cp-ws-rail__masthead' }, title, compose ),
		wrap,
		h(
			'div',
			{ class: 'cp-ws-rail__search' },
			lens(),
			h(
				'label',
				{ class: 'screen-reader-text', for: 'cp-ws-search' },
				spec.label
			),
			input
		),
		spec.after || null
	);
	return { el, title, strip, wrap, input };
}

/**
 * Lights the tab of the view in force (none while a status or attention filter is on).
 *
 * @param {Element} strip The tabs' list.
 * @param {Object}  state { view, status, attention }.
 */
export function lightTab( strip, state ) {
	strip.querySelectorAll( '.cp-ws-rail__bucket' ).forEach( ( button ) => {
		const on =
			button.getAttribute( 'data-ws-view' ) === state.view &&
			! state.status &&
			! state.attention;
		button.classList.toggle( 'is-active', on );
		button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
	} );
}

/**
 * Puts new counts on the tabs.
 *
 * @param {Element} strip The tabs' list.
 * @param {Array}   views [ { key, count: { text } } ].
 */
export function setCounts( strip, views ) {
	views.forEach( ( view ) => {
		const el = strip.querySelector(
			'[data-ws-count="view:' + view.key + '"]'
		);
		if ( el && el.textContent !== view.count.text ) {
			el.textContent = view.count.text;
		}
	} );
}
