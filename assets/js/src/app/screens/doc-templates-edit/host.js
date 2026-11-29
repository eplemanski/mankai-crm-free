/**
 * Hosts the rich-text editor the page already has: cp-doc-tiptap-editor.js, a reused script PHP names for this screen
 * (it is on the page only for an editor address), starts on the root the app drew (window.MankaiDocTiptap.init()) and
 * ends with destroy(). The screen never runs it from markup, and nothing else of it is touched: the editor keeps the
 * hidden textarea in step with the body and the screen reads the textarea when it saves.
 */

/**
 * Starts the editor on its root.
 *
 * @param {Element} root `[data-cp-tiptap-root]`.
 * @return {Object|null} { stop() } or null when the script is not on the page or would not start.
 */
export function hostEditor( root ) {
	const api = window.MankaiDocTiptap;
	if ( ! api || 'function' !== typeof api.init ) {
		return null;
	}
	const editor = api.init( root );
	if ( ! editor ) {
		return null;
	}
	return {
		stop() {
			editor.destroy();
			root.removeAttribute( 'data-cp-tiptap-ready' );
			delete root._cpDocTiptap;
		},
	};
}
