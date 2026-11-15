/**
 * The form builder's frame: the markup the PHP page prints around the builder (mankai_fb_render_builder_ui()) and the
 * script draws into: the tabs, the three panels, the canvas with its empty note, the field inspector, and the Pro
 * card. The command bar is the close bar. Everything inside the panels, the canvas and the inspector is drawn by the
 * builder script (assets/js/forms-builder.js) from the data the resource answers.
 */
import { h, svg } from '../../shell/dom.js';
import { closeBar } from '../../kit/close-bar.js';
import { serverNodes } from '../../kit/pane-host.js';

/**
 * The page's command bar: Close, "Editing: <name>", the save status and the green Save form button.
 *
 * @param {Function} t    The screen's words.
 * @param {Object}   data The `page` answer's data.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function builderBar( t, data ) {
	const status = h( 'span', {
		id: 'cp-fb-save-status',
		class: 'cp-fb-save-status cp-fb-save-status--shell',
		'aria-live': 'polite',
	} );
	const save = h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--success cp-fb-btn-save',
			id: 'cp-fb-btn-save',
		},
		h( 'span', {
			class: 'dashicons dashicons-saved',
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, t( 'save' ) )
	);
	return closeBar( {
		context: 'form-builder',
		classes: 'cp-projects-hub--shell-profile',
		closeUrl: data.bar.url,
		closeLabel: t( 'close' ),
		closeAria: data.bar.aria,
		title: data.bar.heading,
		headingBlock: 'cp-fb-shell-title-block',
		headingId: 'cp-fb-shell-title-text',
		rightClass: 'cp-fb-shell-actions',
		right: [ status, save ],
	} );
}

/**
 * The tab buttons (Fields, Steps, Settings); the builder script switches the panels.
 *
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `div.cp-fb-sidebar__tabs`.
 */
function sidebarTabs( t ) {
	return h(
		'div',
		{ class: 'cp-fb-sidebar__tabs' },
		[ 'fields', 'steps', 'settings' ].map( ( name, i ) =>
			h(
				'button',
				{
					type: 'button',
					class:
						'cp-fb-sidebar__tab' + ( 0 === i ? ' is-active' : '' ),
					'data-tab': name,
				},
				t( 'tab_' + name )
			)
		)
	);
}

/**
 * The left rail: the tabs and their panels. A paid module's piece closes the
 * Steps panel (a server-made button, as the module prints it).
 *
 * @param {Function} t    The screen's words.
 * @param {Object}   data The `page` answer's data.
 * @return {HTMLElement} `div.cp-fb-sidebar#cp-fb-sidebar`.
 */
function sidebar( t, data ) {
	return h(
		'div',
		{ class: 'cp-fb-sidebar', id: 'cp-fb-sidebar' },
		sidebarTabs( t ),
		h(
			'div',
			{ class: 'cp-fb-sidebar__panel', id: 'cp-fb-panel-fields' },
			h(
				'div',
				{ class: 'cp-fb-sidebar__search' },
				h(
					'label',
					{ for: 'cp-fb-field-search', class: 'screen-reader-text' },
					t( 'search_label' )
				),
				h( 'input', {
					type: 'text',
					id: 'cp-fb-field-search',
					placeholder: t( 'search_placeholder' ),
				} )
			),
			h( 'div', { id: 'cp-fb-field-palette' } )
		),
		h(
			'div',
			{
				class: 'cp-fb-sidebar__panel',
				id: 'cp-fb-panel-steps',
				style: 'display:none;',
			},
			h( 'div', { id: 'cp-fb-steps-list' } ),
			serverNodes( data.steps_ext, document )
		),
		h(
			'div',
			{
				class: 'cp-fb-sidebar__panel',
				id: 'cp-fb-panel-settings',
				style: 'display:none;',
			},
			h( 'div', { id: 'cp-fb-settings-body' } )
		)
	);
}

/**
 * The plus icon in the canvas's empty note.
 *
 * @return {SVGElement} The icon.
 */
function plusIcon() {
	return svg(
		'svg',
		{
			xmlns: 'http://www.w3.org/2000/svg',
			fill: 'none',
			viewBox: '0 0 24 24',
			'stroke-width': '1.5',
			stroke: 'currentColor',
			width: '40',
			height: '40',
		},
		svg( 'path', {
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			d: 'M12 4.5v15m7.5-7.5h-15',
		} )
	);
}

/**
 * The canvas and its empty note.
 *
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `div.cp-fb-canvas-wrap`.
 */
function canvas( t ) {
	return h(
		'div',
		{ class: 'cp-fb-canvas-wrap' },
		h( 'div', { class: 'cp-fb-step-nav', id: 'cp-fb-step-nav' } ),
		h(
			'div',
			{ class: 'cp-fb-canvas', id: 'cp-fb-canvas' },
			h(
				'div',
				{ class: 'cp-fb-canvas__empty', id: 'cp-fb-empty-msg' },
				h( 'div', { class: 'cp-fb-canvas__empty-icon' }, plusIcon() ),
				h( 'p', {}, t( 'canvas_empty' ) )
			)
		)
	);
}

/**
 * The field inspector's frame (closed until a field is picked).
 *
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `div.cp-fb-inspector#cp-fb-inspector`.
 */
function inspector( t ) {
	return h(
		'div',
		{
			class: 'cp-fb-inspector',
			id: 'cp-fb-inspector',
			style: 'display:none;',
		},
		h(
			'div',
			{ class: 'cp-fb-inspector__header' },
			h( 'h3', { id: 'cp-fb-inspector-title' }, t( 'inspector_title' ) ),
			h(
				'button',
				{
					type: 'button',
					id: 'cp-fb-inspector-close',
					class: 'cp-fb-inspector__close',
					'aria-label': t( 'inspector_close' ),
				},
				'×'
			)
		),
		h( 'div', {
			class: 'cp-fb-inspector__body',
			id: 'cp-fb-inspector-body',
		} )
	);
}

/**
 * The phone-width palette toggle (its chevron and its words).
 *
 * @param {Function} t The screen's words.
 * @return {HTMLElement} `button.cp-fb-palette-toggle`.
 */
function paletteToggle( t ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'cp-fb-palette-toggle',
			id: 'cp-fb-palette-toggle',
			'aria-expanded': 'false',
			'aria-controls': 'cp-fb-sidebar',
		},
		svg(
			'svg',
			{
				viewBox: '0 0 24 24',
				width: '14',
				height: '14',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2',
				'stroke-linecap': 'round',
				'aria-hidden': 'true',
			},
			svg( 'polyline', { points: '6 9 12 15 18 9' } )
		),
		t( 'palette_toggle' )
	);
}

/**
 * The builder's view: the palette toggle, the rail, the canvas and the inspector.
 *
 * @param {Function} t    The screen's words.
 * @param {Object}   data The `page` answer's data.
 * @return {HTMLElement} `div.cp-fb-view#cp-fb-view-builder`.
 */
export function builderView( t, data ) {
	return h(
		'div',
		{ class: 'cp-fb-view cp-fb-view--active', id: 'cp-fb-view-builder' },
		h(
			'div',
			{ class: 'cp-fb-editor-surface' },
			h(
				'div',
				{ class: 'cp-fb-layout' },
				paletteToggle( t ),
				sidebar( t, data ),
				canvas( t ),
				inspector( t )
			)
		)
	);
}
