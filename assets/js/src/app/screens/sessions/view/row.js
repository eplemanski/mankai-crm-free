/**
 * One row of the session view's Booking details card (mankai_portal_session_render_booking_row(),
 * src/features/sessions/booking-row.php). The server resolves the whole row to data: the element it is (a div, or a
 * button or link that opens a side panel or dialog), every attribute it carries, and the text of its parts. The
 * Questionnaire, Golden hour and Session details rows are drawn from it, and so will be the rows that follow.
 *
 *   <button type="button" class="cp-sv-bd-row cp-sv-panel-trigger" data-cp-panel="questionnaire" data-cp-panel-title="…">
 *     <span class="cp-sv-bd-row__icon cp-sv-bd-row__icon--questionnaire" aria-hidden="true"><span class="dashicons dashicons-clipboard"></span></span>
 *     <span class="cp-sv-bd-row__label">Questionnaire<small>sub</small></span>
 *     <span class="cp-sv-bd-row__aside">[cta]<span class="cp-sv-bd-row__meta">figure</span>
 *       [<span class="cp-sv-bd-row__status"><span class="cp-admin-status cp-admin-status--warning">Pending</span></span>]</span>
 *     <span class="cp-sv-bd-row__chev" aria-hidden="true">›</span></button>
 *
 * A row that opens a panel keeps `.cp-sv-panel-trigger` and its `data-cp-panel*` attributes, so kit/side-panel.js opens
 * the panel by delegation, once per press. A reminder button keeps the attributes the delegated reminder script reads.
 * Text is set as text, never as markup; attributes go through kit/part-attrs.js and the element is a, button or div;
 * nothing here computes a date, count or word.
 */
import { h } from '../../../shell/dom.js';
import { partAttrs, partUrl } from '../../../kit/part-attrs.js';

/**
 * The element a row or its button may be: the server pins it (src/app/resources/sessions-parts-rows.php); anything else
 * is drawn as a div.
 *
 * @param {string} tag The tag the data names.
 * @return {string} a, button or div.
 */
function rowTag( tag ) {
	return /^(a|button|div)$/.test( tag ) ? tag : 'div';
}

/**
 * Children with no empty text and no two texts side by side (the parsed page holds one text node there).
 *
 * @param {Array} list Strings and nodes.
 * @return {Array} The children.
 */
function join( list ) {
	const out = [];
	for ( const kid of list ) {
		if ( '' === kid || null === kid ) {
			continue;
		}
		if (
			'string' === typeof kid &&
			'string' === typeof out[ out.length - 1 ]
		) {
			out[ out.length - 1 ] += kid;
		} else {
			out.push( kid );
		}
	}
	return out;
}

/**
 * The row's label: title, count, and the details (a second line, or muted notes on a nested row).
 *
 * @param {Object} label { title, attr_title, count, notes, small }.
 * @return {HTMLElement} The label.
 */
function labelEl( label ) {
	const kids = [ label.title ];
	if ( label.count ) {
		kids.push(
			' ',
			h( 'span', { class: 'cp-sv-bd-row__count' }, label.count )
		);
	}
	for ( const note of label.notes ) {
		kids.push(
			' ',
			h(
				'span',
				{ class: 'cp-sv-bd-row__sep', 'aria-hidden': 'true' },
				'·'
			),
			' ',
			h( 'span', { class: note.class }, note.text )
		);
	}
	if ( label.small ) {
		kids.push( h( 'small', null, label.small ) );
	}
	return h(
		'span',
		{
			class: 'cp-sv-bd-row__label',
			title: '' !== label.attr_title ? label.attr_title : null,
		},
		...join( kids )
	);
}

/**
 * The right-hand figure: text, or a link that opens in a new tab.
 *
 * @param {Object} meta { text, href?, class?, in_app? } (empty object for none); a link inside the CRM (in_app) opens
 *                      in the same tab.
 * @return {HTMLElement} The figure.
 */
function metaEl( meta ) {
	const text = meta.text || '';
	return h(
		'span',
		{ class: 'cp-sv-bd-row__meta' },
		meta.href
			? h(
					'a',
					meta.in_app
						? { class: meta.class, href: partUrl( meta.href ) }
						: {
								class: meta.class,
								href: partUrl( meta.href ),
								target: '_blank',
								rel: 'noopener noreferrer',
							},
					text
				)
			: text || null
	);
}

/**
 * Draws a row.
 *
 * @param {Object} data mankai_app_shape_sessions_part_row(): { tag, attrs, icon, label, cta, meta, status, chev, hit }.
 * @return {HTMLElement} The row.
 */
export function bookingRow( data ) {
	const body = [
		data.icon
			? h(
					'span',
					{ class: data.icon.class, 'aria-hidden': 'true' },
					h( 'span', { class: 'dashicons ' + data.icon.name } )
				)
			: h( 'span', {
					class: 'cp-sv-bd-row__guide',
					'aria-hidden': 'true',
				} ),
		labelEl( data.label ),
		h(
			'span',
			{ class: 'cp-sv-bd-row__aside' },
			data.cta
				? h(
						rowTag( data.cta.tag ),
						partAttrs( data.cta.attrs ),
						data.cta.label
					)
				: null,
			metaEl( data.meta ),
			data.status
				? h(
						'span',
						{ class: 'cp-sv-bd-row__status' },
						h(
							'span',
							{ class: 'cp-admin-status ' + data.status.class },
							data.status.label
						)
					)
				: null
		),
		h(
			'span',
			{ class: 'cp-sv-bd-row__chev', 'aria-hidden': 'true' },
			data.chev || null
		),
	];
	if ( data.hit ) {
		body.push(
			h(
				rowTag( data.hit.tag ),
				partAttrs( data.hit.attrs ),
				h( 'span', { class: 'screen-reader-text' }, data.hit.label )
			)
		);
	}
	return h( rowTag( data.tag ), partAttrs( data.attrs ), ...join( body ) );
}
