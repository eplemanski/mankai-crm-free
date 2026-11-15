/**
 * Client Galleries: the New gallery dialog (new-gallery.php), the shared choice dialog with two cards. For a session
 * says how and links to Sessions; Standalone holds the title and the client, posted to the page's own create handler
 * (mankai_portal_maybe_handle_gallery_create_redirect()), which opens the new gallery's editor: a page load, as on the
 * PHP page. Its behaviour is the scripts the PHP page loads for it: choice-dialog.js (opening, panes, closing),
 * client-picker.js (finding the client) and gallery-new.js (the form sends once; a name typed but not picked is not
 * a choice). This file draws the markup they read.
 */
import { h, svg } from '../../shell/dom.js';
import { choiceDialog } from '../../kit/choice-dialog.js';
import { setUpClientPicker } from '../../shell/legacy.js';

const ICONS = {
	'chevron-left': '15 18 9 12 15 6',
	'chevron-right': '9 18 15 12 9 6',
	check: '5 12.5 9.5 17 19 7.5',
};

/**
 * A footer button's icon (mankai_admin_portal_choice_dialog_icon()).
 *
 * @param {string} name chevron-left, chevron-right or check.
 * @return {SVGElement} The icon.
 */
function icon( name ) {
	return svg(
		'svg',
		{
			class: 'cp-choice-dialog__icon',
			viewBox: '0 0 24 24',
			width: '16',
			height: '16',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '2.2',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		svg( 'polyline', { points: ICONS[ name ] } )
	);
}

/**
 * Back to the choice.
 *
 * @param {Object} w The dialog's words.
 * @return {HTMLElement} The button.
 */
function back( w ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'crm-btn crm-btn--secondary',
			'data-cp-choice-dialog-go': 'pick',
		},
		icon( 'chevron-left' ),
		h( 'span', null, w.back )
	);
}

/**
 * For a session: the two steps and what the gallery is linked to.
 *
 * @param {Object} w The dialog's words.
 * @return {HTMLElement[]} The body.
 */
function sessionBody( w ) {
	return [
		h(
			'ol',
			{ class: 'cp-gal-new-steps' },
			w.steps.map( ( step, i ) =>
				h(
					'li',
					{ class: 'cp-gal-new-steps__item' },
					h(
						'span',
						{ class: 'cp-gal-new-steps__num' },
						String( i + 1 )
					),
					h(
						'span',
						{ class: 'cp-gal-new-steps__text' },
						h(
							'span',
							{ class: 'cp-gal-new-steps__title' },
							step[ 0 ]
						),
						h(
							'span',
							{ class: 'cp-gal-new-steps__hint' },
							step[ 1 ]
						)
					)
				)
			)
		),
		h( 'p', { class: 'cp-choice-dialog__note' }, w.note ),
	];
}

/**
 * The client picker (mankai_admin_portal_client_picker_html(), "choose" mode with a hidden value), its clients and
 * words as the JSON PHP made.
 *
 * @param {Object} w      The dialog's words.
 * @param {Object} picker { strings, people }.
 * @return {HTMLElement} `div.cp-client-picker`.
 */
function clientPicker( w, picker ) {
	const id = 'cp-gal-new-client-search';
	return h(
		'div',
		{
			class: 'cp-client-picker',
			'data-cp-client-picker': true,
			'data-cp-client-picker-mode': 'choose',
			'data-cp-client-picker-strings': picker.strings,
			'data-cp-client-picker-people': picker.people || null,
		},
		h( 'input', {
			type: 'hidden',
			class: 'cp-client-picker__value',
			name: 'client_user_id',
			value: '',
		} ),
		h(
			'div',
			{ class: 'cp-client-picker__search' },
			svg(
				'svg',
				{
					class: 'cp-client-picker__icon',
					viewBox: '0 0 24 24',
					fill: 'none',
					stroke: 'currentColor',
					'stroke-width': '2.2',
					'stroke-linecap': 'round',
					'stroke-linejoin': 'round',
					'aria-hidden': 'true',
					focusable: 'false',
				},
				svg( 'circle', { cx: '11', cy: '11', r: '6.5' } ),
				svg( 'path', { d: 'M20 20l-4.2-4.2' } )
			),
			h( 'input', {
				type: 'search',
				id,
				class: 'crm-field__input cp-client-picker__input',
				role: 'combobox',
				'aria-autocomplete': 'list',
				'aria-expanded': 'true',
				'aria-controls': id + '-list',
				autocomplete: 'off',
				spellcheck: 'false',
				placeholder: w.client_placeholder,
				'aria-label': w.client_search,
			} )
		),
		h( 'div', { class: 'cp-client-picker__picked', hidden: true } ),
		h(
			'div',
			{ class: 'cp-client-picker__results' },
			h( 'p', { class: 'cp-client-picker__label', hidden: true } ),
			h( 'ul', {
				class: 'cp-client-picker__list',
				id: id + '-list',
				role: 'listbox',
				'aria-label': w.client_list,
			} ),
			h( 'p', {
				class: 'cp-client-picker__note',
				role: 'status',
				hidden: true,
			} )
		)
	);
}

