/**
 * The value card's Add to balance (mankai_portal_session_unbilled_markup(), src/features/sessions/addon-billing.php):
 * for add-ons the session never billed, a button and the confirm dialog it opens (the kit's choice dialog, opened by
 * the shell's choice-dialog.js), which says in PHP's words what the client will then owe and that nobody is emailed.
 * Confirming is the resource's `bill` write, which does what the admin-post handler does and answers with the
 * view as it now is. The sentence arrives finished: nothing here adds, rounds or formats an amount.
 */
import { h } from '../../../shell/dom.js';
import { choiceDialog, ownedByScreen } from '../../../kit/choice-dialog.js';
import { runOnSession } from '../write.js';

/**
 * The button, then the dialog.
 *
 * @param {Object}   unbilled { dialog (its id), text (the sentence) }.
 * @param {Function} t        The screen's words.
 * @return {Array<HTMLElement>} `div.cp-sv-summary__unbilled`, then the hidden dialog.
 */
export function billAddons( unbilled, t ) {
	return [
		h(
			'div',
			{ class: 'cp-sv-summary__unbilled' },
			h(
				'button',
				{
					type: 'button',
					class: 'crm-btn crm-btn--secondary crm-btn--sm',
					'data-cp-choice-dialog-open': unbilled.dialog,
				},
				t( 'bill_button' )
			)
		),
		choiceDialog( {
			id: unbilled.dialog,
			label: t( 'bill_button' ),
			close: t( 'close' ),
			panes: [
				{
					name: 'confirm',
					title: t( 'bill_title' ),
					lede: unbilled.text,
					body: h(
						'p',
						{ class: 'cp-choice-dialog__note' },
						t( 'bill_note' )
					),
					footer: h(
						'form',
						{
							class: 'cp-choice-dialog__footer-form',
							method: 'post',
						},
						h(
							'button',
							{
								type: 'button',
								class: 'crm-btn crm-btn--secondary',
								'data-cp-choice-dialog-close': true,
							},
							t( 'cancel' )
						),
						h(
							'button',
							{
								type: 'submit',
								class: 'crm-btn crm-btn--primary',
							},
							t( 'bill_button' )
						)
					),
				},
			],
		} ),
	];
}

/**
 * The dialog's confirm: the write, then the dialog goes (the view is drawn again with the new balance).
 *
 * @param {Object}  ctx    The screen's context.
 * @param {Object}  ws     The workspace.
 * @param {Element} button The confirm button (submit).
 */
async function bill( ctx, ws, button ) {
	const dialog = button.closest( '.cp-choice-dialog' );
	const answer = await runOnSession( ctx, ws, 'bill', {}, button );
	if ( ! answer || ! answer.ok || ! dialog ) {
		return;
	}
	const choice = ctx.root.ownerDocument.defaultView.mankaiChoiceDialog;
	if ( choice ) {
		choice.close( dialog.id );
	}
	dialog.remove();
}

/**
 * Takes the dialog's confirm (its form's submit, as on the PHP page), by delegation on the document: choice-dialog.js
 * moves an open dialog to `<body>`, out of the screen's root, so the form is the screen's by kit/choice-dialog.js
 * ownedByScreen().
 *
 * @param {Object} ctx The screen's context.
 * @param {Object} ws  The workspace.
 */
export function bindBillAddons( ctx, ws ) {
	ctx.on( ctx.root.ownerDocument, 'submit', ( event ) => {
		const form = event.target;
		const dialog =
			form.closest &&
			form.closest( '.cp-choice-dialog[id^="cp-sv-bill-addons-"]' );
		if ( dialog && ownedByScreen( ctx.root, form ) ) {
			event.preventDefault();
			bill( ctx, ws, form.querySelector( '[type="submit"]' ) );
		}
	} );
}
