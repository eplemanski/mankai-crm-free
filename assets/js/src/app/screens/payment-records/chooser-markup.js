/**
 * The Record a payment dialog's markup (mankai_portal_payment_chooser_render_dialog() and its panes,
 * payment-chooser-dialog.php): the shared choice dialog with "Who paid?" (the shared client picker, flat,
 * searching as the person types) and "What is it for?" (the list the second step fills, its note, the way
 * out to an invoice).
 */
import { h } from '../../shell/dom.js';
import { choiceDialog } from '../../kit/choice-dialog.js';
import { clientPicker } from '../../kit/client-picker.js';
import { chooserIcon } from './chooser-items.js';

export const CHOOSER_ID = 'cp-pay-chooser';

/**
 * The step line before a pane's instruction.
 *
 * @param {Function} t Words.
 * @param {number}   n The step.
 * @return {HTMLElement} `span.cp-pay-chooser__step`.
 */
const step = ( t, n ) =>
	h( 'span', { class: 'cp-pay-chooser__step' }, t( 'chooser_step_' + n ) );

/**
 * A secondary footer button.
 *
 * @param {Object} attrs Its attributes.
 * @param {...*}   kids  Its contents.
 * @return {HTMLElement} The button.
 */
const secondary = ( attrs, ...kids ) =>
	h(
		'button',
		Object.assign(
			{ type: 'button', class: 'crm-btn crm-btn--secondary' },
			attrs
		),
		kids
	);

/**
 * "Who paid?".
 *
 * @param {Function} t Words.
 * @return {Object} The pane.
 */
function whoPane( t ) {
	return {
		name: 'who',
		title: t( 'chooser_who' ),
		lede: [ step( t, 1 ), ' ' + t( 'chooser_who_lede' ) ],
		pinned: true,
		bleed: true,
		body: [
			clientPicker( {
				id: 'cp-pay-chooser-q',
				mode: 'go',
				variant: 'flat',
				remote: true,
				firstActive: true,
				icon: false,
				placeholder: t( 'chooser_search' ),
				label: t( 'chooser_search' ),
				listLabel: t( 'chooser_clients' ),
				strings: t( 'chooser_picker' ),
			} ),
			// Clicked by the screen to move on once a client is chosen.
			h( 'button', {
				type: 'button',
				hidden: true,
				'data-cp-choice-dialog-go': 'what',
				id: 'cp-pay-chooser-go-what',
			} ),
		],
		footer: secondary(
			{ 'data-cp-choice-dialog-close': true },
			t( 'chooser_cancel' )
		),
	};
}

/**
 * "What is it for?".
 *
 * @param {Function} t Words.
 * @return {Object} The pane.
 */
function whatPane( t ) {
	return {
		name: 'what',
		title: t( 'chooser_what' ),
		lede: [
			step( t, 2 ),
			' ',
			h( 'span', { id: 'cp-pay-chooser-what-lede' } ),
		],
		pinned: true,
		bleed: true,
		body: [
			h(
				'div',
				{ class: 'cp-pay-chooser__results' },
				h( 'ul', {
					class: 'cp-pay-chooser__list',
					id: 'cp-pay-chooser-items',
					role: 'listbox',
					tabindex: '0',
					'aria-label': t( 'chooser_items_label' ),
				} ),
				h( 'p', {
					class: 'cp-pay-chooser__note',
					id: 'cp-pay-chooser-items-note',
					role: 'status',
					hidden: true,
				} )
			),
			h( 'p', {
				class: 'cp-pay-chooser__help',
				id: 'cp-pay-chooser-out-text',
				hidden: true,
			} ),
		],
		footer: [
			secondary(
				{ 'data-cp-choice-dialog-go': 'who' },
				chooserIcon( 'chevron-left' ),
				h( 'span', null, t( 'chooser_back' ) )
			),
			h( 'a', {
				class: 'crm-btn crm-btn--secondary',
				id: 'cp-pay-chooser-new-invoice',
				href: '#',
				hidden: true,
			} ),
		],
	};
}

/**
 * The dialog.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} The dialog, hidden.
 */
export function chooserMarkup( t ) {
	return choiceDialog( {
		id: CHOOSER_ID,
		label: t( 'chooser_label' ),
		closeLabel: t( 'chooser_close' ),
		panes: [ whoPane( t ), whatPane( t ) ],
	} );
}
