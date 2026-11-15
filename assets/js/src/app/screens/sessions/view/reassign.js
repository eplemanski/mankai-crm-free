/**
 * The Actions menu's Move to another client row and the dialog it opens (mankai_session_reassign_menu_item(),
 * src/features/sessions/reassign-client.php): who is this session for (the shared client picker), then the question
 * with the client's name and whether to email them their booking confirmation. Drawn from the data PHP made, hidden,
 * with the kit's choice dialog and client picker; assets/js/choice-dialog.js opens it and switches its panes, and
 * screens/sessions/reassign.js takes the pick and the send (the resource's `reassign` write).
 */
import { h } from '../../../shell/dom.js';
import { choiceDialog, choiceIcon } from '../../../kit/choice-dialog.js';
import { clientPicker } from '../../../kit/client-picker.js';
import { menuRow } from '../../../kit/actions-menu.js';

const FORM = 'cp-sv-reassign-form';

/**
 * The pick step's body: the form the confirm step sends, with the picker in it.
 *
 * @param {Object} data The part's data.
 * @return {HTMLElement[]} The body.
 */
function pickBody( data ) {
	const picker = data.pick.picker;
	return [
		h(
			'form',
			{
				method: 'post',
				action: data.form_url,
				id: FORM,
				class: 'cp-sv-reassign-form',
				'data-cp-session-reassign-form': true,
			},
			h( 'input', {
				type: 'hidden',
				name: 'action',
				value: 'mankai_session_reassign_client',
			} ),
			h( 'input', { type: 'hidden', name: 'cp_sr_nonce', value: '' } ),
			h( 'input', {
				type: 'hidden',
				name: 'session_id',
				value: data.session_id,
			} ),
			clientPicker( {
				id: picker.id,
				name: picker.name,
				mode: 'choose',
				placeholder: picker.placeholder,
				label: picker.label,
				listLabel: picker.list_label,
				strings: picker.strings,
				people: picker.people,
			} )
		),
	];
}

/**
 * The confirm question: the session's name, the old client and the new one in bold.
 *
 * @param {Array} pieces { text, strong, to }.
 * @return {Array} Text and `strong` elements.
 */
function question( pieces ) {
	return pieces.map( ( piece ) =>
		piece.strong
			? h(
					'strong',
					{ 'data-cp-session-reassign-to': piece.to ? true : null },
					piece.text
				)
			: piece.text
	);
}

/**
 * The confirm step's body.
 *
 * @param {Object} c data.confirm.
 * @return {HTMLElement[]} The body.
 */
function confirmBody( c ) {
	return [
		h( 'p', { class: 'cp-choice-dialog__note' }, c.note ),
		h(
			'label',
			{ class: 'crm-switch cp-sv-reassign-email' },
			h( 'span', { class: 'crm-switch__text' }, c.email ),
			h( 'input', {
				class: 'crm-switch__input',
				type: 'checkbox',
				role: 'switch',
				name: 'send_email',
				value: '1',
				form: FORM,
				checked: c.email_on ? true : null,
			} ),
			h( 'span', { class: 'crm-switch__track', 'aria-hidden': 'true' } )
		),
		h( 'p', {
			class: 'cp-choice-dialog__note',
			role: 'alert',
			'data-cp-session-reassign-error': true,
			hidden: true,
		} ),
	];
}

/**
 * Draws the row and the dialog.
 *
 * @param {Object} data mankai_app_shape_sessions_part_reassign().
 * @return {DocumentFragment} The menu row, then the hidden dialog.
 */
export function reassignPart( data ) {
	const frag = document.createDocumentFragment();
	frag.append(
		menuRow( {
			kind: 'button',
			label: data.row.label,
			icon: data.row.icon,
			danger: false,
			attrs: {
				'data-cp-choice-dialog-open': data.id,
				'aria-haspopup': 'dialog',
			},
		} )
	);
	const c = data.confirm;
	frag.append(
		choiceDialog( {
			id: data.id,
			label: data.row.label,
			close: data.close,
			attrs: { 'data-cp-session-reassign': data.session_id },
			panes: [
				{
					name: 'pick',
					title: data.pick.title,
					lede: data.pick.lede,
					pinned: true,
					body: pickBody( data ),
					footer: [
						h(
							'button',
							{
								type: 'button',
								class: 'crm-btn crm-btn--secondary',
								'data-cp-choice-dialog-close': true,
							},
							data.pick.cancel
						),
						h(
							'button',
							{
								type: 'button',
								class: 'crm-btn crm-btn--primary',
								'data-cp-choice-dialog-go': 'confirm',
								'data-cp-session-reassign-next': true,
								disabled: true,
							},
							h( 'span', {}, data.pick.next ),
							choiceIcon( 'chevron-right' )
						),
					],
				},
				{
					name: 'confirm',
					title: c.title,
					lede: question( c.question ),
					body: confirmBody( c ),
					footer: [
						h(
							'button',
							{
								type: 'button',
								class: 'crm-btn crm-btn--secondary',
								'data-cp-choice-dialog-go': 'pick',
							},
							choiceIcon( 'chevron-left' ),
							h( 'span', {}, c.back )
						),
						h(
							'button',
							{
								type: 'submit',
								form: FORM,
								class: 'crm-btn crm-btn--success',
								'data-cp-session-reassign-go': true,
								'data-cp-session-reassign-busy': c.busy,
							},
							choiceIcon( 'check' ),
							h( 'span', {}, c.move )
						),
					],
				},
			],
		} )
	);
	return frag;
}
