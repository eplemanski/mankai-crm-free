/**
 * The print order view's hero client half (mankai_workspace_porders_render_hero_client(), src/features/print-orders/
 * view-parts.php): the avatar, the name (a link to the client when there is one), the email line, and the Rush chip
 * with the Archived chip. The chip is drawn with the attributes the PHP page prints on it, so the press reads the same
 * order, flag, value and nonce from it (actions.js).
 *
 *   <div class="cp-po-identity__who"><span class="cp-ws-pod__avatar" aria-hidden="true">(avatar)</span>
 *     <div class="cp-ws-pod__who-main"><h2 class="cp-ws-pod__title">[<a class="cp-ws-pod__client-link" href>name</a>|name]</h2>
 *       [<p class="cp-ws-pod__head-meta"><span>email</span></p>]
 *       <div class="cp-ws-pod__chips"><button type="button" class="cp-ws-row__flag cp-ws-row__flag--rush cp-po-rush-chip is-on|is-off"
 *         data-cp-ws-porder-flag data-cp-flag-value data-cp-porder data-cp-nonce aria-pressed>Rush</button>
 *         [<span class="cp-ws-row__flag cp-ws-row__flag--muted">Archived</span>]</div></div></div>
 */
import { h } from '../../../shell/dom.js';
import { avatar } from '../../../kit/avatar.js';
import { partUrl } from '../../../kit/part-attrs.js';

/** The chip's attributes: the only names taken from the data (the shaper sends the same list). */
const CHIP_ATTRIBUTES = [
	'data-cp-ws-porder-flag',
	'data-cp-flag-value',
	'data-cp-porder',
	'data-cp-nonce',
	'aria-pressed',
];

/**
 * Whether an address is an http(s) one.
 *
 * @param {string} url The address.
 * @return {boolean} True when it may be a link.
 */
function webAddress( url ) {
	try {
		return [ 'http:', 'https:' ].includes( new URL( url ).protocol );
	} catch {
		return false;
	}
}

/**
 * The Rush chip.
 *
 * @param {Object}   chip { on, attrs }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The button.
 */
function rushChip( chip, t ) {
	const attrs = { type: 'button' };
	attrs.class =
		'cp-ws-row__flag cp-ws-row__flag--rush cp-po-rush-chip ' +
		( chip.on ? 'is-on' : 'is-off' );
	CHIP_ATTRIBUTES.forEach( ( name ) => {
		if ( 'string' === typeof chip.attrs[ name ] ) {
			attrs[ name ] = chip.attrs[ name ];
		}
	} );
	return h( 'button', attrs, t( 'rush' ) );
}

/**
 * Draws the client half.
 *
 * @param {Object}   data { avatar, name, href, email, chip, archived }.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement} The block.
 */
export function heroClient( data, t ) {
	return h(
		'div',
		{ class: 'cp-po-identity__who' },
		h(
			'span',
			{ class: 'cp-ws-pod__avatar', 'aria-hidden': 'true' },
			avatar( data.avatar )
		),
		h(
			'div',
			{ class: 'cp-ws-pod__who-main' },
			h(
				'h2',
				{ class: 'cp-ws-pod__title' },
				webAddress( data.href )
					? h(
							'a',
							{
								class: 'cp-ws-pod__client-link',
								href: partUrl( data.href ),
							},
							data.name
						)
					: data.name
			),
			'' !== data.email
				? h(
						'p',
						{ class: 'cp-ws-pod__head-meta' },
						h( 'span', null, data.email )
					)
				: null,
			h(
				'div',
				{ class: 'cp-ws-pod__chips' },
				rushChip( data.chip, t ),
				data.archived
					? h(
							'span',
							{ class: 'cp-ws-row__flag cp-ws-row__flag--muted' },
							t( 'archived' )
						)
					: null
			)
		)
	);
}
