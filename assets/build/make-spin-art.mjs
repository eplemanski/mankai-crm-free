/* eslint-disable no-console -- command-line tool */
/**
 * Draws the artwork of the CRM's one loading mark from the flower itself (assets/img/mankai-loader.svg):
 *
 *   assets/img/mankai-spin.svg        the flower, still for a moment, then each petal flows into its own arc of a
 *                                     three-colour ring while the two leaves draw in toward the stem, then the ring
 *                                     alone, its arcs stretching and pulling back.
 *   assets/img/mankai-spin-still.svg  the flower alone, drawn as the first file's first frame: what a person who asks
 *                                     for reduced motion sees (the page picks it with a media query: an image's own
 *                                     media queries do not follow a browser's reduced-motion setting everywhere).
 *   assets/img/mankai-spin-ring.svg   the ring alone, for small spinners; -ring-still.svg the same at rest.
 *   assets/js/src/app/shell/spin-art.js   the first file as a string, for the browser-drawn app (shell/spin.js).
 *
 * Usage: node assets/build/make-spin-art.mjs [--check]     (--check: exit 1 when a file is not what this draws)
 *
 * The flow is SVG's own <animate attributeName="d"> between the petal's outline and an arc's outline with the same
 * number of curve segments, so every engine interpolates it. The turning of the ring is not here: it is a CSS
 * transform on the element that shows the picture (assets/css/shell/mankai-loader-boot.css), so it keeps going
 * when the page's scripts hold the main thread.
 *
 * The picture is shown through <img>, because an inline <svg>'s animations do not start until the page has
 * finished loading in any engine, which is exactly when the loader has gone. Times are written in two places,
 * the flow start (HOLD) and the ring start (RING_AT); a small mark holds for less (SMALL_HOLD / SMALL_RING_AT):
 * PHP and JS swap the two numbers (see src/shell/mankai-loader.php and spin.js).
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(
	path.dirname( fileURLToPath( import.meta.url ) ),
	'../..'
);
const SOURCE = path.join( ROOT, 'assets/img/mankai-loader.svg' );
const OUT_SVG = path.join( ROOT, 'assets/img/mankai-spin.svg' );
const OUT_STILL = path.join( ROOT, 'assets/img/mankai-spin-still.svg' );
const OUT_RING_STILL = path.join(
	ROOT,
	'assets/img/mankai-spin-ring-still.svg'
);
const OUT_RING = path.join( ROOT, 'assets/img/mankai-spin-ring.svg' );
const OUT_JS = path.join( ROOT, 'assets/js/src/app/shell/spin-art.js' );

const CX = 1024;
const CY = 1024;
const R = 567; // The ring's centre line.
const W = 189; // Its thickness, and the length of an arc at rest along the centre line.
const CIRC = 2 * Math.PI * R;
const VIEW = '268 268 1512 1512';
const STEM = [ 1024, 1087 ]; // The leaves draw in toward this point.
const HOLD = '1.1s';
const FLOW = 0.75;
const RING_AT = '1.85s';
const TURN = '1.4s';
const ARCS = { top: 270, right: 30, left: 150 }; // Centre angles in degrees, clockwise from the right.
const FLOW_EASE = '.6 0 .25 1';
const LEAF_EASE = '.6 0 .8 .4';

const num = ( n ) => String( Math.round( n * 10 ) / 10 );

/**
 * A path's data as segments: every segment a cubic Bezier.
 *
 * @param {string} d Path data made of M, C, L and z.
 * @return {{start: number[], segs: Object[]}} The outline.
 */
