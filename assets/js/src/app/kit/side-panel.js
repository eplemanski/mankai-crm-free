/**
 * A workspace record's side panel (cp-workspace.js openPanel() and closePanel(), which never load on a
 * browser-drawn route): a `.cp-sv-panel-trigger` in the record's pane opens the panel root's
 * `#cp-sv-side-panel` with the panel the trigger names (`data-cp-panel`), asked for through the screen's
 * resource (its `panel` read) and put in by the pane host (CONTRACT.md section 5e). It closes by its ×, a
 * click on the backdrop or Escape, and whenever the record's pane is replaced. The unsaved-changes guard
 * asks before another panel replaces one with edits in it, as on the PHP page; its own close handling is
 * the guard script's. The panel's markup and the scripts its answer names go in through the pane host
 * (insert()), the one model for server-made markup. What a panel's form saves is the screen's (Print
 * orders) or the panel's own script's (Sessions). One side panel for every workspace screen: a screen
 * that needs something closed first passes beforeOpen.
 *
 * A panel that is not a workspace record's (the Testimonials list's: its own root, its triggers on the list's
 * rows and bar, the record named by the trigger's attribute) passes `ids`, `trigger`, `recordOf`, `titleFor`
 * and `loaded`; the rest is the same. A panel whose answer is data, not server-made markup, passes `draw( data,
 * body )`, which puts the panel's form in the body instead of the pane host.
 */
import { h, replaceKids } from '../shell/dom.js';
import { unsavedGuard } from '../shell/legacy.js';
import { ownedByScreen } from './choice-dialog.js';

/**
 * A click that means "open this somewhere else" (cp-workspace.js cpWsIsModifiedClick()).
 *
 * @param {MouseEvent} event The click.
 * @return {boolean} True for a modified or non-primary click.
 */
function modified( event ) {
	return Boolean(
		event.ctrlKey ||
		event.metaKey ||
		event.shiftKey ||
		event.altKey ||
		( 'number' === typeof event.button && 0 !== event.button )
	);
}

/** The workspace panel root's element ids. */
const WORKSPACE_IDS = {
	panel: 'cp-sv-side-panel',
	backdrop: 'cp-sv-side-panel-backdrop',
	title: 'cp-sv-side-panel-title',
	body: 'cp-sv-side-panel-body',
};

class SidePanel {
	/**
	 * @param {Object} ctx  The screen's context.
	 * @param {Object} spec See sidePanel().
	 */
	constructor( ctx, spec ) {
		this.ctx = ctx;
		this.spec = spec;
		this.doc = spec.body.ownerDocument;
		this.win = this.doc.defaultView;
		this.turn = 0;
		this.ids = Object.assign( {}, WORKSPACE_IDS, spec.ids );
		ctx.on( this.doc, 'click', ( event ) => this.onClick( event ) );
		ctx.on( this.doc, 'keydown', ( event ) => {
			if ( 'Escape' === event.key && this.isOpen() ) {
				this.close();
			}
		} );
		spec.host.onDismiss( () => this.close() );
	}

	/**
	 * The panel root's parts.
	 *
	 * @return {Object} { panel, backdrop, title, body }.
	 */
	els() {
		const doc = this.doc;
		const ids = this.ids;
		return {
			panel: doc.getElementById( ids.panel ),
			backdrop: doc.getElementById( ids.backdrop ),
			title: doc.getElementById( ids.title ),
			body: doc.getElementById( ids.body ),
		};
	}

	/**
	 * Whether the panel is open.
	 *
	 * @return {boolean} True when it is.
	 */
	isOpen() {
		const { panel } = this.els();
		return Boolean( panel && panel.classList.contains( 'is-open' ) );
	}

	/**
	 * The record a trigger belongs to: the pane's `[data-cp-ws-entity-ctx]`.
	 *
	 * @param {Element} trigger The trigger.
	 * @return {Element|null} The record's element.
	 */
	entityOf( trigger ) {
		const own =
			trigger.closest( '.cp-sv-wrap.cp-sv-view' ) ||
			trigger.closest( '[data-cp-ws-entity-ctx]' );
		return (
			own ||
			this.spec.body.querySelector(
				'.cp-sv-wrap.cp-sv-view, [data-cp-ws-entity-ctx]'
			)
		);
	}

