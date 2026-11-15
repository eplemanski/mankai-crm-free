/**
 * Files › Folders and one folder (route `studio-storage/folders`): a top folder's rows (galleries, print orders,
 * conversations, uploads) or, with `folder` in the address, one folder's files as a list or a grid. Drawn from the
 * resource `files` (src/app/resources/files-folders.php); the PHP pages it replaces are
 * src/features/studio-storage/folders-page.php and folder-files-page.php.
 *
 * A screen exports start( ctx ) and answers { stop, update, refresh } (CONTRACT section 4).
 */
import { createView } from './view.js';
import { scanFilesThumbs } from '../../shell/legacy.js';

const RESOURCE = 'files';

/** The address arguments the screen reads, as the operation declares them. */
const ARGS = [ 'in', 'order', 'dir', 'cp_files_page', 'folder', 'view', 'q' ];

/**
 * The operations that ask for the screen (and the words, the first time).
 *
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} Operations.
 */
function viewOps( params, withWords ) {
	const args = {};
	ARGS.forEach( ( name ) => {
		if ( undefined !== params[ name ] && '' !== params[ name ] ) {
			args[ name ] = params[ name ];
		}
	} );
	const ops = [
		{ id: 'view', resource: RESOURCE, op: 'files-folders', args },
	];
	if ( withWords ) {
		ops.push( {
			id: 'strings',
			resource: RESOURCE,
			op: 'strings',
			args: {},
		} );
	}
	return ops;
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	let params = ctx.params;
	let asked = 0;
	let haveWords = false;
	let load = null;
	const view = createView( ctx, () => load( null ) );

	/**
	 * Asks for the screen (and the words, the first time) and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	load = async ( first ) => {
		const id = ++asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( viewOps( params, ! haveWords ) );
			} catch {
				return; // The screen was left: nothing to draw.
			}
		}
		if ( id !== asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
			haveWords = true;
		}
		const page = view.draw( results.view );
		if ( page ) {
			scanFilesThumbs( page );
		}
		ctx.redrawn();
		ctx.setState( page ? 'ready' : 'error' );
	};

	load( ctx.first && ctx.first.view ? ctx.first : null );

	return {
		stop() {
			asked++;
			view.remove();
		},
		update( next ) {
			params = next;
			return load( null );
		},
		refresh: () => load( null ),
	};
}
