/**
 * The Pricing & booking and Extra photos drawers' behaviour. What shows and hides follows the way to pay and the
 * whole-gallery switch, as it does on the PHP page; the phase cards are added, removed and moved here, and renumbered
 * (names and ids carry the card's place, and a card's sort is ten times it: the shared rules' numberPhase). What the
 * page's script computes (the deposit, billing, retainer and price fields, the whole-gallery switch) is the shared
 * rules' too (editor-live.js).
 */
import { drawTree } from './drawer-tree.js';

const PAY = 'cp_st_deposit_ui';

/**
 * The way to pay that is chosen.
 *
 * @param {HTMLFormElement} form The editor's form.
 * @return {string} fixed, full or phases.
 */
function payMode( form ) {
	const chosen = form.querySelector( 'input[name="' + PAY + '"]:checked' );
	return chosen ? chosen.value : 'fixed';
}

/**
 * A new phase card, as the page's script makes one: an opaque id for the phase (the card's ids follow it), no screen
 * reader label, and the title it starts with.
 *
 * @param {Object} tree  The answer's phase card (an element tree).
 * @param {string} title The title it starts with.
 * @return {HTMLElement} The card.
 */
function newCard( tree, title ) {
	const card = drawTree( tree );
	// An opaque id for the phase, as the page's script makes one; the card's ids follow it.
	const phase = (
		's_' +
		Date.now().toString( 36 ) +
		'_' +
		Math.random().toString( 36 ).slice( 2, 12 )
	).replace( /[^a-zA-Z0-9_-]/g, '_' );
	card.querySelectorAll( '[id], [for]' ).forEach( ( node ) => {
		[ 'id', 'for' ].forEach( ( attr ) => {
			if ( node.hasAttribute( attr ) ) {
				node.setAttribute(
					attr,
					node.getAttribute( attr ).replace( /^cp-st-ph-\d+/, phase )
				);
			}
		} );
	} );
	// The page's script builds a card without the screen reader label the printed cards have.
	card.querySelector( 'label.screen-reader-text' )?.remove();
	const named = card.querySelector( '.cp-ste-ms-title' );
	named.setAttribute( 'value', title ); // As the page's script makes the card: the attribute and what shows.
	named.value = title;
	card.querySelector( '.cp-ste-ms-id' ).value = phase;
	return card;
}

/**
 * Binds the drawers' behaviour.
 *
 * @param {Object}          ctx     The screen's context.
 * @param {HTMLFormElement} form    The editor's form (the drawers are in it).
 * @param {Object}          drawers The answer's `drawers` (phase_card, max_phases, seeds).
 * @param {Object}          live    The live rules (editor-live.js): rows(), phases().
 */
export function bindPricing( ctx, form, drawers, live ) {
	const el = ( id ) => form.querySelector( '#' + id );
	const list = el( 'cp-st-phases-list' );
	if ( ! list ) {
		return;
	}
	const cards = () => [ ...list.querySelectorAll( '.cp-ste-ms-card' ) ];
	let wasPhases = false;

	/**
	 * Numbers the cards and sets what depends on how many there are.
	 */
	function reindex() {
		const all = cards();
		all.forEach( ( card, place ) => {
			window.mankaiStEditorRules.numberPhase( card, place );
			const up = card.querySelector( '.cp-ste-ms-up' );
			const down = card.querySelector( '.cp-ste-ms-down' );
			up.disabled = 0 === place;
			down.disabled = place === all.length - 1;
		} );
		const full = all.length >= drawers.max_phases;
		el( 'cp-st-add-phase' ).disabled = full || 'phases' !== payMode( form );
		el( 'cp-st-ms-max-note' ).hidden = ! full;
		live.phases();
	}

	/**
	 * Adds a card at the end.
	 *
	 * @param {string} title The title it starts with.
	 */
	function add( title ) {
		if ( cards().length >= drawers.max_phases ) {
			return;
		}
		const card = newCard( drawers.phase_card, title );
		list.append( card );
		reindex();
	}

	/**
	 * Shows what the way to pay chosen needs, and nothing else.
	 */
	function show() {
		const mode = payMode( form );
		const phases = 'phases' === mode;
		const fixed = 'fixed' === mode;
		const row = el( 'cp-st-price-deposit-row' );
		row.style.display = phases ? 'none' : '';
		row.classList.toggle( 'cp-ste-grid--2', fixed );
		row.classList.toggle( 'cp-ste-grid--1', ! fixed );
		el( 'cp-st-retainer-deposit-block' ).style.display = fixed
			? ''
			: 'none';
		el( 'cp-st-phases-wrap' ).hidden = ! phases;
		el( 'cp-st-phases-wrap' )
			.querySelectorAll( '.cp-ste-ms-field' )
			.forEach( ( field ) => {
				field.disabled = ! phases;
			} );
		if ( phases && ! wasPhases && 0 === cards().length ) {
			drawers.seeds.forEach( add );
		}
		wasPhases = phases;
		el( 'cp-st-add-phase' ).disabled = ! phases;
		if ( phases ) {
			reindex();
		}
	}

	/**
	 * A click on a card's move or remove button.
	 *
	 * @param {Event} event The click.
	 */
	function onCard( event ) {
		const card = event.target.closest( '.cp-ste-ms-card' );
		const button = event.target.closest( 'button' );
		if ( ! card || ! button || button.disabled ) {
			return;
		}
		if ( button.classList.contains( 'cp-ste-ms-remove' ) ) {
			card.remove();
		} else if ( button.classList.contains( 'cp-ste-ms-up' ) ) {
			card.previousElementSibling?.before( card );
		} else if ( button.classList.contains( 'cp-ste-ms-down' ) ) {
			card.nextElementSibling?.after( card );
		} else {
			return;
		}
		show();
		live.rows();
	}

	ctx.on( list, 'click', onCard );
	ctx.on( el( 'cp-st-add-phase' ), 'click', () => {
		add( '' );
		show();
		live.rows();
	} );
	form.querySelectorAll( 'input[name="' + PAY + '"]' ).forEach( ( radio ) =>
		ctx.on( radio, 'change', show )
	);
	const override = el( 'cp-st-upsell-override' );
	const custom = el( 'cp-st-upsell-custom' );
	ctx.on( override, 'change', () => {
		custom.style.display = override.checked ? '' : 'none';
	} );
	custom.style.display = override.checked ? '' : 'none';
	show();
}
