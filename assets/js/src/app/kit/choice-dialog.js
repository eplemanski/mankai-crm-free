/**
 * The shared choice dialog's markup (KIT-CATALOG section 22; mankai_admin_portal_render_choice_dialog(),
 * src/shell/choice-dialog.php), hidden until something marked data-cp-choice-dialog-open="{id}" opens it: a
 * backdrop, the dialog with its close button, and one section per pane (head, body, footer), the first shown.
 *
 * Markup only, behaviour elsewhere: opening, closing, moving to `<body>` on open, switching panes and focus are
 * assets/js/choice-dialog.js, which the shell loads on every staff page, reused through its data-cp-choice-dialog-*
 * hooks (KIT-CATALOG.md, "Behaviour owners"). That script moves the dialog to <body> when it opens, so a screen that
 * draws one removes it when it stops.
 *
 * A pane holds cards (a card with an address is a link, one without is a button), then the nodes its screen draws
 * there (Record a payment's steps, the New gallery dialog's form), and may have the footer bar its screen draws; a
 * pinned pane (data-cp-choice-dialog-pinned) keeps its place when the dialog reopens.
 */
import { h, svg } from '../shell/dom.js';

const ICONS = {
	'chevron-left': '15 18 9 12 15 6',
	'chevron-right': '9 18 15 12 9 6',
	check: '5 12.5 9.5 17 19 7.5',
};

/**
 * One of the dialog's small icons (mankai_admin_portal_choice_dialog_icon()).
 *
 * @param {string} name chevron-left, chevron-right or check.
 * @return {SVGElement|null} The icon.
 */
export function choiceIcon( name ) {
	return ICONS[ name ]
		? svg(
				'svg',
				{
					class: 'cp-choice-dialog__icon',
					viewBox: '0 0 24 24',
					width: '16',
					height: '16',
					fill: 'none',
					stroke: 'currentColor',
					'stroke-width': '2.2',
					'stroke-linecap': 'round',
					'stroke-linejoin': 'round',
					'aria-hidden': 'true',
					focusable: 'false',
				},
				svg( 'polyline', { points: ICONS[ name ] } )
			)
		: null;
}

/**
 * One card: the illustration on its tone, then its title and line.
 *
 * @param {Object} card { title, text, img, tone, href, attrs, disabled, badge, cta }. A disabled card is greyed out and
 *                      does nothing (the Balance due dialog's reminder with nothing due; a `class` in attrs is added to
 *                      the card's own). A card with a `cta` ({ label, url }) is a
 *                      locked choice: a box, not a button, whose own link is the one thing to click, with its `badge`
 *                      above its title.
 * @return {HTMLElement} `a.cp-choice-dialog__card` (or a button without an address).
 */
function choiceCard( card ) {
	const plain = card.cta ? 'div' : 'button';
	const tag = card.href ? 'a' : plain;
	const { class: more, ...attrs } = card.attrs || {};
	return h(
		tag,
		{
			type: 'button' === tag ? 'button' : null,
			class: {
				'cp-choice-dialog__card': true,
				'cp-choice-dialog__card--off': card.disabled,
				[ more || '' ]: !! more,
			},
			href: card.href || null,
			disabled: card.disabled && 'button' === tag ? true : null,
			...attrs,
		},
		h(
			'span',
			{ class: 'cp-choice-dialog__card-cover', 'data-tone': card.tone },
			card.img
				? h( 'img', {
						class: 'cp-choice-dialog__card-img',
						src: card.img,
						alt: '',
						width: '260',
						height: '260',
						decoding: 'async',
					} )
				: null
		),
		h(
			'span',
			{ class: 'cp-choice-dialog__card-body' },
			card.badge
				? h( 'span', { class: 'cp-choice-dialog__badge' }, card.badge )
				: null,
			h( 'span', { class: 'cp-choice-dialog__card-title' }, card.title ),
			h( 'span', { class: 'cp-choice-dialog__card-text' }, card.text ),
			card.cta
				? h(
						'a',
						{
							class: 'crm-btn crm-btn--primary crm-btn--sm cp-choice-dialog__cta',
							href: card.cta.url,
						},
						card.cta.label
					)
				: null
		)
	);
}

