/**
 * The Testimonials side panel (assets/js/website-testimonials.js on the PHP page, which binds once at load and so
 * cannot serve a screen drawn later): the panel root and its form drawn from data (the resource's `pane` read
 * answers mankai_website_testimonial_panel_data(), testimonials-form.js draws it), opened by the shared side panel (kit/side-panel.js) from any `.mk-tm-panel-open`,
 * the client's photo chosen through the kit's media picker, and the form saved through the resource's `save`.
 * Closing (Cancel, the backdrop, Escape) asks the unsaved-changes guard, whose attributes the root carries as the
 * PHP root does.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { testimonialForm } from './testimonials-form.js';
import { paneHost } from '../../kit/pane-host.js';
import { sidePanel } from '../../kit/side-panel.js';
import { mediaPicker } from '../../kit/media-picker.js';
import { unsavedGuard } from '../../shell/legacy.js';

const IDS = {
	panel: 'mk-tm-panel',
	backdrop: 'mk-tm-panel-backdrop',
	title: 'mk-tm-panel-title',
	body: 'mk-tm-panel-body',
};

/**
 * The line the panel's body holds until a form arrives, and again once it is closed.
 *
 * @param {Object} ctx The screen's context.
 * @return {HTMLElement} `div.cp-sv-side-panel__loading`.
 */
function waitingLine( ctx ) {
	return h(
		'div',
		{ class: 'cp-sv-side-panel__loading' },
		ctx.t( 'loading' )
	);
}

/**
 * The panel root (mankai_website_echo_testimonial_module_panel()), closed, waiting for a form.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta (panel.guard).
 * @return {HTMLElement} `div.mk-tm-panel-root`.
 */
function panelRoot( ctx, meta ) {
	return h(
		'div',
		Object.assign( { class: 'mk-tm-panel-root' }, meta.panel.guard ),
		h( 'div', {
			class: 'cp-sv-side-panel-backdrop',
			id: IDS.backdrop,
			'aria-hidden': 'true',
		} ),
		h(
			'aside',
			{
				class: 'cp-sv-side-panel',
				id: IDS.panel,
				'aria-hidden': 'true',
				'aria-labelledby': IDS.title,
				role: 'dialog',
				'aria-modal': 'true',
			},
			h(
				'div',
				{ class: 'cp-sv-side-panel__header mk-tm-panel__header' },
				h(
					'h2',
					{ class: 'cp-sv-side-panel__title', id: IDS.title },
					ctx.t( 'panel_title' )
				)
			),
			h(
				'div',
				{ class: 'cp-sv-side-panel__body', id: IDS.body },
				waitingLine( ctx )
			)
		)
	);
}

/**
 * The quote field's resize grip: dragging it sets the field's height.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} form The panel's form.
 */
function bindGrip( ctx, form ) {
	const area = form.querySelector( '#mk_quote_text' );
	const grip = form.querySelector( '.mk-tm-resize__grip' );
	if ( ! area || ! grip ) {
		return;
	}
	const doc = form.ownerDocument;
	grip.setAttribute( 'data-bound', '1' );
	ctx.on( grip, 'pointerdown', ( event ) => {
		if ( event.button && 0 !== event.button ) {
			return;
		}
		event.preventDefault();
		const startY = event.clientY;
		const startH = area.getBoundingClientRect().height;
		doc.body.style.cursor = 'ns-resize';
		doc.body.style.userSelect = 'none';
		const move = ( e ) => {
			area.style.height =
				Math.max( 96, startH + ( e.clientY - startY ) ) + 'px';
		};
		const up = () => {
			doc.removeEventListener( 'pointermove', move );
			doc.removeEventListener( 'pointerup', up );
			doc.body.style.removeProperty( 'cursor' );
			doc.body.style.removeProperty( 'user-select' );
		};
		doc.addEventListener( 'pointermove', move );
		doc.addEventListener( 'pointerup', up );
	} );
}

