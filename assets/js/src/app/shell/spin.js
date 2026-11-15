/**
 * The CRM's one loading mark, drawn by the browser: the twin of mankai_portal_spin_html() (src/shell/mankai-loader.php).
 * The Mankai flower, sharp and still at first, then each petal flows into its own arc of a three-colour ring while
 * the leaves draw in toward the stem, then the ring goes round with its arcs stretching and pulling back. Its rules
 * are assets/css/shell/mankai-loader-boot.css (class cp-mankai-spin); this file only makes the element.
 *
 * The picture is an <img> with its own data: address, not an inline <svg>: an image's animation starts when the
 * image loads, and every element showing the same address shares one clock, so each mark gets an address of its own
 * (a comment with a counter) and starts at its own flower. A small mark holds the flower for less time before it
 * flows (the person has already waited when it appears); the two numbers it swaps are the start of the flow and of
 * the ring in the picture (assets/build/make-spin-art.mjs writes it and spin-art.js).
 */
import { SPIN_ART } from './spin-art.js';

const SIZES = [ 'lg', 'sm', 'ring' ];
const SMALL_SWAP = [
	[ "begin='1.1s'", "begin='0.35s'" ],
	[ "begin='1.85s'", "begin='1.1s'" ],
];
let counter = 0;

/**
 * An SVG's text as an image address.
 *
 * @param {string} svg The SVG.
 * @return {string} A data: address.
 */
function toUri( svg ) {
	return (
		'data:image/svg+xml,' +
		svg
			.replace( /%/g, '%25' )
			.replace( /#/g, '%23' )
			.replace( /</g, '%3C' )
			.replace( />/g, '%3E' )
	);
}

/**
 * The picture's address for a mark: the flower that flows into the ring, a fresh clock each time. 'still' is the
 * flower alone (nothing in it ever starts: for a person who asks for reduced motion).
 *
 * @param {string} size 'lg', 'sm' or 'still'.
 * @return {string} A data: address.
 */
export function spinUri( size ) {
	let svg = SPIN_ART;
	if ( 'sm' === size ) {
		SMALL_SWAP.forEach( ( [ from, to ] ) => {
			svg = svg.split( from ).join( to );
		} );
	} else if ( 'still' === size ) {
		SMALL_SWAP.forEach( ( [ from ] ) => {
			svg = svg.split( from ).join( "begin='indefinite'" );
		} );
	}
	counter += 1;
	return toUri( svg.replace( '</svg>', '<!--' + counter + '--></svg>' ) );
}

/**
 * Whether the person asked for reduced motion.
 *
 * @param {Window} win The window.
 * @return {boolean} True for reduced motion.
 */
function reduced( win ) {
	return !! (
		win.matchMedia &&
		win.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
	);
}

/**
 * The loading mark.
 *
 * @param {string}   size  'lg' (a whole page), 'sm' (a screen taking a moment to switch) or 'ring' (only the ring,
 *                         for small places: give it the size of the place it stands in).
 * @param {string}   label "Loading…" for screen readers (a shell word); '' when a box around it already says it.
 * @param {Document} doc   The document the mark is for.
 * @return {HTMLElement} `span.cp-mankai-spin.cp-mankai-spin--<size>`, with role=status when a label is given.
 */
export function spin( size = 'lg', label = '', doc = document ) {
	const kind = SIZES.includes( size ) ? size : 'lg';
	const mark = doc.createElement( 'span' );
	mark.className = 'cp-mankai-spin cp-mankai-spin--' + kind;
	if ( label ) {
		mark.setAttribute( 'role', 'status' );
		mark.setAttribute( 'aria-label', label );
	}
	if ( 'ring' === kind ) {
		return mark;
	}
	const turn = doc.createElement( 'span' );
	turn.className = 'cp-mankai-spin__turn';
	const art = doc.createElement( 'img' );
	art.className = 'cp-mankai-spin__art';
	art.alt = '';
	art.src = spinUri( reduced( doc.defaultView || window ) ? 'still' : kind );
	turn.append( art );
	mark.append( turn );
	return mark;
}