/**
 * A pane's body: its cards, then the nodes the screen gave.
 *
 * @param {Object} pane The pane.
 * @return {HTMLElement|null} `div.cp-choice-dialog__body`, or null for none.
 */
function paneBody( pane ) {
	const cards = pane.cards || [];
	if ( ! cards.length && ! pane.body ) {
		return null;
	}
	return h(
		'div',
		{
			class: {
				'cp-choice-dialog__body': true,
				'cp-choice-dialog__body--bleed': pane.bleed,
			},
		},
		cards.length
			? h(
					'div',
					{ class: 'cp-choice-dialog__cards' },
					cards.map( choiceCard )
				)
			: null,
		pane.body || null
	);
}

/**
 * One pane.
 *
 * @param {Object}  pane  { name, title, lede, cards, pinned, bleed, body, footer } (lede, body, footer: text or
 *                        nodes; body follows the cards).
 * @param {boolean} first Whether it is the pane shown first.
 * @return {HTMLElement} `section.cp-choice-dialog__pane`.
 */
function paneOf( pane, first ) {
	return h(
		'section',
		{
			class: 'cp-choice-dialog__pane',
			'data-cp-choice-dialog-pane': pane.name,
			'data-cp-choice-dialog-pinned': pane.pinned ? true : null,
			hidden: ! first,
		},
		h(
			'div',
			{ class: 'cp-choice-dialog__head' },
			h( 'h2', { class: 'cp-choice-dialog__title' }, pane.title ),
			pane.lede
				? h( 'p', { class: 'cp-choice-dialog__lede' }, pane.lede )
				: null
		),
		paneBody( pane ),
		pane.footer
			? h(
					'div',
					{
						class: 'cp-choice-dialog__footer cp-shell-popup__footer',
					},
					pane.footer
				)
			: null
	);
}

/**
 * A choice dialog, hidden.
 *
 * @param {Object} spec { id, label, close (the Close button's label; closeLabel is the same), attrs ({ name: value }),
 *                      panes }.
 * @return {HTMLElement} `div.cp-choice-dialog`.
 */
export function choiceDialog( spec ) {
	const closer = { 'data-cp-choice-dialog-close': true };
	return h(
		'div',
		Object.assign(
			{ class: 'cp-choice-dialog', id: spec.id },
			spec.attrs || {},
			{ hidden: true }
		),
		h(
			'div',
			Object.assign( { class: 'cp-choice-dialog__backdrop' }, closer )
		),
		h(
			'div',
			{
				class: 'cp-choice-dialog__dialog',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-label': spec.label,
				tabindex: '-1',
			},
			h(
				'button',
				Object.assign(
					{
						type: 'button',
						class: 'cp-choice-dialog__close',
						'aria-label': spec.close || spec.closeLabel,
					},
					closer
				),
				h( 'span', {
					class: 'dashicons dashicons-no-alt',
					'aria-hidden': 'true',
				} )
			),
			spec.panes.map( ( pane, i ) => paneOf( pane, 0 === i ) )
		)
	);
}

/**
 * Whether an element is the screen's (CONTRACT.md section 4, "A dialog the screen opened"): inside its root, or inside
 * a choice dialog that choice-dialog.js moved to `<body>` when a control inside the root opened it (a control there
 * names the dialog's id in `data-cp-choice-dialog-open`). A card in such a dialog then works as it does on the PHP
 * page, where the page's own listeners are on the document.
 *
 * @param {Element} root The screen's root.
 * @param {Element} el   The element (a click's target, a trigger).
 * @return {boolean} True when it is the screen's.
 */
export function ownedByScreen( root, el ) {
	if ( ! root || ! el ) {
		return false;
	}
	if ( root.contains( el ) ) {
		return true;
	}
	const dialog = el.closest ? el.closest( '.cp-choice-dialog[id]' ) : null;
	if ( ! dialog || dialog.parentElement !== root.ownerDocument.body ) {
		return false;
	}
	return [ ...root.querySelectorAll( '[data-cp-choice-dialog-open]' ) ].some(
		( opener ) =>
			opener.getAttribute( 'data-cp-choice-dialog-open' ) === dialog.id
	);
}