function parse( d ) {
	const t = d.replace( /z/i, '' ).trim().split( /\s+/ );
	let i = 0;
	let cur = null;
	let start = null;
	const segs = [];
	while ( i < t.length ) {
		const c = t[ i++ ];
		if ( 'M' === c ) {
			cur = [ +t[ i++ ], +t[ i++ ] ];
			start = cur;
		} else if ( 'C' === c ) {
			const seg = {
				from: cur,
				c1: [ +t[ i++ ], +t[ i++ ] ],
				c2: [ +t[ i++ ], +t[ i++ ] ],
				p: [ +t[ i++ ], +t[ i++ ] ],
			};
			segs.push( seg );
			cur = seg.p;
		} else if ( 'L' === c ) {
			// A straight line as the cubic that draws it, so every segment can be interpolated with an arc's.
			const p = [ +t[ i++ ], +t[ i++ ] ];
			const seg = {
				from: cur,
				c1: [
					cur[ 0 ] + ( p[ 0 ] - cur[ 0 ] ) / 3,
					cur[ 1 ] + ( p[ 1 ] - cur[ 1 ] ) / 3,
				],
				c2: [
					cur[ 0 ] + ( 2 * ( p[ 0 ] - cur[ 0 ] ) ) / 3,
					cur[ 1 ] + ( 2 * ( p[ 1 ] - cur[ 1 ] ) ) / 3,
				],
				p,
			};
			segs.push( seg );
			cur = p;
		} else {
			throw new Error( 'Unsupported path command ' + c );
		}
	}
	return { start, segs };
}

/**
 * A circle's arc as n cubic segments.
 *
 * @param {number[]} centre The circle's centre.
 * @param {number}   r      Radius.
 * @param {number}   a0     Start angle (radians).
 * @param {number}   a1     End angle.
 * @param {number}   n      Segment count.
 * @return {Object[]} Segments.
 */
function arc( centre, r, a0, a1, n ) {
	const out = [];
	const da = ( a1 - a0 ) / n;
	const k = ( 4 / 3 ) * Math.tan( da / 4 );
	for ( let i = 0; i < n; i++ ) {
		const s = a0 + i * da;
		const e = s + da;
		const p0 = [
			centre[ 0 ] + r * Math.cos( s ),
			centre[ 1 ] + r * Math.sin( s ),
		];
		const p1 = [
			centre[ 0 ] + r * Math.cos( e ),
			centre[ 1 ] + r * Math.sin( e ),
		];
		out.push( {
			from: p0,
			c1: [
				p0[ 0 ] - k * r * Math.sin( s ),
				p0[ 1 ] + k * r * Math.cos( s ),
			],
			c2: [
				p1[ 0 ] + k * r * Math.sin( e ),
				p1[ 1 ] - k * r * Math.cos( e ),
			],
			p: p1,
		} );
	}
	return out;
}

/**
 * The outline of one arc at rest (a round-ended band along the ring), with n segments.
 *
 * @param {number} mid Centre angle (radians).
 * @param {number} n   Segment count.
 * @return {Object[]} A closed loop of segments.
 */
function band( mid, n ) {
	const half = W / R / 2;
	const a0 = mid - half;
	const a1 = mid + half;
	const caps = n >= 13 ? 2 : 1;
	const rest = n - 2 * caps;
	const outerN = Math.ceil( rest / 2 );
	const at = ( a ) => [ CX + R * Math.cos( a ), CY + R * Math.sin( a ) ];
	return [
		...arc( [ CX, CY ], R + W / 2, a0, a1, outerN ),
		...arc( at( a1 ), W / 2, a1, a1 + Math.PI, caps ),
		...arc( [ CX, CY ], R - W / 2, a1, a0, rest - outerN ),
		...arc( at( a0 ), W / 2, a0 + Math.PI, a0 + 2 * Math.PI, caps ),
	];
}

/**
 * Path data for a loop of segments.
 *
 * @param {Object[]} segs Segments.
 * @param {Function} fmt  Number format (default one decimal).
 * @return {string} Path data.
 */
function toD( segs, fmt = num ) {
	const pair = ( p ) => fmt( p[ 0 ] ) + ' ' + fmt( p[ 1 ] );
	const first = segs[ 0 ].from;
	return (
		'M ' +
		pair( first ) +
		' ' +
		segs
			.map( ( s ) => 'C ' + [ s.c1, s.c2, s.p ].map( pair ).join( ' ' ) )
			.join( ' ' ) +
		' z'
	);
}

