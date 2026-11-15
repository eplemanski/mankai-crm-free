/**
 * An expense's row (the loop in mankai_portal_admin_expenses_page(), renderer.php): date, amount in the
 * account's currency, the account with its #id, category, title (cut by PHP) and ID. The row is a button
 * that opens the expense's details (the screen's click, Enter and Space); it keeps the PHP row's hook
 * attribute, which no script reads on this route.
 */
import { h } from '../../shell/dom.js';
import { cell } from '../../kit/cell.js';
import { money } from '../../kit/money.js';

/**
 * One expense's row.
 *
 * @param {Object}   r An expense (expenses.list).
 * @param {Function} t Words.
 * @return {HTMLElement} The `<tr>`.
 */
export function expenseRow( r, t ) {
	const title = h(
		'span',
		{ class: 'cp-ex-account-title' },
		r.account.title
	);
	return h(
		'tr',
		{
			'data-cp-expense-detail': String( r.id ),
			role: 'button',
			tabindex: '0',
			'aria-label': r.label,
		},
		cell(
			{ label: t( 'col_date' ) },
			h( 'span', { class: 'cp-ex-date' }, r.date )
		),
		cell(
			{ cls: 'cpbk-num cp-ex-amount', label: t( 'col_amount' ) },
			money( r.amount )
		),
		cell(
			{ cls: 'cp-ex-account', label: t( 'col_account' ) },
			r.account.id
				? [
						title,
						' ',
						h(
							'span',
							{ class: 'cp-ex-account-meta' },
							'#' + r.account.id
						),
					]
				: title
		),
		cell(
			{ cls: 'cp-ex-category', label: t( 'col_category' ) },
			r.category
		),
		cell( { cls: 'cp-ex-title', label: t( 'col_title' ) }, r.title ),
		cell(
			{ cls: 'cp-ex-id', label: t( 'col_id' ) },
			h( 'span', { class: 'cpbk-id' }, String( r.id ) )
		)
	);
}
