/**
 * The date range form inside a When column filter (KIT-CATALOG section 10). Its behaviour (the
 * calendar tiles, typed days, quick choices, the check on Apply) is the existing date-range-picker.js,
 * reused: its data-cp-date-* hooks stay. Today, the first day of the week, the days as words and the
 * quick ranges all come from PHP (site clock and time zone). It is an ordinary GET form: the router
 * submits it in place. The live-list hook (data-cp-live-form) is left out.
 *
 * Markup only, behaviour elsewhere: when the app takes this behaviour over, this part is where it goes.
 */
import { h } from '../shell/dom.js';

/**
 * A hidden field.
 *
 * @param {string} name  Name.
 * @param {string} value Value.
 * @param {Object} more  More attributes.
 * @return {HTMLElement} The input.
 */
const hidden = ( name, value, more ) =>
	h( 'input', Object.assign( { type: 'hidden', name, value }, more ) );

/**
 * One of the two typed days.
 *
 * @param {string} key   The column's key.
 * @param {string} which from or to.
 * @param {string} label Its label.
 * @param {string} hint  Its placeholder.
 * @param {string} text  The day as words.
 * @return {HTMLElement} The field.
 */
function dayField( key, which, label, hint, text ) {
	const id = 'cp-dr-' + key + '-' + which;
	return h(
		'div',
		{ class: 'cp-date-range__field' },
		h( 'label', { class: 'cp-date-range__label', for: id }, label ),
		h( 'input', {
			type: 'text',
			class: 'crm-field__input cp-date-range__input',
			id,
			'data-cp-date-input': which,
			value: text || '',
			placeholder: hint,
			autocomplete: 'off',
			spellcheck: 'false',
		} )
	);
}

/**
 * The quick choices: Today, Last 7 days, … from the studio's clock; the one that is the range is on.
 *
 * @param {Object} range The range (quick, from, to).
 * @param {Object} words The words (quick).
 * @return {HTMLElement} The group.
 */
function quickChoices( range, words ) {
	const any = Boolean( range.from || range.to );
	return h(
		'div',
		{
			class: 'cp-date-range__quick',
			role: 'group',
			'aria-label': words.quick,
		},
		range.quick.map( ( choice ) => {
			const on =
				any && choice.from === range.from && choice.to === range.to;
			return h(
				'button',
				{
					type: 'button',
					class: {
						'cp-date-range__quick-btn': true,
						'is-active': on,
					},
					'data-cp-date-quick': true,
					'data-from': choice.from,
					'data-to': choice.to,
					'aria-pressed': on ? 'true' : 'false',
				},
				choice.label
			);
		} )
	);
}

/**
 * The which-date choice some ranges offer (Payment records' post date or paid date), as the pair of pills
 * PHP prints (mankai_admin_portal_date_range_field_html(), src/shell/date-range.php); submitted with the range.
 *
 * @param {Object|null} field { name, label, value, options: [ { value, label } ] }, or null.
 * @return {HTMLElement|null} The fieldset, or null without one.
 */
function whichDate( field ) {
	if ( ! field || ! field.options || ! field.options.length ) {
		return null;
	}
	return h(
		'fieldset',
		{ class: 'cp-date-range__which' },
		h( 'legend', { class: 'cp-date-range__label' }, field.label ),
		h(
			'div',
			{ class: 'cp-date-range__pills' },
			field.options.map( ( o ) =>
				h(
					'label',
					{ class: 'cp-date-range__pill' },
					h( 'input', {
						type: 'radio',
						name: field.name,
						value: o.value,
						// WordPress's checked() prints checked='checked'.
						checked: o.value === field.value ? 'checked' : null,
					} ),
					h( 'span', null, o.label )
				)
			)
		)
	);
}

/**
 * The form.
 *
 * @param {Object} range mankai_app_shape_date_range() or mankai_app_finance_date_column()'s dates: key,
 *                       action, names {from, to}, from, to, quick [ {label, from, to} ], carry {name: value},
 *                       today, week, from_text, to_text, field (the which-date pills, optional).
 * @param {Object} words { prev, next, quick, from, to, startDate, endDate, hint, apply }.
 * @return {HTMLFormElement} The form.
 */
export function dateRange( range, words ) {
	const carry = range.carry || {};
	const own = new Set( [
		...Object.keys( carry ),
		range.names.from,
		range.names.to,
		...( range.field ? [ range.field.name ] : [] ),
	] );
	const fromAction = [
		...new URL( range.action, 'http://x.invalid/' ).searchParams,
	]
		.filter( ( [ name ] ) => ! own.has( name ) )
		.map( ( [ name, value ] ) => hidden( name, value ) );
	return h(
		'form',
		{
			method: 'get',
			action: range.action,
			class: 'cp-date-range',
			'data-cp-date-range': true,
			'data-cp-date-today': range.today,
			'data-cp-date-week': String( range.week ),
			'data-cp-date-strings': JSON.stringify( {
				prev: words.prev,
				next: words.next,
			} ),
		},
		fromAction,
		Object.keys( carry ).map( ( name ) => hidden( name, carry[ name ] ) ),
		hidden( range.names.from, range.from, {
			'data-cp-date-value': 'from',
		} ),
		hidden( range.names.to, range.to, { 'data-cp-date-value': 'to' } ),
		quickChoices( range, words ),
		h(
			'div',
			{ class: 'cp-date-range__main' },
			whichDate( range.field ),
			h(
				'div',
				{ class: 'cp-date-range__fields' },
				dayField(
					range.key,
					'from',
					words.from,
					words.startDate,
					range.from_text
				),
				dayField(
					range.key,
					'to',
					words.to,
					words.endDate,
					range.to_text
				)
			),
			h(
				'p',
				{ class: 'cp-date-range__error', role: 'alert', hidden: true },
				words.hint
			),
			h( 'div', {
				class: 'cp-date-range__calendar',
				'data-cp-date-calendar': true,
			} ),
			h(
				'button',
				{
					type: 'submit',
					class: 'crm-btn crm-btn--primary cp-date-range__apply',
				},
				words.apply
			)
		)
	);
}
