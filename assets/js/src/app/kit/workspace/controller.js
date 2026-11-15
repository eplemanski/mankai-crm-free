/**
 * The workspace's controller: what cp-workspace.js does for a list-rail workspace, on a browser-drawn route
 * (that script never loads there). It draws from the resource's `list`, `pane`, `panels` and `strings`
 * answers (src/app/workspace.php) and keeps the address and Back and Forward in step through the router:
 * a row opens its record with a new history entry, a view tab, the search and the pane's Back replace the
 * entry, as cp-workspace.js does. kit/workspace.js is its public face; the screen supplies the row and
 * the pane's actions.
 */
import { ActionIds } from '../../shell/wire.js';
import { adoptNotices, releaseNotices } from '../../shell/notices.js';
import { contentWrap } from '../frame.js';
import { errorState } from '../error-state.js';
import { drawRefusal, isRefusal } from '../refusal.js';
import { toast } from '../feedback.js';
import { paneHost } from '../pane-host.js';
import { argsOf, addressOf, carrySwitch, stateOf } from './address.js';
import { drawRail, lightTab } from './rail.js';
import { createRows } from './rows.js';
import { drawLayout } from './layout.js';
import { bindRowKeys, bindStrip, syncStacked } from './motion.js';
import { applyUpdate, selectRecord, runWrite, refreshAll } from './update.js';

export class Workspace {
	/**
	 * @param {Object} ctx  The screen's context.
	 * @param {Object} spec See kit/workspace.js.
	 */
	constructor( ctx, spec ) {
		this.ctx = ctx;
		this.spec = Object.assign( { defaultView: '' }, spec );
		this.win = ctx.root.ownerDocument.defaultView;
		this.st = stateOf( ctx.params, this.spec );
		this.asked = 0;
		this.shown = 0;
		this.ui = null;
		this.host = null;
		this.record = { id: 0, version: '' };
		this.mine = null;
		this.scrolls = new Map();
		this.ids = new ActionIds();
		this.haveWords = false;
		this.typed = 0;
		this.listAsk = 0;
		this.drawn = Object.assign( {}, this.st );
	}

	/**
	 * An operation of the screen's resource.
	 *
	 * @param {string} id   Its id in the request.
	 * @param {string} name The operation.
	 * @param {Object} args Its arguments.
	 * @return {Object} The operation.
	 */
	op( id, name, args ) {
		return { id, resource: this.spec.resource, op: name, args: args || {} };
	}

	/**
	 * A word: the screen's own (its `strings` answer), else the kit's.
	 *
	 * @param {string} key  The key.
	 * @param {Array}  vars Placeholder values.
	 * @return {string} The text.
	 */
	w( key, vars ) {
		return this.ctx.t( key, vars );
	}

	/**
	 * The address's own arguments, for a visit drawn as a page load draws it.
	 *
	 * @return {Object} The arguments.
	 */
	addressArgs() {
		const args = Object.assign( {}, this.ctx.params );
		delete args.mankai_app;
		return args;
	}

	/**
	 * The first draw: from the answers printed with the page, or asked for now (a visit drawn in place).
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn.
	 */
	async start( first ) {
		const id = ++this.asked;
		this.ctx.setState( 'loading' );
		let results = first && first.list ? first : null;
		if ( ! results ) {
			const args = this.addressArgs();
			const ops = [
				this.op(
					'list',
					'list',
					Object.assign( {}, args, { from_list: false } )
				),
				this.op( 'pane', 'pane', args ),
				this.op( 'panels', 'panels' ),
			];
			if ( ! this.haveWords ) {
				ops.push( this.op( 'strings', 'strings' ) );
			}
			try {
				results = await this.ctx.ask( ops );
			} catch {
				return;
			}
		}
		if ( id !== this.asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			this.ctx.addStrings( results.strings.data );
			this.haveWords = true;
			this.spec.onWords( results.strings );
		}
		if ( ! results.list.ok ) {
			this.failedList( results.list );
			return;
		}
		this.draw( results );
		this.ctx.setState( 'ready' );
	}

	/**
	 * The list did not come: the kit's error state, with a way to try again.
	 *
	 * @param {Object} answer The refusal.
	 */
	failedList( answer ) {
		const wrap = contentWrap( this.ctx.root );
		[ ...wrap.querySelectorAll( '.cp-app-error' ) ].forEach( ( el ) =>
			el.remove()
		);
		if ( this.refusal ) {
			this.refusal.remove();
			this.refusal = null;
		}
		if ( this.spec.refusal && isRefusal( answer ) ) {
			// A person the finance check refuses: PHP's own words, as its page printed them.
			this.refusal = drawRefusal( this.ctx, answer, this.spec.refusal );
			this.ctx.setState( 'ready' );
			return;
		}
		wrap.append(
			errorState( this.ctx, {
				title: this.w( 'load_failed' ),
				text: answer.error ? answer.error.message : '',
				retry: this.w( 'retry' ),
				onRetry: () => this.start( null ),
			} )
		);
		this.ctx.setState( 'error' );
	}

