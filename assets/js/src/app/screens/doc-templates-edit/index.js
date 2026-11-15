/**
 * The document template editor (route `doc-templates` with `edit` or `new`): the page the PHP editor prints
 * (renderer.php, mankai_portal_admin_render_template_editor()) drawn from the resource `doc-template-editor`
 * (src/app/resources/doc-template-editor.php). The bar, the rail, the paper and the form are drawn from data; the
 * rich-text editor on the paper is hosted as it is (host.js) on a root the screen made, and ends when the screen does.
 * Save goes through the resource's `save`, and after it the page loads the saved template's address as the PHP
 * editor's redirect does.
 *
 * The editor is a screen of its own name (`doc-templates-edit`, src/app/screens/doc-templates-edit.php) that PHP picks for
 * the Documents route when the address has `edit` or `new`, and an editor's shell is its own: arriving at it and leaving
 * it are page loads (CONTRACT.md section 5c).
 */
import { ActionIds } from '../../shell/api.js';
import { unsavedGuard, markSaved } from '../../shell/legacy.js';
import { releaseFrame } from '../../kit/frame.js';
import { writeOp } from '../../kit/list-screen.js';
import { busy } from '../../kit/busy.js';
import { reportWrite } from '../../kit/write-report.js';
import { drawEditor } from './view.js';

/** Resource. */
const RESOURCE = 'doc-template-editor';

/** The address arguments the editor reads. */
const ARGS = [
	'edit',
	'new',
	'starter',
	'cp_doc_entity',
	'cp_portal_doc_saved',
];

/**
 * The operations for an address: the template, and the words the first time.
 *
 * @param {Object}  params    The address's query.
 * @param {boolean} withWords Ask for the words too.
 * @return {Object[]} The operations, ids `editor` and `editor_words`.
 */
function editorOps( params, withWords ) {
	const args = {};
	ARGS.forEach( ( key ) => {
		if ( undefined !== params[ key ] ) {
			args[ key ] = params[ key ];
		}
	} );
	const ops = [ { id: 'editor', resource: RESOURCE, op: 'editor', args } ];
	if ( withWords ) {
		ops.push( { id: 'editor_words', resource: RESOURCE, op: 'strings' } );
	}
	return ops;
}

/**
 * An address of the page keeping the renderer switch the page was loaded with (`mankai_app`).
 *
 * @param {string} address The address PHP made.
 * @param {Object} params  The address of the page now (its query).
 * @return {string} The address.
 */
function withSwitch( address, params ) {
	const url = new URL( address, window.location.href );
	if ( undefined !== params.mankai_app ) {
		url.searchParams.set( 'mankai_app', params.mankai_app );
	}
	return url.href;
}

/**
 * What Save sends: the fields as they stand, and the version of the template they were made from.
 *
 * @param {Object}          data The editor's data.
 * @param {HTMLFormElement} form The form.
 * @return {Object} The save operation's arguments.
 */
function saveArgs( data, form ) {
	const args = {
		id: data.id,
		title: form.elements.title.value,
		body: form.elements.body.value,
		category: form.elements.category.value,
		version: data.version,
	};
	if ( data.entity ) {
		args.cp_doc_entity = data.entity;
	}
	return args;
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop }.
 */
export function start( ctx ) {
	const ids = new ActionIds();
	let drawn = null;
	let gone = false;

	/**
	 * Saves the template through the resource, and loads the address the PHP editor's redirect would.
	 *
	 * @param {Object}      data The editor's data.
	 * @param {Object}      form The form.
	 * @param {HTMLElement} page The page.
	 * @param {Element}     by   The button that submitted.
	 */
	async function save( data, form, page, by ) {
		const args = saveArgs( data, form );
		const action = JSON.stringify( args );
		const op = writeOp( RESOURCE, 'save', args, ids.of( action ) );
		const results = await busy( by, () =>
			ctx.ask( [ op ] ).catch( () => null )
		);
		if ( undefined === results ) {
			return; // A second press: nothing was sent.
		}
		const answer = results ? results.write : null;
		ids.settle( action, answer );
		reportWrite( ctx, answer, {
			done: ctx.t( 'done_title' ),
			error: ctx.t( 'error_title' ),
			success: ( ok ) => {
				markSaved( page );
				ctx.navigate( withSwitch( ok.meta.address, ctx.params ) );
			},
		} );
	}

	/**
	 * Asks for the template and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async function load( first ) {
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( editorOps( ctx.params, true ) );
			} catch {
				return;
			}
		}
		const answer = results.editor;
		if ( gone ) {
			return;
		}
		if ( results.editor_words && results.editor_words.ok ) {
			ctx.addStrings( results.editor_words.data );
		}
		if ( ! answer.ok || ! answer.data ) {
			ctx.setState( 'error' );
			return;
		}
		drawn = drawEditor( ctx, answer.data, answer.meta, ( ...pressed ) =>
			save( answer.data, ...pressed )
		);
		ctx.redrawn();
		ctx.setState( 'ready' );
	}

	load( ctx.first && ctx.first.editor ? ctx.first : null );

	return {
		stop() {
			gone = true;
			if ( ! drawn ) {
				return;
			}
			if ( drawn.host ) {
				drawn.host.stop();
			}
			unsavedGuard.stop( drawn.page );
			drawn.bar.forEach( ( el ) => el.remove() );
			releaseFrame( drawn.page );
			drawn.page.remove();
		},
	};
}
