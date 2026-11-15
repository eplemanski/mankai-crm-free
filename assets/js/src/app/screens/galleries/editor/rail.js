/**
 * The editor's left rail (edit-screen-sections.php: mankai_portal_gallery_editor_echo_rail()): the Published and
 * Public link switches, the featured image and its cover picker, the Images and Selections switch, the module cards
 * and the parked panes. The panes are parts of panes.js; the old page script moves them into the side panel.
 */
import { h } from '../../../shell/dom.js';
import { serverNodes } from '../../../kit/pane-host.js';
import { lineIcon } from './icons.js';
import { panes } from './panes.js';

/**
 * A switch: the checkbox and its track.
 *
 * @param {Object} input The checkbox's attributes.
 * @return {HTMLElement} `span.cp-g-switch`.
 */
function switchOf( input ) {
	return h(
		'span',
		{ class: 'cp-g-switch' },
		h( 'input', Object.assign( { type: 'checkbox' }, input ) ),
		h( 'span', { class: 'cp-g-switch__track' } )
	);
}

/**
 * The visibility card: the Published switch with its pill, the proofs-ready hint, the Public link switch and the link.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} rail The `rail` part.
 * @return {HTMLElement} `div.cp-g-vis-card`.
 */
function visibilityCard( ctx, rail ) {
	const pub = rail.publish;
	const link = h( 'input', {
		type: 'text',
		value: rail.public.url,
		readonly: true,
		id: 'cp-gs-public-url-input',
	} );
	return h(
		'div',
		{ class: 'cp-g-vis-card', id: 'cp-g-vis-card' },
		h(
			'div',
			{ class: 'cp-g-vis-card__inner' },
			h(
				'label',
				{ class: 'cp-g-toggle-row cp-g-vis-card__toggle' },
				h(
					'span',
					{
						class: [
							'cp-g-toggle-label cp-g-pub-pill',
							{
								'is-on': pub.on,
								'is-delivered': pub.delivered,
							},
						],
						id: 'cp-g-pub-pill',
					},
					pub.text
				),
				switchOf( {
					id: 'cp-gs-published-toggle',
					'data-cp-g-vis': 'published',
					checked: pub.on,
				} )
			),
			serverNodes( rail.proofs.html, ctx.root.ownerDocument ),
			h(
				'label',
				{ class: 'cp-g-toggle-row cp-g-vis-card__toggle' },
				h(
					'span',
					{ class: 'cp-g-toggle-label' },
					ctx.t( 'public_link' )
				),
				switchOf( {
					id: 'cp-gs-public-toggle',
					'data-cp-g-vis': 'public_link',
					checked: rail.public.on,
				} )
			),
			h(
				'div',
				{
					id: 'cp-gs-public-url-wrap',
					class: [
						'cp-g-public-url-wrap',
						{ 'is-hidden': ! rail.public.url },
					],
				},
				h(
					'div',
					{ class: 'cp-g-copy-wrap' },
					link,
					h(
						'button',
						{
							type: 'button',
							class: 'cp-g-copy-btn',
							id: 'cp-gs-copy-btn',
						},
						ctx.t( 'copy_link' )
					)
				)
			)
		)
	);
}

/**
 * The featured image box.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} rail The `rail` part.
 * @return {HTMLElement} `div.cp-g-featured`.
 */
function featured( ctx, rail ) {
	return h(
		'div',
		{ class: 'cp-g-featured', id: 'cp-g-featured' },
		h( 'div', { class: 'cp-g-featured__label' }, ctx.t( 'featured' ) ),
		h(
			'div',
			{
				id: 'cp-gs-cover-preview',
				class: [
					'cp-g-featured__box',
					{ 'has-image': !! rail.cover_url },
				],
				role: 'button',
				tabindex: '0',
				title: ctx.t( 'featured_title' ),
			},
			rail.cover_url
				? h( 'img', {
						class: 'cp-g-cover-preview__img',
						src: rail.cover_url,
						alt: '',
					} )
				: h(
						'p',
						{ class: 'cp-g-featured__empty' },
						ctx.t( 'featured_hint' )
					)
		)
	);
}

/**
 * The dialog the featured box opens (its grid is filled by the page's cover script).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} rail The `rail` part.
 * @return {HTMLElement} `div.cp-g-cover-picker`.
 */
