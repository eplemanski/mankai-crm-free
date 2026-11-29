/**
 * What the page's own script (assets/js/doc-templates-editor.js) does around the editor, for the screen: the rail's
 * tabs, the title and the category mirrored onto the paper and the command bar, the tag chips that insert at the caret
 * (into the title when it was the last field touched, else into the body) and Copy template ID. The page's script
 * binds once when the page loads, so it cannot serve a screen drawn later; this binds through ctx.on() and ctx.timer()
 * and the router takes every listener and timer back when the screen stops.
 */
import { barHeading } from './bar.js';
import { paperWords } from './canvas.js';

/** The window property the hosted editor and the rail share: which field was touched last, title or body. */
const TARGET = '__mankaiDocInsertTarget';

/**
 * Puts a tag into the title at its caret.
 *
 * @param {HTMLInputElement} title The title field.
 * @param {string}           tag   The tag with its braces.
 * @return {boolean} True when it was inserted.
 */
function insertIntoTitle( title, tag ) {
	const value = title.value || '';
	const start =
		'number' === typeof title.selectionStart
			? title.selectionStart
			: value.length;
	const end =
		'number' === typeof title.selectionEnd ? title.selectionEnd : start;
	title.value = value.slice( 0, start ) + tag + value.slice( end );
	title.focus();
	title.setSelectionRange( start + tag.length, start + tag.length );
	title.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	window[ TARGET ] = 'title';
	return true;
}

/**
 * Shows a "Copied!" word for a moment.
 *
 * @param {Object}   ctx  The screen's context.
 * @param {Function} show ( on ) => void: puts the word up or takes it down.
 */
function flash( ctx, show ) {
	show( true );
	ctx.timer( () => show( false ), 900 );
}

/**
 * Binds the rail's tabs.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} form The editor's form.
 */
function bindTabs( ctx, form ) {
	const tabs = [ ...form.querySelectorAll( '.cp-doc-editor-rail__tab' ) ];
	const panels = [ ...form.querySelectorAll( '.cp-doc-editor-rail__panel' ) ];
	tabs.forEach( ( tab ) =>
		ctx.on( tab, 'click', () => {
			const name = tab.getAttribute( 'data-rail' );
			tabs.forEach( ( other ) => {
				const on = other === tab;
				other.classList.toggle( 'is-active', on );
				other.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			panels.forEach( ( panel ) => {
				const on = panel.getAttribute( 'data-panel' ) === name;
				panel.classList.toggle( 'is-active', on );
				panel.toggleAttribute( 'hidden', ! on );
			} );
		} )
	);
}

/**
 * Binds the title and the category to the paper and the bar.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {Object}      data The editor's data.
 * @param {HTMLElement} form The editor's form.
 */
function bindPaper( ctx, data, form ) {
	const doc = form.ownerDocument;
	const title = form.querySelector( '#cp-doc-title' );
	const cat = form.querySelector( '#cp-doc-category' );
	const heading = doc.querySelector(
		'.cp-ap-context-command-bar[data-cp-shell-context="doc-template-editor"] .cp-ap-context-command-bar__edit-heading-text'
	);
	const sync = () => {
		const paper = paperWords( data, title.value, cat.value, ctx.t );
		const paperTitle = doc.getElementById( 'cp-doc-paper-title' );
		paperTitle.textContent = paper.title;
		paperTitle.classList.toggle( 'is-placeholder', paper.placeholder );
		doc.getElementById( 'cp-doc-paper-eyebrow' ).textContent =
			paper.eyebrow;
		if ( heading && data.id ) {
			heading.textContent = barHeading( data, title.value, ctx.t );
		}
	};
	window[ TARGET ] = window[ TARGET ] || 'body';
	ctx.on( title, 'focus', () => {
		window[ TARGET ] = 'title';
	} );
	ctx.on( title, 'input', sync );
	ctx.on( title, 'change', sync );
	ctx.on( cat, 'change', sync );
	sync();
}

/**
 * Binds the tag chips.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} form The editor's form.
 */
function bindChips( ctx, form ) {
	const title = form.querySelector( '#cp-doc-title' );
	form.querySelectorAll( '.cp-doc-macro-chip' ).forEach( ( chip ) => {
		ctx.on( chip, 'mousedown', ( event ) => event.preventDefault() );
		ctx.on( chip, 'click', ( event ) => {
			event.preventDefault();
			const tag = chip.getAttribute( 'data-macro' ) || '';
			const body = window.MankaiDocTiptap;
			let done = false;
			if ( 'title' === window[ TARGET ] ) {
				done = insertIntoTitle( title, tag );
			}
			if ( ! done && body && 'function' === typeof body.insertMacro ) {
				done = Boolean( body.insertMacro( tag ) );
			}
			if ( ! done ) {
				insertIntoTitle( title, tag );
			}
			const meta = chip.querySelector( 'small' );
			const was = meta.textContent;
			chip.setAttribute( 'aria-live', 'polite' );
			flash( ctx, ( on ) => {
				chip.classList.toggle( 'cp-doc-macro-chip--copied', on );
				meta.textContent = on ? ctx.t( 'copied' ) : was;
			} );
		} );
	} );
}

/**
 * Binds Copy template ID.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {HTMLElement} form The editor's form.
 */
function bindCopyId( ctx, form ) {
	const button = form.querySelector( '#cp-doc-copy-id' );
	if ( ! button ) {
		return;
	}
	const was = button.textContent;
	const show = ( on ) => {
		// The page's own script keeps the label it replaces on the button, and so does this.
		button.setAttribute( 'data-cp-label', was );
		button.textContent = on ? ctx.t( 'copied' ) : was;
		button.classList.toggle( 'is-copied', on );
	};
	ctx.on( button, 'click', () => {
		const id = button.getAttribute( 'data-template-id' ) || '';
		const done = () => flash( ctx, show );
		const clipboard = form.ownerDocument.defaultView.navigator.clipboard;
		if ( clipboard ) {
			clipboard.writeText( id ).then( done, done );
		} else {
			done();
		}
	} );
}

/**
 * Binds everything the editor does around the body.
 *
 * @param {Object}      ctx  The screen's context.
 * @param {Object}      data The editor's data.
 * @param {HTMLElement} form The editor's form.
 */
export function bindBehaviour( ctx, data, form ) {
	bindTabs( ctx, form );
	bindPaper( ctx, data, form );
	bindChips( ctx, form );
	bindCopyId( ctx, form );
}
