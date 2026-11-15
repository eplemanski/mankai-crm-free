/**
 * A records list page as the PHP list pages lay it out (KIT-CATALOG sections 1, 2, 5, 7, 15): the hub bar, the page
 * frame with its head (list-frame.js), the records surface holding the table and, under it, the pages, the empty
 * state or the error state, and after the surface what the page keeps for later (its dialogs). Each part is drawn
 * again only when what it shows changed: the bar is drawn once and told of a new view (so an open search stays open
 * and focus stays in it, as the in-place list does today), the header when its filters changed, the rows when the list
 * did, the part under the table when the pages or the state did.
 *
 * The screen says what each part is; the view draws nothing of its own but the surface and the table.
 */
import { h, replaceKids } from '../shell/dom.js';
import { setCommandBar } from './bar-slot.js';
import { listFrame } from './list-frame.js';
import { releaseFrame } from './frame.js';
import { table, tableWrap } from './table.js';
import { focusSpot, refocus } from './list-focus.js';
import { keyOf } from './list-screen.js';

/**
 * The view.
 */
class ListView {
	/**
	 * @param {Object}        ctx             The screen's context.
	 * @param {Object}        spec
	 * @param {Function}      spec.frame      () => listFrame()'s { classes, head, title } (asked at the first draw, when the
	 *                                        screen's words have come).
	 * @param {string}        spec.surface    The records surface's classes.
	 * @param {string[]|null} spec.wrap       tableWrap()'s two class lists; null for a table that sits in the surface itself.
	 * @param {Object}        spec.table      { classes, id, tbody: the body's id }.
	 * @param {Function}      spec.bar        ( meta ) => [ spacer, bar ].
	 * @param {Function}      spec.syncBar    ( bar, meta ) => void: a new view in the bar drawn before.
	 * @param {Function}      spec.head       ( meta ) => the header `<tr>`; spec.headKey ( meta ) => what it shows.
	 * @param {Function}      spec.row        ( row, meta ) => a `<tr>`.
	 * @param {Function}      spec.foot       ( list ) => what goes under the table, or null; spec.footKey ( list ) likewise.
	 * @param {Function}      spec.kept       ( meta ) => elements kept after the surface (made once by the screen).
	 * @param {Function}      spec.bare       ( list ) => the list draws no table (its empty state stands alone); optional.
	 * @param {Function}      spec.afterTable ( meta ) => an element kept right after the table (made once); optional.
	 * @param {Function}      spec.above      Optional: ( meta ) => the part over the table (list tabs), or null;
	 *                                        spec.aboveKey ( meta ) what it shows.
	 * @param {Function}      spec.emptyRow   Optional: ( meta ) => the `<tr>` the body holds when no row is left, as the
	 *                                        page prints its empty state inside the table.
	 */
	constructor( ctx, spec ) {
		this.ctx = ctx;
		this.spec = spec;
		this.thead = h( 'thead' );
		this.tbody = h( 'tbody', { id: spec.table.tbody } );
		const tbl = table( { classes: spec.table.classes, id: spec.table.id } );
		tbl.replaceChildren( this.thead, this.tbody );
		this.holder = spec.wrap
			? tableWrap( spec.wrap[ 0 ], spec.wrap[ 1 ], tbl )
			: tbl;
		this.surface = h( 'div', { class: spec.surface }, this.holder );
		this.extra = null;
		this.aboveEl = null;
		this.keys = {};
		this.bar = [];
		this.page = null;
		this.below = null;
	}

	/**
	 * Draws a part when its key changed.
	 *
	 * @param {string}   part Its name.
	 * @param {*}        key  What it shows.
	 * @param {Function} draw Draws it.
	 */
	when( part, key, draw ) {
		const k = keyOf( key );
		if ( k !== this.keys[ part ] ) {
			draw();
			this.keys[ part ] = k;
		}
	}

	/**
	 * Draws the part over the table again.
	 *
	 * @param {Object} meta The list's meta.
	 */
	drawAbove( meta ) {
		const next = this.spec.above( meta );
		if ( this.aboveEl && next ) {
			this.aboveEl.replaceWith( next );
		} else if ( this.aboveEl ) {
			this.aboveEl.remove();
		} else if ( next ) {
			this.surface.insertBefore( next, this.holder );
		}
		this.aboveEl = next;
	}

	/**
	 * The parts a list answer draws.
	 *
	 * @param {Object} list An answer that is ok.
	 */
	drawList( list ) {
		const spec = this.spec;
		const meta = list.meta;
		if ( ! this.bar.length ) {
			this.bar = setCommandBar( this.ctx.root, spec.bar( meta ) );
			this.keys.bar = keyOf( meta.filters );
		}
		this.when( 'bar', meta.filters, () =>
			spec.syncBar( this.bar[ 1 ], meta )
		);
		this.when( 'head', spec.headKey( meta ), () =>
			replaceKids( this.thead, spec.head( meta ) )
		);
		const extra = spec.afterTable ? spec.afterTable( meta ) : null;
		if ( extra && extra !== this.extra ) {
			this.extra = extra;
			this.holder.after( extra );
		}
		if ( spec.above ) {
			this.when( 'above', spec.aboveKey( meta ), () =>
				this.drawAbove( meta )
			);
		}
		const noRows = ! list.data.length && spec.emptyRow;
		this.when( 'rows', noRows ? [ list.data, meta.empty ] : list.data, () =>
			replaceKids(
				this.tbody,
				noRows
					? [ spec.emptyRow( meta ) ]
					: list.data.map( ( row ) => spec.row( row, meta ) )
			)
		);
		spec.kept( meta ).forEach( ( el ) => {
			if ( el.parentNode !== this.page ) {
				this.page.append( el );
			}
		} );
	}

	/**
	 * Draws an answer.
	 *
	 * @param {Object} list The list answer (ok or not).
	 */
	draw( list ) {
		const spot = focusSpot( this.surface );
		if ( ! this.page ) {
			this.page = listFrame( this.ctx.root, this.spec.frame() );
			this.page.append( this.surface );
		}
		if ( list.ok ) {
			this.drawList( list );
		}
		this.showTable(
			! ( list.ok && this.spec.bare && this.spec.bare( list ) )
		);
		this.when( 'foot', this.spec.footKey( list ), () => {
			if ( this.below ) {
				this.below.remove();
			}
			this.below = this.spec.foot( list );
			if ( this.below ) {
				this.surface.append( this.below );
			}
		} );
		refocus( this.surface, spot );
	}

	/**
	 * Puts the table (and what follows it) in the surface, or takes it out while the empty state stands alone.
	 *
	 * @param {boolean} shown The table shows.
	 */
	showTable( shown ) {
		const parts = [ this.holder, this.extra ].filter( Boolean );
		if ( shown && this.holder.parentNode !== this.surface ) {
			this.surface.prepend( ...parts );
		} else if ( ! shown ) {
			parts.forEach( ( el ) => el.remove() );
		}
	}

	/** Takes the page and its bar away. */
	remove() {
		this.bar.forEach( ( el ) => el.remove() );
		if ( this.page ) {
			releaseFrame( this.page );
			this.page.remove();
		}
	}
}

/**
 * The view for a screen.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec What each part is (see ListView).
 * @return {ListView} { draw( list ), remove() }.
 */
export function listView( ctx, spec ) {
	return new ListView( ctx, spec );
}
