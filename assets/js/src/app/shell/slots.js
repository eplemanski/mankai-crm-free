/**
 * Slots: places in a free screen where a paid module draws (CONTRACT section 5a, "The paid seam"). PHP
 * lists, per screen, each slot's chunk (mankaiApp.screens[route].slots: name => chunk address, from the
 * mankai_app_slots filter; a list of addresses is read too);
 * a chunk's module exports draw( element, kit ), or a default function with the same arguments, and
 * imports nothing from the free code: it draws with the kit it is handed.
 *
 * ctx.slots.get( name ) answers the slot's element, to put where the slot belongs, or null when no
 * chunk is listed (an empty slot draws nothing, not even an empty element). The chunks load after;
 * one that fails to load or throws leaves its slot empty and the screen as it is.
 */

/**
 * The chunk addresses a slot lists.
 *
 * @param {Object} lists name => address, or [ address | { chunk } ].
 * @param {string} name  The slot.
 * @return {string[]} The addresses.
 */
export function slotChunks( lists, name ) {
	const listed = lists ? lists[ name ] : null;
	let list = Array.isArray( listed ) ? listed : [];
	if ( 'string' === typeof listed ) {
		list = [ listed ];
	}
	return list
		.map( ( entry ) =>
			entry && 'object' === typeof entry ? entry.chunk : entry
		)
		.filter( ( url ) => 'string' === typeof url && '' !== url );
}

/**
 * Makes a screen's slots.
 *
 * @param {Object}   spec
 * @param {Object}   spec.lists   name => chunk addresses, for this screen.
 * @param {Document} spec.doc     The document.
 * @param {Object}   spec.kit     ctx.kit.
 * @param {Function} spec.load    ( url ) => Promise<module>.
 * @param {Function} spec.isOn    () => boolean: false once the screen has stopped.
 * @param {Function} spec.onError ( error ) => void.
 * @return {{get: Function}} ctx.slots.
 */
export function createSlots( spec ) {
	return {
		get( name ) {
			const urls = slotChunks( spec.lists, name );
			if ( ! urls.length ) {
				return null;
			}
			const el = spec.doc.createElement( 'div' );
			el.className = 'cp-app-slot';
			el.setAttribute( 'data-cp-app-slot', name );
			urls.forEach( ( url ) =>
				Promise.resolve()
					.then( () => spec.load( url ) )
					.then( ( mod ) => {
						const draw =
							mod && 'function' === typeof mod.draw
								? mod.draw
								: mod && mod.default;
						if ( spec.isOn() && 'function' === typeof draw ) {
							draw( el, spec.kit );
						}
					} )
					.catch( spec.onError )
			);
			return el;
		},
	};
}
