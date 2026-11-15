/**
 * The print order view's Problem card (mankai_workspace_porders_render_problem_card(), src/features/print-orders/
 * view-parts.php): flagged, the note with Edit (opens the problem panel) and Resolve; not flagged, "No problem flagged."
 * and + Flag a problem (opens the same panel). The panel buttons and Resolve carry the attributes PHP prints on them
 * (names from the fixed lists); kit/side-panel.js opens the panel for any `.cp-sv-panel-trigger[data-cp-panel]` and
 * actions.js writes on Resolve.
 *
 *   <section class="cp-po-side-card cp-po-side-card--problem[ is-flagged]" aria-labelledby="cp-po-side-problem-heading">
 *     <div class="cp-po-side-card__head"><h2 id="cp-po-side-problem-heading" class="cp-po-side-card__title">Problem</h2>
 *       {<div class="cp-po-side-card__head-acts"><button class="crm-btn crm-btn--edit cp-sv-panel-trigger" data-cp-panel
 *         data-cp-panel-title type="button">Edit{chevron}</button><button type="button" class="crm-btn crm-btn--secondary crm-btn--sm"
 *         data-cp-ws-porder-flag data-cp-flag-value data-cp-porder data-cp-nonce>Resolve</button></div>
 *        | <button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel data-cp-panel-title>+ Flag a problem</button>}</div>
 *     <div class="cp-po-side-card__body">{<p class="cp-po-side-notes__text">note</p> | <p class="cp-po-side-card__muted">No problem flagged.</p>}</div></section>
 */
import { h } from '../../../shell/dom.js';
import { barIcon } from '../../../kit/icons.js';

const TRIGGER_ATTRIBUTES = [ 'data-cp-panel', 'data-cp-panel-title' ];
const RESOLVE_ATTRIBUTES = [
	'data-cp-ws-porder-flag',
	'data-cp-flag-value',
	'data-cp-porder',
	'data-cp-nonce',
];

/**
 * The attributes of a control, from the fixed list.
 *
 * @param {Object}   from  The attributes in the data.
 * @param {string[]} names The names that may be drawn.
 * @param {Object}   base  The control's own attributes.
 * @return {Object} The attributes.
 */
function pick( from, names, base ) {
	const attrs = Object.assign( {}, base );
	names.forEach( ( name ) => {
		if ( 'string' === typeof from[ name ] ) {
			attrs[ name ] = from[ name ];
		}
	} );
	return attrs;
}

/**
 * The buttons in the card's head.
 *
 * @param {Object}   data { flagged, trigger, resolve }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The head's controls.
 */
function headControls( data, t ) {
	if ( ! data.flagged ) {
		return h(
			'button',
			pick( data.trigger, TRIGGER_ATTRIBUTES, {
				type: 'button',
				class: 'crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger',
			} ),
			t( 'problem_flag' )
		);
	}
	return h(
		'div',
		{ class: 'cp-po-side-card__head-acts' },
		h(
			'button',
			pick( data.trigger, TRIGGER_ATTRIBUTES, {
				class: 'crm-btn crm-btn--edit cp-sv-panel-trigger',
				type: 'button',
			} ),
			t( 'edit' ),
			barIcon( 'chevron-right' )
		),
		h(
			'button',
			pick( data.resolve, RESOLVE_ATTRIBUTES, {
				type: 'button',
				class: 'crm-btn crm-btn--secondary crm-btn--sm',
			} ),
			t( 'problem_resolve' )
		)
	);
}

/**
 * Draws the card.
 *
 * @param {Object}   data { flagged, text, trigger, resolve }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The card.
 */
export function problemCard( data, t ) {
	return h(
		'section',
		{
			class:
				'cp-po-side-card cp-po-side-card--problem' +
				( data.flagged ? ' is-flagged' : '' ),
			'aria-labelledby': 'cp-po-side-problem-heading',
		},
		h(
			'div',
			{ class: 'cp-po-side-card__head' },
			h(
				'h2',
				{
					id: 'cp-po-side-problem-heading',
					class: 'cp-po-side-card__title',
				},
				t( 'problem_card_title' )
			),
			headControls( data, t )
		),
		h(
			'div',
			{ class: 'cp-po-side-card__body' },
			data.flagged
				? h( 'p', { class: 'cp-po-side-notes__text' }, data.text )
				: h(
						'p',
						{ class: 'cp-po-side-card__muted' },
						t( 'problem_none' )
					)
		)
	);
}
