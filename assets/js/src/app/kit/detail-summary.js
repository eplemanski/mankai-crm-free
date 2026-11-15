/**
 * The top of a money details dialog (payment-detail-sections.php and the expense detail in
 * payment-records/ajax.php): the hero (the amount, then a status line and a second word after a dot) and
 * the list of details. Each detail is { label, cls, parts }, the parts being what its `<dd>` prints, in
 * order (resources/payment-detail.php): text, money, a link (opened in a new tab when `external`), the
 * `#id` beside a link, code, a line break or a pill.
 */
import { h } from '../shell/dom.js';
import { money } from './money.js';

/**
 * One part of a detail's value.
 *
 * @param {Object} p { t, v, m, text, url, external, cls }.
 * @return {Node|string|null} What it draws.
 */
function part( p ) {
	switch ( p.t ) {
		case 'money':
			return money( p.m );
		case 'link':
			return h(
				'a',
				{
					href: p.url,
					target: p.external ? '_blank' : null,
					rel: p.external ? 'noopener noreferrer' : null,
				},
				p.text
			);
		case 'meta':
			return h( 'span', { class: 'cp-pay-detail-inline-meta' }, p.v );
		case 'code':
			return h( 'code', { class: 'cp-pay-detail-code' }, p.v );
		case 'br':
			return h( 'br' );
		case 'pill':
			return h( 'span', { class: p.cls }, p.v );
		default:
			return p.v;
	}
}

/**
 * The hero and the list.
 *
 * @param {Object} detail { hero: { amount, status, method }, rows }.
 * @param {string} extra  More classes on the hero (the expense's cp-exp-detail-hero), or ''.
 * @return {HTMLElement[]} [ hero, list ].
 */
export function detailSummary( detail, extra ) {
	const hero = detail.hero;
	return [
		h(
			'div',
			{ class: [ 'cp-pay-detail-hero', extra ] },
			h(
				'div',
				{ class: 'cp-pay-detail-hero__amount' },
				money( hero.amount )
			),
			h(
				'div',
				{ class: 'cp-pay-detail-hero__meta' },
				h(
					'span',
					{ class: 'cp-pay-detail-hero__status' },
					hero.status
				),
				hero.method
					? [
							h(
								'span',
								{
									class: 'cp-pay-detail-hero__sep',
									'aria-hidden': 'true',
								},
								'·'
							),
							h(
								'span',
								{ class: 'cp-pay-detail-hero__method' },
								hero.method
							),
						]
					: null
			)
		),
		h(
			'dl',
			{ class: 'cp-pay-detail-dl' },
			detail.rows.map( ( row ) => [
				h( 'dt', null, row.label ),
				h( 'dd', { class: row.cls || null }, row.parts.map( part ) ),
			] )
		),
	];
}
