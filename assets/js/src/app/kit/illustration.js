/**
 * A decorative drawing from the plugin's illustration catalog (mankai_illust_markup(),
 * src/shared/illustrations.php), from the parts PHP sends (mankai_illust_parts()): the same img the
 * PHP pages print in their empty states.
 */
import { h } from '../shell/dom.js';

/**
 * The drawing.
 *
 * @param {Object|null} parts { src, class, alt, width, height }, or null when the drawing is missing.
 * @return {HTMLElement|null} `img.cp-illust…`, or null.
 */
export function illustration( parts ) {
	if ( ! parts || ! parts.src ) {
		return null;
	}
	return h( 'img', {
		class: parts.class,
		src: parts.src,
		alt: parts.alt || '',
		width: String( parts.width ),
		height: String( parts.height ),
		decoding: 'async',
		'aria-hidden': parts.alt ? null : 'true',
	} );
}
