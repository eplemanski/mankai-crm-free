/**
 * Documents list: what the screen asks for, and the address of the view the list answered with. The list's arguments
 * are the page's own address arguments, read by the resource as the PHP page reads its address
 * (src/app/resources/doc-templates.php): cp_doc_search, cp_doc_cat, cp_dt_page, cp_doc_entity, and the two flags a
 * redirect leaves (cp_portal_doc_saved, cp_portal_doc_deleted).
 */
import { routeAddress } from '../../shell/address.js';

/** Resource and route. */
const RESOURCE = 'doc-templates';

/**
 * The operations for a view: the list, and the words the first time. A view asked from the list itself (a search, a
 * category, Clear filters, its own link while on it) says so (from_list): a bare one is then the plain list, not the
 * remembered view (src/app/list-memory.php), as on the PHP page.
 *
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @param {boolean} fromList  Asked from the list itself.
 * @return {Object[]} The operations.
 */
export function viewOps( params, withWords, fromList ) {
	const args = Object.assign( {}, params );
	delete args.mankai_app;
	if ( fromList ) {
		args.from_list = true;
	}
	const ops = [ { id: 'list', resource: RESOURCE, op: 'list', args } ];
	if ( withWords ) {
		ops.push( { id: 'strings', resource: RESOURCE, op: 'strings' } );
	}
	return ops;
}

/**
 * Whether an address asks for no view of its own: nothing but the route, and the flags a redirect leaves.
 *
 * @param {Object} params The address's query.
 * @return {boolean} True when it is bare.
 */
export function isBare( params ) {
	return ! Object.keys( params ).some(
		( key ) =>
			'mankai_app' !== key &&
			'cp_portal_doc_saved' !== key &&
			'cp_portal_doc_deleted' !== key &&
			'' !== String( params[ key ] )
	);
}

/**
 * The address of the view the list answered with (meta.params), keeping the renderer switch.
 *
 * @param {string} base   mankaiApp.base.
 * @param {Object} view   The view's address arguments (meta.params).
 * @param {Object} params The address's query now.
 * @return {string} The address.
 */
export function viewAddress( base, view, params ) {
	const url = new URL(
		routeAddress( base, RESOURCE, Object.entries( view ) ),
		window.location.href
	);
	if ( undefined !== params.mankai_app ) {
		url.searchParams.set( 'mankai_app', params.mankai_app );
	}
	return url.href;
}
