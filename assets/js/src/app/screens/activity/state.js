/**
 * Activity: what the screen asks for, and the addresses its filters link to. The list's arguments are
 * the page's own address arguments, read by the resource as the PHP page reads its address
 * (src/app/resources/activity.php). The addresses are built as the PHP page builds them
 * (mankai_portal_activity_list_url(): the arguments in a fixed order, rawurlencode()d, the first page
 * and "no client" left out); the comparison with the PHP page checks every one.
 */
import { routeAddress } from '../../shell/address.js';

/** Filter => address argument, in the order PHP writes them (mankai_portal_activity_list_args()). */
export const ARGS = {
	search: 'cp_act_q',
	from: 'cp_act_from',
	to: 'cp_act_to',
	kind: 'cp_act_kind',
	by: 'cp_act_by',
	client: 'cp_act_client',
	paged: 'cp_act_page',
};

/**
 * The operations for a view: the list, and the words the first time. A view asked from the list
 * itself (a filter, Clear filters, its own link while on it) says so (from_list): a bare one is then
 * the plain list, not the remembered view (src/app/list-memory.php), as on the PHP page.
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
	const ops = [ { id: 'list', resource: 'activity', op: 'list', args } ];
	if ( withWords ) {
		ops.push( { id: 'strings', resource: 'activity', op: 'strings' } );
	}
	return ops;
}

/**
 * The list's address with some filters changed; any change starts from the first page.
 *
 * @param {string} base    mankaiApp.base.
 * @param {Object} filters The filters in force (meta.filters).
 * @param {Object} change  Filters to change.
 * @return {string} The address.
 */
export function listUrl( base, filters, change = {} ) {
	const next = Object.assign( {}, filters, { paged: 1 }, change );
	return routeAddress(
		base,
		'activity',
		Object.keys( ARGS ).map( ( name ) => [
			ARGS[ name ],
			'paged' === name && 1 === Number( next.paged ) ? '' : next[ name ],
		] )
	);
}

/**
 * Whether an address asks for no view of its own (nothing but the route).
 *
 * @param {Object} params The address's query.
 * @return {boolean} True when it is bare.
 */
export function isBare( params ) {
	return ! Object.keys( params ).some(
		( key ) => 'mankai_app' !== key && '' !== String( params[ key ] )
	);
}

/**
 * The address of the view the list answered with (meta.filters), keeping the renderer switch.
 *
 * @param {string} base    mankaiApp.base.
 * @param {Object} filters The filters in force.
 * @param {Object} params  The address's query now.
 * @return {string} The address.
 */
export function viewAddress( base, filters, params ) {
	const url = new URL( listUrl( base, filters ), window.location.href );
	if ( undefined !== params.mankai_app ) {
		url.searchParams.set( 'mankai_app', params.mankai_app );
	}
	return url.href;
}

/**
 * The view's filters other than some, as address arguments (the hidden fields a form carries).
 *
 * @param {Object}   filters The filters in force.
 * @param {string[]} names   The filters to carry, in order.
 * @return {Object} name => value.
 */
export function carried( filters, names ) {
	const out = {};
	names.forEach( ( name ) => {
		const value = filters[ name ];
		if (
			'client' === name
				? Number( value ) > 0
				: '' !== String( value || '' )
		) {
			out[ ARGS[ name ] ] = String( value );
		}
	} );
	return out;
}

/**
 * The kit's words, from the shell's.
 *
 * @param {Function} t Words.
 * @return {Object} { menu, dates }.
 */
export function kitWords( t ) {
	return {
		menu: {
			clear: t( 'kit_filter_clear' ),
			find: t( 'kit_column_find' ),
			none: t( 'kit_filter_none' ),
			empty: t( 'kit_filter_empty' ),
			more: ( n ) => t( 'kit_filter_more', [ n ] ),
		},
		dates: {
			prev: t( 'kit_dates_prev' ),
			next: t( 'kit_dates_next' ),
			quick: t( 'kit_dates_quick' ),
			from: t( 'kit_dates_from' ),
			to: t( 'kit_dates_to' ),
			startDate: t( 'kit_dates_start' ),
			endDate: t( 'kit_dates_end' ),
			hint: t( 'kit_dates_hint' ),
			apply: t( 'kit_dates_apply' ),
		},
	};
}
