/**
 * PHP's nl2br() for text the browser sets as text: a <br> element before each line break, the break itself kept
 * (nl2br() inserts the tag and leaves the newline, which matters where the text is shown with its white space), never
 * markup made from the text. The break is kept as the page holds it once parsed: the HTML parser reads CR LF and a lone
 * CR as LF, so each break is one LF here too. The one line-break helper for drawn parts (the Notes cards, the quote's
 * banner).
 */
import { h } from '../shell/dom.js';

/**
 * The text's lines, each break preceded by a line break element.
 *
 * @param {string} text The text.
 * @return {Array<string|HTMLElement>} Text and <br> elements.
 */
export function textLines( text ) {
	const out = [];
	String( text )
		.split( /\r\n|\r|\n/ )
		.forEach( ( line, at ) => {
			if ( at > 0 ) {
				out.push( h( 'br' ), '\n' + line );
			} else {
				out.push( line );
			}
		} );
	return out;
}
