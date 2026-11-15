/**
 * The Overview's line icons: the same set, drawn the same way, as mankai_dashboard_overview_icon()
 * (src/features/dashboard/overview-page.php). tests/js/dashboard.test.mjs holds the two sets equal.
 */
import { svg } from '../../shell/dom.js';

/** Icon key => its shapes, [ tag, attributes ], in the order PHP prints them. */
export const SHAPES = {
	calendar: [
		[ 'rect', { x: '3', y: '4', width: '18', height: '18', rx: '2' } ],
		[ 'path', { d: 'M16 2v4M8 2v4M3 10h18' } ],
	],
	dollar: [
		[
			'path',
			{ d: 'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6' },
		],
	],
	userplus: [
		[ 'path', { d: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2' } ],
		[ 'circle', { cx: '9', cy: '7', r: '4' } ],
		[ 'path', { d: 'M19 8v6M22 11h-6' } ],
	],
	message: [
		[
			'path',
			{
				d: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
			},
		],
	],
	globe: [
		[ 'circle', { cx: '12', cy: '12', r: '10' } ],
		[
			'path',
			{
				d: 'M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z',
			},
		],
	],
	plus: [ [ 'path', { d: 'M12 5v14M5 12h14' } ] ],
	chevr: [ [ 'path', { d: 'm9 18 6-6-6-6' } ] ],
	pin: [
		[ 'path', { d: 'M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z' } ],
		[ 'circle', { cx: '12', cy: '10', r: '3' } ],
	],
	sun: [
		[ 'circle', { cx: '12', cy: '12', r: '4' } ],
		[
			'path',
			{
				d: 'M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41',
			},
		],
	],
	check: [ [ 'path', { d: 'M20 6 9 17l-5-5' } ] ],
	bang: [ [ 'path', { d: 'M12 7v6M12 17h.01' } ] ],
	receipt: [
		[
			'path',
			{
				d: 'M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z',
			},
		],
		[
			'path',
			{ d: 'M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 17.5v-11' },
		],
	],
	file: [
		[
			'path',
			{ d: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z' },
		],
		[ 'path', { d: 'M14 2v4a2 2 0 0 0 2 2h4M9 13h6M9 17h4' } ],
	],
	card: [
		[ 'rect', { x: '2', y: '5', width: '20', height: '14', rx: '2' } ],
		[ 'path', { d: 'M2 10h20' } ],
	],
	image: [
		[ 'rect', { x: '3', y: '3', width: '18', height: '18', rx: '2' } ],
		[ 'circle', { cx: '9', cy: '9', r: '2' } ],
		[ 'path', { d: 'm21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21' } ],
	],
	clipboard: [
		[ 'rect', { x: '8', y: '2', width: '8', height: '4', rx: '1' } ],
		[
			'path',
			{
				d: 'M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2',
			},
		],
	],
	pen: [
		[ 'path', { d: 'M12 20h9' } ],
		[ 'path', { d: 'M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z' } ],
	],
	zap: [ [ 'path', { d: 'M13 2 3 14h9l-1 8 10-12h-9l1-8z' } ] ],
	mail: [
		[ 'rect', { x: '2', y: '4', width: '20', height: '16', rx: '2' } ],
		[ 'path', { d: 'm22 7-10 6L2 7' } ],
	],
	bell: [
		[ 'path', { d: 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9' } ],
		[ 'path', { d: 'M10.3 21a1.94 1.94 0 0 0 3.4 0' } ],
	],
	download: [
		[ 'path', { d: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4' } ],
		[ 'path', { d: 'm7 10 5 5 5-5M12 15V3' } ],
	],
	pulse: [ [ 'path', { d: 'M22 12h-4l-3 9L9 3l-3 9H2' } ] ],
};

/**
 * An icon, or null for a key the set does not have (PHP prints nothing for one).
 *
 * @param {string} name   Icon key.
 * @param {number} stroke Stroke width (2 unless the PHP card asks for another).
 * @return {SVGElement|null} The icon.
 */
export function ovIcon( name, stroke = 2 ) {
	const shapes = Object.prototype.hasOwnProperty.call( SHAPES, name )
		? SHAPES[ name ]
		: null;
	if ( ! shapes ) {
		return null;
	}
	return svg(
		'svg',
		{
			viewBox: '0 0 24 24',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': String( stroke ),
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		shapes.map( ( [ tag, attrs ] ) => svg( tag, attrs ) )
	);
}
