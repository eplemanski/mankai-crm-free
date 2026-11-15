/**
 * The pane host (CONTRACT.md section 5e): a record's pane that stays server-made, inside a browser-drawn
 * workspace. The second of the two files that may turn an HTML string into elements (with
 * kit/server-html.js); this one only for the workspace markup PHP's own renderers print
 * (mankai_app_pane_html(): the record's view, the panel root), escaped by PHP, staff-only.
 *
 * - The string is parsed in an inert document: nothing in it runs or loads while it is parsed. Event
 *   handler attributes and script elements are dropped (PHP refuses a pane that has either), then its nodes
 *   are moved into the pane. The only scripts a pane runs are the ones PHP names in the answer's own data
 *   (`data.scripts`: a plugin file it resolved under the plugin's folder, with the data PHP declared for it by
 *   name), each checked again here against `mankaiApp.paneScripts` (runScripts()).
 * - After every insert the unsaved-changes guard binds what the markup declares (shell/legacy.js).
 * - The pane's Actions menus (`details.cp-ws-menupop`) behave as cp-workspace.js made them: one open at a
 *   time, a click outside or Escape closes them. Its action buttons are the screen's (onAction()).
 * - A part PHP leaves to the browser (an empty `<div data-cp-part="kind">` in the markup, its data in the answer's
 *   `parts`) is replaced by the element the screen draws for it (spec.draw()), in the place PHP put it.
 * - Waiting, failed and empty panes are the ones cp-workspace.js draws.
 * - Before a pane is replaced, mayReplace() asks what the PHP workspace asks (confirmDiscard()).
 */
import { h, replaceKids } from '../shell/dom.js';
import { unsavedGuard, loaderLogo, refitSheets } from '../shell/legacy.js';

/**
 * Nodes from server-made workspace markup.
 *
 * @param {string}   html The markup.
 * @param {Document} doc  The page's document.
 * @return {Node[]} The nodes, in the page's document.
 */
function parse( html, doc ) {
	// eslint-disable-next-line no-restricted-syntax -- the pane host: PHP's own workspace markup (CONTRACT.md 5e).
	const inert = new window.DOMParser().parseFromString(
		'<body>' + String( html || '' ) + '</body>',
		'text/html'
	);
	// A script element in the markup never runs and is not kept: the scripts a pane runs are the ones PHP names in
	// the answer's data (runScripts()). PHP refuses a pane with one or with an event handler attribute.
	inert.body.querySelectorAll( 'script' ).forEach( ( el ) => el.remove() );
	inert.body
		.querySelectorAll( '*' )
		.forEach( ( el ) =>
			[ ...el.attributes ]
				.filter( ( attr ) => /^on/i.test( attr.name ) )
				.forEach( ( attr ) => el.removeAttribute( attr.name ) )
		);
	return [ ...inert.body.childNodes ].map( ( node ) =>
		doc.adoptNode( node )
	);
}

/**
 * What PHP allows a pane's scripts (`mankaiApp.paneScripts`, mankai_app_pane_script_rules()): the folders a
 * script file may come from and the window properties a pane's data may set, by name.
 *
 * @param {Window} win The page's window.
 * @return {{bases: string[], globals: string[]}} The rules (none: nothing runs).
 */
function rules( win ) {
	const own = ( win.mankaiApp && win.mankaiApp.paneScripts ) || {};
	return {
		bases: Array.isArray( own.bases ) ? own.bases : [],
		globals: Array.isArray( own.globals ) ? own.globals : [],
	};
}

/**
 * Whether one script the answer names may run: a file on this page's own origin inside one of the plugin's
 * folders PHP named, and data only for the window properties PHP declared.
 *
 * @param {Object} entry { handle, src, globals, every }.
 * @param {Window} win   The page's window.
 * @return {boolean} True when it may run.
 */
