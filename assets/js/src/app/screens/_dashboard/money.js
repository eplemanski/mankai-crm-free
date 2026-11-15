/**
 * The Money card (mankai_dashboard_overview_render_money(), overview-sections.php): income and expenses by month,
 * the 3 mo / 6 mo / 1 yr switch, and what is outstanding and booked this month. Drawn only when the answer came:
 * someone the finance check refuses gets `forbidden` and no card, as on the PHP page.
 *
 * The switch shows that many months the way the PHP page's script does (dashboard-board.js, setRange): the
 * earlier columns and labels are hidden, and each shown column's bars take the heights PHP worked out for that
 * range (the answer's bars; nothing is measured or scaled here).
 */
import { h } from '../../shell/dom.js';
import { cardHead } from './card.js';
import { ovIcon } from './icons.js';

/**
 * One bar with its amount on top.
 *
 * @param {string} kind   in or out.
 * @param {Object} amount The month's income or expenses (text: the amount on top).
 * @param {number} pct    Its height in percent.
 * @return {HTMLElement} `div.cp-ov-chart__barwrap`.
 */
function bar( kind, amount, pct ) {
	return h(
		'div',
		{ class: 'cp-ov-chart__barwrap cp-ov-chart__barwrap--' + kind },
		h( 'b', { class: 'cp-ov-chart__amt' }, amount.text ),
		h( 'div', {
			class: 'cp-ov-chart__bar cp-ov-chart__bar--' + kind,
			style: 'height: ' + pct + '%',
		} )
	);
}

/**
 * The chart: one column per month (both bars), the months' names, and the plot that holds the columns.
 *
 * @param {Object}   data dashboard.money's data.
 * @param {Function} t    The screen's words.
 * @return {Object} { cols, labels, plot }.
 */
function chart( data, t ) {
	const start = String( data.start );
	const first =
		data.columns.length - Math.min( data.start, data.columns.length );
	const cols = data.columns.map( ( col, i ) =>
		h(
			'div',
			{
				class: 'cp-ov-chart__col',
				'data-income': col.values.income,
				'data-expense': col.values.expense,
				hidden: i < first,
			},
			bar( 'in', col.income, col.bars[ start ].in ),
			bar( 'out', col.expense, col.bars[ start ].out )
		)
	);
	const labels = data.columns.map( ( col, i ) =>
		h(
			'span',
			{ class: col.now ? 'is-now' : null, hidden: i < first },
			col.month
		)
	);
	const plot = h(
		'div',
		{
			class: 'cp-ov-chart__plot',
			role: 'img',
			'aria-label': t( 'aria' + start ),
		},
		h(
			'div',
			{ class: 'cp-ov-chart__grid', 'aria-hidden': 'true' },
			[ 0, 1, 2, 3 ].map( () => h( 'i', { class: 'cp-ov-chart__line' } ) )
		),
		cols
	);
	return { cols, labels, plot };
}

/**
 * The range switch's buttons, the range shown first pressed.
 *
 * @param {Object} data dashboard.money's data.
 * @return {HTMLElement[]} `button.cp-ov-seg__btn` per range.
 */
function rangeButtons( data ) {
	return data.ranges.map( ( range ) =>
		h(
			'button',
			{
				type: 'button',
				class: [
					'cp-ov-seg__btn',
					data.start === range.months ? 'is-on' : '',
				],
				'data-months': String( range.months ),
				'aria-pressed': data.start === range.months ? 'true' : 'false',
			},
			range.label
		)
	);
}

/**
 * Shows a range, as dashboard-board.js setRange() does: earlier months hidden, the shown columns' bars at the
 * heights PHP sent for that range, the button pressed, the lead line and the chart's label changed.
 *
 * @param {Object}   parts  { cols, labels, plot, buttons, lead }.
 * @param {Object}   data   dashboard.money's data.
 * @param {number}   months The range.
 * @param {Function} t      The screen's words.
 */
