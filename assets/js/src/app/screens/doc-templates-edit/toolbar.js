/**
 * The formatting toolbar the hosted body editor reads (renderer.php, mankai_portal_admin_render_template_editor()):
 * a paragraph format select and the buttons it runs by their data-cmd. The hosted editor (cp-doc-tiptap-editor.js)
 * finds them under the root and keeps their pressed state; the app only draws them.
 */
import { h, svg } from '../../shell/dom.js';

/** The shared look of every icon. */
const ICON = {
	viewBox: '0 0 24 24',
	fill: 'none',
	stroke: 'currentColor',
	'stroke-linecap': 'round',
	'stroke-linejoin': 'round',
	'aria-hidden': 'true',
};

/**
 * Each button: its command, the word it carries, its stroke width and the icon's parts.
 */
const BUTTONS = [
	{
		cmd: 'bold',
		word: 'bold',
		width: '2.4',
		paths: [
			'M7 5h6a3.5 3.5 0 0 1 0 7H7z',
			'M7 12h7a3.5 3.5 0 0 1 0 7H7z',
		],
	},
	{
		cmd: 'italic',
		word: 'italic',
		width: '2',
		paths: [ 'M10 4h8', 'M6 20h8', 'm14 4-4 16' ],
	},
	null,
	{
		cmd: 'bulletList',
		word: 'bullet_list',
		width: '2',
		paths: [ 'M9 6h11', 'M9 12h11', 'M9 18h11' ],
		dots: [ 6, 12, 18 ],
	},
	{
		cmd: 'orderedList',
		word: 'numbered_list',
		width: '2',
		paths: [
			'M10 6h11',
			'M10 12h11',
			'M10 18h11',
			'M4 5v4',
			'M4 7h2',
			'M4 15h2.2a1.2 1.2 0 0 1 0 2.4H4',
			'M6.2 17.4H4',
		],
	},
	null,
	{
		cmd: 'link',
		word: 'link',
		width: '2',
		paths: [
			'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71',
			'M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
		],
	},
	{
		cmd: 'unlink',
		word: 'unlink',
		width: '2',
		paths: [
			'M18.84 12.25 20.5 10.6a5 5 0 0 0-7.07-7.07l-1.72 1.71',
			'M5.17 11.75 3.5 13.4a5 5 0 0 0 7.07 7.07l1.71-1.71',
			'M8 12h8',
			'm2 2 20 20',
		],
	},
	null,
	{
		cmd: 'clear',
		word: 'clear',
		width: '2',
		paths: [ 'M4 7h16', 'M10 7V4h4v3', 'm6 7 1.2 12h9.6L18 7', 'M9 11h6' ],
	},
];

/**
 * One separator between groups of buttons.
 *
 * @return {HTMLElement} `span.cp-doc-tiptap-sep`.
 */
const separator = () =>
	h( 'span', { class: 'cp-doc-tiptap-sep', 'aria-hidden': 'true' } );

/**
 * One button.
 *
 * @param {Object}   spec One of BUTTONS.
 * @param {Function} t    Words.
 * @return {HTMLElement} `button.cp-doc-tiptap-btn`.
 */
function toolButton( spec, t ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'cp-doc-tiptap-btn',
			'data-cmd': spec.cmd,
			'aria-pressed': 'false',
			title: t( spec.word ),
			'aria-label': t( spec.word ),
		},
		svg(
			'svg',
			Object.assign( { 'stroke-width': spec.width }, ICON ),
			spec.paths.map( ( d ) => svg( 'path', { d } ) ),
			( spec.dots || [] ).map( ( cy ) =>
				svg( 'circle', {
					cx: '4.5',
					cy: String( cy ),
					r: '1',
					fill: 'currentColor',
					stroke: 'none',
				} )
			)
		)
	);
}

/**
 * The toolbar.
 *
 * @param {Function} t       Words.
 * @param {Object}   options { formatId (the select's id), more (elements after the last button: the blog's media buttons) }.
 * @return {HTMLElement} `div.cp-doc-tiptap-toolbar[data-cp-tiptap-toolbar]`.
 */
export function toolbar( t, options ) {
	const more = ( options && options.more ) || [];
	return h(
		'div',
		{
			class: 'cp-doc-tiptap-toolbar',
			'data-cp-tiptap-toolbar': '',
			role: 'toolbar',
			'aria-label': t( 'formatting' ),
		},
		h(
			'select',
			{
				id: ( options && options.formatId ) || 'cp-doc-tiptap-format',
				class: 'cp-doc-tiptap-format',
				'data-cp-tiptap-format': '',
				'aria-label': t( 'paragraph_fmt' ),
			},
			h( 'option', { value: 'p' }, t( 'paragraph' ) ),
			h( 'option', { value: 'h2' }, t( 'heading_2' ) ),
			h( 'option', { value: 'h3' }, t( 'heading_3' ) )
		),
		separator(),
		BUTTONS.map( ( spec ) =>
			spec ? toolButton( spec, t ) : separator()
		),
		more
	);
}