export function mayRun( entry, win ) {
	if ( ! entry || 'string' !== typeof entry.src ) {
		return false;
	}
	const names = Object.keys( entry.globals || {} );
	const declared = names.every( ( name ) =>
		rules( win ).globals.includes( name )
	);
	if ( '' === entry.src ) {
		return declared; // Data only, no file.
	}
	let url = null;
	try {
		url = new URL( entry.src, win.location.href );
	} catch {
		return false;
	}
	const allowed = rules( win );
	const inside = allowed.bases.some( ( base ) => {
		try {
			const root = new URL( base, win.location.href );
			return (
				root.origin === win.location.origin &&
				url.origin === win.location.origin &&
				url.pathname.startsWith( root.pathname )
			);
		} catch {
			return false;
		}
	} );
	return inside && /\.js$/.test( url.pathname ) && declared;
}

/** Script files loaded once on this page by a pane (by handle). */
const once = new Set();

/**
 * Loads one script file and waits for it.
 *
 * @param {Element}  box   Where the element goes.
 * @param {Object}   entry { handle, src }.
 * @param {Document} doc   The page's document.
 * @param {string}   id    The element's id ('' for none).
 * @return {Promise<void>} Resolves when it has run (or failed to load).
 */
function load( box, entry, doc, id ) {
	return new Promise( ( resolve ) => {
		const fresh = doc.createElement( 'script' );
		fresh.setAttribute( 'data-cp-script', String( entry.handle || '' ) );
		if ( id ) {
			fresh.id = id;
		}
		fresh.async = false;
		fresh.onload = fresh.onerror = () => resolve();
		fresh.src = entry.src;
		box.append( fresh );
	} );
}

/**
 * Runs the scripts a pane's answer names (`data.scripts`, mankai_app_pane_html()), in order, and nothing else:
 * each entry's data is set on window, then its file loads. A plugin file the renderer printed in place
 * (`every`) loads every time the markup arrives, as the PHP workspace ran its copy every time; a file the
 * renderer queued loads once a page, unless the page has it. An entry PHP's rules do not allow is skipped
 * whole.
 *
 * @param {Object[]} scripts The answer's scripts.
 * @param {Element}  box     What the markup went into.
 * @param {Document} doc     The page's document.
 * @return {Promise<void>} Resolves when every file has run.
 */
export async function runScripts( scripts, box, doc ) {
	const win = doc.defaultView;
	for ( const entry of Array.isArray( scripts ) ? scripts : [] ) {
		if ( ! mayRun( entry, win ) ) {
			continue;
		}
		const id = String( entry.handle || '' ) + '-js';
		if (
			! entry.every &&
			( once.has( entry.handle ) || doc.getElementById( id ) )
		) {
			continue;
		}
		Object.keys( entry.globals || {} ).forEach( ( name ) => {
			win[ name ] = entry.globals[ name ];
		} );
		if ( '' === entry.src ) {
			continue;
		}
		if ( entry.every ) {
			await load( box, entry, doc, '' );
		} else {
			once.add( entry.handle );
			await load( doc.body, entry, doc, id );
		}
	}
}

/**
 * The pane host: one per workspace screen. paneHost() makes it.
 */
class PaneHost {
	/**
	 * @param {Object} ctx  The screen's context.
	 * @param {Object} spec See paneHost().
	 */
	constructor( ctx, spec ) {
		this.ctx = ctx;
		this.spec = spec;
		this.doc = spec.body.ownerDocument;
		this.edited = false;
		this.dismissers = [];
		this.bindMenus();
		this.watchRoom( ctx );
		const editing = ( event ) => this.noteEdit( event );
		ctx.on( this.doc, 'input', editing, true );
		ctx.on( this.doc, 'change', editing, true );
	}

	/**
	 * The open Actions menus.
	 *
	 * @return {Element[]} The menus.
	 */
	menus() {
		return [
			...this.spec.root.querySelectorAll( 'details.cp-ws-menupop[open]' ),
		];
	}

	/**
	 * Closes every Actions menu.
	 */
	closeMenus() {
		this.menus().forEach( ( d ) => d.removeAttribute( 'open' ) );
	}

