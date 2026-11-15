/**
 * The frame of a record view, drawn from data (CONTRACT.md 5e; PHP: src/features/workspace/view-frame.php): the
 * wrappers around the view's cards, as one tree for every view. The tree is `{ tag, attrs, kids }`; a kid is a text
 * string, another element, or `{ slot: name }`. PHP leaves the part's placeholder holding one wrapper per slot
 * (`<div data-cp-slot="name">`) with the view's own markup inside it: the cards' placeholders, the notice, whatever
 * stays server-made. This moves what is inside each wrapper into the slot's place in the frame it draws. The nodes are
 * moved, not copied, so a card's placeholder is still in the pane when the pane host fills it, whether it is filled before
 * or after the frame is drawn.
 *
 * The frame holds only elements from the tag list PHP shapes (mankai_app_frame_tags()), attributes through
 * kit/part-attrs.js, and text as text. A slot the tree names with no wrapper in the markup, and a wrapper no slot of
 * the tree takes, are each reported to the pane host (its `miss`), as are placeholders and parts that do not meet.
 */
import { h } from '../shell/dom.js';
import { partAttrs } from './part-attrs.js';

/** The tags a frame may hold (PHP's list, mankai_app_frame_tags()). */
const TAGS = [ 'div', 'aside', 'section', 'a', 'p', 'span' ];

/**
 * One element of the tree, with its kids.
 *
 * @param {Object}   node  { tag, attrs, kids }.
 * @param {Map}      slots Slot name => wrapper element PHP left.
 * @param {Set}      used  The slots placed so far (filled in).
 * @param {Function} miss  Reports a defect.
 * @return {HTMLElement} The element.
 */
function element( node, slots, used, miss ) {
	const tag = TAGS.includes( node && node.tag ) ? node.tag : 'div';
	const kids = [];
	for ( const kid of Array.isArray( node && node.kids ) ? node.kids : [] ) {
		if ( 'string' === typeof kid ) {
			kids.push( kid );
		} else if ( kid && 'string' === typeof kid.slot ) {
			const wrapper = slots.get( kid.slot );
			if ( wrapper && ! used.has( kid.slot ) ) {
				used.add( kid.slot );
				kids.push( [ ...wrapper.childNodes ] );
			} else {
				miss(
					'frame slot "' +
						kid.slot +
						'" has ' +
						( wrapper ? 'no second place' : 'no markup' )
				);
			}
		} else if ( kid && 'object' === typeof kid ) {
			kids.push( element( kid, slots, used, miss ) );
		}
	}
	return h( tag, partAttrs( node && node.attrs ), ...kids );
}

/**
 * Draws a frame in the place of its placeholder.
 *
 * @param {Object}      data { tree } (the part's data).
 * @param {HTMLElement} hole The placeholder PHP printed, with a wrapper per slot.
 * @param {Function}    miss Reports a defect (the pane host's list).
 * @return {HTMLElement} The frame, holding the slots' nodes.
 */
export function viewFrame( data, hole, miss ) {
	const slots = new Map();
	for ( const wrapper of hole.querySelectorAll(
		':scope > [data-cp-slot]'
	) ) {
		slots.set( wrapper.getAttribute( 'data-cp-slot' ), wrapper );
	}
	const used = new Set();
	const frame = element( data && data.tree, slots, used, miss );
	for ( const name of slots.keys() ) {
		if ( ! used.has( name ) ) {
			miss( 'frame markup "' + name + '" has no slot' );
		}
	}
	return frame;
}

/**
 * The frame as a screen's drawer for its frame kind (a drawer takes the pane host's `hole` and `miss` after the data
 * and the words).
 *
 * @param {Object}      data { tree }.
 * @param {Function}    word The screen's words (not used).
 * @param {HTMLElement} hole The placeholder.
 * @param {Function}    miss Reports a defect.
 * @return {HTMLElement} The frame.
 */
export function framePart( data, word, hole, miss ) {
	return viewFrame( data, hole, miss );
}
