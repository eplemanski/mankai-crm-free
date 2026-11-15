/**
 * The gallery editor's line icons: the drawings src/features/galleries/edit-screen-sections.php and
 * edit-screen-panes.php print (fixed markup there, so fixed drawings here). Each is an `svg` with the attributes the
 * PHP page gives it.
 */
import { svg } from '../../../shell/dom.js';

const PATHS = {
	images: [
		[ 'rect', { x: '3', y: '3', width: '18', height: '18', rx: '2' } ],
		[ 'circle', { cx: '8.5', cy: '8.5', r: '1.5' } ],
		[ 'polyline', { points: '21 15 16 10 5 21' } ],
	],
	heart: [
		[
			'path',
			{
				d: 'M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z',
			},
		],
	],
	doc: [
		[
			'path',
			{ d: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z' },
		],
		[ 'path', { d: 'M14 2v6h6' } ],
	],
	cal: [
		[ 'rect', { x: '3', y: '4', width: '18', height: '18', rx: '2' } ],
		[ 'path', { d: 'M16 2v4M8 2v4M3 10h18' } ],
	],
	clock: [
		[ 'circle', { cx: '12', cy: '12', r: '9' } ],
		[ 'path', { d: 'M12 7v5l3 2' } ],
	],
	lock: [
		[ 'rect', { x: '5', y: '11', width: '14', height: '10', rx: '2' } ],
		[ 'path', { d: 'M8 11V8a4 4 0 0 1 8 0v3' } ],
	],
	mode: [
		[ 'rect', { x: '3', y: '3', width: '18', height: '18', rx: '2' } ],
		[ 'circle', { cx: '8.5', cy: '8.5', r: '1.5' } ],
		[ 'path', { d: 'm21 15-5-5L5 21' } ],
	],
	mark: [
		[ 'path', { d: 'M12 3v18' } ],
		[ 'path', { d: 'M5 8h14M5 16h14' } ],
	],
	info: [
		[ 'circle', { cx: '12', cy: '12', r: '10' } ],
		[ 'line', { x1: '12', y1: '16', x2: '12', y2: '11' } ],
		[ 'line', { x1: '12', y1: '7.5', x2: '12.01', y2: '7.5' } ],
	],
	star: [
		[
			'polygon',
			{
				points: '12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2',
			},
		],
	],
	eye: [
		[ 'path', { d: 'M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z' } ],
		[ 'circle', { cx: '12', cy: '12', r: '3' } ],
	],
	trash: [
		[ 'polyline', { points: '3 6 5 6 21 6' } ],
		[
			'path',
			{
				d: 'M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2',
			},
		],
	],
	back: [ [ 'path', { d: 'M15 18l-6-6 6-6' } ] ],
	mail: [
		[ 'rect', { x: '3', y: '5', width: '18', height: '14', rx: '2' } ],
		[ 'path', { d: 'm3 7 9 6 9-6' } ],
	],
	phone: [
		[
			'path',
			{
				d: 'M6.5 3.5h3l1.5 3.5-2 1.5a12 12 0 0 0 6 6l1.5-2 3.5 1.5v3A2 2 0 0 1 18 19 15 15 0 0 1 5 6a2 2 0 0 1 1.5-2.5z',
			},
		],
	],
	pin: [
		[ 'path', { d: 'M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z' } ],
		[ 'circle', { cx: '12', cy: '10', r: '2.4' } ],
	],
	form: [
		[
			'path',
			{
				d: 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2',
			},
		],
		[ 'rect', { x: '9', y: '3', width: '6', height: '4', rx: '1' } ],
		[ 'path', { d: 'M9 12h6M9 16h4' } ],
	],
	contract: [
		[
			'path',
			{ d: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z' },
		],
		[ 'path', { d: 'M14 2v6h6' } ],
		[ 'path', { d: 'M8 13h8M8 17h5' } ],
	],
	card: [
		[ 'rect', { x: '2', y: '5', width: '20', height: '14', rx: '2' } ],
		[ 'path', { d: 'M2 10h20' } ],
	],
};

/**
 * A line icon.
 *
 * @param {string} name   A key of the drawings above.
 * @param {number} size   Width and height.
 * @param {string} stroke The stroke width.
 * @param {Object} extra  More attributes (`aria-hidden`).
 * @return {SVGElement} The `svg`.
 */
export function lineIcon( name, size, stroke, extra = {} ) {
	return svg(
		'svg',
		Object.assign(
			{
				viewBox: '0 0 24 24',
				width: String( size ),
				height: String( size ),
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': stroke,
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
			},
			extra
		),
		( PATHS[ name ] || [] ).map( ( [ tag, attrs ] ) => svg( tag, attrs ) )
	);
}
