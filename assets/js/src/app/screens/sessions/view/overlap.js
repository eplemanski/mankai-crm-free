/**
 * The session view's Overlap card and Needs-a-time card (mankai_portal_session_render_overlap_card() and
 * mankai_portal_session_render_wanted_slot_card(), src/features/sessions/overlap-notice.php): a session that sits on
 * top of another booking or blocked time, and a session made without a time because the one it asked for was taken.
 * Both open the reschedule panel, which kit/side-panel.js opens for any `.cp-sv-panel-trigger[data-cp-panel]`.
 *
 *   <section class="cp-sv-side-card cp-sv-side-card--overlap" role="alert" aria-labelledby="cp-sv-side-{overlap|wanted}-heading">
 *     <div class="cp-sv-side-card__head"><h2 id="…" class="cp-sv-side-card__title">…</h2>
 *       <span class="cp-admin-status cp-admin-status--solid cp-admin-status--{danger|warning}">Conflict</span></div>
 *     <div class="cp-sv-side-card__body">[<p class="cp-sv-side-card__lede">{<a href>|<strong>}name</…> when</p>…]
 *       [<p class="cp-sv-side-card__muted">…</p>]
 *       <div class="cp-sv-side-card__acts"><button … data-cp-panel="reschedule">Move this session</button></div></div>
 *   </section>
 */
import { h } from '../../../shell/dom.js';
import { partUrl } from '../../../kit/part-attrs.js';

/**
 * The card's shell: the head with its title and pill, and a body.
 *
 * @param {Object}      o       The card.
 * @param {string}      o.id    The heading's id.
 * @param {string}      o.title The heading.
 * @param {string}      o.pill  The pill's text.
 * @param {string}      o.tone  The pill's tone (danger|warning).
 * @param {Array<Node>} o.kids  The body's children.
 * @return {HTMLElement} The card.
 */
function card( { id, title, pill, tone, kids } ) {
	return h(
		'section',
		{
			class: 'cp-sv-side-card cp-sv-side-card--overlap',
			role: 'alert',
			'aria-labelledby': id,
		},
		h(
			'div',
			{ class: 'cp-sv-side-card__head' },
			h( 'h2', { id, class: 'cp-sv-side-card__title' }, title ),
			h(
				'span',
				{
					class:
						'cp-admin-status cp-admin-status--solid cp-admin-status--' +
						tone,
				},
				pill
			)
		),
		h( 'div', { class: 'cp-sv-side-card__body' }, ...kids )
	);
}

/**
 * The button that opens the reschedule panel.
 *
 * @param {string}   label The button's text.
 * @param {Function} t     The screen's words.
 * @return {HTMLElement} The actions row.
 */
function moveButton( label, t ) {
	return h(
		'div',
		{ class: 'cp-sv-side-card__acts' },
		h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger',
				'data-cp-panel': 'reschedule',
				'data-cp-panel-title': t( 'overlap_panel' ),
			},
			label
		)
	);
}

/**
 * One overlapping booking or blocked time: its name, linked where staff open it, then its time.
 *
 * @param {Object} line { label, url, when }.
 * @return {HTMLElement} The line.
 */
function overlapLine( line ) {
	return h(
		'p',
		{ class: 'cp-sv-side-card__lede' },
		'' !== line.url
			? h( 'a', { href: partUrl( line.url ) }, line.label )
			: h( 'strong', null, line.label ),
		' ' + line.when
	);
}

/**
 * Draws the Overlap card.
 *
 * @param {Object}   data { title, lines, note }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function overlapCard( data, t ) {
	return card( {
		id: 'cp-sv-side-overlap-heading',
		title: data.title,
		pill: t( 'overlap_pill' ),
		tone: 'danger',
		kids: [
			...data.lines.map( overlapLine ),
			h( 'p', { class: 'cp-sv-side-card__muted' }, data.note ),
			moveButton( t( 'overlap_move' ), t ),
		],
	} );
}

/**
 * Draws the Needs-a-time card.
 *
 * @param {Object}   data { text }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function wantedSlotCard( data, t ) {
	return card( {
		id: 'cp-sv-side-wanted-heading',
		title: t( 'wanted_title' ),
		pill: t( 'wanted_pill' ),
		tone: 'warning',
		kids: [
			h( 'p', { class: 'cp-sv-side-card__lede' }, data.text ),
			moveButton( t( 'wanted_pick' ), t ),
		],
	} );
}
