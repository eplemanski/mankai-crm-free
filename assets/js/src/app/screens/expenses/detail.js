/**
 * An expense's details dialog (mankai_portal_admin_render_expense_detail_html(), payment-records/ajax.php),
 * in the dialog payments share (kit/detail-dialog.js): the hero (amount, date, category), the details, the
 * receipts and files, and Edit expense and Delete (Move to trash when the site keeps no trash for Undo).
 * Edit opens the expense in the editor in place (the PHP page loads ?cp_ex_edit=<id>, which opens it).
 * Delete asks first only when there is no Undo, as the PHP form does.
 */
import { h } from '../../shell/dom.js';
import { detailDialog } from '../../kit/detail-dialog.js';
import { detailSummary } from '../../kit/detail-summary.js';
import { detailBlock } from '../../kit/detail-block.js';
import { confirm } from '../../kit/feedback.js';

/**
 * The delete form the dialog prints (mankai_portal_expense_delete_form()); its submit is the screen's.
 *
 * @param {Object} d The expense (expenses.get).
 * @return {HTMLFormElement} The form.
 */
function deleteForm( d ) {
	const hidden = ( attrs ) =>
		h( 'input', Object.assign( { type: 'hidden' }, attrs ) );
	return h(
		'form',
		{
			method: 'post',
			action: d.delete.action,
			class: 'cp-exp-detail-trash-form',
		},
		hidden( {
			id: 'cp_portal_expense_delete_nonce',
			name: 'cp_portal_expense_delete_nonce',
			value: d.delete.nonce,
		} ),
		hidden( { name: '_wp_http_referer', value: '' } ),
		hidden( { name: 'action', value: 'mankai_portal_delete_expense' } ),
		hidden( { name: 'cp_expense_delete_id', value: String( d.id ) } ),
		h(
			'button',
			{ type: 'submit', class: 'crm-btn crm-btn--danger crm-btn--sm' },
			d.delete.label
		)
	);
}

/**
 * The dialog's body for an expense.
 *
 * @param {Object} d The expense (expenses.get).
 * @return {HTMLElement} The body's root.
 */
function body( d ) {
	return h(
		'div',
		{
			class: 'cp-finance-ajax-shell cp-pay-detail-ajax-root',
			'data-cp-finance-ajax': 'expense-detail',
		},
		detailSummary( d, 'cp-exp-detail-hero' ),
		d.files
			? detailBlock(
					d.files.title,
					d.files.items.map( ( f ) =>
						h(
							'a',
							{ href: f.url, target: '_blank', rel: 'noopener' },
							f.text
						)
					)
				)
			: null,
		h(
			'div',
			{ class: 'cp-exp-detail-actions' },
			h(
				'a',
				{
					class: 'crm-btn crm-btn--primary crm-btn--sm',
					href: d.edit.url,
				},
				d.edit.label
			),
			d.may.delete ? deleteForm( d ) : null
		)
	);
}

/**
 * Makes the dialog's controller.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} jobs { edit( id ), remove( detail, button ) }: what Edit and Delete do.
 * @return {Object} { open( id ), close(), remove() }.
 */
export function createDetail( ctx, jobs ) {
	const t = ctx.t;
	const dialog = detailDialog( ctx, {
		title: t( 'detail_title' ),
		close: t( 'detail_close' ),
		loading: t( 'detail_loading' ),
	} );
	let asked = 0;
	let shown = null;

	ctx.on( dialog.body, 'click', ( event ) => {
		const edit =
			event.target instanceof Element
				? event.target.closest( '.cp-exp-detail-actions a' )
				: null;
		if ( edit && shown ) {
			event.preventDefault();
			dialog.close();
			jobs.edit( shown.id );
		}
	} );
	ctx.on( dialog.body, 'submit', async ( event ) => {
		event.preventDefault();
		const d = shown;
		const ask = d && d.delete.ask;
		if (
			! d ||
			( ask &&
				! ( await confirm( {
					title: ask.title,
					message: ask.message,
					confirmLabel: ask.ok,
					danger: true,
				} ) ) )
		) {
			return;
		}
		jobs.remove( d, event.target.querySelector( 'button' ) );
	} );

	return {
		async open( id ) {
			const mine = ++asked;
			shown = null;
			dialog.open();
			dialog.loading();
			let res;
			try {
				res = await ctx.ask( [
					{
						id: 'get',
						resource: 'expenses',
						op: 'get',
						args: { id },
					},
				] );
			} catch {
				return;
			}
			if ( mine !== asked ) {
				return;
			}
			if ( res.get && res.get.ok ) {
				shown = res.get.data;
				dialog.show( shown.title, body( shown ) );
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