	/**
	 * Clicks: a trigger in the pane, the panel's ×, the backdrop.
	 *
	 * @param {MouseEvent} event The click.
	 */
	onClick( event ) {
		const target = event.target;
		if ( ! target.closest ) {
			return;
		}
		const trigger = target.closest(
			this.spec.trigger || '.cp-sv-panel-trigger'
		);
		// A trigger in a choice dialog the screen opened (moved to <body>) is the screen's too.
		if (
			trigger &&
			ownedByScreen( this.ctx.root || this.doc.body, trigger )
		) {
			const href = trigger.getAttribute( 'href' );
			if ( modified( event ) && href && '#' !== href ) {
				return;
			}
			const key = this.spec.recordOf
				? this.spec.recordOf( trigger )
				: trigger.getAttribute( 'data-cp-panel' );
			if (
				null === key ||
				'' === key ||
				( ! this.spec.recordOf && ! this.entityOf( trigger ) )
			) {
				return;
			}
			event.preventDefault();
			unsavedGuard.mayLeave( this.els().panel ).then( ( ok ) => {
				if ( ok ) {
					this.open( key, trigger );
				}
			} );
			return;
		}
		if (
			target.closest( '#' + this.ids.panel + ' .cp-sv-side-panel__close' )
		) {
			this.close();
			return;
		}
		const { backdrop } = this.els();
		if ( backdrop && target === backdrop ) {
			this.close();
		}
	}

	/**
	 * Opens a panel: its title, the waiting line, then what the resource answers.
	 *
	 * @param {string}  key     The panel (`data-cp-panel`).
	 * @param {Element} trigger What opened it (its `data-cp-panel-title`, its `href`).
	 * @return {Promise<void>} Resolves when the panel is drawn.
	 */
	async open( key, trigger ) {
		const els = this.els();
		const record =
			trigger && ! this.spec.recordOf ? this.entityOf( trigger ) : null;
		if (
			! els.panel ||
			! els.body ||
			( ! record && ! this.spec.recordOf )
		) {
			return;
		}
		if ( this.spec.beforeOpen ) {
			this.spec.beforeOpen();
		}
		const turn = ++this.turn;
		const custom = trigger.getAttribute( 'data-cp-panel-title' );
		if ( els.title ) {
			els.title.textContent =
				custom ||
				( this.spec.titleFor
					? this.spec.titleFor( key )
					: this.spec.titles[ key ] ) ||
				String( key );
		}
		replaceKids(
			els.body,
			h(
				'div',
				{ class: 'cp-sv-side-panel__loading' },
				this.spec.words.loading
			)
		);
		this.show( els, true );
		const id = record
			? parseInt( record.getAttribute( 'data-cp-entity-id' ) || '0', 10 )
			: 0;
		let answer = null;
		try {
			answer = await this.spec.load( key, id, trigger );
		} catch {
			answer = null;
		}
		if ( turn !== this.turn || ! this.isOpen() ) {
			return;
		}
		if (
			answer &&
			answer.ok &&
			answer.data &&
			( this.spec.draw || 'string' === typeof answer.data.html )
		) {
			if ( els.title && answer.data.title ) {
				els.title.textContent = answer.data.title;
			}
			if ( this.spec.draw ) {
				this.spec.draw( answer.data, els.body );
			} else {
				await this.spec.host.insert(
					els.body,
					answer.data.html,
					false,
					answer.data.scripts,
					answer.data.parts
				);
			}
			this.doc.dispatchEvent(
				new this.win.CustomEvent( 'cp-finance-uap-init' )
			);
			if ( this.spec.loaded ) {
				this.spec.loaded( els, answer );
			}
			return;
		}
		const message =
			answer && answer.error && answer.error.message
				? answer.error.message
				: this.spec.words.network;
		this.failed( els.body, message, trigger );
	}

