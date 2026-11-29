/**
 * The details drawer's insides for one person, as the PHP pane script draws them (cp-clients-hub.js,
 * renderPane()): the name, avatar, email and phone lines, the type pill, the footer (Open messages,
 * WP profile and Reset password for an account, Give portal access for a lead, Edit), and the body
 * (Client value, Notes, Tags, Session history, AI assistants). Then it announces the person with the mankai:client-pane
 * event, as the PHP pane does, for the personal-data tools (client-privacy.js), which add their
 * Actions menu and section.
 */
import { h, svg, replaceKids } from '../../shell/dom.js';
import { avatar } from '../../kit/avatar.js';
import { optionSections } from './options.js';

const LINE = {
	viewBox: '0 0 24 24',
	width: '18',
	height: '18',
	fill: 'none',
	stroke: 'currentColor',
	'stroke-width': '1.8',
	'stroke-linecap': 'round',
	'stroke-linejoin': 'round',
};

/** The footer's and the sessions' icons, as the PHP pane script draws them. */
const ICONS = {
	profile: () =>
		svg(
			'svg',
			LINE,
			svg( 'path', { d: 'M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2' } ),
			svg( 'circle', { cx: '12', cy: '7', r: '4' } )
		),
	reset: () =>
		svg(
			'svg',
			LINE,
			svg( 'rect', {
				x: '3',
				y: '11',
				width: '18',
				height: '11',
				rx: '2',
			} ),
			svg( 'path', { d: 'M7 11V7a5 5 0 0110 0v4' } )
		),
	mail: () =>
		svg(
			'svg',
			LINE,
			svg( 'path', {
				d: 'M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z',
			} ),
			svg( 'polyline', { points: '22,6 12,13 2,6' } )
		),
	chevron: () =>
		svg(
			'svg',
			Object.assign( {}, LINE, {
				width: '16',
				height: '16',
				'stroke-width': '2',
			} ),
			svg( 'polyline', { points: '9 18 15 12 9 6' } )
		),
};

/**
 * The type pill.
 *
 * @param {string}   type client or lead.
 * @param {Function} t    Words.
 * @return {HTMLElement} The pill.
 */
function typePill( type, t ) {
	return 'client' === type
		? h(
				'span',
				{
					class: 'cp-admin-status cp-admin-status--year_round cp-admin-status--success cp-admin-status--solid',
				},
				t( 'client' )
			)
		: h(
				'span',
				{
					class: 'cp-admin-status cp-admin-status--booked cp-admin-status--info cp-admin-status--solid',
				},
				t( 'lead' )
			);
}

/**
 * An email or phone line: the value, or its placeholder.
 *
 * @param {HTMLElement} el          The line.
 * @param {string}      value       The value.
 * @param {string}      placeholder The words for none.
 */
function setLine( el, value, placeholder ) {
	const has = '' !== String( value || '' ).trim();
	el.hidden = false;
	el.textContent = has ? value : placeholder;
	el.classList.toggle( 'is-ph', ! has );
}

/**
 * An icon button or link of the footer.
 *
 * @param {Object}     attrs Its attributes (a button's marker, or a link's href).
 * @param {string}     label Its words (title and aria-label).
 * @param {SVGElement} icon  Its icon.
 * @return {HTMLElement} The control.
 */
function iconControl( attrs, label, icon ) {
	return h(
		attrs.href ? 'a' : 'button',
		Object.assign(
			attrs.href ? {} : { type: 'button' },
			{ class: 'cp-pane-iconbtn' },
			attrs,
			{ title: label, 'aria-label': label }
		),
		icon
	);
}

/**
 * Session history: up to five sessions, each a link to it, or the words for none.
 *
 * @param {Object[]} items The sessions.
 * @param {Function} t     Words.
 * @return {HTMLElement} The box.
 */
function sessionLines( items, t ) {
	if ( ! items.length ) {
		return h(
			'div',
			{ class: 'cp-cl-box' },
			h( 'p', { class: 'cp-cl-empty' }, t( 'no_sessions' ) )
		);
	}
	return h(
		'div',
		{ class: 'cp-cl-box' },
		items.slice( 0, 5 ).map( ( item ) => {
			const inner = h(
				'div',
				null,
				h( 'strong', null, item.title ),
				h( 'span', null, item.detail || t( 'no_session_detail' ) )
			);
			return item.url
				? h(
						'a',
						{ class: 'cp-cl-link', href: item.url },
						inner,
						h(
							'span',
							{ class: 'cp-cl-chevron', 'aria-hidden': 'true' },
							ICONS.chevron()
						)
					)
				: h( 'div', { class: 'cp-cl-link' }, inner );
		} )
	);
}

/**
 * The footer: the status line, the icon controls (or Give portal access), Edit.
 *
 * @param {Object}   p The person.
 * @param {Function} t Words.
 * @return {Object} { status, row, reset, wp, login, edit }.
 */