	/**
	 * Draws the page from the first answers.
	 *
	 * @param {Object} results { list, pane, panels }.
	 */
	draw( results ) {
		const meta = results.list.meta;
		this.adopt( meta );
		const rail = drawRail( {
			title: this.w( 'title' ),
			compose: Object.assign(
				{ extra: 'cp-ws-new-btn' },
				meta.compose,
				'function' === typeof this.spec.compose
					? this.spec.compose()
					: this.spec.compose || {}
			),
			after: this.spec.railExtra ? this.spec.railExtra() : null,
			views: meta.views,
			label: this.w( 'search' ),
			search: this.st.search,
		} );
		const rows = createRows( {
			draw: ( row ) => this.spec.row( row ),
			loadMore: this.w( 'kit_ws_load_more' ),
		} );
		const ui = drawLayout( {
			entity: this.spec.entity,
			variant: this.spec.variant,
			state: this.st,
			listLabel: this.w( 'list_label' ),
			mainLabel: this.w( 'main_label' ),
			rail: rail.el,
			rows,
			head: this.spec.mainHead ? this.spec.mainHead() : null,
		} );
		this.ui = Object.assign( ui, { rail, rows } );
		contentWrap( this.ctx.root ).append( ui.wrap );
		adoptNotices( rail.title );
		this.host = paneHost( this.ctx, {
			body: ui.body,
			scroll: ui.scroll,
			root: ui.root,
			words: { tryAgain: this.w( 'kit_ws_try_again' ) },
			draw: ( kind, data, hole, miss ) => {
				const part = this.spec.parts && this.spec.parts[ kind ];
				return part
					? part( data, ( key ) => this.w( key ), hole, miss )
					: null;
			},
		} );
		if ( this.spec.onHost ) {
			this.spec.onHost( this.host );
		}
		rows.show( results.list.data, meta );
		rows.mark( this.st.id );
		this.showPane( results.pane );
		if ( results.panels && results.panels.ok ) {
			this.host.insert(
				ui.wrap,
				results.panels.data.html,
				true,
				results.panels.data.scripts
			);
		}
		this.bind();
		this.afterFirst( meta );
	}

	/**
	 * Takes the state the server worked out for the address (its view, filters and the record it opens on).
	 *
	 * @param {Object} meta The list's meta.
	 */
	adopt( meta ) {
		this.spec.defaultView = meta.default_view || this.spec.defaultView;
		Object.assign( this.st, {
			id: meta.selected,
			mode: meta.selected ? 'view' : '',
			view: meta.view,
			status: meta.status,
			attention: meta.attention,
			search: meta.search,
		} );
		this.drawn = Object.assign( {}, this.st );
		if ( this.ui ) {
			lightTab( this.ui.rail.strip, this.st );
			this.ui.rows.mark( this.st.id );
		}
	}

	/**
	 * A write from the pane (kit/workspace/update.js runWrite()).
	 *
	 * @param {string} name    The write operation.
	 * @param {Object} args    Its arguments (id, version and its own).
	 * @param {Object} options { control, removes }.
	 * @return {Promise<Object|null|undefined>} The write's answer.
	 */
	write( name, args, options ) {
		return runWrite( this, name, args, options );
	}

	/**
	 * The list and the open record drawn again (kit/workspace/update.js refreshAll()).
	 *
	 * @return {Promise<void>} Resolves when drawn.
	 */
	refresh() {
		return this.ui ? refreshAll( this ) : Promise.resolve();
	}

	/**
	 * What cp-workspace.js does once the page is drawn: stacked mode, the lit tab in view, the open
	 * record's address, the open row in view.
	 *
	 * @param {Object} meta The list's meta.
	 */
	afterFirst( meta ) {
		syncStacked( this.win, this.ui.root, Boolean( this.st.id ) );
		lightTab( this.ui.rail.strip, this.st );
		this.reveal();
		const named = Object.prototype.hasOwnProperty.call(
			this.ctx.params,
			this.spec.idParam
		);
		if (
			( this.st.id && ! named ) ||
			Object.keys( meta.params || {} ).length
		) {
			this.ctx.replaceAddress( this.address(), { follow: false } );
		}
		const lit = this.ui.rows.el.querySelector( '.cp-ws-row.is-active' );
		if ( lit ) {
			lit.scrollIntoView( { block: 'center' } );
		}
	}

