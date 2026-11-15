/**
 * The table of screens: what is the same on every page of one build for one person (every screen's chunk, stylesheet,
 * body classes, address keys, shell key and frame, and the files the getting-ready step fetches) does not travel inside
 * every page. The page prints only its own route's entry and the address of the table; the browser fetches the table
 * once the first screen is on its way, and the browser's own HTTP cache keeps it (the address names its content), so a
 * later page of the same build costs no request (CONTRACT.md section 3, "The table of screens").
 *
 * Until the table is in, a screen it would have named is not in `mankaiApp.screens`, so a visit to it is a page load,
 * as for a screen whose shell key is not known yet. A table that cannot be had leaves it so.
 */

/**
 * Fetches the table and puts it into `config` in place: the screens it names that the page did not print, and the
 * list the getting-ready step fetches.
 *
 * @param {Object}   config window.mankaiApp.
 * @param {Function} fetch  fetch.
 * @return {Promise<boolean>} True when the table was taken.
 */
export async function loadTable( config, fetch ) {
	if ( ! config || ! config.table || 'string' !== typeof config.table ) {
		return false;
	}
	let data;
	try {
		const answer = await fetch( config.table, {
			credentials: 'same-origin',
		} );
		if ( ! answer.ok ) {
			return false;
		}
		data = await answer.json();
	} catch {
		return false;
	}
	// A table made by another build is not this page's: nothing from it is used.
	if (
		! data ||
		! data.ok ||
		! data.screens ||
		( config.build && data.build !== config.build )
	) {
		return false;
	}
	config.screens = config.screens || {};
	for ( const route of Object.keys( data.screens ) ) {
		if ( ! config.screens[ route ] ) {
			// Every route has the title the page load printed (src/app/screen-data.php).
			config.screens[ route ] = Object.assign(
				{ title: config.documentTitle || '' },
				data.screens[ route ]
			);
		}
	}
	config.prepare = data.prepare || config.prepare;
	return true;
}