function showRange( parts, data, months, t ) {
	const key = String( months );
	const from = Math.max( 0, parts.cols.length - months );
	parts.cols.forEach( ( col, i ) => {
		col.hidden = i < from;
		parts.labels[ i ].hidden = i < from;
		if ( i >= from ) {
			const heights = data.columns[ i ].bars[ key ];
			const bars = col.querySelectorAll( '.cp-ov-chart__bar' );
			bars[ 0 ].style.height = heights.in + '%';
			bars[ 1 ].style.height = heights.out + '%';
		}
	} );
	parts.buttons.forEach( ( button, i ) => {
		const on = data.ranges[ i ].months === months;
		button.classList.toggle( 'is-on', on );
		button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
	} );
	parts.lead.textContent = t( 'lead' + key );
	parts.plot.setAttribute( 'aria-label', t( 'aria' + key ) );
}

/**
 * The card's head: the range switch and the way to Money review on its right, the lead line under the title.
 *
 * @param {Object}        data    dashboard.money's data.
 * @param {HTMLElement[]} buttons The range buttons.
 * @param {HTMLElement}   lead    The lead line.
 * @param {Function}      t       The screen's words.
 * @return {HTMLElement} `header.cp-ov-card__head`.
 */
function moneyHead( data, buttons, lead, t ) {
	const head = cardHead( {
		icon: 'dollar',
		tone: 'green',
		title: t( 'money' ),
		desc: '',
		aside: [
			h(
				'div',
				{
					class: 'cp-ov-seg cp-ov-money-range',
					role: 'group',
					'aria-label': t( 'chart_range' ),
				},
				buttons
			),
			data.review_url
				? h(
						'a',
						{
							class: 'cp-ov-iconlink',
							href: data.review_url,
							title: t( 'money_review' ),
							'aria-label': t( 'open_money' ),
						},
						ovIcon( 'chevr' )
					)
				: null,
		],
	} );
	head.querySelector( '.cp-ov-card__heading' ).append( lead );
	return head;
}

/**
 * The legend and the lines under it (Outstanding, Booked this month).
 *
 * @param {Object}   data dashboard.money's data.
 * @param {Function} t    The screen's words.
 * @return {HTMLElement[]} `p.cp-ov-legend`, `ul.cp-ov-figures`.
 */
function moneyFoot( data, t ) {
	const swatch = ( kind, word ) =>
		h(
			'span',
			null,
			h( 'i', { class: 'cp-ov-swatch cp-ov-swatch--' + kind } ),
			word
		);
	return [
		h(
			'p',
			{ class: 'cp-ov-legend' },
			swatch( 'in', t( 'income' ) ),
			swatch( 'out', t( 'expenses' ) )
		),
		h(
			'ul',
			{ class: 'cp-ov-figures', role: 'list' },
			data.lines.map( ( line ) =>
				h(
					'li',
					{ class: 'cp-ov-figures__item' },
					h(
						'a',
						{ class: 'cp-ov-figure', href: line.url },
						h( 'b', { class: 'cp-ov-figure__label' }, line.label ),
						h(
							'span',
							{ class: 'cp-ov-figure__value' },
							line.value
						),
						ovIcon( 'chevr' )
					)
				)
			)
		),
	];
}

/**
 * The Money card.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data dashboard.money's data.
 * @return {HTMLElement} `section.cp-ov-card.cp-ov-card--money`.
 */
export function moneyCard( ctx, data ) {
	const t = ctx.t;
	const parts = chart( data, t );
	parts.buttons = rangeButtons( data );
	parts.lead = h(
		'p',
		{ class: 'cp-ov-card__desc', 'data-money-lead': true },
		t( 'lead' + data.start )
	);
	parts.buttons.forEach( ( button, i ) =>
		ctx.on( button, 'click', () =>
			showRange( parts, data, data.ranges[ i ].months, t )
		)
	);
	return h(
		'section',
		{ class: 'cp-ov-card cp-ov-card--money' },
		moneyHead( data, parts.buttons, parts.lead, t ),
		h(
			'div',
			{ class: 'cp-ov-card__body' },
			data.note ? h( 'p', { class: 'cp-ov-note' }, data.note ) : null,
			h(
				'div',
				{ class: 'cp-ov-chart' },
				parts.plot,
				h( 'div', { class: 'cp-ov-chart__labels' }, parts.labels )
			),
			moneyFoot( data, t )
		)
	);
}
