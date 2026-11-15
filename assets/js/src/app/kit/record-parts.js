/**
 * The pieces of a record's pane (Invoices, Quotes) the browser draws from data instead of taking them as PHP's markup
 * (docs/implementation/browser-app/screens/invoice-quote-panes.md): the bar's Download link and Actions menu
 * (`record-menu`), its Edit and next-step buttons (`record-buttons`), the quote's needs-attention banner
 * (`record-alert`) and the "no longer available" notice (`record-missing`). Each is drawn into the placeholder PHP left
 * in the markup (kit/pane-host.js fill()); the data is the words, addresses, ids and nonces the PHP page prints
 * (src/app/workspace-parts.php), so nothing here decides or formats anything. The sheet under them stays PHP's.
 *
 * A screen spreads `RECORD_PARTS` into its own drawer map (`parts: { ...RECORD_PARTS, ...OWN_PARTS }`). Attributes go
 * through kit/part-attrs.js, the client's words through kit/text-lines.js.
 */
import { h, svg } from '../shell/dom.js';
import { button } from './button.js';
import { actionsMenu } from './actions-menu.js';
import { partAttrs, partUrl } from './part-attrs.js';
import { textLines } from './text-lines.js';
import { framePart } from './view-frame.js';

/**
 * Download (`a.cp-ws-invd-download`): the PDF link with its arrow.
 *
 * @param {Object} download { url, label }.
 * @return {HTMLElement} The link.
 */
function downloadLink( download ) {
	return h(
		'a',
		{
			href: partUrl( download.url ),
			class: 'crm-btn crm-btn--secondary crm-btn--sm cp-ws-invd-download',
		},
		svg(
			'svg',
			{
				viewBox: '0 0 24 24',
				width: '14',
				height: '14',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2.2',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			svg( 'path', { d: 'M12 4v11' } ),
			svg( 'polyline', { points: '7 10 12 15 17 10' } ),
			svg( 'path', { d: 'M5 20h14' } )
		),
		h( 'span', null, download.label )
	);
}

/**
 * The bar's Download link and Actions menu, as the siblings PHP prints in the bar.
 *
 * @param {Object} data { download, menu }.
 * @return {DocumentFragment} The two controls.
 */
function recordMenu( data ) {
	const frag = document.createDocumentFragment();
	if ( data.download ) {
		frag.append( downloadLink( data.download ) );
	}
	frag.append( actionsMenu( data.menu ) );
	return frag;
}

/**
 * One bar button: a link when it has an address, else a button carrying its action's attributes.
 *
 * @param {Object} spec  { label, variant, attrs }.
 * @param {string} extra The button's own class.
 * @return {HTMLElement} The control.
 */
function barButton( spec, extra ) {
	const { href, ...attrs } = partAttrs( spec.attrs );
	return button( {
		variant: spec.variant,
		small: true,
		extra,
		label: spec.label,
		href,
		attrs: href ? null : attrs,
	} );
}

/**
 * The bar's Edit and next-step buttons.
 *
 * @param {Object} data { edit, next }.
 * @return {DocumentFragment} The buttons.
 */
function recordButtons( data ) {
	const frag = document.createDocumentFragment();
	if ( data.edit ) {
		frag.append( barButton( data.edit, 'cp-ws-edit-btn' ) );
	}
	if ( data.next ) {
		frag.append( barButton( data.next, 'cp-ws-quote-next' ) );
	}
	return frag;
}

/**
 * The quote's needs-attention banner.
 *
 * @param {Object} data { tone, title, quote, hint }.
 * @return {HTMLElement} `div.cp-ws-qtv__alert`.
 */
function recordAlert( data ) {
	return h(
		'div',
		{
			class: 'cp-ws-qtv__alert cp-ws-qtv__alert--' + data.tone,
			role: 'status',
		},
		h( 'p', { class: 'cp-ws-qtv__alert-title' }, data.title ),
		'' !== data.quote
			? h(
					'p',
					{ class: 'cp-ws-qtv__alert-quote' },
					...textLines( data.quote )
				)
			: null,
		'' !== data.hint
			? h( 'p', { class: 'cp-ws-qtv__alert-hint' }, data.hint )
			: null
	);
}

/**
 * The notice for a record that is gone.
 *
 * @param {Object} data { entity, text }.
 * @return {HTMLElement} The paragraph.
 */
function recordMissing( data ) {
	return h(
		'p',
		{
			class:
				'quote' === data.entity
					? 'cp-ws-qtv__missing'
					: 'cp-ws-invd__missing',
		},
		data.text
	);
}

/** Kind -> ( data ) => node. */
export const RECORD_PARTS = {
	'record-menu': recordMenu,
	'record-buttons': recordButtons,
	'record-alert': recordAlert,
	'record-missing': recordMissing,
	'record-frame': framePart,
};
