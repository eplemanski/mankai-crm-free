/**
 * Sends one file to the page's existing upload handler, as the PHP page's uploader does
 * (assets/js/expense-receipts.js): a multipart POST to admin-ajax with the handler's own action and nonce,
 * which PHP hands over with the screen's data. A file does not fit the dispatcher's JSON request, so this is
 * the one call a money screen makes outside it (CONTRACT 5c: an existing endpoint, kept as it is; listed in
 * docs/implementation/browser-app/global-scripts.md). The handler checks the person and the nonce, keeps
 * images and PDFs only and stores the file privately; the answer is its { id, url, filename }.
 */

/**
 * Uploads the file.
 *
 * @param {Object} upload { url, action, nonce } from PHP.
 * @param {File}   file   The file.
 * @param {string} failed The words when the answer says nothing.
 * @return {Promise<Object>} { id, url, filename }; rejects with an Error whose message is the handler's.
 */
export async function receiptUpload( upload, file, failed ) {
	const body = new FormData();
	body.append( 'action', upload.action );
	body.append( 'nonce', upload.nonce );
	body.append( 'file', file );
	const response = await fetch( upload.url, {
		method: 'POST',
		body,
		credentials: 'same-origin',
		signal: AbortSignal.timeout( 60000 ),
	} );
	if ( ! response.ok ) {
		// As the PHP page's uploader: a refused upload (status 400 and up) says only that it failed.
		throw new Error( failed );
	}
	const json = await response.json();
	if ( ! json || ! json.success ) {
		throw new Error( ( json && json.data && json.data.message ) || failed );
	}
	return json.data;
}
