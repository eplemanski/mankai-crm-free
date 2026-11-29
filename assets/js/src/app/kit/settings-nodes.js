/**
 * The Settings kit (KIT-CATALOG section 19): a Settings page drawn from the nodes PHP built it from
 * (src/shell/settings-nodes.php), each part the same markup and classes as its PHP twin in
 * src/shell/settings-kit.php. Every word, id, name, placeholder and value comes in the node; what is
 * decided here is only how a part is put together, as the PHP part puts it together.
 *
 *   settingsNodes( nodes, icons ) => Node[]   icons: { key: [ [ tag, attrs ], … ] } (the answer's icons)
 *
 * Not in boot: the Settings screen imports it, an add-on screen asks ctx.kit.load( 'settingsNodes' ).
 */
import { h, svg } from '../shell/dom.js';
import { serverNodes } from './pane-host.js';
import { partAttrs } from './part-attrs.js';

const SVG_TAGS = [
	'svg',
	'path',
	'circle',
	'rect',
	'ellipse',
	'line',
	'polyline',
	'polygon',
	'g',
];

const join = ( ...names ) => names.filter( Boolean ).join( ' ' );

/**
 * An icon as mankai_settings_icon() prints it.
 *
 * @param {Array[]} shapes [ [ tag, attrs ], … ].
 * @param {string}  cls    Class on the svg ('' for none).
 * @return {SVGElement} The icon.
 */
