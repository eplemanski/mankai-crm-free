/**
 * The attributes a pane part carries as data (CONTRACT.md 5e), set on the element the screen draws: PHP has already
 * kept only the allowed names (mankai_app_part_attrs(), src/app/workspace-parts.php); this is the second line, so a
 * name or an address that slipped through never reaches setAttribute(). Used by every drawer that takes attributes from
 * data (screens/sessions/view/row.js, kit/actions-menu.js, kit/record-parts.js); partUrl() is the same check for an
 * address a drawer sets itself.
 */

/**
 * The attributes to set: plain lower-case names only, no event handler (`on…`), no `style`, `srcdoc` or `formaction`, and
 * no `javascript:` address. Each value as text.
 *
 * @param {Object} attrs Name => value, as the part's data carries them.
 * @return {Object} The attributes to set.
 */
export function partAttrs( attrs ) {
	const out = {};
	for ( const [ name, value ] of Object.entries( attrs || {} ) ) {
		if (
			! /^[a-z][a-z0-9-]*$/.test( name ) ||
			/^on/.test( name ) ||
			/^(style|srcdoc|formaction)$/.test( name )
		) {
			continue;
		}
		if (
			'href' === name &&
			'' === partUrl( value ) &&
			'' !== String( value )
		) {
			continue;
		}
		out[ name ] = String( value );
	}
	return out;
}

/**
 * An address from a part's data, for an `href`: as PHP sent it (mankai_app_url() already made it what esc_url() prints),
 * or '' for one that would run script (`javascript:`, `vbscript:`, `data:`, once the spaces and control characters a
 * browser ignores in an address are taken out), as esc_url() prints such an address. The second line for every address
 * a drawer sets. No address (null, undefined) stays none, so h() leaves the attribute out as before.
 *
 * @param {*} value The address.
 * @return {string|null} The address, '', or null for none.
 */
export function partUrl( value ) {
	if ( null === value || undefined === value ) {
		return null;
	}
	const text = String( value );
	const plain = [ ...text ]
		.filter( ( ch ) => ch.charCodeAt( 0 ) > 32 )
		.join( '' );
	return /^(javascript|vbscript|data):/i.test( plain ) ? '' : text;
}
