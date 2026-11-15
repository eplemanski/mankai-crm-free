/**
 * The Files screens' line icons and solid folder (src/features/studio-storage/page-frame.php:
 * mankai_portal_storage_icon() and mankai_portal_storage_folder_icon()). The drawings are copied from there; an
 * unknown name draws nothing, as in PHP.
 */
import { svg } from '../../shell/dom.js';

const rect = ( x, y, width, height, rx ) => [
	'rect',
	{ x, y, width, height, rx },
];
const circle = ( cx, cy, r ) => [ 'circle', { cx, cy, r } ];
const path = ( d ) => [ 'path', { d } ];

const SHAPES = {
	photo: [
		rect( '3', '3', '18', '18', '2.5' ),
		circle( '8.5', '8.5', '1.5' ),
		path( 'm21 15-5-5L5 21' ),
	],
	video: [ rect( '2', '5', '14', '14', '2.5' ), path( 'm22 8-6 4 6 4z' ) ],
	document: [
		path( 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z' ),
		path( 'M14 2v6h6M16 13H8M16 17H8' ),
	],
	other: [
		path(
			'M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z'
		),
		path( 'M3.3 7 12 12l8.7-5M12 22V12' ),
	],
	disk: [
		path(
			'M22 12H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z'
		),
		path( 'M6 16h.01M10 16h.01' ),
	],
	clock: [ circle( '12', '12', '9' ), path( 'M12 7v5l3 2' ) ],
	folder: [
		path(
			'M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z'
		),
	],
	sparkle: [
		path( 'M11 3l1.8 4.9L18 9.5l-5.2 1.6L11 16l-1.8-4.9L4 9.5l5.2-1.6z' ),
		path( 'M18.5 14.5l.9 2.3 2.3.9-2.3.9-.9 2.3-.9-2.3-2.3-.9 2.3-.9z' ),
	],
	chevron: [ path( 'm9 18 6-6-6-6' ) ],
	refresh: [ path( 'M21 12a9 9 0 1 1-2.6-6.4M21 4v5h-5' ) ],
	help: [
		path( 'M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2.5-3 4.5M12 18h.01' ),
		circle( '12', '12', '9.5' ),
	],
	out: [ path( 'M7 17 17 7M8 7h9v9' ) ],
	search: [ circle( '11', '11', '7' ), path( 'm21 21-4.3-4.3' ) ],
	check: [ path( 'M20 6 9 17l-5-5' ) ],
	message: [
		path( 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z' ),
	],
	print: [
		path(
			'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2'
		),
		rect( '6', '14', '12', '8' ),
	],
	upload: [
		path(
			'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12'
		),
	],
	download: [
		path(
			'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3'
		),
	],
	list: [ path( 'M4 7h16M4 12h16M4 17h16' ) ],
	grid: [
		rect( '4', '4', '7', '7', '1.4' ),
		rect( '13', '4', '7', '7', '1.4' ),
		rect( '4', '13', '7', '7', '1.4' ),
		rect( '13', '13', '7', '7', '1.4' ),
	],
	trash: [
		path(
			'M3 6h18M8 6V4h8v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6'
		),
	],
	close: [ path( 'M18 6 6 18M6 6l12 12' ) ],
};

/**
 * A line icon (24 px grid, drawn in the text colour).
 *
 * @param {string} name An icon name (photo, video, document, other, disk, clock, folder, sparkle, chevron, refresh, help, out, search, check, message, print, upload, download, list, grid, trash, close).
 * @return {SVGElement|null} `svg.cp-files-icon`, or null for an unknown name.
 */
export function filesIcon( name ) {
	const shapes = SHAPES[ name ];
	if ( ! shapes ) {
		return null;
	}
	return svg(
		'svg',
		{
			class: 'cp-files-icon',
			viewBox: '0 0 24 24',
			width: '18',
			height: '18',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '1.9',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		shapes.map( ( [ tag, attrs ] ) => svg( tag, attrs ) )
	);
}

/**
 * A solid folder in its area's colour.
 *
 * @param {string} area gallery, print, message, upload, left or system.
 * @return {SVGElement} `svg.cp-files-folder`.
 */
export function filesFolder( area ) {
	return svg(
		'svg',
		{
			class: 'cp-files-folder cp-files-tone--' + area,
			viewBox: '0 0 24 24',
			width: '30',
			height: '30',
			fill: 'currentColor',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		svg( 'path', {
			d: 'M3.5 4h5.2c.5 0 1 .2 1.3.6L11.6 6.5h8.9c1.1 0 2 .9 2 2V18c0 1.1-.9 2-2 2h-17c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z',
		} )
	);
}