	/**
	 * Shows a `pane` answer.
	 *
	 * @param {Object} answer The answer.
	 * @return {boolean} Whether a pane was shown.
	 */
	showPane( answer ) {
		if ( ! answer || ! answer.ok ) {
			this.host.failed(
				( answer && answer.error && answer.error.message ) ||
					this.w( 'kit_ws_load_failed' ),
				() => this.select( this.st.id, { focus: false } )
			);
			return false;
		}
		this.host.show(
			answer.data.html,
			answer.data.scripts,
			answer.data.parts
		);
		this.record = answer.meta.record || { id: 0, version: '' };
		if ( this.spec.onPane ) {
			this.spec.onPane( answer, this.ui.body );
		}
		return true;
	}

	/**
	 * The pane now shows no record: the screen's part around it says so too (spec.onPane( null )).
	 */
	emptied() {
		this.record = { id: 0, version: '' };
		if ( this.spec.onPane ) {
			this.spec.onPane( null, this.ui.body );
		}
	}

	/**
	 * The listeners of a drawn page, each through ctx.on().
	 */
	bind() {
		const { ctx, ui } = this;
		this.reveal = bindStrip( ctx, ui.root, ui.rail.strip, ui.rail.wrap );
		bindRowKeys( ctx, ui.list, () => ui.rows.rows() );
		ctx.on( this.win, 'resize', () =>
			syncStacked( this.win, ui.root, Boolean( this.st.id ) )
		);
		ctx.on( ui.rail.strip, 'click', ( event ) => this.onTab( event ) );
		ctx.on( ui.rail.input, 'input', () => this.onSearch() );
		ctx.on( ui.rail.input, 'keydown', ( event ) => {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
			}
		} );
		ctx.on( ui.rows.el, 'click', ( event ) => this.onRow( event ) );
		ctx.on( ui.rows.button, 'click', () => this.more() );
		ctx.on( ui.body, 'click', ( event ) => {
			if (
				event.target.closest &&
				event.target.closest( '[data-ws-back]' )
			) {
				event.preventDefault();
				this.toList();
			}
		} );
		ctx.guard( () => this.host.dirty() );
	}

	/** Brings the lit tab into view (replaced by bindStrip()). */
	reveal() {}

	/**
	 * Opens a record in the pane (cp-workspace.js selectRecord()).
	 *
	 * @param {number} id      The record.
	 * @param {Object} options { title, focus }.
	 * @return {Promise<void>} Resolves when drawn.
	 */
	select( id, options ) {
		return selectRecord( this, id, options );
	}

	/**
	 * The address of the state now, or of the state now with some of it changed.
	 *
	 * @param {Object} change What differs (the record opened from a row).
	 * @return {string} The address.
	 */
	address( change = {} ) {
		return addressOf(
			Object.assign( {}, this.st, change ),
			{
				base: this.ctx.base,
				route: this.ctx.route,
				idParam: this.spec.idParam,
				defaultView: this.spec.defaultView,
			},
			this.win.location.href
		);
	}

	/**
	 * Moves to an address through the router, as this screen's own move (update() then knows it).
	 *
	 * @param {string} href    The address.
	 * @param {Object} options { replace, resetScroll, focus, title }.
	 * @return {Promise<void>} Resolves when done.
	 */
	async go( href, options ) {
		// The list's scroll goes with the entry left and the entry made, as cp-workspace.js keeps it in
		// its history state, for Back and Forward to put back.
		const target = carrySwitch( href, this.win.location.href );
		const top = this.ui.listScroll.scrollTop;
		this.scrolls.set( this.win.location.href, top );
		this.scrolls.set( new URL( target ).href, top );
		this.mine = options;
		try {
			await this.ctx.navigate( target, {
				replace: Boolean( options.replace ),
			} );
		} finally {
			this.mine = null;
		}
	}

	/**
	 * A view tab.
	 *
	 * @param {MouseEvent} event The click.
	 */
	onTab( event ) {
		const tab = event.target.closest( '.cp-ws-rail__bucket' );
		if (
			! tab ||
			'1' === this.ui.root.getAttribute( 'data-cp-ws-slider-dragged' )
		) {
			return;
		}
		this.filter( {
			view: tab.getAttribute( 'data-ws-view' ),
			status: '',
			attention: '',
		} );
	}

	/**
	 * The search, 300 ms after the last key (Enter does nothing more).
	 */
	onSearch() {
		const at = ++this.typed;
		this.ctx.timer( () => {
			const next = this.ui.rail.input.value.trim();
			if ( at === this.typed && next !== ( this.st.search || '' ) ) {
				this.filter( { search: next } );
			}
		}, 300 );
	}

	/**
	 * A new view of the list: asked through the unsaved-changes gate, the address replaced, the list
	 * drawn again from its top.
	 *
	 * @param {Object} partial The filters that change.
	 */
	async filter( partial ) {
		if ( ! ( await this.host.mayReplace() ) ) {
			lightTab( this.ui.rail.strip, this.st );
			return;
		}
		Object.assign( this.st, partial );
		lightTab( this.ui.rail.strip, this.st );
		if ( this.ui.rail.input.value !== this.st.search ) {
			this.ui.rail.input.value = this.st.search || '';
		}
		this.reveal();
		await this.go( this.address(), { replace: true, resetScroll: true } );
	}

	/**
	 * A plain click on a row opens its record in place, with a new history entry; any other click is
	 * the browser's.
	 *
	 * @param {MouseEvent} event The click.
	 */
	async onRow( event ) {
		const row = event.target.closest( '.cp-ws-row' );
		if (
			! row ||
			event.ctrlKey ||
			event.metaKey ||
			event.shiftKey ||
			0 !== event.button ||
			row.hasAttribute( 'data-ws-hard' )
		) {
			return;
		}
		event.preventDefault();
		const id = parseInt( row.getAttribute( 'data-ws-row' ) || '0', 10 );
		if ( ! id || ( id === this.st.id && 'edit' !== this.st.mode ) ) {
			return;
		}
		if ( ! ( await this.host.mayReplace() ) ) {
			return;
		}
		// As cp-workspace.js selectRecord(): the row is lit and the record shown (stacked mode hides the
		// list) before the entry is written, so the entry left keeps the list's scroll as it then is.
		this.ui.rows.mark( id );
		syncStacked( this.win, this.ui.root, true );
		const title = row.querySelector( '.cp-ws-row__title' );
		// The address is built from the state, as cp-workspace.js buildUrl() does, not taken from the row's
		// link: PHP puts the search into that link unencoded, so a search with # in it cuts the link short.
		await this.go( this.address( { id } ), {
			title: title ? title.textContent : '',
			focus: true,
		} );
	}

	/**
	 * The pane's Back (stacked mode): no record open, the address replaced.
	 */
	async toList() {
		if ( ! ( await this.host.mayReplace() ) ) {
			return;
		}
		await this.go(
			addressOf(
				Object.assign( {}, this.st, { id: 0 } ),
				{
					base: this.ctx.base,
					route: this.ctx.route,
					idParam: this.spec.idParam,
					defaultView: this.spec.defaultView,
				},
				this.win.location.href
			),
			{ replace: true }
		);
	}

	/**
	 * A new query for the same route (a row, a tab, the search, Back and Forward, a link to the list).
	 *
	 * @param {Object} params The address's query.
	 * @param {Object} info   { how: push, replace or pop }.
	 * @return {Promise<void>} Resolves when drawn.
	 */
	update( params, info = {} ) {
		this.ctx.params = params;
		const next = stateOf( params, this.spec );
		if ( this.mine && ! params.cp_view ) {
			// The address leaves the default view out, and with a search in it would read as All: the view
			// in force stays, as cp-workspace.js keeps it in its own state.
			next.view = this.st.view;
		}
		return applyUpdate( this, next, this.mine, info.how || '' );
	}

	/**
	 * Load more: the next page after the rows there are.
	 *
	 * @return {Promise<void>} Resolves when drawn.
	 */
	async more() {
		const { rows } = this.ui;
		const offset =
			parseInt( rows.el.getAttribute( 'data-offset' ) || '0', 10 ) || 0;
		const last = rows.el.getAttribute( 'data-last-group' ) || '';
		rows.button.disabled = true;
		rows.button.classList.add( 'is-loading' );
		let answer = null;
		try {
			answer = await this.ctx.ask(
				this.op(
					'list',
					'list',
					argsOf( this.st, this.spec.idParam, {
						offset,
						last_group: last,
						from_list: true,
					} )
				)
			);
		} catch {
			return;
		}
		rows.button.disabled = false;
		rows.button.classList.remove( 'is-loading' );
		if ( ! answer.ok ) {
			toast( {
				variant: 'error',
				title: this.w( 'kit_ws_error' ),
				message: answer.error.message || this.w( 'kit_ws_load_failed' ),
			} );
			return;
		}
		rows.add( answer.data, answer.meta );
		rows.mark( this.st.id );
	}

	/**
	 * The screen stops.
	 */
	stop() {
		this.asked++;
		this.shown++;
		if ( this.ui ) {
			releaseNotices( this.ui.wrap );
		}
	}
}
