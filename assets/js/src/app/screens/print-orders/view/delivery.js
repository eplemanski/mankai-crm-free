/**
 * The print order view's delivery box (mankai_workspace_porders_render_delivery_box(), src/features/print-orders/
 * view-parts.php): how the order reaches the client, the address, and the tracking line.
 *
 *   <div class="cp-po-identity-ship"><p class="cp-po-identity-ship__method">…</p>[<p …__addr>…</p>]
 *     [<p class="cp-po-identity-ship__track"><a href target="_blank" rel="noopener">Track shipment</a>
 *       [<span …__sep aria-hidden="true">·</span><span>note</span>]</p>]</div>
 *
 * The address and the tracking address are text; a tracking address becomes a link only when it is an http(s) one.
 */
import { h } from '../../../shell/dom.js';
import { partUrl } from '../../../kit/part-attrs.js';

/**
 * Whether an address is an http(s) one.
 *
 * @param {string} url The address.
 * @return {boolean} True when it may be a link.
 */
function webAddress( url ) {
	try {
		return [ 'http:', 'https:' ].includes( new URL( url ).protocol );
	} catch {
		return false;
	}
}

/**
 * The separator and the note after the tracking text, or nothing.
 *
 * @param {string} note The tracking note.
 * @return {Array} Elements.
 */
function trackNote( note ) {
	return '' === note
		? []
		: [
				h(
					'span',
					{
						class: 'cp-po-identity-ship__sep',
						'aria-hidden': 'true',
					},
					'·'
				),
				h( 'span', null, note ),
			];
}

/**
 * The tracking line, or null.
 *
 * @param {Object}   track { kind, url, note }.
 * @param {Function} t     The screen's words.
 * @return {HTMLElement|null} The paragraph.
 */
function trackLine( track, t ) {
	const cls = { class: 'cp-po-identity-ship__track' };
	if ( 'link' === track.kind && webAddress( track.url ) ) {
		return h(
			'p',
			cls,
			h(
				'a',
				{
					href: partUrl( track.url ),
					target: '_blank',
					rel: 'noopener',
				},
				t( 'track_link' )
			),
			...trackNote( track.note )
		);
	}
	if ( 'link' === track.kind || 'text' === track.kind ) {
		return h( 'p', cls, track.url, ...trackNote( track.note ) );
	}
	return 'note' === track.kind ? h( 'p', cls, track.note ) : null;
}

/**
 * Draws the box.
 *
 * @param {Object}   data { method, address, track }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The box.
 */
export function deliveryBox( data, t ) {
	return h(
		'div',
		{ class: 'cp-po-identity-ship' },
		h( 'p', { class: 'cp-po-identity-ship__method' }, data.method ),
		'' !== data.address
			? h( 'p', { class: 'cp-po-identity-ship__addr' }, data.address )
			: null,
		trackLine( data.track, t )
	);
}