	/**
	 * The panel that did not load: why, and the trigger's own address as a way on when it has one.
	 *
	 * @param {Element} body    The panel's body.
	 * @param {string}  message Why.
	 * @param {Element} trigger What opened it.
	 */
	failed( body, message, trigger ) {
		const href = trigger.getAttribute( 'href' );
		replaceKids(
			body,
			h( 'p', { class: 'description' }, message ),
			href && '#' !== href
				? h(
						'p',
						null,
						h(
							'a',
							{ class: 'crm-btn crm-btn--secondary', href },
							this.spec.words.openFullPage
						)
					)
				: null
		);
	}

	/**
	 * Shows or hides the panel and its backdrop; below 1025 px the page does not scroll behind it.
	 *
	 * @param {Object}  els  The parts.
	 * @param {boolean} open Open.
	 */
	show( els, open ) {
		els.panel.classList.toggle( 'is-open', open );
		els.panel.setAttribute( 'aria-hidden', open ? 'false' : 'true' );
		if ( els.backdrop ) {
			els.backdrop.classList.toggle( 'is-visible', open );
			els.backdrop.setAttribute( 'aria-hidden', open ? 'false' : 'true' );
		}
		if ( this.spec.rootClass ) {
			// This panel does not lock the page behind it: it marks the document, as its PHP page does.
			this.doc.documentElement.classList.toggle(
				this.spec.rootClass,
				open
			);
			return;
		}
		const narrow = ! (
			this.win.matchMedia &&
			this.win.matchMedia( '(min-width: 1025px)' ).matches
		);
		if ( ! open || narrow ) {
			this.doc.body.style.overflow = open ? 'hidden' : '';
			this.doc.body.toggleAttribute( 'data-mankai-app-lock', open );
		}
	}

	/**
	 * Closes the panel and forgets its edits.
	 */
	close() {
		const els = this.els();
		this.turn++;
		if ( ! els.panel ) {
			return;
		}
		this.show( els, false );
		if ( els.body ) {
			replaceKids(
				els.body,
				this.spec.restBody ? this.spec.restBody() : null
			);
		}
		unsavedGuard.reset( els.panel );
	}
}

/**
 * The side panel of a workspace screen.
 *
 * @param {Object}   ctx             The screen's context (listeners through ctx.on()).
 * @param {Object}   spec
 * @param {Element}  spec.body       The record's pane (`#cp-ws-main-body`); triggers anywhere in the screen
 *                                   open panels, for the record they sit in (else the pane's).
 * @param {Object}   spec.host       The pane host (kit/pane-host.js): puts the panel in, tells when the pane goes.
 * @param {Object}   spec.titles     Panel => its title, when the trigger names none.
 * @param {Object}   spec.words      { loading, network, openFullPage }.
 * @param {Function} spec.load       ( panel, id, trigger ) => Promise of the resource's `panel` answer.
 * @param {Function} spec.beforeOpen Optional: () => void, what closes when a panel opens (the workflow panel).
 * @param {Object}   spec.ids        Optional: the panel root's element ids ({ panel, backdrop, title, body }), the
 *                                   workspace's by default.
 * @param {string}   spec.trigger    Optional: what opens a panel (a selector), `.cp-sv-panel-trigger` by default.
 * @param {Function} spec.recordOf   Optional: ( trigger ) => the key to open, or null; a panel with it needs no
 *                                   workspace record around its trigger.
 * @param {Function} spec.titleFor   Optional: ( key ) => the title shown while it loads.
 * @param {Function} spec.restBody   Optional: () => the node a closed panel's body holds (the waiting line), nothing by default.
 * @param {string}   spec.rootClass  Optional: a class on the document while it is open, in place of locking the page.
 * @param {Function} spec.loaded     Optional: ( els, answer ) => void, once the answer is in the panel.
 * @return {Object} { open( panel, trigger ), close(), isOpen(), els() }.
 */
export function sidePanel( ctx, spec ) {
	return new SidePanel( ctx, spec );
}