	/**
	 * Fits the pane's sheets again once the page around it has laid out, and whenever the room the page has
	 * changes without a window resize (the page's scrollbar coming or going: the document's own box changes
	 * width). A sheet measured during an in-place visit, while the previous, longer page still had its
	 * scrollbar, was otherwise left at that width.
	 *
	 * @param {Object} ctx The screen's context (its signal ends the watch).
	 */
	watchRoom( ctx ) {
		const win = this.doc.defaultView;
		this.refit = () => refitSheets( this.spec.body );
		if ( ! win.ResizeObserver ) {
			return;
		}
		const room = new win.ResizeObserver( () => this.refit() );
		room.observe( this.doc.documentElement );
		if ( ctx.signal ) {
			ctx.signal.addEventListener( 'abort', () => room.disconnect(), {
				once: true,
			} );
		}
	}

	/**
	 * Fits the sheets after the next two frames, when the new pane and the page around it have laid out.
	 */
	refitSoon() {
		const win = this.doc.defaultView;
		if ( ! win.requestAnimationFrame ) {
			return;
		}
		win.requestAnimationFrame( () =>
			win.requestAnimationFrame( () => this.refit() )
		);
	}

	/**
	 * What belongs to the record shown goes when its pane is replaced: the menus, and whatever was told
	 * through onDismiss() (the side panel; cp-workspace.js dismissRecordScopedUi()).
	 */
	dismiss() {
		this.closeMenus();
		this.dismissers.forEach( ( fn ) => fn() );
	}

	/**
	 * Tells fn whenever the record's pane is replaced (another record, a waiting, failed or empty pane).
	 *
	 * @param {Function} fn () => void.
	 */
	onDismiss( fn ) {
		this.dismissers.push( fn );
	}

	/**
	 * The Actions menus: one open at a time, a click outside or Escape closes them (Escape gives focus
	 * back to the menu's button).
	 */
	bindMenus() {
		const { ctx, doc } = this;
		ctx.on(
			doc,
			'toggle',
			( event ) => {
				const opened = event.target;
				if (
					opened.matches &&
					opened.matches( 'details.cp-ws-menupop' ) &&
					opened.open
				) {
					this.menus()
						.filter( ( d ) => d !== opened )
						.forEach( ( d ) => d.removeAttribute( 'open' ) );
				}
			},
			true
		);
		ctx.on( doc, 'click', ( event ) => {
			if (
				! event.target.closest ||
				! event.target.closest( 'details.cp-ws-menupop' )
			) {
				this.closeMenus();
			}
		} );
		ctx.on( doc, 'keydown', ( event ) => {
			const open = 'Escape' === event.key ? this.menus()[ 0 ] : null;
			if ( open ) {
				open.removeAttribute( 'open' );
				const summary = open.querySelector( 'summary' );
				if ( summary ) {
					summary.focus();
				}
			}
		} );
	}

	/**
	 * Notes an edit in a pane that is in edit mode.
	 *
	 * @param {Event} event An input or change.
	 */
	noteEdit( event ) {
		const body = this.spec.body;
		const bar = body.querySelector( '.cp-ws-ptoolbar' );
		if (
			bar &&
			'edit' === bar.getAttribute( 'data-ws-toolbar-mode' ) &&
			body.contains( event.target ) &&
			! event.target.closest( '[type="search"]' )
		) {
			this.edited = true;
		}
	}

