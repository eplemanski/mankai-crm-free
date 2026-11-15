/**
 * The Gift cards page's two dialogs (renderer.php, mankai_portal_admin_gift_cards_render_modal_embed()), opened as the
 * page's script opens them (gift-cards.js):
 *
 * - Create gift card: an amount (50 to start) and an optional recipient email. ×, Cancel, the overlay and Escape ask
 *   first when a field was changed, and Leave puts the fields back as they were (the page's unsaved guard, compare and
 *   restore modes). After a card is made the fields start again, as after the page's reload.
 * - Usage history: the card's uses, newest first, each with its date, the amount (minus for spent, plus for what came
 *   back), the balance after it and its note, every amount formatted by PHP in the card's currency.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { overlayDialog } from '../../kit/overlay-dialog.js';
import { confirm } from '../../kit/feedback.js';

/**
 * The guard's question before a changed dialog closes.
 *
 * @param {Function} t Words.
 * @return {Promise<boolean>} True to leave.
 */
const askToLeave = ( t ) =>
	confirm( {
		title: t( 'guard_title' ),
		message: t( 'guard_message' ),
		confirmLabel: t( 'guard_leave' ),
		cancelLabel: t( 'guard_stay' ),
		danger: true,
	} );

/**
 * The create dialog.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Function} onSave ( { amount, recipient_email }, button ) => Promise<Object|null|undefined>: the answer.
 * @return {Object} { overlay, open(), close(), dirty() }.
 */
export function createDialog( ctx, onSave ) {
	const t = ctx.t;
	const amount = h( 'input', {
		type: 'number',
		id: 'cpGcAmt',
		min: '1',
		step: '0.01',
		value: '50',
	} );
	const email = h( 'input', {
		type: 'email',
		id: 'cpGcEmail',
		placeholder: t( 'email_placeholder' ),
	} );
	const cancel = h(
		'button',
		{ type: 'button', class: 'crm-btn crm-btn--secondary' },
		t( 'cancel' )
	);
	const create = h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--success',
			id: 'cpGcCreateBtn',
		},
		t( 'create' )
	);
	let start = [ '50', '' ];
	const now = () => [ amount.value, email.value ];
	const dirty = () =>
		box.isOpen() && now().join( '\u0001' ) !== start.join( '\u0001' );
	const reset = ( values ) => {
		amount.value = values[ 0 ];
		email.value = values[ 1 ];
	};
	const box = overlayDialog( ctx, {
		id: 'cp-gc-overlay',
		family: 'gc',
		titleId: 'cp-gc-create-title',
		title: t( 'create_title' ),
		lede: t( 'create_lede' ),
		closeLabel: t( 'close' ),
		hidden: true,
		body: [
			h(
				'div',
				{ class: 'cp-gc-mfield' },
				h( 'label', { for: 'cpGcAmt' }, t( 'amount_label' ) ),
				amount
			),
			h(
				'div',
				{ class: 'cp-gc-mfield' },
				h( 'label', { for: 'cpGcEmail' }, t( 'email_label' ) ),
				email,
				h( 'small', null, t( 'email_hint' ) )
			),
		],
		footer: [ cancel, create ],
		mayClose: async () => {
			if ( ! dirty() ) {
				return true;
			}
			const leave = await askToLeave( t );
			if ( leave ) {
				reset( start ); // Leave puts the fields back as they were.
			}
			return leave;
		},
	} );
	ctx.on( cancel, 'click', () => box.requestClose() );
	ctx.on( create, 'click', async () => {
		const answer = await onSave(
			{ amount: amount.value, recipient_email: email.value.trim() },
			create
		);
		if ( answer && answer.ok ) {
			box.close();
			reset( [ '50', '' ] );
		}
	} );
	return {
		overlay: box.overlay,
		open() {
			start = now();
			box.open();
		},
		close: () => box.close(),
		dirty,
	};
}

/**
 * One use of a card.
 *
 * @param {Function} t Words.
 * @param {Object}   u { date, credit, amount: money, balance: money, note }.
 * @return {HTMLElement} `article.cp-gc-history-card`.
 */
function useCard( t, u ) {
	return h(
		'article',
		{ class: 'cp-gc-history-card', role: 'listitem' },
		h(
			'div',
			{ class: 'cp-gc-history-card__top' },
			h( 'time', { class: 'cp-gc-history-card__date' }, u.date ),
			h(
				'span',
				{
					class: [
						'cp-gc-history-card__amount',
						u.credit
							? 'cp-gc-history-card__amount--credit'
							: 'cp-gc-history-card__amount--debit',
					],
				},
				u.amount.text
			)
		),
		h(
			'div',
			{ class: 'cp-gc-history-card__meta' },
			h(
				'span',
				{ class: 'cp-gc-history-card__balance-label' },
				t( 'hist_balance_after' )
			),
			' ',
			h(
				'span',
				{ class: 'cp-gc-history-card__balance' },
				u.balance.text
			)
		),
		u.note ? h( 'p', { class: 'cp-gc-history-card__note' }, u.note ) : null
	);
}

/**
 * The history dialog.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { overlay, open( row ), close() }.
 */
export function historyDialog( ctx ) {
	const t = ctx.t;
	const list = h( 'div', {
		class: 'cp-gc-history',
		id: 'cp-gc-hist-body',
		role: 'list',
	} );
	const done = h(
		'button',
		{ type: 'button', class: 'crm-btn crm-btn--secondary' },
		t( 'close' )
	);
	const box = overlayDialog( ctx, {
		id: 'cp-gc-hist-overlay',
		family: 'gc',
		extra: 'cp-gc-modal--history',
		titleId: 'cp-gc-hist-title',
		title: t( 'hist_title' ),
		lede: t( 'hist_lede' ),
		closeLabel: t( 'close' ),
		hidden: true,
		body: [ list ],
		footer: [ done ],
	} );
	ctx.on( done, 'click', () => box.close() );
	return {
		overlay: box.overlay,
		open( row ) {
			replaceKids(
				list,
				row.history.length
					? h(
							'div',
							{ class: 'cp-gc-history-list' },
							row.history.map( ( u ) => useCard( t, u ) )
						)
					: h(
							'p',
							{ class: 'cp-gc-history-empty', role: 'status' },
							t( 'hist_empty' )
						)
			);
			box.open();
		},
		close: () => box.close(),
	};
}
