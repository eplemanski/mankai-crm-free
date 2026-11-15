/**
 * Building elements. Text is always set as text and attributes as attributes, so nothing a
 * screen draws is ever read as HTML: escaping happens by construction, not by remembering.
 *
 * h( 'a', { class: 'cp-act-link', href }, 'Open' ) makes <a class="cp-act-link" href="…">Open</a>.
 */

const SVG_NS = 'http://www.w3.org/2000/svg';

/**
 * A class list from a string, an array or an object of name => on.
 *
 * @param {string|Array|Object} value The classes.
 * @return {string} Space-separated names.
 */
export function classes( value ) {
	if ( ! value ) {
		return '';
	}
	if ( 'string' === typeof value ) {
		return value;
	}
	if ( Array.isArray( value ) ) {
		return value.map( classes ).filter( Boolean ).join( ' ' );
	}
	return Object.keys( value )
		.filter( ( name ) => value[ name ] )
		.join( ' ' );
}

/**
 * Appends children: nodes, strings, numbers, arrays of them; null, undefined and false are skipped.
 *
 * @param {Node}  el   Parent.
 * @param {Array} kids Children.
 * @return {Node} The parent.
 */
export function append( el, kids ) {
	for ( const kid of kids ) {
		if ( null === kid || undefined === kid || false === kid ) {
			continue;
		}
		if ( Array.isArray( kid ) ) {
			append( el, kid );
		} else if ( 'object' === typeof kid ) {
			el.appendChild( kid );
		} else {
			el.appendChild( el.ownerDocument.createTextNode( String( kid ) ) );
		}
	}
	return el;
}

/**
 * Sets one property of an element.
 *
 * @param {Element} el    The element.
 * @param {string}  key   class, text, dataset, onEvent, or an attribute name.
 * @param {*}       value Its value; true makes an empty attribute.
 */
function setProp( el, key, value ) {
	if ( 'class' === key ) {
		const names = classes( value );
		if ( names ) {
			el.setAttribute( 'class', names );
		}
	} else if ( 'text' === key ) {
		el.textContent = String( value );
	} else if ( 'dataset' === key ) {
		Object.keys( value ).forEach( ( name ) => {
			el.dataset[ name ] = String( value[ name ] );
		} );
	} else if ( 'value' === key && 'value' in el ) {
		el.value = String( value );
		el.setAttribute( 'value', String( value ) );
	} else if ( /^on[A-Z]/.test( key ) && 'function' === typeof value ) {
		el.addEventListener( key.slice( 2 ).toLowerCase(), value );
	} else {
		el.setAttribute( key, true === value ? '' : String( value ) );
	}
}

/**
 * Sets the props of a new element. null, undefined and false leave a prop out.
 *
 * @param {Element} el    The element.
 * @param {Object}  props The props.
 * @return {Element} The element.
 */
function setProps( el, props ) {
	if ( props ) {
		Object.keys( props ).forEach( ( key ) => {
			const value = props[ key ];
			if ( null !== value && undefined !== value && false !== value ) {
				setProp( el, key, value );
			}
		} );
	}
	return el;
}

/**
 * Builds an HTML element.
 *
 * @param {string} tag   Tag name.
 * @param {Object} props class, text, dataset, value, onEvent handlers, attributes.
 * @param {...*}   kids  Children.
 * @return {HTMLElement} The element.
 */
export function h( tag, props, ...kids ) {
	return append( setProps( document.createElement( tag ), props ), kids );
}

/**
 * Builds an SVG element (an icon and its paths).
 *
 * @param {string} tag   Tag name.
 * @param {Object} props Attributes (class and attributes only).
 * @param {...*}   kids  Children.
 * @return {SVGElement} The element.
 */
export function svg( tag, props, ...kids ) {
	return append(
		setProps( document.createElementNS( SVG_NS, tag ), props ),
		kids
	);
}

/**
 * Replaces an element's children.
 *
 * @param {Element} el   The parent.
 * @param {...*}    kids The new children.
 * @return {Element} The parent.
 */
export function replaceKids( el, ...kids ) {
	const frag = el.ownerDocument.createDocumentFragment();
	append( frag, kids );
	el.replaceChildren( frag );
	return el;
}

/**
 * Swaps one element for another in place; the new one takes the old one's spot.
 *
 * @param {Element} old  The element on the page.
 * @param {Element} next Its replacement.
 * @return {Element} The replacement.
 */
export function swap( old, next ) {
	if ( old && old.parentNode && old !== next ) {
		old.replaceWith( next );
	}
	return next;
}
