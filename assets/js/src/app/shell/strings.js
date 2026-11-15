/**
 * The words on screen. Every one comes from PHP (each a __() call there), as the shell's own
 * words in window.mankaiApp.strings and as each screen's words, the answer of its resource's
 * strings operation. Nothing here is English.
 *
 * Placeholders are filled two ways, so a screen can reuse a sentence PHP already translates:
 * - an object fills {name} tokens: t( 'saved_as', { name } );
 * - an array fills printf tokens in order or by number: %s, %d, %1$s, %2$d.
 *
 * A number shown with words arrives from PHP as text, through _n(). tn() is only for a count the
 * browser makes itself (rows selected): the string's forms come as an array, and the form is chosen
 * by the locale's Plural-Forms expression (setPluralForms(), read by plural.js, never evaluated).
 */

import { pluralRule } from './plural.js';

const table = Object.create( null );

/**
 * Chooses the plural form for a count: index into a string's forms. Until PHP sends the locale's
 * rule, the English one.
 *
 * @param {number} n The count.
 * @return {number} The form's index.
 */
let pluralIndex = ( n ) => ( 1 === n ? 0 : 1 );

/**
 * Adds words to the shell's table (window.mankaiApp.strings, at boot). Screens keep their own
 * (screenWords()).
 *
 * @param {Object} more key => text, or key => [ forms ] for a counted string.
 */
export function addStrings( more ) {
	if ( more && 'object' === typeof more ) {
		Object.keys( more ).forEach( ( key ) => {
			table[ key ] = more[ key ];
		} );
	}
}

/**
 * Sets how a count picks its form, from the locale's Plural-Forms header that PHP sends.
 *
 * @param {string} header E.g. "nplurals=2; plural=(n != 1);".
 */
export function setPluralForms( header ) {
	pluralIndex = pluralRule( header );
}

/**
 * Whether the table has a word.
 *
 * @param {string} key Strings key.
 * @return {boolean} True when it has.
 */
export function hasString( key ) {
	return Object.prototype.hasOwnProperty.call( table, key );
}

/**
 * Fills a text's placeholders.
 *
 * @param {string}       text The text.
 * @param {Object|Array} vars An object for {name} tokens, an array for %s / %1$s tokens.
 * @return {string} The filled text.
 */
export function fill( text, vars ) {
	if ( ! vars ) {
		return text;
	}
	if ( Array.isArray( vars ) ) {
		let next = 0;
		return text.replace( /%(?:(\d+)\$)?([sd%])/g, ( whole, num, type ) => {
			if ( '%' === type ) {
				return '%';
			}
			const at = num ? Number( num ) - 1 : next++;
			return at < vars.length ? String( vars[ at ] ) : whole;
		} );
	}
	return text.replace( /\{(\w+)\}/g, ( whole, name ) =>
		Object.prototype.hasOwnProperty.call( vars, name )
			? String( vars[ name ] )
			: whole
	);
}

/**
 * A word by key from a lookup, with its placeholders filled.
 *
 * @param {Function}     look ( key ) => value.
 * @param {string}       key  Strings key.
 * @param {Object|Array} vars Placeholder values.
 * @return {string} The text.
 */
function word( look, key, vars ) {
	const value = look( key );
	const text = Array.isArray( value ) ? value[ 0 ] : value;
	return fill( 'string' === typeof text ? text : '', vars );
}

/**
 * A counted string from a lookup (see tn()).
 *
 * @param {Function}     look  ( key ) => value.
 * @param {number}       count The count.
 * @param {string}       key   Strings key.
 * @param {Object|Array} vars  More placeholder values.
 * @return {string} The text.
 */
function counted( look, count, key, vars ) {
	const n = Number( count );
	const value = look( key );
	let text = value;
	if ( Array.isArray( value ) ) {
		const at = pluralIndex( n );
		text = value[ at ] ?? value[ value.length - 1 ];
	}
	if ( 'string' !== typeof text ) {
		return '';
	}
	if ( Array.isArray( vars ) ) {
		return fill( text, vars );
	}
	// A form from PHP's _n() carries %d (or %s) for the count; one written for the app, {n}.
	return fill( fill( text, Object.assign( { n }, vars || {} ) ), [ n ] );
}

const shellWord = ( key ) => table[ key ];

/**
 * A shell word by key with its placeholders filled. A key the table lacks gives '' (the parity
 * check against the PHP page shows the gap).
 *
 * @param {string}       key  Strings key.
 * @param {Object|Array} vars Placeholder values.
 * @return {string} The text.
 */
export function t( key, vars ) {
	return word( shellWord, key, vars );
}

/**
 * A counted string ("1 event", "3 events"). The key holds its forms as an array; a plain string
 * serves every count. The count fills {n} and a printf token; with vars as an array, the array
 * fills the printf tokens instead.
 *
 * @param {number}       count The count.
 * @param {string}       key   Strings key.
 * @param {Object|Array} vars  More placeholder values.
 * @return {string} The text.
 */
export function tn( count, key, vars ) {
	return counted( shellWord, count, key, vars );
}

/**
 * A screen's own words: its table first, then the shell's. A screen adds to its own table only, so
 * two screens' words (or a screen's and the shell's) never overwrite each other.
 *
 * @return {{t: Function, tn: Function, add: Function}} ctx.t, ctx.tn and ctx.addStrings.
 */
export function screenWords() {
	const own = Object.create( null );
	const look = ( key ) =>
		Object.prototype.hasOwnProperty.call( own, key )
			? own[ key ]
			: table[ key ];
	return {
		t: ( key, vars ) => word( look, key, vars ),
		tn: ( count, key, vars ) => counted( look, count, key, vars ),
		add( more ) {
			if ( more && 'object' === typeof more ) {
				Object.assign( own, more );
			}
		},
	};
}