/**
 * The flower's five shapes from the source file, in paint order.
 *
 * @return {{name: string, fill: string, d: string}[]} The shapes.
 */
function flowerShapes() {
	const svg = fs.readFileSync( SOURCE, 'utf8' );
	return [
		...svg.matchAll(
			/<path class="([^"]+)" fill="([^"]+)" d="([^"]+)"\/>/g
		),
	].map( ( m ) => ( {
		name: m[ 1 ]
			.split( '__' )
			.pop()
			.replace( 'petal--', '' )
			.replace( 'leaf--', 'leaf-' ),
		fill: m[ 2 ],
		d: m[ 3 ],
	} ) );
}

/**
 * Where a shape goes: a petal to its own arc, a leaf to the stem.
 *
 * @param {{name: string, d: string}} shape A flower shape.
 * @return {{to: string, ease: string}} The target outline and the easing.
 */
function target( shape ) {
	const { segs, start } = parse( shape.d );
	if ( shape.name.startsWith( 'leaf-' ) ) {
		const pt = ( p ) => ' ' + num( p[ 0 ] ) + ' ' + num( p[ 1 ] );
		const same = ' C' + pt( STEM ).repeat( 3 );
		return {
			to: 'M' + pt( STEM ) + same.repeat( segs.length ) + ' z',
			ease: LEAF_EASE,
		};
	}
	let loop = band( ( ARCS[ shape.name ] * Math.PI ) / 180, segs.length );
	// The loop starts nearest the petal's own start point, so the outline does not twist on its way.
	let best = 0;
	let nearest = Infinity;
	loop.forEach( ( s, i ) => {
		const dist =
			( s.from[ 0 ] - start[ 0 ] ) ** 2 +
			( s.from[ 1 ] - start[ 1 ] ) ** 2;
		if ( dist < nearest ) {
			nearest = dist;
			best = i;
		}
	} );
	loop = [ ...loop.slice( best ), ...loop.slice( 0, best ) ];
	return { to: toD( loop ), ease: FLOW_EASE };
}

/**
 * One shape that changes, with its animation.
 *
 * @param {Object} shape A flower shape.
 * @return {string} The element.
 */
function movingShape( shape ) {
	const { to, ease } = target( shape );
	const d = toD( parse( shape.d ).segs );
	const dur = 'leaf' === shape.name.slice( 0, 4 ) ? '.5s' : FLOW + 's';
	return (
		"<path fill='" +
		shape.fill +
		"' d='" +
		d +
		"'>" +
		"<animate attributeName='d' begin='" +
		HOLD +
		"' dur='" +
		dur +
		"' fill='freeze' calcMode='spline' keyTimes='0;1' keySplines='" +
		ease +
		"' values='" +
		d +
		';' +
		to +
		"'/>" +
		"<set attributeName='display' to='none' begin='" +
		RING_AT +
		"' fill='freeze'/></path>"
	);
}

/**
 * The ring's three arcs, which stretch from one arc length to five and back while the picture's own
 * element turns. Each is a circle drawn as one dash with round ends, centred on its angle.
 *
 * @param {string}  begin  When the stretching starts.
 * @param {boolean} moving False for the arcs at rest.
 * @return {string} The elements.
 */
