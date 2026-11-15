/**
 * The gallery editor (route `galleries`, address `cp_edit_gallery=<id>`): the page mankai_portal_admin_render_gallery_edit_screen()
 * prints (src/features/galleries/), drawn from the resource `gallery_editor` (src/app/resources/gallery-editor.php).
 * The galleries screen (../index.js) starts it when the address names a gallery, on a page load or in place from the
 * list (or from another gallery's editor), and stops it when the address leaves it.
 *
 * The page drawn from data. The page's own scripts (the rail's switches and panes, uploads, the lightbox, proofs,
 * Publish and Deliver) do the saving through their own endpoints; the answer names them as data, the screen loads
 * them once it has drawn and starts each pair, and stops them when it stops (./scripts.js).
 */
import { h } from '../../../shell/dom.js';
import { setCommandBar } from '../../../kit/bar-slot.js';
import { contentWrap } from '../../../kit/frame.js';
import { errorState } from '../../../kit/error-state.js';
import { notice } from '../../../kit/notice.js';
import { editorBar } from './bar.js';
import { editorRail } from './rail.js';
import { editorCanvas } from './canvas.js';
import { sidePanels } from './panels.js';
import { startScripts, loadStyles } from './scripts.js';
import { editorOps } from './ops.js';

/**
 * The one-time notices after a create or a deliver.
 *
 * @param {Object}   ctx   The screen's context.
 * @param {Object[]} shown The answer's `notices`.
 * @return {HTMLElement[]} The notices.
 */
function notices( ctx, shown ) {
	const dismiss = ctx.t( 'kit_notice_dismiss' );
	return shown.map( ( one ) => {
		if ( 'delivered' !== one.kind ) {
			return notice( ctx, {
				tone: 'success',
				text: one.text,
				dismiss,
			} );
		}
		const box = h(
			'div',
			{
				class: 'notice notice-success is-dismissible cp-g-delivered-notice cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--success',
				role: 'status',
			},
			h(
				'p',
				{ class: 'cp-g-delivered-notice__lead' },
				h( 'strong', null, one.lead ),
				' ' + one.text
			),
			one.link_url
				? h(
						'p',
						{ class: 'cp-g-delivered-notice__link' },
						one.link_label + ' ',
						h(
							'a',
							{
								href: one.link_url,
								target: '_blank',
								rel: 'noopener noreferrer',
							},
							one.link_url
						)
					)
				: null,
			h(
				'button',
				{ type: 'button', class: 'notice-dismiss' },
				h( 'span', { class: 'screen-reader-text' }, dismiss )
			)
		);
		ctx.on( box.lastChild, 'click', () => box.remove() );
		return box;
	} );
}

/**
 * The editor's form: the hidden fields the rail fills in, the layout (rail and canvas) and the side panels.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data The `editor` answer's data.
 * @return {HTMLElement} `form`.
 */
function editorForm( ctx, data ) {
	const hidden = ( name, id, value ) =>
		h( 'input', { type: 'hidden', name, id, value } );
	const form = h(
		'form',
		{
			method: 'post',
			id: 'cp-g-portal-gallery-edit-form',
			class: 'cp-g-rail-form',
		},
		hidden(
			'cp_gallery_save_nonce',
			'cp_gallery_save_nonce',
			data.form.nonce
		),
		hidden( '_wp_http_referer', null, data.form.referer ),
		hidden( 'cp_gallery_save', 'cp-gs-save-section', '' ),
		hidden(
			'gallery_cover_image',
			'cp-gs-cover-id',
			String( data.rail.cover.id )
		),
		hidden(
			'gallery_cover_blob_id',
			'cp-gs-cover-blob-id',
			String( data.rail.cover.blob_id )
		),
		h(
			'div',
			{ class: 'cp-g-edit-layout' },
			editorRail( ctx, data.rail ),
			editorCanvas( ctx, data.main )
		),
		sidePanels( ctx, data.panel )
	);
	return form;
}