	/**
	 * Draws the parts the answer carries as data into their placeholders. A part with no placeholder, a kind the
	 * screen does not draw, and a placeholder no part came for are each left as they are and reported once
	 * through the window's console (a miss is a defect in what PHP sent or what the screen draws; there are none
	 * on a correct pane, so a warning is never expected).
	 *
	 * @param {Element} box   What the markup went into.
	 * @param {Array}   parts The answer's `data.parts`: { kind, data }.
	 * @return {string[]} What was reported (empty when every part and every placeholder met).
	 */
	fill( box, parts ) {
		const list = Array.isArray( parts ) ? parts : [];
		const misses = [];
		for ( const part of list ) {
			if ( ! this.spec.draw ) {
				return misses;
			}
			if ( ! part || ! /^[a-z][a-z0-9-]*$/.test( part.kind ) ) {
				misses.push( 'a part has no usable kind' );
				continue;
			}
			const hole = box.querySelector(
				'[data-cp-part="' + part.kind + '"]'
			);
			if ( ! hole ) {
				misses.push( 'part "' + part.kind + '" has no placeholder' );
				continue;
			}
			// The hole and the miss list go to the drawer too: a frame moves what PHP left inside its placeholder.
			const drawn = this.spec.draw(
				part.kind,
				part.data,
				hole,
				( text ) => misses.push( text )
			);
			if ( drawn ) {
				hole.replaceWith( drawn );
			} else {
				misses.push( 'part "' + part.kind + '" has no drawer' );
			}
		}
		if ( list.length ) {
			const sent = new Set( list.map( ( part ) => part && part.kind ) );
			for ( const hole of box.querySelectorAll( '[data-cp-part]' ) ) {
				const kind = hole.getAttribute( 'data-cp-part' );
				if ( ! sent.has( kind ) ) {
					misses.push( 'placeholder "' + kind + '" has no part' );
				}
			}
		}
		if ( misses.length ) {
			this.doc.defaultView.console.warn(
				'[mankai app] pane parts: ' + misses.join( '; ' )
			);
		}
		return misses;
	}

	/**
	 * Puts server-made markup in an element, in place of what was there or after it.
	 *
	 * @param {Element} box     The element.
	 * @param {string}  html    The markup.
	 * @param {boolean} add     After what is there (the panel root, after `#cp-ws`).
	 * @param {Array}   scripts The answer's `data.scripts`.
	 * @param {Array}   parts   The answer's `data.parts` (drawn into their placeholders).
	 * @return {Promise<void>} Resolves when the scripts it names have run.
	 */
	insert( box, html, add = false, scripts = [], parts = [] ) {
		const nodes = parse( html, this.doc );
		if ( add ) {
			box.append( ...nodes );
		} else {
			// The guards the old markup bound give back their listeners on the document and the window.
			[ ...box.children ].forEach( ( el ) => unsavedGuard.stop( el ) );
			replaceKids( box, nodes );
		}
		this.fill( box, parts );
		unsavedGuard.bind();
		return runScripts( scripts, box, this.doc );
	}

	/**
	 * A record's pane.
	 *
	 * @param {string} html    The pane (mankai_app_pane_html()).
	 * @param {Array}  scripts The answer's `data.scripts`.
	 * @param {Array}  parts   The answer's `data.parts`.
	 */
	show( html, scripts = [], parts = [] ) {
		this.dismiss();
		this.insert( this.spec.body, html, false, scripts, parts );
		this.edited = false;
		this.spec.scroll.scrollTop = 0;
		this.refitSoon();
	}

	/**
	 * The waiting pane: the loading flower, named for screen readers.
	 *
	 * @param {string} label "Loading…".
	 */
	wait( label ) {
		this.dismiss();
		const inner = h( 'div', { class: 'cp-mankai-loader__inner' } );
		inner.append( ...parse( loaderLogo(), this.doc ) );
		replaceKids(
			this.spec.body,
			h(
				'div',
				{
					class: 'cp-mankai-loader cp-mankai-loader--pane',
					role: 'status',
					'aria-busy': 'true',
					'aria-live': 'polite',
					'aria-label': label,
				},
				inner
			)
		);
		this.spec.scroll.scrollTop = 0;
	}

	/**
	 * The pane that did not load, with a way to try again.
	 *
	 * @param {string}   message Why.
	 * @param {Function} retry   Tries again.
	 */
	failed( message, retry ) {
		const again = h(
			'button',
			{ type: 'button', class: 'crm-btn crm-btn--secondary crm-btn--sm' },
			this.spec.words.tryAgain
		);
		this.ctx.on( again, 'click', retry );
		replaceKids(
			this.spec.body,
			h(
				'div',
				{ class: 'cp-ws-error' },
				h( 'p', { class: 'cp-ws-error__text' }, message ),
				again
			)
		);
	}

