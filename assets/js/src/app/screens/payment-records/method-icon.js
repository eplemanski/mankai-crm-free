/**
 * The payment method's glyph in the Method column, the same fixed drawing PHP prints
 * (mankai_portal_admin_finance_pr_payment_method_icon_html(), src/features/payment-records/renderer.php),
 * by the method's normalized slug, which PHP sends; an unknown method gets the "other" drawing.
 */
import { h, svg } from '../../shell/dom.js';

const STRIPE_S =
	'M13.976 9.15c-2.172-.806-3.356-1.426-3.356-2.409 0-.831.683-1.305 1.901-1.305 2.227 0 4.515.858 6.09 1.631l.89-5.494C18.252.975 15.697 0 12.165 0 9.667 0 7.589.654 6.104 1.872 4.56 3.147 3.757 4.992 3.757 7.218c0 4.039 2.467 5.76 6.476 7.219 2.585.92 3.445 1.574 3.445 2.583 0 .98-.84 1.545-2.354 1.545-1.875 0-4.965-.921-6.99-2.109l-.9 5.555C5.175 22.99 8.385 24 11.714 24c2.641 0 4.843-.624 6.328-1.813 1.664-1.305 2.525-3.236 2.525-5.732 0-4.128-2.524-5.851-6.594-7.305z';

const PAYPAL = [
	[
		'#253B80',
		'M217.168 23.507C203.234 7.625 178.046.816 145.823.816h-93.52A13.39 13.39 0 0 0 39.076 12.11L.136 259.077c-.774 4.87 2.997 9.28 7.933 9.28h57.736l14.5-91.971l-.45 2.88c1.033-6.501 6.593-11.296 13.177-11.296h27.436c53.898 0 96.101-21.892 108.429-85.221c.366-1.873.683-3.696.957-5.477q-2.334-1.236 0 0c3.671-23.407-.025-39.34-12.686-53.765',
	],
	[
		'#253B80',
		'M102.397 68.84a11.7 11.7 0 0 1 5.053-1.14h73.318c8.682 0 16.78.565 24.18 1.756a102 102 0 0 1 6.177 1.182a90 90 0 0 1 8.59 2.347c3.638 1.215 7.026 2.63 10.14 4.287c3.67-23.416-.026-39.34-12.687-53.765C203.226 7.625 178.046.816 145.823.816H52.295C45.71.816 40.108 5.61 39.076 12.11L.136 259.068c-.774 4.878 2.997 9.282 7.925 9.282h57.744L95.888 77.58a11.72 11.72 0 0 1 6.509-8.74',
	],
	[
		'#179BD7',
		'M228.897 82.749c-12.328 63.32-54.53 85.221-108.429 85.221H93.024c-6.584 0-12.145 4.795-13.168 11.296L61.817 293.621c-.674 4.262 2.622 8.124 6.934 8.124h48.67a11.71 11.71 0 0 0 11.563-9.88l.474-2.48l9.173-58.136l.591-3.213a11.71 11.71 0 0 1 11.562-9.88h7.284c47.147 0 84.064-19.154 94.852-74.55c4.503-23.15 2.173-42.478-9.739-56.054c-3.613-4.112-8.1-7.508-13.327-10.28c-.283 1.79-.59 3.604-.957 5.477',
	],
	[
		'#222D65',
		'M216.952 72.128a90 90 0 0 0-5.818-1.49a110 110 0 0 0-6.177-1.174c-7.408-1.199-15.5-1.765-24.19-1.765h-73.309a11.6 11.6 0 0 0-5.053 1.149a11.68 11.68 0 0 0-6.51 8.74l-15.582 98.798l-.45 2.88c1.025-6.501 6.585-11.296 13.17-11.296h27.444c53.898 0 96.1-21.892 108.428-85.221c.367-1.873.675-3.688.958-5.477q-4.682-2.47-10.14-4.279a83 83 0 0 0-2.77-.865',
	],
];

/**
 * A shape list: [ tag, attributes ] each.
 *
 * @type {Object<string, Array[]>}
 */