/**
 * Standalone: the form with the title and the client.
 *
 * @param {Object} d   The dialog (galleries resource, `dialog`).
 * @param {Window} win The window (the referer field holds this page's address, as wp_nonce_field() prints it).
 * @return {HTMLElement} The form.
 */
function standaloneForm( d, win ) {
	const w = d.words;
	const hidden = ( props ) =>
		h( 'input', Object.assign( { type: 'hidden' }, props ) );
	return h(
		'form',
		{
			method: 'post',
			action: w.action,
			id: 'cp-gal-new-form',
			class: 'cp-gal-new-form',
			'data-cp-gal-new-form': true,
		},
		hidden( {
			id: 'cp_gallery_create_nonce',
			name: 'cp_gallery_create_nonce',
			value: d.nonce,
		} ),
		hidden( {
			name: '_wp_http_referer',
			value: win.location.pathname + win.location.search,
		} ),
		hidden( { name: 'cp_gallery_create', value: '1' } ),
		h(
			'div',
			{ class: 'crm-field cp-gal-new-form__title' },
			h(
				'label',
				{ class: 'crm-field__label', for: 'cp-gal-new-title' },
				w.title_label
			),
			h( 'input', {
				type: 'text',
				id: 'cp-gal-new-title',
				class: 'crm-field__input',
				name: 'gallery_title',
				value: '',
				required: true,
				autocomplete: 'off',
				placeholder: w.title_placeholder,
			} )
		),
		h(
			'div',
			{ class: 'crm-field cp-gal-new-form__client' },
			h(
				'label',
				{ class: 'crm-field__label', for: 'cp-gal-new-client-search' },
				w.client_label
			),
			clientPicker( w, d.picker ),
			h( 'span', { class: 'crm-field__hint' }, w.client_hint ),
			h(
				'p',
				{
					class: 'cp-gal-new-form__error',
					'data-cp-gal-new-unpicked': true,
					role: 'alert',
					hidden: true,
				},
				w.unpicked
			)
		)
	);
}

/**
 * The dialog, hidden until New Gallery (or the empty page's button) opens it.
 *
 * @param {Object} d   The dialog (galleries resource, `dialog`).
 * @param {Window} win The window.
 * @return {HTMLElement} `div.cp-choice-dialog#cp-gal-add-modal`.
 */
export function newGalleryDialog( d, win ) {
	const w = d.words;
	const p = d.panes;
	return choiceDialog( {
		id: d.id,
		label: d.label,
		close: d.close,
		panes: [
			Object.assign( { name: 'pick' }, p.pick ),
			{
				name: 'session',
				title: p.session.title,
				lede: p.session.lede,
				body: sessionBody( w ),
				footer: [
					back( w ),
					h(
						'a',
						{
							class: 'crm-btn crm-btn--primary',
							href: w.sessions_url,
						},
						h( 'span', null, w.sessions ),
						icon( 'chevron-right' )
					),
				],
			},
			{
				name: 'standalone',
				title: p.standalone.title,
				lede: p.standalone.lede,
				pinned: true,
				body: standaloneForm( d, win ),
				footer: [
					back( w ),
					h(
						'button',
						{
							type: 'submit',
							form: 'cp-gal-new-form',
							class: 'crm-btn crm-btn--success',
							'data-cp-gal-new-create': true,
							'data-cp-gal-new-busy': w.creating,
						},
						icon( 'check' ),
						h( 'span', null, w.create )
					),
				],
			},
		],
	} );
}

/**
 * Once the dialog is in the document: its client picker fills its list, as it does on a page that printed it.
 *
 * @param {HTMLElement} dialog The dialog.
 */
export function dialogShown( dialog ) {
	setUpClientPicker( dialog.querySelector( '[data-cp-client-picker]' ) );
}
