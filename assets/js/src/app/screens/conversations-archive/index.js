/**
 * Archived chats (route `conversations-archive`): the ended guest chats, twenty to a page, with the rating each
 * was given and a link to its transcript. Drawn from the resource `conversations-archive`; the PHP page it replaces
 * is staff-archive.php in src/features/conversations/. There is nothing to write here.
 *
 * A page number is an address of its own, so the pager's links and Back draw the page the address names, in place.
 */
import { createView } from './view.js';
import { listOps } from '../../kit/list-screen.js';

const RESOURCE = 'conversations-archive';
const PAGE_ARG = 'cp_conv_archive_page';

/**
 * The view's arguments out of an address's query.
 *
 * @param {Object} params The address's query.
 * @return {Object} The page, as far as the address has it.
 */
function viewArgs( params ) {
	return params[ PAGE_ARG ] ? { [ PAGE_ARG ]: params[ PAGE_ARG ] } : {};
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
	const view = createView( ctx, () => load( null ) );

	/**
	 * Asks for the page (and the words, the first time) and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async function load( first ) {
		const id = ++asked;
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask(
					listOps( RESOURCE, viewArgs( params ), ! haveWords )
				);
			} catch {
				return;
			}
		}
		if ( id === asked ) {
			if ( results.strings && results.strings.ok ) {
				ctx.addStrings( results.strings.data );
				haveWords = true;
			}
			view.draw( results.list );
			ctx.setState( results.list.ok ? 'ready' : 'error' );
		}
	}

	load( ctx.first && ctx.first.list ? ctx.first : null );

	return {
		stop() {
			asked++;
			view.remove();
		},
		update( next ) {
			params = next;
			// A page is a page load on the PHP page: nothing is focused after it.
			const focused = ctx.root.ownerDocument.activeElement;
			if ( focused && ctx.root.contains( focused ) ) {
				focused.blur();
			}
			return load( null );
		},
		refresh: () => load( null ),
	};
}
