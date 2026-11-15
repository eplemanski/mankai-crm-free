/**
 * The refund forms in a payment's details dialog (payment-detail-sections.php: Issue Stripe refund with
 * the amount, Issue PayPal refund for the whole balance) and what pressing one does, as
 * admin-payment-detail.js does it on the PHP page: the browser's own check of the amount (the field's min,
 * max and step), the CRM's confirm dialog, the button saying Processing… while it runs, then a toast and a
 * line under the form. The refund itself is the resource's `refund`, which calls the gateway's own refund
 * function; its hidden field holds the request id that is also the gateway's idempotency key.
 */
import { h } from '../../shell/dom.js';
import { confirm, toast } from '../../kit/feedback.js';

/**
 * One gateway's form.
 *
 * @param {Object} f         The form's data (payment-records.get refunds[]).
 * @param {Object} t         Words.
 * @param {string} requestId The refund's request id.
 * @return {HTMLElement} `div.cp-pay-detail-refund-box`.
 */
export function refundBox( f, t, requestId ) {
	const stripe = 'stripe' === f.gateway;
	const g = stripe ? 'stripe' : 'paypal';
	return h(
		'div',
		{ class: 'cp-pay-detail-refund-box' },
		h( 'p', { class: 'cp-pay-detail-refunds__title' }, f.title ),
		h( 'p', { class: 'description cp-pay-detail-refund-hint' }, f.hint ),
		f.note
			? h(
					'p',
					{
						class: 'description cp-pay-detail-refund-hint cp-pay-detail-refund-hint--tight-bottom',
					},
					f.note
				)
			: null,
		h(
			'form',
			{
				id: 'cp-' + g + '-refund-form',
				class: 'cp-' + g + '-refund-form',
				'data-cp-payment-id': String( f.payment ),
				'data-cp-max-cents': String( f.cap ),
				'data-cp-minor-decimals': String( f.decimals ),
			},
			h( 'input', {
				type: 'hidden',
				name: stripe
					? 'cp_stripe_refund_idempotency'
					: 'cp_paypal_refund_request_id',
				value: requestId,
				autocomplete: 'off',
			} ),
			stripe
				? [
						h(
							'label',
							{ for: 'cp-stripe-refund-amount' },
							t( 'refund_amount' )
						),
						h( 'input', {
							type: 'number',
							id: 'cp-stripe-refund-amount',
							name: 'amount',
							min: f.step,
							step: f.step,
							max: f.max,
							value: f.max,
							required: true,
						} ),
					]
				: null,
			h(
				'div',
				{ class: 'cp-pay-detail-refund-actions' },
				h(
					'button',
					{
						type: 'submit',
						class: stripe
							? 'crm-btn crm-btn--primary crm-btn--sm'
							: 'crm-btn crm-btn--danger crm-btn--sm',
					},
					stripe ? t( 'refund_stripe' ) : t( 'refund_paypal' )
				)
			),
			h( 'p', {
				class: 'cp-pay-detail-refund-msg',
				id: 'cp-' + g + '-refund-msg',
				hidden: true,
			} )
		)
	);
}

/**
 * Says how a refund went under its form.
 *
 * @param {HTMLFormElement} form The form.
 * @param {string}          text The words ('' hides the line).
 */
function say( form, text ) {
	const line = form.querySelector( '.cp-pay-detail-refund-msg' );
	line.hidden = '' === text;
	line.className = 'cp-pay-detail-refund-msg' + ( text ? ' is-error' : '' );
	line.textContent = text;
}

/**
 * Handles a refund form's submit: confirm, then the write; the answer is shown in the dialog.
 *
 * @param {Object}          ctx    The screen's context.
 * @param {HTMLFormElement} form   The form.
 * @param {Object}          detail The dialog's data (id, version).
 * @param {Function}        write  ( gateway, amount ) => Promise of the write's answer, or undefined when a
 *                                 refund was already being sent.
 * @param {Function}        done   ( answer ) => void: the dialog redraws from a refund that was applied.
 */
export async function runRefund( ctx, form, detail, write, done ) {
	const t = ctx.t;
	const stripe = 'cp-stripe-refund-form' === form.id;
	const yes = await confirm( {
		title: stripe ? t( 'refund_stripe_title' ) : t( 'refund_paypal_title' ),
		message: stripe ? t( 'refund_stripe_ask' ) : t( 'refund_paypal_ask' ),
		confirmLabel: t( 'refund_confirm' ),
		cancelLabel: t( 'refund_cancel' ),
		danger: true,
	} );
	if ( ! yes || ! form.isConnected ) {
		return;
	}
	const button = form.querySelector( 'button[type="submit"]' );
	const label = button.textContent;
	button.textContent = t( 'refund_working' );
	say( form, '' );
	const amount = stripe
		? form.querySelector( '#cp-stripe-refund-amount' ).value
		: '';
	const answer = await write( stripe ? 'stripe' : 'paypal', amount, button );
	button.textContent = label;
	if ( undefined === answer ) {
		return;
	}
	if ( answer && answer.ok ) {
		toast( {
			variant: 'destructive',
			title: t( 'refund_done_title' ),
			message: answer.meta.notice,
		} );
		done( answer );
		return;
	}
	const message =
		answer && answer.error ? answer.error.message : t( 'refund_failed' );
	toast( {
		variant: 'error',
		title: t( 'refund_failed_title' ),
		message,
		suggestion: t( 'refund_try_again' ),
	} );
	if ( answer && answer.error && answer.error.current ) {
		done( { ok: true, data: answer.error.current, meta: {} } );
		return;
	}
	say( form, message );
}
