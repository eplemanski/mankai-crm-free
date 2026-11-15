/**
 * The Balance due dialog the Balance group's header opens (mankai_portal_session_render_balance_choice_data(),
 * src/features/sessions/balance-choice.php): what do you want to do (send a payment reminder, record a payment), and
 * the confirm step before a reminder goes out. Drawn hidden from the data PHP made, with the kit's choice dialog
 * (kit/choice-dialog.js); assets/js/choice-dialog.js opens it (it moves it to `<body>`), switches its panes and closes
 * it. The reminder's Send button is screens/sessions/remind.js (the resource's `remind` write).
 */
import { h } from '../../../shell/dom.js';
import { choiceDialog, choiceIcon } from '../../../kit/choice-dialog.js';

/**
 * One card of the first pane: it opens the confirm pane, or hands off to the payment panel and closes the dialog.
 *
 * @param {Object} card { title, text, img, tone, go, disabled, panel }.
 * @return {Object} The kit's card.
 */
function pickCard( card ) {
	const attrs = {};
	if ( card.go ) {
		attrs[ 'data-cp-choice-dialog-go' ] = card.go;
	}
	if ( card.panel ) {
		Object.assign( attrs, {
			class: 'cp-sv-panel-trigger',
			'data-cp-panel': 'payment',
			'data-cp-panel-title': card.panel,
			'data-cp-choice-dialog-close': true,
		} );
	}
	return {
		title: card.title,
		text: card.text,
		img: card.img,
		tone: card.tone,
		disabled: card.disabled,
		attrs,
	};
}

/**
 * The confirm pane: what will happen, the note, then Back and Send reminder.
 *
 * @param {Object} data The part's data.
 * @return {Object} The kit's pane.
 */
function remindPane( data ) {
	const remind = data.remind;
	return {
		name: 'remind',
		title: remind.title,
		lede: remind.sentence,
		body: remind.note
			? [ h( 'p', { class: 'cp-choice-dialog__note' }, remind.note ) ]
			: [],
		footer: [
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--secondary',
					'data-cp-choice-dialog-go': 'pick',
				},
				choiceIcon( 'chevron-left' ),
				h( 'span', {}, remind.back )
			),
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--primary',
					'data-cp-bd-cta': 'pay_reminder',
					'data-cp-na-pay-reminder': '1',
					'data-cp-na-entity-type': 'session',
					'data-cp-na-entity-id': data.session_id,
					'data-cp-na-pay-type': remind.pay_type,
				},
				remind.send
			),
		],
	};
}

/**
 * Draws the dialog.
 *
 * @param {Object} data mankai_app_shape_sessions_part_balance_choice().
 * @return {HTMLElement} `div.cp-choice-dialog`, hidden.
 */
export function balanceChoice( data ) {
	const panes = [
		{
			name: 'pick',
			title: data.pick.title,
			lede: data.pick.lede,
			cards: data.pick.cards.map( pickCard ),
		},
	];
	if ( data.remind ) {
		panes.push( remindPane( data ) );
	}
	return choiceDialog( {
		id: data.id,
		label: data.label,
		close: data.close,
		// The dialog opens from <body>: the session context lets Record a payment open its panel from there.
		attrs: {
			'data-cp-ws-entity-ctx': true,
			'data-cp-entity-type': 'session',
			'data-cp-entity-id': data.session_id,
		},
		panes,
	} );
}
