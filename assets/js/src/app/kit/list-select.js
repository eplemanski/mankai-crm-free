/**
 * Select mode with bulk actions and Undo (KIT-CATALOG section 14; src/shell/list-select.php, the markup of
 * mankai_admin_portal_list_select_toggle_html(), _item_attrs(), _check_html() and _bar_html()). The kit
 * owns the behaviour (list-select.js posts to its own endpoint and reloads the page): Select starts
 * picking, a click on an item picks it (caught before the item's own links), Select all picks what is
 * in view, Escape or Cancel stops, a tab change lets go of what went out of view, and Delete hands the
 * picked ids to the screen, which writes through the dispatcher and redraws in place. A delete that can
 * be taken back asks nothing first (the toast offers Undo), as on the PHP page.
 */
import { h } from '../shell/dom.js';
import { barIcon } from './icons.js';
import { confirm } from './feedback.js';

/**
 * The Select button of a command bar, hidden while its list has nothing to pick.
 *
 * @param {string}  barId  The bar's id.
 * @param {Object}  words  { select, cancel }.
 * @param {boolean} hidden The list is empty.
 * @return {HTMLElement} `button.cp-list-select-toggle`.
 */
export function listSelectToggle( barId, words, hidden ) {
	return h(
		'button',
		{
			type: 'button',
			class: 'cp-ap-context-command-bar__item cp-list-select-toggle',
			'data-cp-select-toggle': barId,
			'aria-pressed': 'false',
			hidden: Boolean( hidden ),
		},
		barIcon( 'select', 'cp-list-select-toggle__on' ),
		barIcon( 'close', 'cp-list-select-toggle__off' ),
		h( 'span', { class: 'cp-list-select-toggle__on' }, words.select ),
		h( 'span', { class: 'cp-list-select-toggle__off' }, words.cancel )
	);
}

/**
 * An item's attribute (mankai_admin_portal_list_select_item_attrs()).
 *
 * @param {number|string} id The item's id.
 * @return {Object} Attributes for h().
 */
export function listSelectItemAttrs( id ) {
	return { 'data-cp-select-item': String( id ) };
}

/**
 * An item's check (mankai_admin_portal_list_select_check_html()).
 *
 * @param {string}  label  Its accessible name ("Select {name}", made by PHP).
 * @param {boolean} corner In the corner of a card's picture.
 * @return {HTMLElement} `button.cp-select-check`.
 */
export function listSelectCheck( label, corner ) {
	return h( 'button', {
		type: 'button',
		class: { 'cp-select-check': true, 'cp-select-check--corner': corner },
		role: 'checkbox',
		'aria-checked': 'false',
		'aria-label': label,
		'data-cp-select-check': '',
		tabindex: '-1',
	} );
}

/**
 * The selection bar, hidden until Select is pressed. `data` are the page's own data attributes (what
 * to ask and say, from PHP), printed as they are.
 *
 * @param {Object} spec { id, label ("Selection"), data: name => value, words: { all, none, verb } }.
 * @return {HTMLElement} `div.cp-list-select-bar`.
 */
export function listSelectBar( spec ) {
	const attrs = {
		class: 'cp-list-select-bar',
		id: spec.id,
		role: 'region',
		'aria-label': spec.label,
		hidden: true,
	};
	Object.entries( spec.data || {} ).forEach( ( [ name, value ] ) => {
		attrs[ 'data-' + name ] = String( value );
	} );
	return h(
		'div',
		attrs,
		h(
			'button',
			{
				type: 'button',
				class: 'cp-list-select-bar__all',
				'data-cp-select-all': '',
			},
			spec.words.all
		),
		h(
			'span',
			{
				class: 'cp-list-select-bar__count',
				'aria-live': 'polite',
				'data-cp-select-count': '',
			},
			spec.words.none
		),
		h(
			'button',
			{
				type: 'button',
				class: 'cp-list-select-bar__delete',
				'data-cp-select-delete': '',
				disabled: true,
			},
			spec.words.verb
		)
	);
}

/**
 * The picking state of one list: what is picked, how it shows, and the bar's words.
 *
 * @param {Object} spec listSelect()'s spec.
 * @return {Object} The state and its steps.
 */
