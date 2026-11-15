/**
 * A payment's details dialog (mankai_portal_admin_render_payment_detail_html(), payment-records/ajax.php):
 * the hero, the list of details, the Stripe and PayPal refund logs and the refund forms, drawn from
 * `payment-records.get` in the shared dialog (kit/detail-dialog.js). A row opens it on click, Enter or
 * Space, as admin-payment-detail.js does on the PHP page.
 */
import { h } from '../../shell/dom.js';
import { detailDialog } from '../../kit/detail-dialog.js';
import { detailSummary } from '../../kit/detail-summary.js';
import { detailBlock } from '../../kit/detail-block.js';
import { money } from '../../kit/money.js';
import { busy } from '../../kit/busy.js';
import { refundBox, runRefund } from './refund.js';
import { readOp, writeOp } from './state.js';

/**
 * The dialog's body for a payment.
 *
 * @param {Object}   d    The payment (payment-records.get).
 * @param {Function} t    Words.
 * @param {Function} idOf ( gateway ) => the refund's request id.
 * @return {HTMLElement} The body's root.
 */
function body( d, t, idOf ) {
	return h(
		'div',
		{
			class: 'cp-finance-ajax-shell cp-pay-detail-ajax-root',
			'data-cp-finance-ajax': 'payment-detail',
		},
		detailSummary( d, '' ),
		d.logs.map( ( log ) =>
			detailBlock(
				log.title,
				log.items.map( ( item ) => [ money( item.amount ), item.tail ] )
			)
		),
		d.refunds.map( ( f ) => refundBox( f, t, idOf( f.gateway ) ) )
	);
}

/**
 * Makes the dialog's controller.
 *
 * @param {Object}   ctx      The screen's context.
 * @param {Object}   ids      The screen's ActionIds (a refund keeps its id until a definitive answer).
 * @param {Function} onRefund Called after a refund was applied (the list behind is asked again).
 * @return {Object} { open( id ), close(), remove() }.
 */
export function createDetail( ctx, ids, onRefund ) {
	const t = ctx.t;
	const dialog = detailDialog( ctx, {
		title: t( 'detail_title' ),
		close: t( 'detail_close' ),
		loading: t( 'detail_loading' ),
	} );
	let asked = 0;
	let shown = null;
	const action = ( gateway ) =>
		JSON.stringify( [ 'refund', shown ? shown.id : 0, gateway ] );

	const show = ( d ) => {
		shown = d;
		dialog.show(
			d.title,
			body( d, t, ( g ) => ids.of( action( g ) ) )
		);
	};

	const write = ( gateway, amount, button ) =>
		busy( button, () =>
			ctx
				.ask(
					writeOp(
						'refund',
						{
							id: shown.id,
							gateway,
							amount,
							version: shown.version,
						},
						// Another amount is another refund: never the first one's kept answer (review 4, finding 1).
						ids.of( action( gateway ), {
							amount,
							version: shown.version,
						} )
					)
				)
				.then( ( answer ) => {
					ids.settle( action( gateway ), answer );
					return answer;
				} )
				.catch( () => null )
		);

	ctx.on( dialog.body, 'submit', ( event ) => {
		const form = event.target;
		if ( ! shown || ! ( form instanceof HTMLFormElement ) ) {
			return;
		}
		event.preventDefault();
		runRefund( ctx, form, shown, write, ( answer ) => {
			show( answer.data );
			if ( answer.meta && answer.meta.notice ) {
				onRefund();
			}
		} );
	} );

	return {
		async open( id ) {
			const mine = ++asked;
			shown = null;
			dialog.open();
			dialog.loading();
			let res;
			try {
				res = await ctx.ask( readOp( 'get', { id } ) );
			} catch {
				return;
			}
			if ( mine !== asked ) {
				return;
			}
			if ( res.get && res.get.ok ) {
				show( res.get.data );
			} else {
				dialog.error(
					res.get && res.get.error && res.get.error.message
						? res.get.error.message
						: t( 'detail_error' )
				);
			}
		},
		close: () => dialog.close(),
		remove: () => dialog.remove(),
	};
}
