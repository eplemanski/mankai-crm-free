/**
 * The upgrade card a paid module may send (its licence layer prints the same card on PHP pages): a note with a
 * sentence, a button and a link that dismisses it for good. Drawn from the card's parts as PHP gives them: its classes,
 * its sentence, its button and its dismiss link. Free code sends none.
 */
import { h } from '../shell/dom.js';

/**
 * The upgrade card.
 *
 * @param {Object|null} note { class, text, cta: { label, url, external } | null, dismiss: { url, label, aria } | null }.
 * @return {HTMLElement|null} `div.cp-upsell[role=note]`, or null for no card.
 */
export function upsellCard( note ) {
	if ( ! note ) {
		return null;
	}
	return h(
		'div',
		{ class: note.class, role: 'note' },
		h( 'p', { class: 'cp-upsell__text' }, note.text ),
		h(
			'div',
			{ class: 'cp-upsell__actions' },
			note.cta
				? h(
						'a',
						{
							class: 'crm-btn crm-btn--primary crm-btn--sm cp-upsell__cta',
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
							class: 'crm-btn crm-btn--secondary crm-btn--sm cp-upsell__dismiss',
							href: note.dismiss.url,
							'aria-label': note.dismiss.aria,
						},
						note.dismiss.label
					)
				: null
		)
	);
}
