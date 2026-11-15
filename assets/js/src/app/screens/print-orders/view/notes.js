/**
 * The print order view's Notes card (mankai_workspace_porders_render_notes_card(), src/features/print-orders/
 * view-parts.php): the internal notes, or "No notes yet."; Edit (or + Add a note when there are none) opens the
 * notes panel, which kit/side-panel.js opens for any `.cp-sv-panel-trigger[data-cp-panel]`.
 *
 *   <section class="cp-po-side-card cp-po-side-card--notes" aria-labelledby="cp-po-side-notes-heading">
 *     <div class="cp-po-side-card__head"><h2 id="cp-po-side-notes-heading" class="cp-po-side-card__title">Notes</h2>
 *       {<button class="crm-btn crm-btn--edit cp-sv-panel-trigger" data-cp-panel="notes">Edit {chevron}</button>
 *        | <button class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel="notes">+ Add a note</button>}</div>
 *     <div class="cp-po-side-card__body">{<p class="cp-po-side-notes__text">…</p> | <p class="cp-po-side-card__muted">No notes yet.</p>}</div>
 *   </section>
 */
import { h } from '../../../shell/dom.js';
import { barIcon } from '../../../kit/icons.js';
import { textLines } from '../../../kit/text-lines.js';

/**
 * The button that opens the notes panel: Edit with notes, + Add a note without.
 *
 * @param {boolean}  has Whether there are notes.
 * @param {Function} t   The screen's words.
 * @return {HTMLElement} The button.
 */
function trigger( has, t ) {
	if ( has ) {
		return h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--edit cp-sv-panel-trigger',
				'data-cp-panel': 'notes',
			},
			t( 'notes_edit' ),
			barIcon( 'chevron-right' )
		);
	}
	return h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger',
			'data-cp-panel': 'notes',
		},
		t( 'notes_add' )
	);
}

/**
 * Draws the card.
 *
 * @param {Object}   data { text }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function notesCard( data, t ) {
	const has = '' !== data.text;
	return h(
		'section',
		{
			class: 'cp-po-side-card cp-po-side-card--notes',
			'aria-labelledby': 'cp-po-side-notes-heading',
		},
		h(
			'div',
			{ class: 'cp-po-side-card__head' },
			h(
				'h2',
				{
					id: 'cp-po-side-notes-heading',
					class: 'cp-po-side-card__title',
				},
				t( 'notes_title' )
			),
			trigger( has, t )
		),
		h(
			'div',
			{ class: 'cp-po-side-card__body' },
			has
				? h(
						'p',
						{ class: 'cp-po-side-notes__text' },
						...textLines( data.text )
					)
				: h(
						'p',
						{ class: 'cp-po-side-card__muted' },
						t( 'notes_none' )
					)
		)
	);
}
