/**
 * The print shop editor (route `print-products-edit`; editor.php, mankai_admin_portal_print_products_edit_page(), and
 * assets/js/print-shop-editor.js): the close bar with Save and the Actions menu, the details pane, the Sizes, Finish and
 * Frame tables with their rows added and removed by hand, the Common sizes menu, the save errors strip and the toasts.
 *
 * The form holds what is typed; Save posts it to the resource (`save`), which saves it through the function the PHP page's
 * handler saves through, so every amount is PHP's to validate, store and show. A shop that exists carries its `version`.
 * A new shop, once saved, opens at its own address; Delete asks first, then leaves for the list.
 *
 * The parts: editor-bar.js, editor-pane.js, editor-tables.js and editor-rows.js draw it; editor-bind.js listens;
 * editor-actions.js saves, deletes and leaves; editor-form.js reads the form.
 */
import { h } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap, releaseFrame } from '../../kit/frame.js';
import { adoptNotices } from '../../shell/notices.js';
import { unsavedGuard } from '../../shell/legacy.js';
import { editorBar } from './editor-bar.js';
import { detailsPane } from './editor-pane.js';
import { tables } from './editor-tables.js';
import { bindEditor } from './editor-bind.js';
import { setDirty } from './editor-actions.js';

/**
 * The editor's page.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} shop The shop (editor shape).
 * @param {Object} meta The answer's meta.
 * @return {HTMLElement} `div.wrap.cp-print-catalog-editor`.
 */
function page( ctx, shop, meta ) {
	const hidden = ( id, name, value ) =>
		h( 'input', { type: 'hidden', id, name, value } );
	return h(
		'div',
		{ class: 'wrap cp-print-catalog-editor', id: 'psp-editor' },
		hidden( 'psp-id', 'id', shop.id ),
		h( 'input', {
			type: 'hidden',
			id: 'psp-is-new',
			value: shop.is_new ? '1' : '0',
		} ),
		hidden( 'psp-logo', 'logo', shop.logo.id ),
		detailsPane( ctx, shop, meta.currency ),
		h(
			'div',
			{ class: 'cp-print-catalog-editor__main' },
			h( 'div', {
				id: 'psp-errors',
				class: 'cp-print-catalog-editor__errors',
				hidden: true,
				role: 'alert',
			} ),
			tables( ctx, shop, meta.currency )
		)
	);
}

/**
 * Takes the editor off the page, for a redraw or when the screen goes: the guard lets go of its listeners and the page
 * load's notices are kept for the next screen.
 *
 * @param {Object} st The editor's state.
 */
function teardown( st ) {
	if ( st.root ) {
		unsavedGuard.stop( st.root );
		releaseFrame( st.root );
		st.root.remove();
		st.root = null;
	}
	st.bar.forEach( ( el ) => el.remove() );
	st.bar = [];
}

/**
 * Draws the editor from an answer.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} runner The screen's runner.
 * @param {Object} st     The editor's state.
 * @param {Object} answer The shop's answer.
 */
function draw( ctx, runner, st, answer ) {
	teardown( st );
	st.answer = answer;
	const bar = editorBar( ctx, answer.meta, answer.data.is_new );
	st.bar = setCommandBar( ctx.root, bar.parts );
	st.save = bar.save;
	st.root = page( ctx, answer.data, answer.meta );
	contentWrap( ctx.root ).append( st.root );
	// As on the PHP page, where the first heading in the wrap is the Sizes one, the page load's notices follow it.
	adoptNotices( st.root.querySelector( 'h2' ) );
	st.guard = unsavedGuard.init( st.root, {
		exitSelector: 'a.cp-nav-back, a.cp-ap-context-command-bar__back',
		saveSelector: '',
	} );
	st.dirty = false;
	st.saving = false;
	bindEditor( ctx, runner, st );
	setDirty( st, false );
}

/**
 * A shop that is not there: the list, as the PHP page's redirect.
 *
 * @param {Object} ctx The screen's context.
 */
function toList( ctx ) {
	const url = new URL( window.location.href );
	url.searchParams.set( 'route', 'print-products' );
	url.searchParams.delete( 'shop' );
	ctx.navigate( url.href );
}

/**
 * Makes the editor view.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} runner The screen's runner (write(), load()).
 * @return {Object} { draw( answer ), fail( answer ), remove(), page }.
 */
export function createEditor( ctx, runner ) {
	const st = {
		root: null,
		bar: [],
		save: null,
		guard: null,
		dirty: false,
		saving: false,
		answer: null,
		picker: null,
	};
	ctx.guard( () => st.dirty );
	return {
		get page() {
			return st.root;
		},
		draw: ( answer ) => draw( ctx, runner, st, answer ),
		fail( answer ) {
			if ( 'not_found' !== answer.error.code ) {
				return false;
			}
			toList( ctx );
			return true;
		},
		remove: () => teardown( st ),
	};
}
