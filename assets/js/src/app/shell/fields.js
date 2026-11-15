/**
 * What the person had typed in the page's fields, put back after Back or Forward reloads an app page, as the
 * browser puts it back on a PHP page.
 *
 * On a page load from history the browser fills each field it saved when the page was left, matching them by
 * name, type and order in the document. On a PHP page the document is the same both times, so each value lands in
 * its own field. On an app page it is not (a screen draws its fields after the page is parsed, and the shell's copy
 * of a dialog the screen owns is out of the document while the screen is shown, shell/owned-dialogs.js), so the
 * browser's values can land in another field, or nowhere. So the browser saves none on an app page: when it is left,
 * every field is marked `autocomplete="off"`, and the values that differ from the markup's are kept in the history
 * entry instead, keyed by the field's id, or by its name, type and place among the fields of that key. They are put
 * back without any event, as the browser does (WordPress's head script empties the entry's state on every admin page
 * load, so assets/js/app-fields-keep.js hands them over first): by a hosted screen on its server-made markup before its scripts
 * start (they read the fields as they find them), otherwise once the page's first screen has drawn.
 *
 * The window's scroll goes the same way: the browser puts a PHP page back where it was left, and the router asks it
 * not to on an app page (history.scrollRestoration, shell/router.js), whose screen is drawn after the page has loaded.
 * So the position is kept in the entry when the page is left and put back once the first screen has drawn.
 */

const SKIP = /^(password|file|hidden|submit|button|reset|image)$/;
const FIELDS = 'input, select, textarea';
const marked = new Set(); // Fields marked autocomplete="off" when the page was left.
let waiting = null; // The fields kept in the history entry this page was loaded from, until put back.
let scrollBack = null; // The window's scroll kept in that entry, until put back.

/**
 * Whether a field's value is the person's to keep: not a password, a file or a hidden value.
 *
 * @param {Element} el A field.
 * @return {boolean} Kept.
 */
function keeps( el ) {
	return ! ( 'INPUT' === el.tagName && SKIP.test( el.type ) );
}

/**
 * The keys of the fields under a node: the id, or name, type and place among the fields with the same name and type.
 *
 * @param {Element} root The node.
 * @return {Array<[string, Element]>} Each key with its field.
 */
function keyed( root ) {
	const seen = new Map();
	return [ ...root.querySelectorAll( FIELDS ) ]
		.filter( keeps )
		.map( ( el ) => {
			if ( el.id ) {
				return [ '#' + el.id, el ];
			}
			const base = ( el.name || '' ) + '|' + ( el.type || el.tagName );
			const n = ( seen.get( base ) || 0 ) + 1;
			seen.set( base, n );
			return [ base + '|' + n, el ];
		} );
}

/**
 * A field's state when it differs from what its markup gives it, or undefined.
 *
 * @param {Element} el A field.
 * @return {*} The value, the checked state, or the selected options' values.
 */
function changed( el ) {
	if ( 'checkbox' === el.type || 'radio' === el.type ) {
		return el.checked !== el.defaultChecked ? el.checked : undefined;
	}
	if ( 'SELECT' === el.tagName ) {
		const options = [ ...el.options ];
		return options.some( ( o ) => o.selected !== o.defaultSelected )
			? options.filter( ( o ) => o.selected ).map( ( o ) => o.value )
			: undefined;
	}
	return el.value !== el.defaultValue ? el.value : undefined;
}

/**
 * Sets a field to a kept state, with no event.
 *
 * @param {Element} el    The field.
 * @param {*}       state What changed() kept.
 */
function put( el, state ) {
	if ( 'checkbox' === el.type || 'radio' === el.type ) {
		el.checked = !! state;
	} else if ( 'SELECT' === el.tagName ) {
		const values = Array.isArray( state ) ? state.map( String ) : [];
		[ ...el.options ].forEach( ( o ) => {
			o.selected = values.includes( o.value );
		} );
	} else {
		el.value = String( state );
	}
}

/**
 * Keeps the page's changed fields in its history entry and stops the browser saving its own copy (pagehide).
 *
 * @param {Window} win The page's window.
 */
