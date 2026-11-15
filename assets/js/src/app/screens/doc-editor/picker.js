/**
 * The editors' client picker: a search box with the list of people under it (the invoice's clients, the quote's
 * clients and leads), every option already in the page, as the PHP pages print it
 * (mankai_portal_invoice_editor_echo_client_field(), mankai_quote_editor_echo_client_field()) and as their scripts
 * work it (bindClientPicker(): on focus the whole list shows; typing filters by the option's label; arrows, Enter
 * and Escape; Clear; leaving the box puts the chosen person's label back).
 */
import { h } from '../../shell/dom.js';
import { fieldLabel } from './markup.js';

/**
 * The field.
 *
 * @param {Object}    spec
 * @param {string}    spec.name    The hidden field's name.
 * @param {string}    spec.value   The chosen person's key ('' for none).
 * @param {string}    spec.text    The chosen person's label ('' for none).
 * @param {Object}    spec.words   { client, placeholder, clear, list, empty }.
 * @param {Element[]} spec.options The options (li[role=option] with data-id and data-label).
 * @param {Element}   [spec.after] What follows the box in the field (the quote's hint).
 * @return {Object} { field, input, search, clear, list, empty }.
 */
export function clientPicker( spec ) {
	const w = spec.words;
	const input = h( 'input', {
		type: 'hidden',
		name: spec.name,
		id: 'cp-doc-editor-client',
		value: spec.value,
	} );
	const search = h( 'input', {
		type: 'text',
		class: 'crm-field__input',
		id: 'cp-doc-editor-client-search',
		role: 'combobox',
		'aria-autocomplete': 'list',
		'aria-expanded': 'false',
		'aria-controls': 'cp-doc-editor-client-list',
		autocomplete: 'off',
		value: spec.text,
		placeholder: w.placeholder,
	} );
	const clear = h(
		'button',
		{
			type: 'button',
			class: 'cp-doc-editor__affix-btn',
			id: 'cp-doc-editor-client-clear',
			hidden: '' === spec.value,
		},
		w.clear
	);
	const empty = h(
		'li',
		{
			class: 'cp-doc-editor__options-empty',
			id: 'cp-doc-editor-client-empty',
			role: 'presentation',
			hidden: true,
		},
		w.empty
	);
	const list = h(
		'ul',
		{
			class: 'cp-doc-editor__options',
			id: 'cp-doc-editor-client-list',
			role: 'listbox',
			'aria-label': w.list,
			hidden: true,
		},
		spec.options,
		empty
	);
	const field = h(
		'div',
		{ class: 'cp-doc-editor__field' },
		fieldLabel( 'cp-doc-editor-client-search', w.client ),
		h(
			'div',
			{ class: 'cp-doc-editor__affix cp-doc-editor__combo' },
			input,
			search,
			clear,
			list
		),
		spec.after || null
	);
	return { field, input, search, clear, list, empty };
}

/**
 * The list under the box: showing it, filtering it by label, and the option the arrows are on.
 *
 * @param {Object} parts clientPicker()'s answer.
 * @return {Object} { options, shown, open, close, filter, setActive, active() }.
 */
function listControl( parts ) {
	const { search, list, empty } = parts;
	let active = -1;
	const options = () => [ ...list.querySelectorAll( '[role="option"]' ) ];
	const shown = () => options().filter( ( option ) => ! option.hidden );
	function setActive( index ) {
		const now = shown();
		active = index;
		now.forEach( ( option, n ) => {
			option.classList.toggle( 'is-active', n === index );
			option.setAttribute(
				'aria-selected',
				n === index ? 'true' : 'false'
			);
		} );
		if ( now[ index ] ) {
			search.setAttribute( 'aria-activedescendant', now[ index ].id );
			now[ index ].scrollIntoView( { block: 'nearest' } );
		} else {
			search.removeAttribute( 'aria-activedescendant' );
		}
	}
	function open() {
		list.hidden = false;
		search.setAttribute( 'aria-expanded', 'true' );
	}
	function close() {
		list.hidden = true;
		search.setAttribute( 'aria-expanded', 'false' );
		setActive( -1 );
	}
	function filter( query ) {
		let count = 0;
		options().forEach( ( option ) => {
			const label = String( option.getAttribute( 'data-label' ) );
			const hit = ! query || label.toLowerCase().includes( query );
			option.hidden = ! hit;
			count += hit ? 1 : 0;
		} );
		empty.hidden = count > 0;
		setActive( -1 );
	}
	return {
		options,
		shown,
		open,
		close,
		filter,
		setActive,
		active: () => active,
	};
}

/**
 * The picker's behaviour.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   parts  clientPicker()'s answer.
 * @param {Function} onPick Called after a person is chosen or cleared.
 * @return {Object} { option( key ) }: the option for a key.
 */
export function bindPicker( ctx, parts, onPick ) {
	const { input, search, clear, list } = parts;
	const box = listControl( parts );
	const optionOf = ( key ) =>
		( key &&
			box
				.options()
				.find(
					( option ) => option.getAttribute( 'data-id' ) === key
				) ) ||
		null;
	function pick( option ) {
		input.value = option ? option.getAttribute( 'data-id' ) : '';
		search.value = option ? option.getAttribute( 'data-label' ) : '';
		clear.hidden = ! option;
		box.close();
		onPick();
	}
	function onKey( event ) {
		const now = box.shown();
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			box.open();
			const step = 'ArrowDown' === event.key ? 1 : -1;
			box.setActive(
				Math.max( 0, Math.min( now.length - 1, box.active() + step ) )
			);
		} else if ( 'Enter' === event.key ) {
			event.preventDefault();
			if ( ! list.hidden && now[ box.active() ] ) {
				pick( now[ box.active() ] );
			}
		} else if ( 'Escape' === event.key && ! list.hidden ) {
			event.preventDefault();
			box.close();
		}
	}
	// On focus the whole list shows (the box holds the current person's label).
	search.addEventListener( 'focus', () => {
		search.select();
		box.filter( '' );
		box.open();
	} );
	search.addEventListener( 'input', () => {
		box.filter( search.value.trim().toLowerCase() );
		box.open();
	} );
	search.addEventListener( 'keydown', onKey );
	search.addEventListener( 'blur', () =>
		ctx.timer( () => {
			if ( search === search.ownerDocument.activeElement ) {
				return;
			}
			box.close();
			const option = optionOf( input.value );
			search.value = option ? option.getAttribute( 'data-label' ) : '';
		}, 150 )
	);
	// Keep focus in the search box while an option is clicked.
	list.addEventListener( 'mousedown', ( event ) => event.preventDefault() );
	list.addEventListener( 'click', ( event ) => {
		const option = event.target.closest( '[role="option"]' );
		if ( option ) {
			pick( option );
		}
	} );
	clear.addEventListener( 'click', () => {
		pick( null );
		search.focus();
	} );
	return { option: optionOf };
}
