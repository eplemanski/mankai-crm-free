/**
 * Copy link on the session types screens: the booking link to the clipboard, and the button says "Copied!" for 1.6
 * seconds (assets/js/session-types-list.js does the same on the PHP pages, which the app routes do not load).
 */

/**
 * Copies by the old way when the clipboard is not open to the page (an http address): a hidden text
 * box, selected and copied, as session-types-list.js does.
 *
 * @param {string} text What to copy.
 * @return {boolean} Whether it was copied.
 */
function copyOldWay( text ) {
	const doc = window.document;
	const box = doc.createElement( 'textarea' );
	box.value = text;
	box.setAttribute( 'readonly', '' );
	box.style.position = 'fixed';
	box.style.left = '-9999px';
	doc.body.appendChild( box );
	box.select();
	let done = false;
	try {
		done = doc.execCommand( 'copy' );
	} catch {
		done = false;
	}
	box.remove();
	return done;
}

/**
 * Copy link: the booking link to the clipboard, and the button says "Copied!" for 1.6 seconds
 * (session-types-list.js does the same).
 *
 * @param {Object}      ctx    The screen's context.
 * @param {string}      link   The booking link.
 * @param {HTMLElement} button The button.
 */
export function copyLink( ctx, link, button ) {
	if ( ! copyLabels.has( button ) ) {
		copyLabels.set( button, button.textContent );
	}
	const done = () => {
		button.textContent = ctx.t( 'copied' );
		ctx.timer( () => {
			button.textContent = copyLabels.get( button );
		}, 1600 );
	};
	const clip = window.navigator.clipboard;
	if ( clip && clip.writeText ) {
		clip.writeText( link ).then( done, () => copyOldWay( link ) && done() );
	} else if ( copyOldWay( link ) ) {
		done();
	}
}

const copyLabels = new WeakMap();
