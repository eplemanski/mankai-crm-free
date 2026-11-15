/**
 * A list's search form in the command bar (KIT-CATALOG section 3), with the expanding behaviour
 * cp-hub-expand-search.js gives a PHP page's bar: a round icon that opens into the field, open while it
 * holds words. That script binds once, at load, by element, so it cannot serve a bar drawn later: the
 * kit owns this behaviour on app routes (its hook data-cp-hub-expand-bound is left out). The form itself
 * is an ordinary GET form; the router submits it in place.
 */
import { h } from '../shell/dom.js';

/**
 * Opens or folds the search, as the old script does.
 *
 * @param {Element} form The form.
 * @param {boolean} open Open.
 */
export function setSearchOpen( form, open ) {
	form.classList.toggle( 'is-open', open );
	form.setAttribute( 'data-cp-hub-search-open', open ? '1' : '0' );
	form.querySelector( 'button' ).setAttribute(
		'aria-expanded',
		open ? 'true' : 'false'
	);
}

/**
 * The search as a page load draws it: open only while it holds words (focus aside). For a screen whose write
 * replaces a PHP page's reload.
 *
 * @param {Element} form The search form.
 */
export function settleSearch( form ) {
	const input = form.querySelector( 'input[type="search"]' );
	if ( input && input !== form.ownerDocument.activeElement ) {
		setSearchOpen( form, '' !== input.value.trim() );
	}
}

/**
 * Binds the expanding: the icon opens a folded search, focus opens it, leaving it empty folds it, and
 * Escape in an empty search folds it.
 *
 * @param {Object}  ctx   The screen's context (on() and timer()).
 * @param {Element} form  The form.
 * @param {Element} input The search field.
 */
export function bindExpand( ctx, form, input ) {
	const filled = () => '' !== input.value.trim();
	ctx.on( form.querySelector( 'button' ), 'click', ( event ) => {
		if ( form.classList.contains( 'is-open' ) ) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		setSearchOpen( form, true );
		ctx.timer( () => input.focus(), 20 );
	} );
	ctx.on( input, 'focus', () => setSearchOpen( form, true ) );
	ctx.on( input, 'blur', () =>
		ctx.timer( () => {
			if ( ! form.contains( form.ownerDocument.activeElement ) ) {
				setSearchOpen( form, filled() );
			}
		}, 80 )
	);
	ctx.on( form, 'keydown', ( event ) => {
		if ( 'Escape' === event.key && ! filled() ) {
			setSearchOpen( form, false );
			input.blur();
		}
	} );
}

/**
 * A hidden field.
 *
 * @param {string} name  Name.
 * @param {string} value Value.
 * @return {HTMLElement} The input.
 */
const hidden = ( name, value ) => h( 'input', { type: 'hidden', name, value } );

/**
 * The search form.
 *
 * @param {Object} ctx                     The screen's context.
 * @param {Object} search
 * @param {string} search.action           The list's address (its own arguments become hidden fields).
 * @param {Object} search.carry            The view's other filters: name => value, kept as hidden fields.
 * @param {string} search.name             The search's argument name.
 * @param {string} search.value            What is searched now.
 * @param {string} search.prefix           The page's class prefix (cp-{prefix}-hub-search, cp-{prefix}-search-icon).
 * @param {Object} search.words            { search, label, placeholder }.
 * @param {string} search.formClass        The form's own classes instead of the list hub's
 *                                         (cp-admin-filter-search cp-ap-list-search-form cp-{prefix}-hub-search), as
 *                                         some bars print them (quick responses: cp-qem-hub-search).
 * @param {string} search.inputId          The field's id, when the page prints one.
 * @param {string} search.labelBy          'label': the field is named by a screen-reader label (its id is needed) and the
 *                                         icon button carries no hidden word, as quick responses prints it; otherwise
 *                                         by an aria-label.
 * @param {string} search.inputClass       The field's own classes instead of the list hub's (the forms hub).
 * @param {string} search.autocomplete     The field's autocomplete, when the page prints one.
 * @param {string} search.formAutocomplete The form's autocomplete, when the page prints one.
 *
 *                                         A search with no `name` is one the page filters itself in the browser (the forms hub): the field has no name and
 *                                         no value, and the form posts nothing.
 * @return {HTMLFormElement} The form.
 */
export function searchForm( ctx, search ) {
	const open = '' !== String( search.value || '' ).trim();
	const own = new Set( [
		search.name,
		...Object.keys( search.carry || {} ),
	] );
	const fromAction = [
		...new URL( search.action, 'http://x.invalid/' ).searchParams,
	]
		.filter( ( [ name ] ) => ! own.has( name ) )
		.map( ( [ name, value ] ) => hidden( name, value ) );
	const p = search.prefix;
	const labelled = 'label' === search.labelBy;
	const input = h( 'input', {
		type: 'search',
		id: search.inputId || null,
		name: search.name || null,
		value: search.name ? search.value || '' : null,
		'aria-label': labelled ? null : search.words.label,
		placeholder: search.words.placeholder,
		autocomplete: search.autocomplete || null,
		class:
			search.inputClass ||
			'cp-admin-filter-search__input cp-' + p + '-search-input',
	} );
	const form = h(
		'form',
		{
			method: 'get',
			action: search.action,
			class: {
				[ ( search.formClass ||
					'cp-admin-filter-search cp-ap-list-search-form cp-' +
						p +
						'-hub-search' ) + ' cp-hub-expand-search' ]: true,
				'is-open': open,
			},
			autocomplete: search.formAutocomplete || null,
			role: 'search',
			'data-cp-hub-search-open': open ? '1' : '0',
		},
		fromAction,
		Object.keys( search.carry || {} ).map( ( name ) =>
			hidden( name, search.carry[ name ] )
		),
		h(
			'button',
			{
				type: 'submit',
				class: p ? 'cp-' + p + '-search-icon' : null,
				'aria-label': search.words.search,
				'aria-expanded': open ? 'true' : 'false',
			},
			h( 'span', {
				class: 'dashicons dashicons-search',
				'aria-hidden': 'true',
			} ),
			labelled
				? null
				: h(
						'span',
						{ class: 'screen-reader-text' },
						search.words.search
					)
		),
		labelled
			? h(
					'label',
					{ class: 'screen-reader-text', for: search.inputId },
					search.words.label
				)
			: null,
		input
	);
	bindExpand( ctx, form, input );
	return form;
}

/**
 * A new view in a search form drawn before, as the list that loads in place does it today (live-list.js,
 * syncForms()): the view's filters it carries are the new view's, and its box shows the new words unless someone is
 * typing in it. The form itself stays, so an open search stays open and focus stays where it is.
 *
 * @param {Element} bar   The command bar holding the form.
 * @param {Object}  carry The new view's other filters: name => value.
 * @param {string}  value What is searched now.
 */
export function syncSearch( bar, carry, value ) {
	const form = bar.querySelector( 'form[role="search"]' );
	if ( ! form ) {
		return;
	}
	const own = new URL( form.getAttribute( 'action' ), 'http://x.invalid/' )
		.searchParams;
	form.querySelectorAll( 'input[type="hidden"]' ).forEach( ( el ) => {
		if ( ! own.has( el.name ) ) {
			el.remove();
		}
	} );
	const button = form.querySelector( 'button' );
	Object.keys( carry ).forEach( ( name ) =>
		form.insertBefore( hidden( name, carry[ name ] ), button )
	);
	const box = form.querySelector( 'input[type="search"]' );
	if ( box !== box.ownerDocument.activeElement ) {
		box.value = value;
	}
}