function footParts( p, t ) {
	const parts = {
		status: h( 'p', {
			class: 'cp-cl-pane__status',
			id: 'cp-cl-status',
			role: 'status',
			'aria-live': 'polite',
			hidden: true,
		} ),
		edit: h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--primary',
				id: 'cp-cl-open-edit',
			},
			t( 'edit' )
		),
		reset: null,
		wp: null,
		login: null,
	};
	const left = [];
	if ( p.messages_url ) {
		left.push(
			iconControl(
				{ href: p.messages_url },
				t( 'open_messages' ),
				ICONS.mail()
			)
		);
	}
	if ( p.login ) {
		parts.wp = iconControl(
			{ 'data-cp-cl-wp': '' },
			t( 'wp_profile' ),
			ICONS.profile()
		);
		parts.reset = iconControl(
			{ 'data-cp-cl-reset': '' },
			t( 'reset_password' ),
			ICONS.reset()
		);
		left.push( parts.wp, parts.reset );
	} else {
		// A labelled button: it makes an account and emails the person, so it says so (and asks first).
		parts.login = h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--secondary cp-cl-invite',
				'data-cp-cl-login': '',
			},
			t( 'login' )
		);
		left.push( parts.login );
	}
	parts.row = h(
		'div',
		{ class: 'cp-pane-foot-row' },
		h( 'div', { class: 'cp-pane-foot-left' }, left ),
		parts.edit
	);
	return parts;
}

/**
 * A lead's language (the one its form was shown in, or staff chose), by its name in the picker's list.
 *
 * @param {Object}   p The person.
 * @param {Function} t Words.
 * @return {HTMLElement|null} The section, none for an account.
 */
function languageSection( p, t ) {
	const list = p.languages || [];
	if ( 'lead' !== p.kind || ! list.length ) {
		return null;
	}
	const pair = list.find( ( item ) => item[ 0 ] === ( p.language || '' ) );
	return h(
		'section',
		{ class: 'cp-cl-sec cp-cl-sec--language' },
		h( 'h3', null, t( 'language' ) ),
		h( 'p', { class: 'cp-cl-box' }, pair ? pair[ 1 ] : p.language )
	);
}

/**
 * The body: Client value, Notes, a lead's Language, Tags, Session history, AI assistants (an account's own options,
 * options.js).
 *
 * @param {Object}   p The person.
 * @param {Function} t Words.
 * @return {HTMLElement[]} The sections.
 */
function bodySections( p, t ) {
	const notes = '' !== String( p.notes || '' ).trim() ? p.notes : '';
	const options = optionSections( p, t );
	return [
		h(
			'section',
			{ class: 'cp-cl-sec cp-cl-sec--value' },
			h( 'h3', null, t( 'client_value' ) ),
			h( 'p', { class: 'cp-cl-spent' }, p.spent ),
			h(
				'p',
				{ class: [ 'cp-cl-spent-sub', p.tone ? 'is-' + p.tone : '' ] },
				p.balance || t( 'none_notes' )
			),
			p.other ? h( 'p', { class: 'cp-cl-spent-other' }, p.other ) : null
		),
		h(
			'section',
			{ class: 'cp-cl-sec cp-cl-sec--notes' },
			h( 'h3', null, t( 'notes' ) ),
			h(
				'p',
				{
					class: [
						'cp-cl-box',
						notes ? 'cp-cl-notes' : 'cp-cl-empty',
					],
				},
				notes || t( 'none_notes' )
			)
		),
		languageSection( p, t ),
		options.tags,
		h(
			'section',
			{ class: 'cp-cl-sec cp-cl-sec--sessions' },
			h( 'h3', null, t( 'sessions' ) ),
			sessionLines( p.sessions, t )
		),
		options.ai,
	];
}

/**
 * Draws a person into the drawer and announces them.
 *
 * @param {Object}   view The drawer's parts (panes.js).
 * @param {Object}   p    The person (mankai_app_shape_clients_pane()).
 * @param {Function} t    Words.
 * @return {Object} The footer's parts: { status, reset, wp, login, edit }.
 */
export function drawPerson( view, p, t ) {
	view.title.textContent = p.name;
	replaceKids( view.photo, avatar( p.avatar ) );
	setLine( view.email, p.email, t( 'no_email' ) );
	setLine( view.phone, p.phone, t( 'no_phone' ) );
	replaceKids( view.pills, typePill( p.type, t ) );
	const parts = footParts( p, t );
	view.foot.classList.add( 'is-on' );
	replaceKids( view.foot, parts.status, parts.row );
	replaceKids( view.body, bodySections( p, t ) );
	view.root.ownerDocument.dispatchEvent(
		new CustomEvent( 'mankai:client-pane', { detail: p } )
	);
	return parts;
}

/**
 * The footer's status line: a message, an error, or nothing.
 *
 * @param {HTMLElement} el      The line.
 * @param {string}      message The words ('' hides it).
 * @param {boolean}     isError An error.
 */
export function setStatus( el, message, isError = false ) {
	const has = '' !== String( message || '' ).trim();
	el.classList.remove( 'is-confirm' );
	el.hidden = ! has;
	replaceKids( el, has ? message : null );
	el.classList.toggle( 'is-error', isError );
}

/**
 * The status line as the reset question: the words and Send and Cancel.
 *
 * @param {HTMLElement} el    The line.
 * @param {string}      words The question.
 * @param {Function}    t     Words.
 * @return {Object} { go, no }: the two buttons.
 */
export function askReset( el, words, t ) {
	const go = h(
		'button',
		{ type: 'button', class: 'cp-cl-status-go', 'data-cp-cl-reset-go': '' },
		t( 'send_reset' )
	);
	const no = h(
		'button',
		{
			type: 'button',
			class: 'cp-cl-status-no',
			'data-cp-cl-reset-cancel': '',
		},
		t( 'cancel' )
	);
	el.classList.remove( 'is-error' );
	el.classList.add( 'is-confirm' );
	el.hidden = false;
	replaceKids( el, h( 'span', null, words ), go, no );
	return { go, no };
}