const SHAPES = {
	card: [
		[ 'rect', { width: '24', height: '24', rx: '6', fill: '#1e293b' } ],
		[
			'rect',
			{
				x: '4.5',
				y: '7',
				width: '15',
				height: '10',
				rx: '1.75',
				fill: '#fff',
			},
		],
		[
			'rect',
			{
				x: '4.5',
				y: '9.25',
				width: '15',
				height: '2.25',
				fill: '#334155',
			},
		],
		[
			'rect',
			{
				x: '6.25',
				y: '13.5',
				width: '4.5',
				height: '1.5',
				rx: '0.4',
				fill: '#94a3b8',
			},
		],
	],
	bank_transfer: [
		[ 'rect', { width: '24', height: '24', rx: '6', fill: '#334155' } ],
		[
			'path',
			{
				fill: '#fff',
				d: 'M12 5.5L19 9v1.5H5V9l7-3.5zm-5 6h1.75v4.25H7V11.5zm3.25 0H12v4.25h-1.75V11.5zm3.25 0h1.75v4.25H13.5V11.5zm3.25 0H18.5v4.25H16.75V11.5zM5.5 17.25h13V19h-13v-1.75z',
			},
		],
	],
	cash: [
		[ 'rect', { width: '24', height: '24', rx: '6', fill: '#15803d' } ],
		[
			'rect',
			{
				x: '4.75',
				y: '7.5',
				width: '14.5',
				height: '9',
				rx: '1.5',
				fill: '#fff',
			},
		],
		[
			'circle',
			{
				cx: '12',
				cy: '12',
				r: '2.35',
				fill: 'none',
				stroke: '#15803d',
				'stroke-width': '1.5',
			},
		],
		[ 'circle', { cx: '7.35', cy: '12', r: '0.9', fill: '#86efac' } ],
		[ 'circle', { cx: '16.65', cy: '12', r: '0.9', fill: '#86efac' } ],
	],
	check: [
		[ 'rect', { width: '24', height: '24', rx: '6', fill: '#475569' } ],
		[
			'rect',
			{
				x: '4.75',
				y: '7',
				width: '14.5',
				height: '10',
				rx: '1.25',
				fill: '#fff',
			},
		],
		[
			'path',
			{
				fill: 'none',
				stroke: '#475569',
				'stroke-width': '1.25',
				'stroke-linecap': 'round',
				d: 'M7 10h6.5M7 12.5h10M7 15h4',
			},
		],
		[
			'path',
			{
				fill: 'none',
				stroke: '#16a34a',
				'stroke-width': '1.6',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
				d: 'M14.2 14.1l1.35 1.35 2.55-2.7',
			},
		],
	],
	manual: [
		[ 'rect', { width: '24', height: '24', rx: '6', fill: '#64748b' } ],
		[
			'path',
			{
				fill: '#fff',
				d: 'M14.85 6.35a1.6 1.6 0 0 1 2.26 2.26l-.7.7-2.26-2.26.7-.7zm-1.41 1.41l2.26 2.26-5.66 5.66H7.78v-2.26l5.66-5.66z',
			},
		],
	],
	gift_card: [
		[ 'rect', { width: '24', height: '24', rx: '6', fill: '#be185d' } ],
		[
			'path',
			{
				fill: '#fff',
				d: 'M7 10.25h10c.7 0 1.25.55 1.25 1.25v6c0 .7-.55 1.25-1.25 1.25H7c-.7 0-1.25-.55-1.25-1.25v-6c0-.7.55-1.25 1.25-1.25zm4.25 0v8.5h1.5v-8.5h-1.5zM5.75 12.5h12.5v1.5H5.75v-1.5zm6.25-2.25c-1.15-1.7-2.85-1.85-2.85-.75 0 .7.7 1.15 1.45 1.6.35.2.85.45 1.4.7.55-.25 1.05-.5 1.4-.7.75-.45 1.45-.9 1.45-1.6 0-1.1-1.7-.95-2.85.75z',
			},
		],
	],
	other: [
		[ 'rect', { width: '24', height: '24', rx: '6', fill: '#94a3b8' } ],
		[ 'circle', { cx: '8', cy: '12', r: '1.35', fill: '#fff' } ],
		[ 'circle', { cx: '12', cy: '12', r: '1.35', fill: '#fff' } ],
		[ 'circle', { cx: '16', cy: '12', r: '1.35', fill: '#fff' } ],
	],
};

/**
 * A brand mark: a rounded tile with the mark drawn in a nested picture, as PHP prints Stripe's and PayPal's.
 *
 * @param {string} tile  The tile's colour.
 * @param {Object} box   The nested picture's place and view box.
 * @param {Array}  marks [ colour, path ] each.
 * @return {SVGElement[]} The tile and the mark.
 */
function brand( tile, box, marks ) {
	return [
		svg( 'rect', { width: '24', height: '24', rx: '6', fill: tile } ),
		svg(
			'svg',
			Object.assign( { 'aria-hidden': 'true' }, box ),
			marks.map( ( [ fill, d ] ) => svg( 'path', { fill, d } ) )
		),
	];
}

/**
 * The drawing's contents for a method.
 *
 * @param {string} method The normalized slug.
 * @return {SVGElement[]} The contents.
 */
function contents( method ) {
	if ( 'stripe' === method ) {
		return brand(
			'#635BFF',
			{ x: '5', y: '5', width: '14', height: '14', viewBox: '0 0 24 24' },
			[ [ '#fff', STRIPE_S ] ]
		);
	}
	if ( 'paypal' === method ) {
		return brand(
			'#F0F4F8',
			{
				x: '5',
				y: '3.25',
				width: '14',
				height: '17.5',
				viewBox: '0 0 256 302',
			},
			PAYPAL
		);
	}
	return ( SHAPES[ method ] || SHAPES.other ).map( ( [ tag, attrs ] ) =>
		svg( tag, attrs )
	);
}

/**
 * The method's icon.
 *
 * @param {string} method The normalized slug ('' for none: nothing is drawn).
 * @return {HTMLElement|null} `span.cp-pr-method-icon`.
 */
export function methodIcon( method ) {
	if ( ! method ) {
		return null;
	}
	return h(
		'span',
		{ class: 'cp-pr-method-icon cp-pr-method-icon--' + method },
		svg(
			'svg',
			{
				class: 'cp-pr-method-icon__svg',
				viewBox: '0 0 24 24',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			contents( method )
		)
	);
}