	/**
	 * The pane with no record open.
	 *
	 * @param {string} text What it says.
	 */
	empty( text ) {
		this.dismiss();
		this.edited = false;
		replaceKids(
			this.spec.body,
			h(
				'div',
				{ class: 'cp-ws-empty' },
				h(
					'div',
					{ class: 'cp-ws-empty__inner' },
					h( 'p', { class: 'cp-ws-empty__text' }, text )
				)
			)
		);
	}

	/**
	 * The screen's handler for the pane's action buttons. The menu stays open, as on the PHP page: the
	 * question's own click closes it.
	 *
	 * @param {string}   selector The buttons (e.g. `[data-cp-quote-action]`).
	 * @param {Function} run      ( button, event ) => void.
	 */
	onAction( selector, run ) {
		const body = this.spec.body;
		this.ctx.on( body, 'click', ( event ) => {
			const button = event.target.closest
				? event.target.closest( selector )
				: null;
			if ( button && body.contains( button ) ) {
				event.preventDefault();
				run( button, event );
			}
		} );
	}

	/**
	 * Whether the pane has edits not saved.
	 *
	 * @return {boolean} True when it has.
	 */
	dirty() {
		return this.edited;
	}

	/**
	 * Whether the pane may be replaced: the side panel's guard, then the pane's own edits.
	 *
	 * @return {Promise<boolean>} True to go on.
	 */
	async mayReplace() {
		const ok = await unsavedGuard.mayLeave(
			this.doc.getElementById( 'cp-sv-side-panel' )
		);
		if ( ! ok || ! this.edited ) {
			return ok;
		}
		const leave = await unsavedGuard.ask();
		this.edited = ! leave;
		return leave;
	}
}

/**
 * The pane host.
 *
 * @param {Object}   ctx         The screen's context (listeners through ctx.on()).
 * @param {Object}   spec
 * @param {Element}  spec.body   Where the record's pane goes (`#cp-ws-main-body`).
 * @param {Element}  spec.scroll What scrolls it (`#cp-ws-main-scroll`), back to the top for a new pane.
 * @param {Element}  spec.root   What its menus belong to (`#cp-ws`).
 * @param {Object}   spec.words  { tryAgain }.
 * @param {Function} spec.draw   ( kind, data, hole, miss ) => the element for a part, or null (optional). `hole` is the placeholder (a frame
 *                               takes the markup PHP left inside it) and `miss( text )` adds a defect to what fill() reports.
 * @return {Object} { insert, show, wait, failed, empty, onAction, onDismiss, dirty, mayReplace, closeMenus }.
 */
export function paneHost( ctx, spec ) {
	return new PaneHost( ctx, spec );
}

/**
 * Other server-made staff markup a screen hosts as it is (the form builder's paid Steps piece, a Settings card another
 * feature prints, a translated line with a link; refused by PHP like a pane when it holds code,
 * mankai_app_pane_html_refusal()), parsed the same way: in an inert document, event handler attributes dropped, any
 * script element left out. Nothing in it runs. The one function for such pieces.
 *
 * @param {string}   html The markup.
 * @param {Document} doc  The page's document.
 * @return {Node[]} Its nodes, in the page's document, not yet in the page.
 */
export function serverNodes( html, doc ) {
	return parse( html, doc ).filter(
		( node ) => ! ( 1 === node.nodeType && node.matches( 'script' ) )
	);
}

/**
 * Puts a server-made sheet (the invoice or quote sheet PHP renders, the one its PDF and the client's page are
 * made from) into its sandboxed frame as the frame's whole document. The frame runs no script; nothing is parsed
 * into this page. The sheet a page prints (`printed`) has its line ends made what the HTML parser makes them in an
 * attribute (CR LF and a lone CR become LF), so the document is the one a page load gives the frame; a sheet a
 * script sets later is set as it came, as the PHP pages' scripts set it. The editors' live preview is the one user
 * (CONTRACT.md 5e).
 *
 * @param {HTMLIFrameElement} frame   The sheet's frame.
 * @param {string}            html    The sheet's document.
 * @param {boolean}           printed The sheet a page load prints.
 */
export function sheetDocument( frame, html, printed ) {
	const doc = String( html || '' );
	frame.srcdoc = printed ? doc.replace( /\r\n?/g, '\n' ) : doc;
}
