/**
 * Sentences with bold parts, as PHP sends them (resources/files-shapes.php: mankai_app_files_sentence()): a list
 * of { text, bold }. Adjacent plain text is one text node, as the page's own markup has it, and a bold part is a `b`.
 */
import { h } from '../../shell/dom.js';

/**
 * The nodes of a sentence.
 *
 * @param {Array<{text: string, bold: boolean}>} parts The parts.
 * @return {Array<string|HTMLElement>} Text and `b` elements.
 */
export function sentence( parts ) {
	const nodes = [];
	( parts || [] ).forEach( ( part ) => {
		if ( part.bold ) {
			nodes.push( h( 'b', null, part.text ) );
		} else if ( 'string' === typeof nodes[ nodes.length - 1 ] ) {
			nodes[ nodes.length - 1 ] += part.text;
		} else {
			nodes.push( part.text );
		}
	} );
	return nodes;
}
