/**
 * The Workflows page (workflows-page.php, mankai_portal_admin_render_workflow_list()): its notices, the page head, the
 * records surface (the table, then its pages or the empty state, then the builder line) and the Run history dialog after
 * it. The hub bar holds the search, the title and the controls a paid module added.
 *
 * The table sits straight in the surface (this page has no table wrapper) and is always there, with an empty body when
 * there is nothing to list, so this page lays itself out and borrows the kit's list view parts one by one.
 */
import { h, replaceKids } from '../../shell/dom.js';
import { routeAddress } from '../../shell/address.js';
import { hubBar } from '../../kit/hub-bar.js';
import { barNewItem } from '../../kit/bar-new.js';
import { searchForm, syncSearch } from '../../kit/search.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { listFrame } from '../../kit/list-frame.js';
import { releaseFrame } from '../../kit/frame.js';
import { pager } from '../../kit/pager.js';
import { emptyState } from '../../kit/empty.js';
import { errorState } from '../../kit/error-state.js';
import { serverNodes } from '../../kit/pane-host.js';
import { focusSpot, refocus } from '../../kit/list-focus.js';
import { keyOf } from '../../kit/list-screen.js';
import { headRow, workflowRow } from './rows.js';
import { doneNotice, leadNotice } from './notices.js';

/**
 * The view's other filters, as the search form's hidden fields (mankai_portal_admin_workflows_echo_filter_carry_fields():
 * the type always, the others when set, in its order).
 *
 * @param {Object} f The filters in force (meta.filters).
 * @return {Object} name => value.
 */
function carried( f ) {
	const carry = { wf_tab: f.tab };
	[
		[ 'cp_wf_enabled', f.enabled ],
		[ 'cp_wf_issues', f.issues ],
		[ 'cp_wf_trigger', f.trigger ],
	].forEach( ( [ name, value ] ) => {
		if ( '' !== value ) {
			carry[ name ] = value;
		}
	} );
	return carry;
}

/**
 * The hub bar: the search, the title and the paid module's controls.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} meta The list's meta.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
function workflowsBar( ctx, meta ) {
	const t = ctx.t;
	return hubBar( {
		hub: 'workflows',
		context: 'workflows-list',
		prefix: 'wf',
		title: t( 'title' ),
		search: searchForm( ctx, {
			action: routeAddress( ctx.base, 'workflows' ),
			carry: carried( meta.filters ),
			name: 'cp_wf_search',
			value: meta.filters.search,
			prefix: 'wf',
			words: {
				search: t( 'search' ),
				label: t( 'search_label' ),
				placeholder: t( 'search_placeholder' ),
			},
		} ),
		actions: meta.bar.map( ( control ) =>
			barNewItem( {
				extra: 'cp-wf-new-workflow',
				long: control.label,
				short: control.short,
				href: control.url,
			} )
		),
	} );
}

/**
 * The parts under the table: the error state, or the pages or the empty state, then the line that says writing
 * workflows is part of Pro (where no builder is installed).
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Object}   list    The list answer.
 * @param {Function} onRetry Asks again.
 * @return {HTMLElement[]} The parts.
 */
function foot( ctx, list, onRetry ) {
	const t = ctx.t;
	const extra = 'cp-wf-empty cp-wf-records-empty';
	if ( ! list.ok ) {
		return [
			errorState( ctx, {
				title: t( 'load_failed' ),
				text: list.error.message,
				retry: t( 'retry' ),
				onRetry,
				extra,
			} ),
		];
	}
	const meta = list.meta;
	const parts = [];
	if ( list.data.length ) {
		if ( meta.pager ) {
			parts.push( h( 'div', null, pager( meta.pager ) ) );
		}
	} else {
		const e = meta.empty;
		parts.push(
			emptyState( {
				icon: e.icon,
				title: e.title,
				text: e.text,
				cta: e.filtered
					? { url: meta.clear, label: t( 'clear_filters' ) }
					: null,
				extra,
				art: e.art,
			} )
		);
	}
	if ( meta.note ) {
		parts.push( h( 'p', { class: 'cp-wf-builder-note' }, meta.note ) );
	}
	return parts;
}

/**
 * The Workflows page's view: its parts are drawn again only when what they show changed.
 */
