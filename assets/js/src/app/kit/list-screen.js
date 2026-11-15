/**
 * What every list screen of one resource does the same way (CONTRACT.md section 4, "Shared list-screen
 * parts"): the operations it asks for and writes, the key that decides when a part is drawn again, the
 * map from controls to what they do with one click listener, and the taxonomy-style manage table
 * (`mk-tax-manage-table`) inside the page layout the PHP pages print around it.
 */
import { h } from '../shell/dom.js';
import { table, tableWrap } from './table.js';
import { headCell } from './cell.js';

/**
 * The operations for a page load or an in-place visit: the list (its arguments are the address's
 * query) and, the first time, the resource's words.
 *
 * @param {string}  resource  The resource.
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} The operations, ids `list` and `strings`.
 */
export function listOps( resource, params, withWords ) {
	const ops = [
		{ id: 'list', resource, op: 'list', args: Object.assign( {}, params ) },
	];
	if ( withWords ) {
		ops.push( { id: 'strings', resource, op: 'strings' } );
	}
	return ops;
}

/**
 * A write: one operation, id `write`, with the request id of the user action it belongs to (kept
 * across a manual retry of the same action, shell/api.js ActionIds).
 *
 * @param {string} resource  The resource.
 * @param {string} op        The write operation.
 * @param {Object} args      Its arguments.
 * @param {string} requestId The action's request id.
 * @return {Object} The operation.
 */
export function writeOp( resource, op, args, requestId ) {
	return {
		id: 'write',
		resource,
		op,
		args: Object.assign( {}, args, { request_id: requestId } ),
	};
}

/**
 * Whether an answer leaves the screen as it is: signed out, or a refused nonce (the shell tells the person; nothing
 * they see changes).
 *
 * @param {Object} list The list answer.
 * @return {boolean} True when it does.
 */
export function keepsScreen( list ) {
	const code = list && ! list.ok && list.error ? list.error.code : '';
	return 'signed_out' === code || 'bad_nonce' === code;
}

/**
 * A key for what a part shows: the part is drawn again only when its key changes.
 *
 * @param {*} value What it is drawn from.
 * @return {string} The key.
 */
export function keyOf( value ) {
	return JSON.stringify( undefined === value ? null : value );
}

/**
 * Notes what each control does without a marker in the markup: `markFor( row )( action, el )` records
 * `{ action, row }` for the element and returns it.
 *
 * @param {WeakMap} controls Control => { action, row }.
 * @return {Function} row => ( action, el ) => el.
 */
export function controlMarker( controls ) {
	return ( row ) => ( action, el ) => {
		controls.set( el, { action, row } );
		return el;
	};
}

/**
 * One click listener on the screen's root: a click inside a marked control runs `run[ action ]( row,
 * control )` and the link or button's own default is prevented.
 *
 * @param {Object}  ctx      The screen's context.
 * @param {WeakMap} controls Control => { action, row } (controlMarker()).
 * @param {Object}  run      Action name => ( row, control ) => void.
 */
export function bindControls( ctx, controls, run ) {
	ctx.on( ctx.root, 'click', ( event ) => {
		let el = event.target instanceof Element ? event.target : null;
		while ( el && el !== ctx.root && ! controls.has( el ) ) {
			el = el.parentElement;
		}
		const found = el && controls.get( el );
		if ( found && run[ found.action ] ) {
			event.preventDefault();
			run[ found.action ]( found.row, el );
		}
	} );
}

/**
 * The manage table of a taxonomy-style page (categories, archives) inside the page layout PHP prints
 * around it (mankai_website_echo_portal_page_layout_open()).
 *
 * @param {Object}      spec
 * @param {string}      spec.id      The table's id.
 * @param {string[]}    spec.columns The header cells' words.
 * @param {HTMLElement} spec.tbody   The table's body (the screen fills it).
 * @return {HTMLElement} `div.mk-portal-page-layout`.
 */
export function taxTableLayout( spec ) {
	const tbl = table( {
		lead: 'mk-tax-manage-table',
		classes: 'cp-ap-card-table mk-tax-card-table',
		id: spec.id,
		head: h(
			'tr',
			null,
			spec.columns.map( ( text ) => headCell( '', text ) )
		),
	} );
	tbl.append( spec.tbody );
	return h(
		'div',
		{ class: 'mk-portal-page-layout mk-portal-page-layout--no-aside' },
		h(
			'div',
			{ class: 'mk-portal-page-layout__main' },
			h(
				'div',
				{ class: 'mk-tax-records-surface mk-tax-list-surface' },
				tableWrap( 'mk-tax-records-table-wrap', '', tbl )
			)
		)
	);
}
