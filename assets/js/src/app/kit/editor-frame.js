/**
 * The frame the website content editors share (KIT-CATALOG section 21): a command bar (Close, "Editing: <title>",
 * the editor's own links, Save), a left rail with tabs and one panel per tab, and a canvas that holds a live
 * preview. It draws the markup the PHP editors print (src/features/website/offering-edit-sections.php) with the
 * same classes; the stylesheet (surfaces/website-session-editor.css) is scoped by the `mk-<kind>-editor-*` classes,
 * `kind` being the editor's own word (`session`, later `portfolio`).
 */
import { h } from '../shell/dom.js';
import { barSpacer } from './hub-bar.js';

/**
 * The editor's command bar: Close on the left, the heading in the middle, the editor's links and the green Save
 * button (a submit button of the editor's form) on the right.
 *
 * @param {Object}    bar
 * @param {string}    bar.context    data-cp-shell-context (`website-session-offerings-edit`).
 * @param {number}    bar.entityId   The item's id.
 * @param {string}    bar.closeUrl   Where Close goes.
 * @param {string}    bar.closeLabel "Close".
 * @param {string}    bar.heading    The heading's words.
 * @param {string}    bar.formId     The editor's form (the Save button submits it).
 * @param {string}    bar.saveLabel  "Save changes".
 * @param {Element[]} bar.links      Links placed before Save (the Design link).
 * @param {boolean}   bar.titled     Whether the heading column also carries `__entity-view-title` (the Session group
 *                                   editor's does, the portfolio editor's does not).
 * @return {HTMLElement[]} [ spacer, bar ]; place it with setCommandBar().
 */
export function editorBar( bar ) {
	return [
		barSpacer(),
		h(
			'div',
			{
				class: `cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--${ bar.context }`,
				'data-cp-unified-chrome': '1',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': bar.context,
				'data-cp-entity-type': 'post',
				'data-cp-entity-id': String( bar.entityId ),
			},
			h(
				'div',
				{ class: 'cp-ap-context-command-bar__inner' },
				h(
					'div',
					{
						class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left',
					},
					h(
						'a',
						{
							href: bar.closeUrl,
							class: 'cp-ap-context-command-bar__item cp-nav-back',
							'aria-label': bar.closeLabel,
						},
						h( 'span', {
							class: 'dashicons dashicons-no-alt',
							'aria-hidden': 'true',
						} ),
						h(
							'span',
							{ class: 'cp-ap-context-command-bar__label' },
							bar.closeLabel
						)
					)
				),
				h(
					'div',
					{
						class: [
							'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
							{
								'cp-ap-context-command-bar__entity-view-title':
									bar.titled,
							},
						],
						role: 'status',
					},
					h(
						'span',
						{
							class: 'cp-ap-context-command-bar__edit-heading-text',
						},
						bar.heading
					)
				),
				h(
					'div',
					{
						class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right',
					},
					bar.links,
					h(
						'button',
						{
							type: 'submit',
							form: bar.formId,
							class: 'crm-btn crm-btn--success cp-ap-context-command-bar__save-cta',
						},
						h( 'span', {
							class: 'dashicons dashicons-saved',
							'aria-hidden': 'true',
						} ),
						h(
							'span',
							{ class: 'cp-ap-context-command-bar__label' },
							bar.saveLabel
						)
					)
				)
			)
		),
	];
}

/**
 * A link in the bar that opens in a new tab (the Design link).
 *
 * @param {string} href  Where it goes.
 * @param {string} label The words.
 * @param {string} icon  The dashicon's name (`admin-customizer`).
 * @return {HTMLElement} The link.
 */