class WorkflowsView {
	/**
	 * @param {Object} ctx  The screen's context.
	 * @param {Object} jobs { mark( record ) => ( action, control ) => control, dialog() => overlay, retry() }.
	 */
	constructor( ctx, jobs ) {
		this.ctx = ctx;
		this.jobs = jobs;
		this.thead = h( 'thead' );
		this.tbody = h( 'tbody', { id: 'cp-wf-tbody' } );
		this.surface = h(
			'div',
			{ class: 'cp-wf-records-surface' },
			h(
				'table',
				{
					class: 'crm-table crm-table--hover crm-table--responsive cp-wf-table cp-wf-card-table',
					id: 'cp-wf-list-table',
				},
				this.thead,
				this.tbody
			)
		);
		this.keys = {};
		this.bar = [];
		this.page = null;
		this.below = [];
		this.lead = null;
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
	 * The notices above the page head, once, in the PHP list's order (mankai_portal_admin_workflows_echo_list_head()):
	 * what a handler just did, the workflows the update paused (server-made, paused-at-update.php), the lead notice.
	 *
	 * @param {Object} meta The list's meta.
	 */
	drawNotices( meta ) {
		if ( this.lead ) {
			return;
		}
		const doc = this.ctx.root.ownerDocument;
		this.lead = [
			meta.done ? doneNotice( meta.done ) : null,
			meta.paused ? serverNodes( meta.paused.html, doc ) : null,
			meta.notice ? leadNotice( meta.notice ) : null,
		]
			.flat()
			.filter( Boolean );
		this.page.prepend( ...this.lead );
	}

	/**
	 * The parts a list answer draws.
	 *
	 * @param {Object} list An answer that is ok.
	 */
	drawList( list ) {
		const { ctx, jobs } = this;
		const meta = list.meta;
		if ( ! this.bar.length ) {
			this.bar = setCommandBar( ctx.root, workflowsBar( ctx, meta ) );
			this.keys.bar = keyOf( meta.filters );
		}
		this.when( 'bar', meta.filters, () =>
			syncSearch(
				this.bar[ 1 ],
				carried( meta.filters ),
				meta.filters.search
			)
		);
		this.when( 'head', meta.columns, () =>
			replaceKids( this.thead, headRow( ctx.t, meta ) )
		);
		this.when( 'rows', list.data, () =>
			replaceKids(
				this.tbody,
				list.data.map( ( row ) =>
					workflowRow( row, ctx.t, ( action, el, record ) =>
						jobs.mark( record )( action, el )
					)
				)
			)
		);
		this.drawNotices( meta );
		const dialog = jobs.dialog();
		if ( dialog.parentNode !== this.page ) {
			this.page.append( dialog );
		}
	}

	/** The page frame, made at the first draw (the screen's words have come by then). */
	ensurePage() {
		if ( this.page ) {
			return;
		}
		this.page = listFrame( this.ctx.root, {
			classes:
				'admin-page-layout cp-admin-wrap cp-wf-wrap cp-ap-list-page cp-workflows-list-page cp-workflows-rail-page cp-workflows-list-page--fullbleed cp-workflows-list-page--portal-shell',
			head: 'cp-wf-header cp-wf-header--portal-shell',
			title: this.ctx.t( 'title' ),
		} );
		this.page.append( this.surface );
	}

	/**
	 * Draws an answer.
	 *
	 * @param {Object} list The list answer (ok or not).
	 */
	draw( list ) {
		const spot = focusSpot( this.surface );
		this.ensurePage();
		if ( list.ok ) {
			this.drawList( list );
		}
		const meta = list.meta;
		const key = list.ok
			? [
					list.data.length > 0,
					meta.pager,
					meta.filtered,
					meta.empty,
					meta.note,
				]
			: list.error;
		this.when( 'foot', key, () => {
			this.below.forEach( ( el ) => el.remove() );
			this.below = foot( this.ctx, list, this.jobs.retry );
			this.surface.append( ...this.below );
		} );
		refocus( this.surface, spot );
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
 * Makes the view.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} jobs { mark( record ) => ( action, control ) => control, dialog() => overlay, retry() }.
 * @return {WorkflowsView} { draw( list ), remove() }.
 */
export function createView( ctx, jobs ) {
	return new WorkflowsView( ctx, jobs );
}