/**
 * The client photo tile: choosing opens WordPress's media library, Remove clears the field.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {HTMLElement} form   The panel's form.
 * @param {Object}      picker The media picker.
 */
function bindPhoto( ctx, form, picker ) {
	const upload = form.querySelector( '#mk-client-photo-upload' );
	const input = form.querySelector( '#mk_client_photo' );
	if ( ! upload || ! input ) {
		return;
	}
	const remove = form.querySelector( '#mk-client-photo-remove' );
	const preview = form.querySelector( '#mk-client-photo-preview' );
	const filled = ( on ) => {
		upload.classList.toggle( 'is-filled', on );
		if ( remove ) {
			remove.classList.toggle( 'is-hidden', ! on );
		}
	};
	ctx.on( upload, 'click', async ( event ) => {
		event.preventDefault();
		const chosen = await picker.open();
		if ( ! chosen ) {
			return;
		}
		input.value = String( chosen.id );
		if ( preview ) {
			let img = form.querySelector( '#mk-client-photo-img' );
			if ( ! img ) {
				img = h( 'img', {
					id: 'mk-client-photo-img',
					class: 'mk-tm-photo-tile__img',
					width: '96',
					height: '96',
					alt: '',
				} );
				preview.append( img );
			}
			img.src = chosen.url;
		}
		filled( true );
	} );
	if ( remove ) {
		ctx.on( remove, 'click', ( event ) => {
			event.preventDefault();
			event.stopPropagation();
			input.value = '';
			const img = form.querySelector( '#mk-client-photo-img' );
			if ( img ) {
				img.remove();
			}
			filled( false );
		} );
	}
}

/**
 * The save's arguments from the form, and the address's filters the list answers with.
 *
 * @param {HTMLFormElement} form   The panel's form.
 * @param {Object}          record { id, version } of the record the pane showed.
 * @param {Object}          params The address's params.
 * @return {Object} The `save` arguments.
 */
function saveArgs( form, record, params ) {
	const get = ( name ) => String( new FormData( form ).get( name ) ?? '' );
	const args = {
		id: record.id,
		title: get( 'post_title' ),
		status: get( 'post_status' ),
		client_name: get( '_mankai_client_name' ),
		subtitle: get( '_mankai_subtitle' ),
		source: get( '_mankai_source' ),
		rating: Number( get( '_mankai_rating' ) || 5 ),
		featured: Boolean( form.elements._mankai_featured?.checked ),
		quote: get( '_mankai_quote_text' ),
		photo: Number( get( '_mankai_client_photo' ) || 0 ),
	};
	if ( record.id > 0 ) {
		args.version = record.version;
	}
	[ 'cp_search', 'cp_filter_status', 'cp_filter_rating' ].forEach(
		( name ) => {
			if ( params[ name ] ) {
				args[ name ] = params[ name ];
			}
		}
	);
	return args;
}

/**
 * Saves the form: the save button shows it is working, the panel closes when the list is redrawn, and a
 * testimonial changed meanwhile opens again as it is now.
 *
 * @param {Object}          ctx   The screen's context.
 * @param {HTMLFormElement} form  The panel's form.
 * @param {Object}          state { record, params(), write(), panel, opener }.
 */
async function saveForm( ctx, form, state ) {
	const button = form.querySelector( '.mk-tm-panel-save' );
	const label = button ? button.textContent : '';
	if ( button ) {
		button.textContent = ctx.t( 'saving' );
	}
	const refused = await state.write(
		'save',
		saveArgs( form, state.record, state.params() ),
		button
	);
	if ( null === refused ) {
		state.panel.close();
	} else if ( button ) {
		button.textContent = label || ctx.t( 'save_changes' );
		if ( refused && refused.current ) {
			state.panel.open( String( state.record.id ), state.opener );
		}
	}
}