function leave( win ) {
	const doc = win.document;
	const fields = {};
	keyed( doc.body ).forEach( ( [ key, el ] ) => {
		const state = changed( el );
		if ( undefined !== state ) {
			fields[ key ] = state;
		}
	} );
	doc.querySelectorAll( FIELDS ).forEach( ( el ) => {
		if ( ! el.hasAttribute( 'autocomplete' ) ) {
			el.setAttribute( 'autocomplete', 'off' );
			marked.add( el );
		}
	} );
	const state = win.history.state;
	win.history.replaceState(
		Object.assign( {}, state && 'object' === typeof state ? state : {}, {
			mankaiFields: fields,
			mankaiScroll: [ win.scrollX, win.scrollY ],
		} ),
		''
	);
}

/**
 * The fields the history entry kept: from the root element, where assets/js/app-fields-keep.js put them in the head
 * before WordPress's own head script replaced the entry's state with null, or from the state itself where nothing
 * replaced it.
 *
 * @param {Window} win The page's window.
 * @return {Object|null} Key => state, or null.
 */
function handedOver( win ) {
	const root = win.document.documentElement;
	const text = root.getAttribute( 'data-mankai-fields' );
	root.removeAttribute( 'data-mankai-fields' );
	let fields = null;
	try {
		fields = text
			? JSON.parse( text )
			: ( win.history.state || {} ).mankaiFields;
	} catch {
		fields = null;
	}
	return fields && 'object' === typeof fields
		? Object.assign( {}, fields )
		: null;
}

/**
 * The window's scroll the history entry kept, handed over as the fields are, or null.
 *
 * @param {Window} win The page's window.
 * @return {number[]|null} [ x, y ], or null.
 */
function scrollHandedOver( win ) {
	const root = win.document.documentElement;
	const text = root.getAttribute( 'data-mankai-scroll' );
	root.removeAttribute( 'data-mankai-scroll' );
	let at = null;
	try {
		at = text
			? JSON.parse( text )
			: ( win.history.state || {} ).mankaiScroll;
	} catch {
		at = null;
	}
	return Array.isArray( at ) && 2 === at.length ? at.map( Number ) : null;
}

/**
 * Starts keeping fields for this page: takes the fields its history entry kept (call before anything writes the
 * entry's state) and listens for the page being left, and for it coming back from the back-forward cache (the
 * marks come off: that page kept its own fields).
 *
 * @param {Window} win The page's window.
 */
export function keepFields( win ) {
	const nav = win.performance.getEntriesByType
		? win.performance.getEntriesByType( 'navigation' )[ 0 ]
		: null;
	const kept = handedOver( win );
	const at = scrollHandedOver( win );
	// Only Back and Forward: the browser fills nothing on a reload or a new visit. Where the page cannot say how it
	// was reached (a test clock that replaces performance), the kept fields decide.
	waiting = ! nav || 'back_forward' === nav.type ? kept : null;
	// Back and Forward, as for the fields.
	scrollBack = ! nav || 'back_forward' === nav.type ? at : null;
	win.addEventListener( 'pagehide', () => leave( win ) );
	win.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			marked.forEach( ( el ) => el.removeAttribute( 'autocomplete' ) );
			marked.clear();
		}
	} );
}

/**
 * Puts back the kept fields under a node (a hosted screen's markup, before its scripts start), once each.
 *
 * @param {Element} root The node (in the document).
 */
export function restoreFields( root ) {
	if ( ! waiting ) {
		return;
	}
	// Keys count places in the whole page, as when it was left; only the fields under the node are set.
	keyed( root.ownerDocument.body ).forEach( ( [ key, el ] ) => {
		if (
			root.contains( el ) &&
			Object.prototype.hasOwnProperty.call( waiting, key )
		) {
			put( el, waiting[ key ] );
			delete waiting[ key ];
		}
	} );
}

/**
 * Puts back what is still kept, in the whole page (the page's first screen has drawn), and forgets the rest: an
 * in-place visit later draws its fields fresh, as a page load from a link does.
 *
 * @param {Document} doc The document.
 */
export function restoreRestOfFields( doc ) {
	restoreFields( doc.body );
	waiting = null;
	if ( scrollBack && doc.defaultView ) {
		doc.defaultView.scrollTo( scrollBack[ 0 ], scrollBack[ 1 ] );
	}
	scrollBack = null;
}
