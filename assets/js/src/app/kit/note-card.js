/**
 * A note an add-on may send under the Overview's greeting: a sentence, an optional button and an optional link that
 * dismisses it for good. Drawn from the note's parts as PHP gives them: its classes, its sentence, its button and its
 * dismiss link. Free code sends none.
 */
import { h } from '../shell/dom.js';

/**
 * The note.
 *
 * @param {Object|null} note { class, classes: { text, actions, cta, dismiss }, text, cta: { label, url, external } | null, dismiss: { url, label, aria } | null }.
 * @return {HTMLElement|null} `div[role=note]`, or null for no note.
 */
export function noteCard( note ) {
	if ( ! note ) {
		return null;
	}
	const classes = note.classes || {};
	return h(
		'div',
		{ class: note.class, role: 'note' },
		h( 'p', { class: classes.text || null }, note.text ),
		h(
			'div',
			{ class: classes.actions || null },
			note.cta
				? h(
						'a',
						{
							class: [
								'crm-btn crm-btn--primary crm-btn--sm',
								classes.cta,
							],
							href: note.cta.url,
							target: note.cta.external ? '_blank' : null,
							rel: note.cta.external
								? 'noopener noreferrer'
								: null,
						},
						note.cta.label
					)
				: null,
			note.dismiss
				? h(
						'a',
						{
							class: [
								'crm-btn crm-btn--secondary crm-btn--sm',
								classes.dismiss,
							],
							href: note.dismiss.url,
							'aria-label': note.dismiss.aria,
						},
						note.dismiss.label
					)
				: null
		)
	);
}
