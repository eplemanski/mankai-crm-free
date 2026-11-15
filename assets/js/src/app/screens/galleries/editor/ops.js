/**
 * What the gallery editor asks for when it is reached in place (a page load has these answers printed with the page).
 * Kept out of the editor's own chunk: the galleries screen (../index.js) asks for them in the same tick as it starts,
 * before that chunk is fetched, so they go in one request with the shell's `scripts` operation (CONTRACT section 5c).
 */

/**
 * The `open` and `strings` operations.
 *
 * @param {Object} params The address's query.
 * @return {Object[]} The operations.
 */
export function editorOps( params ) {
	return [
		{
			id: 'editor',
			resource: 'gallery_editor',
			op: 'open',
			args: {
				cp_edit_gallery: Number( params.cp_edit_gallery ) || 0,
				cp_gallery_created: Boolean( params.cp_gallery_created ),
				cp_gallery_delivered: Boolean( params.cp_gallery_delivered ),
			},
		},
		{ id: 'editor_strings', resource: 'gallery_editor', op: 'strings' },
	];
}
