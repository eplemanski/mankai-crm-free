/**
 * The editors' frame (the invoice and the quote editor): the tabbed pane on the left, the preview of the sheet on
 * the right, and their tabs, as the PHP pages print them (src/features/invoices/editor.php
 * mankai_portal_invoice_editor_render(), src/features/quotes/editor.php mankai_quote_editor_render()) and as their
 * scripts move between them (assets/js/invoice-editor.js, quote-editor.js: selectTab(), onTabKey()). The Preview
 * tab shows only on a narrow window, where the preview has no room beside the pane.
 */
import { h } from '../../shell/dom.js';
import { sheetDocument } from '../../kit/pane-host.js';

/**
 * The tab row.
 *
 * @param {Array<string[]>} tabs  [ key, label ] in order; the last is the preview.
 * @param {string}          label The row's aria-label.
 * @return {HTMLElement} The tab list.
 */
function tabRow( tabs, label ) {
	return h(
		'div',
		{ class: 'cp-doc-editor__tabs', role: 'tablist', 'aria-label': label },
		tabs.map( ( [ key, text ], n ) => {
			const on = 0 === n;
			const isPreview = 'preview' === key;
			return h(
				'button',
				{
					type: 'button',
					role: 'tab',
					class: {
						'cp-doc-editor__tab': true,
						'is-active': on,
						'cp-doc-editor__tab--preview': isPreview,
					},
					id: 'cp-doc-editor-tab-' + key,
					'data-tab': key,
					'aria-controls': isPreview
						? 'cp-doc-editor-preview'
						: 'cp-doc-editor-panel-' + key,
					'aria-selected': on ? 'true' : 'false',
					tabindex: on ? '0' : '-1',
				},
				text
			);
		} )
	);
}

/**
 * One tab panel.
 *
 * @param {string}  key    Tab key.
 * @param {boolean} active Whether it shows first.
 * @param {...*}    kids   Its fields.
 * @return {HTMLElement} The panel.
 */
export function panel( key, active, ...kids ) {
	return h(
		'div',
		{
			class: { 'cp-doc-editor__panel': true, 'is-active': active },
			id: 'cp-doc-editor-panel-' + key,
			'data-panel': key,
			role: 'tabpanel',
			'aria-labelledby': 'cp-doc-editor-tab-' + key,
			hidden: ! active,
		},
		...kids
	);
}

/**
 * The preview: its bar and the sheet in its frame.
 *
 * @param {Object} spec { label (the section's and the frame's), title, html (the first sheet) }.
 * @return {Object} { section, state, stage, paper, frame }.
 */
function preview( spec ) {
	const state = h( 'span', {
		class: 'cp-doc-editor__preview-state',
		id: 'cp-doc-editor-preview-state',
		'aria-live': 'polite',
	} );
	const frame = h( 'iframe', {
		class: 'cp-doc-editor__frame',
		id: 'cp-doc-editor-frame',
		title: spec.label,
		sandbox: 'allow-same-origin',
	} );
	sheetDocument( frame, spec.html, true );
	const paper = h(
		'div',
		{ class: 'cp-doc-editor__paper', id: 'cp-doc-editor-paper' },
		frame
	);
	const stage = h(
		'div',
		{ class: 'cp-doc-editor__stage', id: 'cp-doc-editor-stage' },
		paper
	);
	const section = h(
		'section',
		{
			class: 'cp-doc-editor__preview',
			id: 'cp-doc-editor-preview',
			'aria-label': spec.label,
		},
		h(
			'div',
			{ class: 'cp-doc-editor__preview-bar' },
			h( 'span', { class: 'cp-doc-editor__preview-title' }, spec.title ),
			state
		),
		stage
	);
	return { section, state, stage, paper, frame };
}

/**
 * The editor: the form with its tabs, the locked note, the alert and the fields, then the preview.
 *
 * @param {Object}    spec
 * @param {boolean}   spec.locked     Its charges are locked (the fields are disabled).
 * @param {string}    spec.heading    The screen-reader heading.
 * @param {string}    spec.formLabel  The form's (and the fieldset legend's) label.
 * @param {string}    spec.idName     The hidden id field's name.
 * @param {string}    spec.idValue    Its value.
 * @param {Array}     spec.tabs       [ key, label ] in order.
 * @param {string}    spec.tabsLabel  The tab row's label.
 * @param {Element}   spec.lockedNote The locked note, or null.
 * @param {Element[]} spec.panels     The panels.
 * @param {Object}    spec.preview    { label, title, html }.
 * @return {Object} { root, form, idInput, alert, tabs, preview }.
 */