/**
 * An open that came back without the gallery. A server, network or blocked answer is the kit's error state with Try
 * again (CONTRACT section 5), and so is signed out or a refused nonce, with the answer's words, as on the list (the
 * shell tells the person too, and a page load would only repeat it); anything else (no such gallery, the editor not
 * switched on here) is the PHP page.
 *
 * @param {Object}   ctx            The screen's context.
 * @param {Object}   parts          The editor's parts: the error state is its `wrap` until Try again.
 * @param {Object}   results        The `open` answer.
 * @param {Object}   again
 * @param {Function} again.load     Asks again.
 * @param {Function} again.pageLoad Loads the page.
 */
function failed( ctx, parts, results, again ) {
	const code = results.error ? results.error.code : '';
	const shown = [ 'server', 'network', 'blocked', 'signed_out', 'bad_nonce' ];
	if ( ! shown.includes( code ) ) {
		again.pageLoad();
		return;
	}
	parts.wrap = errorState( ctx, {
		title: ctx.t( 'load_failed' ),
		text: results.error.message || '',
		retry: ctx.t( 'retry' ),
		onRetry: () => {
			parts.wrap.remove();
			parts.wrap = null;
			ctx.setState( 'loading' );
			again.load();
		},
	} );
	contentWrap( ctx.root ).append( parts.wrap );
	ctx.setState( 'error' );
}

/**
 * Starts the editor.
 *
 * @param {Object}       ctx     The screen's context.
 * @param {Promise|null} pending Its first read, asked by the galleries screen as it started (in place), or null.
 * @return {Object} { stop, refresh() }.
 */
export function startEditor( ctx, pending = null ) {
	const win = ctx.root.ownerDocument.defaultView;
	const parts = { bar: [], wrap: null, scripts: null, sheets: null };
	let asked = 0;

	const pageLoad = () => win.location.assign( win.location.href );
	// A file still going up asks the question a page load would ask (the uploader's own beforeunload).
	ctx.guard( () => Boolean( parts.scripts && parts.scripts.busy() ) );

	const draw = ( data ) => {
		const view = h(
			'div',
			{ class: 'cp-g-edit-view cp-sv-form-shell' },
			notices( ctx, data.notices ),
			h( 'h1', { class: 'screen-reader-text' }, data.title ),
			editorForm( ctx, data )
		);
		parts.wrap = h(
			'div',
			{
				class: 'cp-admin-wrap cp-galleries-wrap admin-page-layout cp-admin-galleries',
			},
			h( 'div', { class: 'cp-admin-topbar' } ),
			view
		);
		contentWrap( ctx.root ).append( parts.wrap );
		parts.bar = setCommandBar( ctx.root, editorBar( ctx, data.bar ) );
	};

	const load = async () => {
		const id = ++asked;
		let results = ctx.first;
		if ( ! results || ! results.editor ) {
			const asking = pending || ctx.ask( editorOps( ctx.params ) );
			pending = null; // Try again asks anew.
			try {
				results = await asking;
			} catch {
				return; // The screen was left.
			}
		}
		if ( id !== asked ) {
			return;
		}
		if ( results.editor_strings && results.editor_strings.ok ) {
			ctx.addStrings( results.editor_strings.data );
		}
		results = results.editor;
		if ( ! results.ok || ! results.data ) {
			failed( ctx, parts, results, { load, pageLoad } );
			return;
		}
		parts.sheets = await loadStyles(
			ctx.root.ownerDocument,
			results.data.styles
		);
		if ( id !== asked ) {
			parts.sheets.remove();
			return; // Left while the stylesheets loaded.
		}
		draw( results.data );
		ctx.redrawn();
		const started = await startScripts(
			ctx.root.ownerDocument,
			results.data.scripts,
			() => id === asked
		);
		if ( id !== asked ) {
			return; // Left while the scripts loaded: startScripts has stopped them.
		}
		parts.scripts = started;
		ctx.setState( 'ready' );
	};

	ctx.setState( 'loading' );
	load();

	return {
		stop() {
			asked++;
			if ( parts.scripts ) {
				parts.scripts.stop(); // Before the markup they bind to goes.
				parts.scripts = null;
			}
			parts.bar.forEach( ( el ) => el.remove() );
			if ( parts.sheets ) {
				parts.sheets.remove();
				parts.sheets = null;
			}
			if ( parts.wrap ) {
				parts.wrap.remove();
			}
		},
		refresh: () => pageLoad(),
	};
}