export function barLink( href, label, icon ) {
	return h(
		'a',
		{
			href,
			class: 'cp-ap-context-command-bar__item mk-website-design-btn',
			target: '_blank',
			rel: 'noopener noreferrer',
		},
		h( 'span', {
			class: `dashicons dashicons-${ icon }`,
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, label )
	);
}

/**
 * A button in the bar that a paid module adds (Create content): a secondary button, a link in the same tab.
 *
 * @param {string} href  Where it goes.
 * @param {string} label The words.
 * @param {string} icon  The dashicon's name (`megaphone`).
 * @return {HTMLElement} The link.
 */
export function barAction( href, label, icon ) {
	return h(
		'a',
		{
			href,
			class: 'crm-btn crm-btn--secondary cp-ap-context-command-bar__item',
		},
		h( 'span', {
			class: `dashicons dashicons-${ icon }`,
			'aria-hidden': 'true',
		} ),
		h( 'span', { class: 'cp-ap-context-command-bar__label' }, label )
	);
}

/**
 * The editor's desk: the rail with its tabs and panels, and the canvas. The first panel is shown; a tab shows its
 * panel and hides the rest (the panel is `hidden` and loses `is-active`).
 *
 * @param {Object}   desk
 * @param {string}   desk.kind      The editor's word (`session`): `mk-<kind>-editor-shell` and the like.
 * @param {string}   desk.prefix    The ids' start (`mk-sg-rail`): `<prefix>-tab-<id>` and `<prefix>-panel-<id>`.
 * @param {string}   desk.label     The rail's aria-label.
 * @param {string}   desk.tabsLabel The tab list's aria-label.
 * @param {Object[]} desk.tabs      { id, label }.
 * @param {Object}   desk.panels    id => the panel's children.
 * @param {Element}  desk.canvas    What the canvas holds (previewFrame()).
 * @param {Element}  desk.main      The whole canvas element, for an editor whose canvas is not a preview (the blog's
 *                                  paper); it replaces the one made around `canvas`.
 * @param {Function} on             The screen's listener adder.
 * @return {HTMLElement} `div.cp-doc-editor-shell`.
 */
export function editorDesk( desk, on ) {
	const kind = desk.kind;
	const tabs = desk.tabs.map( ( tab, i ) =>
		h(
			'button',
			{
				type: 'button',
				class: [ 'cp-doc-editor-rail__tab', { 'is-active': 0 === i } ],
				role: 'tab',
				id: `${ desk.prefix }-tab-${ tab.id }`,
				'aria-selected': 0 === i ? 'true' : 'false',
				'aria-controls': `${ desk.prefix }-panel-${ tab.id }`,
				'data-rail': tab.id,
			},
			tab.label
		)
	);
	const panels = desk.tabs.map( ( tab, i ) =>
		h(
			'div',
			{
				class: [
					'cp-doc-editor-rail__panel',
					{ 'is-active': 0 === i },
				],
				id: `${ desk.prefix }-panel-${ tab.id }`,
				role: 'tabpanel',
				'aria-labelledby': `${ desk.prefix }-tab-${ tab.id }`,
				'data-panel': tab.id,
				hidden: 0 === i ? null : true,
			},
			desk.panels[ tab.id ]
		)
	);
	tabs.forEach( ( tab ) =>
		on( tab, 'click', () => {
			tabs.forEach( ( t ) => {
				const mine = t === tab;
				t.classList.toggle( 'is-active', mine );
				t.setAttribute( 'aria-selected', mine ? 'true' : 'false' );
			} );
			panels.forEach( ( p ) => {
				const mine =
					p.getAttribute( 'data-panel' ) === tab.dataset.rail;
				p.classList.toggle( 'is-active', mine );
				p.toggleAttribute( 'hidden', ! mine );
			} );
		} )
	);
	return h(
		'div',
		{ class: `cp-doc-editor-shell mk-${ kind }-editor-shell` },
		h(
			'aside',
			{
				class: `cp-doc-editor-rail mk-${ kind }-editor-rail`,
				'aria-label': desk.label,
			},
			h(
				'div',
				{
					class: 'cp-doc-editor-rail__tabs',
					role: 'tablist',
					'aria-label': desk.tabsLabel,
				},
				tabs
			),
			panels
		),
		desk.main ||
			h(
				'main',
				{ class: `cp-doc-editor-canvas mk-${ kind }-editor-canvas` },
				h(
					'div',
					{ class: 'cp-doc-editor-canvas__scroll' },
					h(
						'div',
						{ class: `mk-${ kind }-editor-sheet` },
						desk.canvas
					)
				)
			)
	);
}

/**
 * The canvas holder: the public page in an iframe, or a note when the item has no page to preview.
 *
 * @param {Object} spec { kind, url, title, none, extra (more classes) }.
 * @return {HTMLElement} `div.mk-<kind>-editor-canvas-frame`.
 */
export function previewFrame( spec ) {
	return h(
		'div',
		{
			class: [
				`mk-${ spec.kind }-editor-canvas-frame`,
				spec.extra || '',
			],
			'data-mk-preview-frame': '',
		},
		spec.url
			? h( 'iframe', { src: spec.url, title: spec.title } )
			: h(
					'p',
					{ class: 'cp-website-offering-preview-placeholder' },
					spec.none
				)
	);
}

/**
 * Reloads the preview frame with a fresh stamp after the unsaved values were stored for it, fading it out until the
 * new page has loaded (as the PHP editor does).
 *
 * @param {Element} holder The canvas holder (previewFrame()).
 * @param {number}  stamp  A new stamp (Date.now()).
 */
export function refreshPreview( holder, stamp ) {
	const frame = holder.querySelector( 'iframe' );
	const src = frame ? frame.getAttribute( 'src' ) || '' : '';
	if ( ! src ) {
		return;
	}
	const plain = src
		.replace( /([?&])mk_bp_ts=\d+&?/, ( m, p1 ) =>
			'?' === p1 ? '?' : ''
		)
		.replace( /[?&]$/, '' );
	const next =
		plain +
		( -1 === plain.indexOf( '?' ) ? '?' : '&' ) +
		'mk_bp_ts=' +
		stamp;
	frame.classList.add( 'mk-bp-fading' );
	const done = () => {
		frame.classList.remove( 'mk-bp-fading' );
		frame.removeEventListener( 'load', done );
	};
	frame.addEventListener( 'load', done );
	frame.setAttribute( 'src', next );
}

/**
 * Sends the title to the preview page by postMessage, as the PHP editor does while it is typed.
 *
 * @param {Element} holder The canvas holder.
 * @param {string}  field  The live field's name (`title`).
 * @param {string}  value  Its text.
 */
export function liveField( holder, field, value ) {
	const frame = holder.querySelector( 'iframe' );
	if ( frame && frame.contentWindow ) {
		try {
			frame.contentWindow.postMessage(
				{ type: 'mk-live', field, value },
				window.location.origin
			);
		} catch {}
	}
}