function icon( shapes, cls ) {
	return svg(
		'svg',
		{
			class: cls || null,
			viewBox: '0 0 24 24',
			width: '18',
			height: '18',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '2',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		( shapes || [] ).map( ( [ tag, attrs ] ) => svg( tag, attrs ) )
	);
}

/**
 * A card (mankai_settings_card_open() and _close()).
 *
 * @param {Object} node  The node.
 * @param {Object} icons Icon shapes by key.
 * @return {HTMLElement} The card.
 */
function card( node, icons ) {
	const titleId = node.id + '-title';
	return h(
		'section',
		{
			class: join( 'cps-card', node.class ),
			id: node.id,
			'aria-labelledby': titleId,
			hidden: node.hidden,
		},
		h(
			'header',
			{ class: 'cps-card__head' },
			h(
				'span',
				{ class: 'cps-card__icon cps-card__icon--' + node.tone },
				icon( icons[ node.icon ] )
			),
			h(
				'div',
				{ class: 'cps-card__heading' },
				h(
					'h2',
					{ class: 'cps-card__title', id: titleId },
					node.title
				),
				node.desc
					? h( 'p', { class: 'cps-card__desc' }, node.desc )
					: null
			),
			node.aside && node.aside.length
				? h(
						'div',
						{ class: 'cps-card__aside' },
						draw( node.aside, icons )
					)
				: null
		),
		h( 'div', { class: 'cps-card__body' }, draw( node.body, icons ) )
	);
}

/**
 * A row (mankai_settings_row_open() and _close()).
 *
 * @param {Object} node  The node.
 * @param {Object} icons Icon shapes by key.
 * @return {HTMLElement} The row.
 */
function row( node, icons ) {
	const tag = node.tag ? h( 'span', { class: 'cps-tag' }, node.tag ) : null;
	const label = node.label
		? h(
				node.for ? 'label' : 'span',
				{ class: 'cps-row__label', for: node.for || null },
				tag ? node.label + ' ' : node.label,
				tag
			)
		: null;
	return h(
		'div',
		{
			class: join(
				'cps-row',
				node.stack && 'cps-row--stack',
				node.class
			),
			id: node.id,
			hidden: node.hidden,
		},
		node.label || node.hint
			? h(
					'div',
					{ class: 'cps-row__text' },
					label,
					node.hint
						? h(
								'p',
								{
									class: 'cps-row__hint',
									id: node.for ? node.for + '-hint' : null,
								},
								node.hint
							)
						: null
				)
			: null,
		h( 'div', { class: 'cps-row__control' }, draw( node.control, icons ) )
	);
}

/**
 * An on/off switch (mankai_settings_switch()).
 *
 * @param {Object} node The node.
 * @return {HTMLElement} The switch.
 */
function toggle( node ) {
	const attrs = node.attrs || {};
	return h(
		'label',
		{
			class: join(
				'cps-switch',
				'danger' === node.tone && 'cps-switch--danger'
			),
		},
		null !== node.off && '' !== node.name
			? h( 'input', {
					type: 'hidden',
					name: node.name,
					value: node.off,
					form: attrs.form || null,
				} )
			: null,
		h(
			'input',
			Object.assign(
				{
					type: 'checkbox',
					class: 'cps-switch__input',
					role: 'switch',
					id: node.id,
					name: '' !== node.name ? node.name : null,
					value: node.value,
					checked: node.checked,
					'aria-label': node.label,
				},
				attrs
			)
		),
		h( 'span', { class: 'cps-switch__track', 'aria-hidden': 'true' } )
	);
}

/**
 * A field box (mankai_settings_input()).
 *
 * @param {Object} node The node.
 * @return {HTMLElement} The box.
 */
function field( node ) {
	const area = 'textarea' === node.type;
	const attrs = Object.assign(
		{
			class: 'cps-ctl__input',
			id: node.id,
			name: node.name || null,
			placeholder: node.placeholder,
		},
		node.attrs || {}
	);
	let input;
	if ( area ) {
		input = h(
			'textarea',
			Object.assign( attrs, { rows: String( node.rows ) } )
		);
		input.textContent = node.value;
	} else {
		input = h(
			'input',
			Object.assign( { type: node.type, value: node.value }, attrs )
		);
	}
	return h(
		'div',
		{
			class: join(
				'cps-ctl cps-ctl--' + node.size,
				area && 'cps-ctl--area',
				'number' === node.type && 'cps-ctl--num',
				node.mono && 'cps-ctl--mono',
				'/' === String( node.prefix ).slice( -1 ) && 'cps-ctl--path'
			),
		},
		node.prefix
			? h(
					'span',
					{ class: 'cps-ctl__prefix', 'aria-hidden': 'true' },
					node.prefix
				)
			: null,
		input,
		node.suffix
			? h(
					'span',
					{ class: 'cps-ctl__suffix', 'aria-hidden': 'true' },
					node.suffix
				)
			: null,
		node.button
			? h(
					'button',
					Object.assign(
						{ type: 'button', class: 'cps-ctl__btn' },
						node.button.attrs
					),
					node.button.label
				)
			: null
	);
}

/**
 * A dropdown (mankai_settings_select()).
 *
 * @param {Object} node The node.
 * @return {HTMLElement} The box.
 */
function dropdown( node ) {
	const size = [ 'short', 'full' ].includes( node.size )
		? node.size
		: 'medium';
	return h(
		'div',
		{ class: 'cps-ctl cps-ctl--select cps-ctl--' + size },
		h(
			'select',
			Object.assign(
				{
					class: 'cps-ctl__input',
					id: node.id,
					name: node.name || null,
				},
				node.attrs || {}
			),
			node.options.map( ( [ value, label ] ) =>
				h(
					'option',
					{
						value: String( value ),
						selected:
							String( node.value ) === String( value )
								? 'selected'
								: null,
					},
					label
				)
			)
		),
		svg(
			'svg',
			{
				class: 'cps-ctl__chevron',
				viewBox: '0 0 24 24',
				width: '16',
				height: '16',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			svg( 'path', { d: 'M6 9l6 6 6-6' } )
		)
	);
}

/**
 * A note inside a card (mankai_settings_notice()).
 *
 * @param {Object} node  The node.
 * @param {Object} icons Icon shapes by key.
 * @return {HTMLElement} The note.
 */
function note( node, icons ) {
	return h(
		'p',
		{
			class: 'cps-notice cps-notice--' + node.tone,
			id: node.id,
			role: 'status',
			hidden: node.hidden,
		},
		icon(
			icons[ 'info' === node.tone ? 'info' : 'alert' ],
			'cps-notice__icon'
		),
		h( 'span', { class: 'cps-notice__text' }, node.text )
	);
}

/**
 * A plain element a page prints itself.
 *
 * @param {Object} node  The node.
 * @param {Object} icons Icon shapes by key.
 * @return {Element} The element.
 */
function element( node, icons ) {
	if ( 'template' === node.tag ) {
		// A template's markup is its content, as the HTML parser puts it, not its children.
		const tpl = h( 'template', node.attrs );
		tpl.content.append( ...draw( node.kids || [], icons ) );
		return tpl;
	}
	const make = SVG_TAGS.includes( node.tag ) ? svg : h;
	const kids = draw( node.kids || [], icons );
	if (
		'form' === node.tag &&
		/admin-post\.php/i.test( node.attrs.action || '' )
	) {
		// The router adds it to every admin-post form a staff page prints (mankai_admin_portal_inject_form_referer()).
		kids.unshift(
			h( 'input', {
				type: 'hidden',
				name: '_cp_admin_portal_referer',
				value: '1',
			} )
		);
	}
	return make( node.tag, node.attrs, kids );
}

/**
 * "Pick one" as option cards (mankai_settings_options()).
 *
 * @param {Object} node The node: { columns, label, items: [ { title, desc, attrs } ] }.
 * @return {HTMLElement} The group.
 */
function choices( node ) {
	return h(
		'div',
		{
			class: 'cps-options cps-options--' + node.columns,
			role: 'radiogroup',
			'aria-label': node.label,
		},
		node.items.map( ( item ) =>
			h(
				'label',
				{ class: 'cps-option', for: item.attrs.id },
				h( 'input', item.attrs ),
				h(
					'span',
					{ class: 'cps-option__text' },
					h( 'span', { class: 'cps-option__title' }, item.title ),
					item.desc
						? h( 'span', { class: 'cps-option__desc' }, item.desc )
						: null
				)
			)
		)
	);
}

/**
 * A drawn line icon with a fixed path (the panel's close and Save marks).
 *
 * @param {string} d     The path.
 * @param {string} width The stroke width.
 * @param {Object} extra More attributes on the svg.
 * @return {SVGElement} The icon.
 */
function mark( d, width, extra ) {
	return svg(
		'svg',
		Object.assign(
			{
				viewBox: '0 0 24 24',
				width: '16',
				height: '16',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': width,
				'stroke-linecap': 'round',
			},
			extra,
			{ 'aria-hidden': 'true', focusable: 'false' }
		),
		svg( 'path', { d } )
	);
}

/**
 * A slide-in panel (mankai_settings_drawer_open() and _close()).
 *
 * @param {Object} node  The node: { id, title, class, lead, status, body, form }.
 * @param {Object} icons Icon shapes by key.
 * @return {HTMLElement} The panel.
 */
function drawer( node, icons ) {
	return h(
		'aside',
		{
			class: join( 'cps-drawer', node.class ),
			id: node.id,
			role: 'dialog',
			'aria-modal': 'true',
			'aria-labelledby': node.id + '-title',
			hidden: true,
		},
		h(
			'header',
			{ class: 'cps-drawer__head' },
			draw( node.lead, icons ),
			h(
				'div',
				{ class: 'cps-drawer__heading' },
				h(
					'h2',
					{ class: 'cps-drawer__title', id: node.id + '-title' },
					node.title
				),
				draw( node.status, icons )
			),
			h(
				'button',
				{
					type: 'button',
					class: 'cps-drawer__close',
					'data-cps-drawer-close': true,
					'aria-label': node.close,
				},
				mark( 'M18 6L6 18M6 6l12 12', '2.2' )
			)
		),
		h( 'div', { class: 'cps-drawer__body' }, draw( node.body, icons ) ),
		h(
			'footer',
			{ class: 'cps-drawer__foot' },
			h(
				'button',
				{
					type: 'submit',
					class: 'crm-btn crm-btn--success cps-drawer__save',
					form: node.form,
				},
				mark( 'M5 12.5l4.5 4.5L19 7.5', '2.4', {
					'stroke-linejoin': 'round',
				} ),
				node.save
			)
		)
	);
}

/**
 * A heading inside a panel (mankai_settings_drawer_section()).
 *
 * @param {Object} node The node: { text, hint }.
 * @return {HTMLElement} The heading.
 */
function drawerSection( node ) {
	return h(
		'div',
		{ class: 'cps-drawer__section' },
		h( 'h3', { class: 'cps-drawer__section-title' }, node.text ),
		node.hint
			? h( 'p', { class: 'cps-drawer__section-hint' }, node.hint )
			: null
	);
}

/**
 * A labelled field inside a panel (mankai_settings_drawer_field()).
 *
 * @param {Object} node  The node: { label, for, control, hint }.
 * @param {Object} icons Icon shapes by key.
 * @return {HTMLElement} The field.
 */
function drawerField( node, icons ) {
	return h(
		'div',
		{ class: 'cps-dfield' },
		node.for
			? h(
					'label',
					{ class: 'cps-dfield__label', for: node.for },
					node.label
				)
			: h( 'span', { class: 'cps-dfield__label' }, node.label ),
		draw( node.control, icons ),
		node.hint
			? h(
					'p',
					{
						class: 'cps-dfield__hint',
						id: node.for ? node.for + '-hint' : null,
					},
					node.hint
				)
			: null
	);
}

/**
 * An on/off switch inside a panel (mankai_settings_drawer_switch()).
 *
 * @param {Object} node The node: { id, label, hint, switch }.
 * @return {HTMLElement} The row.
 */
function drawerSwitch( node ) {
	return h(
		'div',
		{ class: 'cps-drow' },
		h(
			'div',
			{ class: 'cps-drow__text' },
			h(
				'label',
				{ class: 'cps-dfield__label', for: node.id },
				node.label
			),
			node.hint
				? h(
						'p',
						{ class: 'cps-dfield__hint', id: node.id + '-hint' },
						node.hint
					)
				: null
		),
		toggle( node.switch )
	);
}

/**
 * A colour picker (mankai_settings_color()): the swatch, its hex box and Reset. The value colours the swatch only when
 * it is a hex colour (`#` and 3 to 8 hex digits), and the node's attrs go through the one attribute filter
 * (kit/part-attrs.js partAttrs()).
 *
 * @param {Object} node The node: { id, name, value, default, label, attrs, hex, reset }.
 * @return {HTMLElement} The picker.
 */
function colorPicker( node ) {
	const hex = /^#[0-9a-fA-F]{3,8}$/.test( String( node.value ) );
	return h(
		'div',
		{
			class: 'cps-ctl cps-ctl--color cps-cp',
			style: hex ? '--cps-swatch:' + node.value + ';' : null,
		},
		h(
			'span',
			{ class: 'cps-cp__swatch' },
			h(
				'input',
				Object.assign(
					{
						type: 'color',
						id: node.id,
						name: node.name,
						value: node.value,
						'data-cps-color': true,
						'data-default': node.default,
						'aria-label': node.label,
					},
					partAttrs( node.attrs )
				)
			)
		),
		h( 'input', {
			type: 'text',
			class: 'cps-ctl__input cps-cp__hex',
			value: node.value,
			'data-cps-hex': true,
			spellcheck: 'false',
			placeholder: node.default,
			'aria-label': node.hex,
		} ),
		h(
			'button',
			{
				type: 'button',
				class: 'cps-ctl__btn',
				'data-cps-reset': node.default,
			},
			node.reset
		)
	);
}

/**
 * A server-made piece, kept as PHP printed it (kit/pane-host.js parses it; PHP refused any script in it).
 *
 * @param {Object} node The node: { html }.
 * @return {Node[]} Its nodes.
 */
function piece( node ) {
	return serverNodes( node.html, window.document );
}

const PARTS = {
	card,
	row,
	switch: toggle,
	input: field,
	select: dropdown,
	notice: note,
	options: choices,
	el: element,
	drawer,
	drawer_section: drawerSection,
	drawer_field: drawerField,
	drawer_switch: drawerSwitch,
	color: colorPicker,
	piece,
};

/**
 * Nodes as elements (a string is text).
 *
 * @param {Array}  nodes Nodes.
 * @param {Object} icons Icon shapes by key.
 * @return {Array<Node|string>} What to append.
 */
function draw( nodes, icons ) {
	return ( nodes || [] ).map( ( node ) => {
		if ( 'string' === typeof node ) {
			return node;
		}
		const part = PARTS[ node && node.kind ];
		return part ? part( node, icons ) : null;
	} );
}

/**
 * A Settings page's nodes, drawn.
 *
 * @param {Array}  nodes The page's nodes.
 * @param {Object} icons Icon shapes by key (the answer's `icons`).
 * @return {Array<Node|string>} What to append.
 */
export function settingsNodes( nodes, icons ) {
	return draw( nodes, icons || {} );
}