function picking( spec ) {
	const { bar, list, words } = spec;
	const st = { picked: new Set(), on: false, busy: false };
	st.items = () => [ ...list.querySelectorAll( '[data-cp-select-item]' ) ];
	st.inView = ( item ) => ! item.hidden && null !== item.offsetParent;
	st.every = ( shown ) =>
		shown.length > 0 &&
		shown.every( ( i ) =>
			st.picked.has( i.getAttribute( 'data-cp-select-item' ) )
		);
	st.mark = ( item, yes ) => {
		const id = item.getAttribute( 'data-cp-select-item' );
		if ( yes ) {
			st.picked.add( id );
		} else {
			st.picked.delete( id );
		}
		item.classList.toggle( 'is-selected', yes );
		const check = item.querySelector( '[data-cp-select-check]' );
		if ( check ) {
			check.setAttribute( 'aria-checked', yes ? 'true' : 'false' );
		}
	};
	st.refresh = () => {
		const shown = st.items().filter( st.inView );
		bar.querySelector( '[data-cp-select-count]' ).textContent = st.picked
			.size
			? words.selected( st.picked.size )
			: words.none;
		const all = bar.querySelector( '[data-cp-select-all]' );
		all.textContent = st.every( shown ) ? words.clear : words.all;
		all.disabled = 0 === shown.length;
		bar.querySelector( '[data-cp-select-delete]' ).disabled =
			0 === st.picked.size || st.busy;
	};
	st.tabbing = ( yes ) =>
		st.items().forEach( ( item ) =>
			item.querySelectorAll( 'a[href], button' ).forEach( ( el ) => {
				if ( el.hasAttribute( 'data-cp-select-check' ) ) {
					el.tabIndex = yes ? 0 : -1;
				} else if ( yes ) {
					el.tabIndex = -1;
				} else {
					el.removeAttribute( 'tabindex' );
				}
			} )
		);
	st.selectAll = () => {
		const shown = st.items().filter( st.inView );
		const every = st.every( shown );
		shown.forEach( ( item ) => st.mark( item, ! every ) );
		st.refresh();
	};
	return st;
}

/**
 * Turns picking on or off.
 *
 * @param {Object}  ctx  The screen's context.
 * @param {Object}  spec listSelect()'s spec.
 * @param {Object}  st   The state (picking()).
 * @param {boolean} on   On.
 */
function setPicking( ctx, spec, st, on ) {
	if ( ! on && ! st.on ) {
		return;
	}
	st.on = on;
	if ( on ) {
		st.picked.clear();
	} else {
		st.items().forEach( ( item ) => st.mark( item, false ) );
	}
	st.tabbing( on );
	spec.list.toggleAttribute( 'data-cp-selecting', on );
	ctx.root.ownerDocument.body.classList.toggle( 'cp-list-selecting', on );
	spec.toggle.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
	spec.bar.hidden = ! on;
	if ( on ) {
		st.refresh();
	} else {
		spec.toggle.focus();
	}
}

/**
 * Delete: asks first unless it can be taken back, then hands the ids to the screen.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec listSelect()'s spec.
 * @param {Object} st   The state.
 */
async function removePicked( ctx, spec, st ) {
	if ( st.busy || st.asking || ! st.picked.size ) {
		return;
	}
	st.asking = true;
	const question = await Promise.resolve(
		spec.words.ask( st.picked.size, [ ...st.picked ] )
	).catch( () => null );
	const go = ! question || ( await confirm( question ) );
	st.asking = false;
	if ( ! go || ! st.on || ! st.picked.size ) {
		return;
	}
	const button = spec.bar.querySelector( '[data-cp-select-delete]' );
	st.busy = true;
	button.disabled = true;
	button.textContent = spec.words.working;
	const done = await spec
		.onDelete( [ ...st.picked ], button )
		.catch( () => false );
	st.busy = false;
	button.textContent = spec.words.verb;
	if ( done ) {
		// What the PHP page shows after its reload: nothing picked, the bar's words as new, nothing focused.
		setPicking( ctx, spec, st, false );
		st.picked.clear();
		st.refresh();
		spec.toggle.blur();
	} else {
		st.refresh();
	}
}

/**
 * Picking: binds a toggle, its bar and its list.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec { toggle, bar, list, words: { all, clear, none, verb, working,
 *                      selected: ( n ) => text (tn), ask: ( n, ids ) => { title, message, … } | null for no
 *                      question, or a promise of one (a question the server words for the items picked) },
 *                      onDelete: ( ids, button ) => Promise<boolean> (true: done) }.
 * @return {Object} { stop(), picked() }.
 */
export function listSelect( ctx, spec ) {
	const { toggle, bar, list } = spec;
	const st = picking( spec );
	ctx.on( toggle, 'click', ( event ) => {
		event.preventDefault();
		setPicking( ctx, spec, st, ! st.on );
	} );
	ctx.on( bar, 'click', ( event ) => {
		if ( event.target.closest( '[data-cp-select-all]' ) ) {
			st.selectAll();
		} else if ( event.target.closest( '[data-cp-select-delete]' ) ) {
			removePicked( ctx, spec, st );
		}
	} );
	// While picking, a click on an item picks it and goes no further: caught on the way down.
	ctx.on(
		list,
		'click',
		( event ) => {
			const item =
				st.on && event.target.closest
					? event.target.closest( '[data-cp-select-item]' )
					: null;
			if ( item ) {
				event.preventDefault();
				event.stopPropagation();
				st.mark(
					item,
					! st.picked.has(
						item.getAttribute( 'data-cp-select-item' )
					)
				);
				st.refresh();
			}
		},
		true
	);
	ctx.on( ctx.root.ownerDocument, 'keydown', ( event ) => {
		if ( 'Escape' === event.key && st.on && ! st.busy ) {
			setPicking( ctx, spec, st, false );
		}
	} );
	ctx.on( list, 'cp:list-tabs-change', () => {
		st.items().forEach(
			( item ) => ! st.inView( item ) && st.mark( item, false )
		);
		st.refresh();
	} );
	return {
		stop: () => setPicking( ctx, spec, st, false ),
		picked: () => [ ...st.picked ],
	};
}
