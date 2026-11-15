/**
 * The small picture of a row (page-frame.php: mankai_portal_storage_thumb_html()): an empty frame over a solid
 * tile that says what the file is. The page's own script (assets/js/files-thumbs.js) fills the frames that carry a
 * number with one request for a screenful.
 */
import { h } from '../../shell/dom.js';
import { filesIcon } from './icons.js';

/**
 * One row's picture frame.
 *
 * @param {Object} item  { kind, ext, id } from mankai_app_shape_files_thumb().
 * @param {string} extra One more class for the frame.
 * @return {HTMLElement} `span.cp-files-thumb`.
 */
export function thumb( item, extra = '' ) {
	return h(
		'span',
		{
			class: [ 'cp-files-thumb cp-files-tone--' + item.kind, extra ],
			'data-cp-files-thumb': item.id ? String( item.id ) : null,
			'aria-hidden': 'true',
		},
		item.ext
			? h( 'span', { class: 'cp-files-thumb__ext' }, item.ext )
			: filesIcon( item.kind )
	);
}