function coverPicker( ctx, rail ) {
	const t = ctx.t;
	return h(
		'div',
		{
			id: 'cp-g-cover-picker',
			class: 'cp-shell-overlay cp-shell-overlay--page cp-g-cover-picker',
			hidden: true,
		},
		h(
			'div',
			{
				class: 'cp-shell-popup cp-shell-popup--dialog',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': 'cp-g-cover-picker-title',
			},
			h(
				'div',
				{ class: 'cp-shell-popup__header' },
				h(
					'h2',
					{
						class: 'cp-shell-popup__title',
						id: 'cp-g-cover-picker-title',
					},
					t( 'featured_title' )
				),
				h( 'p', { class: 'cp-shell-popup__lede' }, rail.cover_lede ),
				h(
					'button',
					{
						type: 'button',
						class: 'cp-shell-popup__close',
						'data-cp-g-cover-close': true,
						'aria-label': t( 'close' ),
					},
					'×'
				)
			),
			h(
				'div',
				{ class: 'cp-shell-popup__body' },
				h( 'ul', {
					class: 'cp-g-cover-picker__grid',
					id: 'cp-g-cover-picker-grid',
				} )
			),
			h(
				'div',
				{ class: 'cp-shell-popup__footer' },
				h(
					'button',
					{
						type: 'button',
						class: 'crm-btn crm-btn--secondary',
						'data-cp-g-cover-close': true,
					},
					t( 'cancel' )
				)
			)
		)
	);
}

/**
 * The Images / Selections switch with its counts.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} rail The `rail` part.
 * @return {HTMLElement} `nav.cp-g-rail-nav`.
 */
function railNav( ctx, rail ) {
	const item = ( view, id, icon, label, count, active ) =>
		h(
			'button',
			{
				type: 'button',
				class: [ 'cp-g-rail-item', { 'is-active': active } ],
				'data-view': view,
				id,
				'aria-pressed': active ? 'true' : 'false',
			},
			h(
				'span',
				{ class: 'cp-g-rail-item__icon', 'aria-hidden': 'true' },
				lineIcon( icon, 16, '1.8' )
			),
			h( 'span', { class: 'cp-g-rail-item__text' }, label ),
			h( 'span', { class: 'cp-g-rail-item__count' }, count )
		);
	return h(
		'nav',
		{
			class: 'cp-g-rail-nav',
			'aria-label': ctx.t( 'sections_label' ),
		},
		item(
			'images',
			'cp-g-rail-images',
			'images',
			ctx.t( 'images' ),
			rail.counts.images,
			true
		),
		item(
			'selections',
			'cp-g-rail-selections',
			'heart',
			ctx.t( 'selections' ),
			rail.counts.selections,
			false
		)
	);
}

/**
 * One line of a module card's preview.
 *
 * @param {Object} one { text, icon, dot, summary }.
 * @return {HTMLElement} `span.cp-g-mod-card__line`.
 */
function cardLine( one ) {
	let lead = null;
	if ( one.dot ) {
		lead = h( 'span', {
			class: 'cp-g-mod-card__dot',
			'aria-hidden': 'true',
		} );
	} else if ( one.icon ) {
		lead = h(
			'span',
			{ class: 'cp-g-mod-card__line-ico', 'aria-hidden': 'true' },
			lineIcon( one.icon, 14, '1.8' )
		);
	}
	return h(
		'span',
		{ class: 'cp-g-mod-card__line' },
		lead,
		h(
			'span',
			{
				class: 'cp-g-mod-card__line-text',
				'data-cp-gexp-summary': one.summary ? true : null,
			},
			one.text
		)
	);
}

/**
 * The module cards.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} rail The `rail` part.
 * @return {HTMLElement} `div.cp-g-mod-list`.
 */
function moduleCards( ctx, rail ) {
	return h(
		'div',
		{
			class: 'cp-g-mod-list',
			'aria-label': ctx.t( 'settings_label' ),
		},
		rail.cards.map( ( card ) =>
			h(
				'button',
				{
					type: 'button',
					class: 'cp-g-mod-card',
					'data-module': card.key,
					id: 'cp-g-mod-' + card.key,
				},
				h(
					'span',
					{ class: 'cp-g-mod-card__head' },
					h( 'span', { class: 'cp-g-mod-card__title' }, card.label ),
					h(
						'span',
						{
							class: 'cp-g-mod-card__chev',
							'aria-hidden': 'true',
						},
						'›'
					)
				),
				card.lines.length
					? h(
							'span',
							{ class: 'cp-g-mod-card__preview' },
							card.lines.map( cardLine )
						)
					: null
			)
		)
	);
}

/**
 * The rail.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} rail The `rail` part.
 * @return {HTMLElement} `aside.cp-g-sidebar`.
 */
export function editorRail( ctx, rail ) {
	return h(
		'aside',
		{
			class: 'cp-g-sidebar',
			'aria-label': ctx.t( 'rail_label' ),
		},
		h(
			'div',
			{ class: 'cp-g-rail-shell' },
			visibilityCard( ctx, rail ),
			featured( ctx, rail ),
			coverPicker( ctx, rail ),
			railNav( ctx, rail ),
			moduleCards( ctx, rail ),
			h(
				'div',
				{
					class: 'cp-g-module-editors',
					id: 'cp-g-module-editors',
					hidden: true,
				},
				panes( ctx, rail.panes )
			)
		)
	);
}
