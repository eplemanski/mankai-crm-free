/**
 * A status pill (KIT-CATALOG section 17): `<span class="cp-admin-status cp-admin-status--{tone}…">`. The
 * tones are the entity's own (each feature maps its statuses to classes, and the same status draws other
 * classes on other pages), so the resource sends them and the pill only draws them.
 */
import { h } from '../shell/dom.js';

/**
 * The pill.
 *
 * @param {Object}   spec
 * @param {string}   spec.label The status's words.
 * @param {string[]} spec.tones The modifier names after `cp-admin-status--` (e.g. [ 'success', 'solid' ]).
 * @param {string}   spec.extra More classes.
 * @return {HTMLElement} The pill.
 */
export function statusPill( spec ) {
	return h(
		'span',
		{
			class: [
				'cp-admin-status',
				( spec.tones || [] ).map(
					( tone ) => 'cp-admin-status--' + tone
				),
				spec.extra || '',
			],
		},
		spec.label
	);
}
