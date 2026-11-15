/**
 * A person's avatar (KIT-CATALOG section 25), drawn from the parts PHP's one avatar helper works out
 * (mankai_app_shape_person_avatar(): initials, palette, size, photo). The browser never works out the
 * initials or the colour.
 */
import { h } from '../shell/dom.js';

/**
 * The avatar: `span.cp-conv-av.cp-conv-av--p{palette}[.cp-conv-av--{size}][aria-hidden]`.
 *
 * @param {Object} parts { initials, tone (the colour class) or palette (0 to 7), size ('' | sm | lg | xl), photo }:
 *                       all from PHP.
 * @param {string} extra More classes.
 * @return {HTMLElement} The avatar.
 */
export function avatar( parts, extra = '' ) {
	return h(
		'span',
		{
			class: [
				'cp-conv-av',
				parts.tone || 'cp-conv-av--p' + Number( parts.palette || 0 ),
				parts.size ? 'cp-conv-av--' + parts.size : '',
				extra,
			],
			'aria-hidden': 'true',
		},
		h( 'span', { class: 'cp-conv-av__txt' }, parts.initials ),
		parts.photo
			? h( 'img', {
					class: 'cp-conv-av__img',
					src: parts.photo,
					alt: '',
				} )
			: null
	);
}