export function editorFrame( spec ) {
	const idInput = h( 'input', {
		type: 'hidden',
		name: spec.idName,
		id: 'cp-doc-editor-id',
		value: spec.idValue,
	} );
	const tabs = tabRow( spec.tabs, spec.tabsLabel );
	const alert = h( 'div', {
		class: 'cp-doc-editor__alert',
		id: 'cp-doc-editor-alert',
		role: 'alert',
		hidden: true,
	} );
	const form = h(
		'form',
		{
			class: 'cp-doc-editor__rail',
			id: 'cp-doc-editor-form',
			novalidate: true,
			autocomplete: 'off',
			'aria-label': spec.formLabel,
		},
		idInput,
		tabs,
		spec.lockedNote,
		alert,
		h(
			'fieldset',
			{ class: 'cp-doc-editor__fields', disabled: spec.locked },
			h( 'legend', { class: 'screen-reader-text' }, spec.formLabel ),
			spec.panels
		)
	);
	const parts = preview( spec.preview );
	const root = h(
		'div',
		{
			class: { 'cp-doc-editor': true, 'is-locked': spec.locked },
			id: 'cp-doc-editor',
		},
		h( 'h1', { class: 'screen-reader-text' }, spec.heading ),
		form,
		parts.section
	);
	return { root, form, idInput, alert, tabs, preview: parts };
}

/**
 * The tabs' behaviour: a click shows its panel; arrows, Home and End move along the shown tabs. The Preview tab
 * shows the sheet in place of the pane; back on a wide window the pane returns.
 *
 * @param {Object}   ctx       The screen's context.
 * @param {Object}   parts     editorFrame()'s answer.
 * @param {Function} onPreview Called when the Preview tab is chosen (the sheet is measured again).
 * @return {Object} { select( key, focus ) }.
 */
export function bindTabs( ctx, parts, onPreview ) {
	const root = parts.root;
	const tabs = [ ...parts.tabs.querySelectorAll( '[data-tab]' ) ];
	const wide = window.matchMedia( '(min-width: 901px)' );
	let lastPanel = 'items';

	function select( key, focus ) {
		const isPreview = 'preview' === key;
		root.classList.toggle( 'is-preview', isPreview );
		tabs.forEach( ( tab ) => {
			const on = tab.getAttribute( 'data-tab' ) === key;
			tab.classList.toggle( 'is-active', on );
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			if ( on && focus ) {
				tab.focus();
			}
		} );
		if ( isPreview ) {
			onPreview();
			return;
		}
		lastPanel = key;
		root.querySelectorAll( '.cp-doc-editor__panel' ).forEach( ( el ) => {
			const on = el.getAttribute( 'data-panel' ) === key;
			el.hidden = ! on;
			el.classList.toggle( 'is-active', on );
		} );
	}

	function onKey( event ) {
		const shown = tabs.filter( ( tab ) => null !== tab.offsetParent );
		const index = shown.indexOf( event.target );
		const moves = {
			ArrowRight: index + 1,
			ArrowLeft: index - 1,
			Home: 0,
			End: shown.length - 1,
		};
		if ( index < 0 || ! ( event.key in moves ) ) {
			return;
		}
		event.preventDefault();
		const next =
			shown[ ( moves[ event.key ] + shown.length ) % shown.length ];
		select( next.getAttribute( 'data-tab' ), true );
	}

	tabs.forEach( ( tab ) =>
		tab.addEventListener( 'click', () =>
			select( tab.getAttribute( 'data-tab' ), false )
		)
	);
	parts.tabs.addEventListener( 'keydown', onKey );
	ctx.on( wide, 'change', () => {
		if ( wide.matches && root.classList.contains( 'is-preview' ) ) {
			select( lastPanel, false );
		}
		onPreview();
	} );
	return { select };
}