function ringArcs( begin, moving = true ) {
	const fills = {
		top: 'rgb(197,111,59)',
		right: 'rgb(111,112,70)',
		left: 'rgb(244,174,61)',
	};
	const dash = ( len ) => num( len ) + ' ' + num( CIRC - len );
	const times =
		"calcMode='spline' keyTimes='0;.5;1' keySplines='.42 0 .58 1;.42 0 .58 1'";
	const timing =
		"begin='" +
		begin +
		"' dur='" +
		TURN +
		"' repeatCount='indefinite' " +
		times;
	const stretch = ( attr, values ) =>
		"<animate attributeName='" +
		attr +
		"' " +
		timing +
		" values='" +
		values.join( ';' ) +
		"'/>";
	return Object.keys( ARCS )
		.map( ( key ) => {
			const at = 'rotate(' + ARCS[ key ] + ' ' + CX + ' ' + CY + ')';
			const circle =
				"<circle cx='" +
				CX +
				"' cy='" +
				CY +
				"' r='" +
				R +
				"' fill='none' stroke='" +
				fills[ key ] +
				"' stroke-width='" +
				W +
				"'" +
				" stroke-linecap='round' transform='" +
				at +
				"' stroke-dasharray='" +
				dash( W ) +
				"' stroke-dashoffset='" +
				num( W / 2 ) +
				"'>";
			const motion = moving
				? stretch( 'stroke-dasharray', [
						dash( W ),
						dash( W * 5 ),
						dash( W ),
					] ) +
					stretch( 'stroke-dashoffset', [
						num( W / 2 ),
						num( ( W * 5 ) / 2 ),
						num( W / 2 ),
					] )
				: '';
			return circle + motion + '</circle>';
		} )
		.join( '' );
}

/**
 * The flower that flows into the ring.
 *
 * @param {{fill: string, d: string}[]} shapes The five shapes.
 * @return {string} The SVG file.
 */
function spinSvg( shapes ) {
	return (
		"<svg xmlns='http://www.w3.org/2000/svg' viewBox='" +
		VIEW +
		"'>" +
		shapes.map( movingShape ).join( '' ) +
		"<g opacity='0'><set attributeName='opacity' to='1' begin='" +
		RING_AT +
		"' fill='freeze'/>" +
		ringArcs( RING_AT ) +
		'</g></svg>\n'
	);
}

/**
 * The flower alone.
 *
 * @param {{fill: string, d: string}[]} shapes The five shapes.
 * @return {string} The SVG file.
 */
function stillSvg( shapes ) {
	const paths = shapes
		.map( ( s ) => "<path fill='" + s.fill + "' d='" + s.d + "'/>" )
		.join( '' );
	return (
		"<svg xmlns='http://www.w3.org/2000/svg' viewBox='" +
		VIEW +
		"'>" +
		paths +
		'</svg>\n'
	);
}

/**
 * The ring alone.
 *
 * @return {string} The SVG file.
 */
function ringSvg() {
	return (
		"<svg xmlns='http://www.w3.org/2000/svg' viewBox='" +
		VIEW +
		"'>" +
		ringArcs( '0s' ) +
		'</svg>\n'
	);
}

/**
 * The animated file as a module for the browser-drawn app.
 *
 * @param {string} svg The animated file's text.
 * @return {string} The module's source.
 */
function artModule( svg ) {
	return (
		'/**\n * GENERATED by assets/build/make-spin-art.mjs from assets/img/mankai-spin.svg: do not edit by hand.\n' +
		' * The flower that flows into the ring (see shell/spin.js).\n */\n' +
		'export const SPIN_ART =\n\t' +
		JSON.stringify( svg.trim() ) +
		';\n'
	);
}

const shapes = flowerShapes();
const svg = spinSvg( shapes );
const still = stillSvg( shapes );
const files = [
	[ OUT_SVG, svg ],
	[ OUT_STILL, still ],
	[ OUT_RING, ringSvg() ],
	[ OUT_RING_STILL, ringSvg( true ) ],
	[ OUT_JS, artModule( svg ) ],
];
const stale = files.filter(
	( [ file, text ] ) =>
		! fs.existsSync( file ) || fs.readFileSync( file, 'utf8' ) !== text
);
if ( process.argv.includes( '--check' ) ) {
	stale.forEach( ( [ file ] ) =>
		console.log( 'out of date: ' + path.relative( ROOT, file ) )
	);
	process.exit( stale.length ? 1 : 0 );
}
files.forEach( ( [ file, text ] ) => fs.writeFileSync( file, text ) );
console.log(
	'drew ' +
		files.map( ( [ file ] ) => path.relative( ROOT, file ) ).join( ', ' )
);