/**
 * What a form that has just arrived needs: its start for the guard, Cancel, Save, the photo, the resize grip,
 * and focus on the first field.
 *
 * @param {Object}      ctx     The screen's context.
 * @param {Element}     panelEl The panel (`aside`).
 * @param {HTMLElement} form    The panel's form.
 * @param {Object}      state   See saveForm(); plus picker.
 */
function bindForm( ctx, panelEl, form, state ) {
	// The form is in: that is how this testimonial starts.
	unsavedGuard.reset( panelEl );
	const cancel = form.querySelector( '.mk-tm-panel-cancel' );
	if ( cancel ) {
		ctx.on( cancel, 'click', ( event ) => {
			event.preventDefault();
			state.panel.close();
		} );
	}
	ctx.on( form, 'submit', ( event ) => {
		event.preventDefault();
		saveForm( ctx, form, state );
	} );
	bindPhoto( ctx, form, state.picker );
	bindGrip( ctx, form );
	const first = form.querySelector( 'input, textarea, select' );
	if ( first ) {
		first.focus();
	}
}

/**
 * The testimonials panel of a screen visit.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Element}  page   The page element (the root goes at its end).
 * @param {Object}   meta   The list's meta (panel.guard).
 * @param {Function} write  ( op, args, control ) => Promise: one write (index.js).
 * @param {Function} params () => the address's params.
 * @return {Object} { open( id ), remove() }.
 */
export function testimonialsPanel( ctx, page, meta, write, params ) {
	const root = panelRoot( ctx, meta );
	page.append( root );
	const body = ctx.root.ownerDocument.getElementById( IDS.body );
	const state = {
		record: { id: 0, version: '' },
		opener: null,
		panel: null,
		write,
		params,
		picker: mediaPicker( {
			title: ctx.t( 'photo_title' ),
			button: ctx.t( 'photo_use' ),
		} ),
	};
	const host = paneHost( ctx, {
		body,
		scroll: body,
		root: page,
		words: { tryAgain: ctx.t( 'retry' ) },
	} );
	state.panel = sidePanel( ctx, {
		body,
		host,
		ids: IDS,
		trigger: '.mk-tm-panel-open',
		recordOf: ( trigger ) => trigger.getAttribute( 'data-mk-tm-id' ),
		titleFor: ( key ) =>
			'0' === String( key )
				? ctx.t( 'panel_new' )
				: ctx.t( 'panel_edit' ),
		titles: {},
		rootClass: 'cp-sv-side-panel-open',
		restBody: () => waitingLine( ctx ),
		words: {
			loading: ctx.t( 'loading' ),
			network: ctx.t( 'network' ),
			openFullPage: '',
		},
		draw: ( data, bodyEl ) =>
			replaceKids( bodyEl, testimonialForm( data.form, ctx.t ) ),
		load: ( key ) =>
			ctx.ask( {
				id: 'pane',
				resource: 'website-lists',
				op: 'pane',
				args: { route: ctx.route, id: Number( key ) },
			} ),
		loaded: ( els, answer ) => {
			state.record = answer.meta.record;
			const form = els.body.querySelector( '#mk-tm-panel-form' );
			if ( form ) {
				bindForm( ctx, els.panel, form, state );
			}
		},
	} );
	// A click on a trigger remembers it, for a conflict to open the panel again.
	ctx.on(
		root.ownerDocument,
		'click',
		( event ) => {
			const t = event.target.closest
				? event.target.closest( '.mk-tm-panel-open' )
				: null;
			state.opener = t || state.opener;
		},
		true
	);
	unsavedGuard.start( root );

	return {
		/**
		 * Opens the panel for a testimonial (0 for a new one), as the address's `mk_panel` asks.
		 *
		 * @param {string} key The testimonial's id, or '0'.
		 */
		open( key ) {
			state.opener = { getAttribute: () => null };
			state.panel.open( key, state.opener );
		},
		remove() {
			state.panel.close();
			unsavedGuard.stop( root );
			root.remove();
		},
	};
}
