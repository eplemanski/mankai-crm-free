/**
 * Quick actions (mankai_dashboard_overview_render_quick_actions(), quick-actions.php): the things a studio starts
 * most. An action carries the one attribute a shell script opens its window for (data-cp-open-add-client,
 * data-cp-choice-dialog-open, data-cp-open-quick-expense); those scripts own the click. Under the list: the
 * payment reminders offer while it is due (a form that posts to admin-post, as on the PHP page), then the
 * `quick-actions-footer` slot, where a paid module draws what it adds through the PHP page's
 * mankai_dashboard_overview_quick_actions_footer action. After the card: the New session choice.
 */
import { h } from '../../shell/dom.js';
import { choiceDialog } from '../../kit/choice-dialog.js';
import { cardHead } from './card.js';
import { ovIcon } from './icons.js';
import { remindRow } from './remind.js';

/**
 * One action.
 *
 * @param {Object} action An item of dashboard.actions.
 * @return {HTMLElement} `li`.
 */
function actionItem( action ) {
	const attr = action.attr ? { [ action.attr.name ]: action.attr.value } : {};
	return h(
		'li',
		null,
		h(
			'a',
			{
				class: 'cp-ov-action cp-ov-action--' + action.tone,
				href: action.url,
				...attr,
			},
			ovIcon( action.icon, 1.8 ),
			h( 'span', null, action.label )
		)
	);
}

/**
 * The payment reminders offer: what reminders do, and Turn on, a form that posts to the offer's own handler
 * (it checks the nonce and the permission, then comes back to this page).
 *
 * @param {Object} offer dashboard.actions' reminder.
 * @param {Window} win   The window (the form's referer is this page's address).
 * @return {HTMLElement} `div.cp-ov-remind`.
 */
function reminderOffer( offer, win ) {
	const hidden = ( name, value ) =>
		h( 'input', { type: 'hidden', name, value } );
	return remindRow(
		{
			id: 'cp-ov-pay-reminders',
			icon: 'bell',
			title: offer.title,
			desc: offer.desc,
		},
		h(
			'form',
			{
				class: 'cp-ov-remind__form',
				method: 'post',
				action: offer.action_url,
			},
			// The staff router's referer mark, which the shell adds to every admin-post form it prints.
			hidden( '_cp_admin_portal_referer', '1' ),
			hidden( 'action', offer.action ),
			hidden( '_wpnonce', offer.nonce ),
			hidden(
				'_wp_http_referer',
				win.location.pathname + win.location.search
			),
			h(
				'button',
				{
					type: 'submit',
					class: 'crm-btn crm-btn--success crm-btn--sm',
					name: 'cp_choice',
					value: 'on',
					'aria-label': offer.aria,
				},
				offer.button
			)
		)
	);
}

/**
 * The Quick actions card, and the New session choice after it.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data dashboard.actions' data.
 * @return {Array<HTMLElement>} The card (none without actions) and the choice dialog (none without New session).
 */
export function actionsCard( ctx, data ) {
	const t = ctx.t;
	if ( ! data.items.length ) {
		return [];
	}
	const win = ctx.root.ownerDocument.defaultView;
	const card = h(
		'section',
		{ class: 'cp-ov-card cp-ov-card--actions' },
		cardHead( {
			icon: 'plus',
			tone: 'slate',
			title: t( 'actions' ),
			desc: t( 'actions_desc' ),
			aside: null,
		} ),
		h(
			'div',
			{ class: 'cp-ov-card__body cp-ov-actions' },
			h(
				'ul',
				{ class: 'cp-ov-actions__list' },
				data.items.map( actionItem )
			),
			data.reminder ? reminderOffer( data.reminder, win ) : null,
			ctx.slots ? ctx.slots.get( 'quick-actions-footer' ) : null
		)
	);
	return data.choice ? [ card, choiceDialog( data.choice ) ] : [ card ];
}
