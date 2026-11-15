/**
 * Server-made HTML (CONTRACT.md section 4): the one place app code turns an HTML string into
 * elements. It is for text PHP has already passed through mankai_app_html() (an activity sentence
 * with a name in bold and a link), never for anything a person typed that PHP did not filter.
 *
 * The string is parsed in an inert document (nothing in it runs or loads), then rebuilt here
 * element by element from a short list of tags and attributes; anything else becomes its text. So
 * even a filter mistake on the server cannot add a script, a handler or a link off the site here.
 */

/** The same list as mankai_app_html() (src/app/shapes.php); tests/js/kit-dom.test.mjs holds them equal. */
export const TAGS = {
	STRONG: [],
	EM: [],
	A: [ 'href' ],
	SPAN: [ 'class' ],
	BR: [],
};

const ROOT_RELATIVE = /^[?#]|^\/(?![/\\])/;
const TWO_SLASHES = /^[/\\]{2}/;

/**
 * Whether a link address may stay: a link to this site only (an address on this site's origin, a
 * path, a query or a fragment). A protocol-relative address (//host, /\host) goes elsewhere, and an
 * address with a space or a control character in it is not kept.
 *
 * @param {string}   href The address.
 * @param {Document} doc  The page's document (its origin is this site's).
 * @return {boolean} True when it may stay.
 */
export function safeHref( href, doc ) {
	const value = String( href );
	if ( TWO_SLASHES.test( value ) || value !== value.replace( /\s/g, '' ) ) {
		return false;
	}
	if ( [ ...value ].some( ( c ) => c.charCodeAt( 0 ) < 32 ) ) {
		return false;
	}
	if ( ROOT_RELATIVE.test( value ) ) {
		return true;
	}
	try {
		const url = new URL( value );
		return (
			[ 'http:', 'https:' ].includes( url.protocol ) &&
			url.origin === doc.location.origin
		);
	} catch {
		return false;
	}
}

/**
 * Rebuilds one parsed node in the page's document.
 *
 * @param {Node}     node   The parsed node.
 * @param {Document} doc    The page's document.
 * @param {boolean}  inLink Inside a link already.
 * @return {Node|null} The rebuilt node.
 */
function rebuild( node, doc, inLink ) {
	if ( 3 === node.nodeType ) {
		return doc.createTextNode( node.nodeValue );
	}
	if ( 1 !== node.nodeType ) {
		return null;
	}
	const allowed = TAGS[ node.tagName ];
	if ( ! allowed || ( inLink && 'A' === node.tagName ) ) {
		return doc.createTextNode( node.textContent ); // Unknown, or a link inside a link: its text.
	}
	const el = doc.createElement( node.tagName.toLowerCase() );
	allowed.forEach( ( name ) => {
		const value = node.getAttribute( name );
		if ( null !== value && ( 'href' !== name || safeHref( value, doc ) ) ) {
			el.setAttribute( name, value );
		}
	} );
	if ( 'A' === node.tagName && ! el.hasAttribute( 'href' ) ) {
		return doc.createTextNode( node.textContent ); // A link that may not stay is its text.
	}
	node.childNodes.forEach( ( kid ) => {
		const made = rebuild( kid, doc, inLink || 'A' === node.tagName );
		if ( made ) {
			el.appendChild( made );
		}
	} );
	return el;
}

/**
 * Nodes from server-made, already filtered HTML.
 *
 * @param {string}   html The HTML (PHP passed it through mankai_app_html()).
 * @param {Document} doc  The page's document.
 * @return {Node[]} The nodes, ready to append.
 */
export function serverHtml( html, doc = document ) {
	// eslint-disable-next-line no-restricted-syntax -- the one exception: server-made, filtered HTML.
	const parsed = new window.DOMParser().parseFromString(
		'<body>' + String( html || '' ) + '</body>',
		'text/html'
	);
	return [ ...parsed.body.childNodes ]
		.map( ( node ) => rebuild( node, doc, false ) )
		.filter( Boolean );
}
