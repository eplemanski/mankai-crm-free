/**
 * The Activity card (mankai_dashboard_overview_activity_card_html(), overview-activity.php): the last five
 * headline events, each with how long ago it happened, the sentence (server-made markup with the person in
 * bold, put in through the kit's one trusted-HTML part) and a link to what it is about.
 */
import { h } from '../../shell/dom.js';
import { serverHtml } from '../../kit/server-html.js';
import { cardHead, cardLink } from './card.js';
import { ovIcon } from './icons.js';

/**
 * One row: a link when it is about a record that can be opened, else the same row without the chevron.
 *
 * @param {Object} row A row of dashboard.activity.
 * @return {HTMLElement} `li.cp-act-item`.
 */
function activityRow( row ) {
	const inner = [
		h(
			'span',
			{ class: 'cp-act-icon cp-act-icon--' + row.tone },
			ovIcon( row.icon )
		),
		h(
			'span',
			{ class: 'cp-act-text' },
			row.when.text
				? h(
						'time',
						{
							class: 'cp-act-time',
							datetime: row.when.raw,
							title: row.when.full,
						},
						row.when.text
					)
				: null,
			h( 'span', { class: 'cp-act-what' }, serverHtml( row.what.html ) )
		),
	];
	return h(
		'li',
		{ class: 'cp-act-item' },
		row.url
			? h(
					'a',
					{ class: 'cp-act-row', href: row.url },
					inner,
					ovIcon( 'chevr' )
				)
			: h( 'div', { class: 'cp-act-row' }, inner )
	);
}

/**
 * The Activity card.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data dashboard.activity's data.
 * @return {HTMLElement} `section.cp-ov-card.cp-ov-card--activity`.
 */
export function activityCard( ctx, data ) {
	const t = ctx.t;
	return h(
		'section',
		{
			class: 'cp-ov-card cp-ov-card--activity',
			'aria-label': t( 'activity' ),
		},
		cardHead( {
			icon: 'pulse',
			tone: 'violet',
			title: t( 'activity' ),
			desc: data.desc,
			aside: [ cardLink( data.url, t( 'all_activity' ) ) ],
		} ),
		h(
			'div',
			{ class: 'cp-ov-card__body' },
			data.rows.length
				? h(
						'ul',
						{ class: 'cp-act-list', role: 'list' },
						data.rows.map( activityRow )
					)
				: h(
						'div',
						{ class: 'cp-act-empty' },
						h(
							'span',
							{ class: 'cp-ov-icon cp-ov-icon--violet' },
							ovIcon( 'pulse' )
						),
						h( 'p', null, t( 'activity_empty' ) )
					)
		)
	);
}
