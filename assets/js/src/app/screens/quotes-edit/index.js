/**
 * The quote editor (route `quotes-edit`): the Close bar with Save & send and Save, the tabbed fields (Items, Details,
 * Session, Notes, and Preview on a narrow window) and the live preview of the quote sheet. Drawn from the resource
 * `quote-editor` (src/app/resources/quote-editor.php) with the editors' shared parts (../doc-editor/); the PHP page
 * it replaces is src/features/quotes/editor*.php and assets/js/quote-editor.js, whose behaviour it keeps.
 *
 * Money: the browser adds nothing up. The preview is the sheet PHP renders for the unsaved fields (`preview`, asked
 * 300 ms after the last change), the sheet the PDF and the client's page are made from: line totals, the discount,
 * tax, the total and the deposit on it are PHP's. A session type's price and deposit go into their fields as PHP
 * wrote them.
 *
 * Saving and sending: save.js. A visit to an editor is always a page load, so the editor arrives with the page.
 *
 * A screen exports start( ctx ) and answers { stop } (CONTRACT section 4).
 */
import { h } from '../../shell/dom.js';
import { ActionIds } from '../../shell/api.js';
import { editorFrame, bindTabs } from '../doc-editor/frame.js';
import { createPreview } from '../doc-editor/preview.js';
import { bindPicker } from '../doc-editor/picker.js';
import {
	editorBar,
	guardForm,
	holdSubmit,
	place,
	saveButton,
	unavailable,
} from '../doc-editor/save.js';
import {
	createLines,
	detailsPane,
	itemsPane,
	lineSpec,
	notesPane,
	sessionPane,
	syncAddon,
} from './panes.js';
import { formArgs, typeFiller } from './form.js';
import { bindSave } from './save.js';

/**
 * The bar: Close, the heading, Save & send and Save (none on a locked quote).
 *
 * @param {Object} s The editor.
 */
function bar( s ) {
	const { ctx, d, w } = s;
	if ( ! d.locked ) {
		s.send = h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--primary cp-doc-editor__send',
				id: 'cp-doc-editor-send',
			},
			d.words.send
		);
		s.save = saveButton( w.save );
	}
	editorBar( ctx, {
		context: 'quotes-edit',
		closeUrl: d.close_url,
		close: w.close,
		heading: d.heading,
		right: d.locked ? [] : [ s.send, s.save ],
	} );
}

/**
 * Draws the editor: the bar, then the frame with its panes.
 *
 * @param {Object} s The editor: { ctx, d (the `editor` data), w (the words), changed }.
 */
function draw( s ) {
	const { ctx, d, w } = s;
	bar( s );
	s.lines = createLines(
		Object.assign( lineSpec( d, w ), { rows: d.rows, onChange: s.changed } )
	);
	s.items = itemsPane( d, s.lines, w );
	s.details = detailsPane( d, w );
	s.parts = editorFrame( {
		locked: d.locked,
		heading: d.heading,
		formLabel: w.fields,
		idName: 'cp_quote_id',
		idValue: String( d.id ),
		tabs: [ 'items', 'details', 'session', 'notes', 'preview' ].map(
			( key ) => [ key, w[ 'tab_' + key ] ]
		),
		tabsLabel: w.sections,
		lockedNote: d.locked
			? h(
					'div',
					{ class: 'cp-doc-editor__locked', role: 'note' },
					h( 'strong', null, d.words.locked_title ),
					' ' + w.locked_text + ' ',
					h( 'a', { href: d.copy_url }, w.copy )
				)
			: null,
		panels: [
			s.items.el,
			s.details.el,
			sessionPane( d, w ),
			notesPane( d, w ),
		],
		preview: {
			label: w.preview_label,
			title: w.preview_title,
			html: d.sheet.html,
		},
	} );
	s.form = s.parts.form;
	place( ctx, s.parts.root );
}

/**
 * The fields' behaviour (assets/js/quote-editor.js bindForm(), onFieldEvent()).
 *
 * @param {Object} s The editor.
 */
function bindFields( s ) {
	const form = s.form;
	const fillType = typeFiller( s );
	const valid = form.querySelector( '#cp-doc-editor-valid' );
	const validClear = form.querySelector( '#cp-doc-editor-valid-clear' );
	const syncValid = () => ( validClear.hidden = ! valid.value );
	holdSubmit( form );
	const onField = ( event ) => {
		const target = event.target;
		if ( target === s.details.picker.search ) {
			return;
		}
		if ( target.matches( '[data-addon-toggle]' ) ) {
			syncAddon( target.closest( '.cp-doc-editor__line' ) );
		}
		if ( target === valid ) {
			syncValid();
		}
		if ( 'cp-doc-editor-type' === target.id && 'change' === event.type ) {
			fillType( target );
		}
		s.changed();
	};
	form.addEventListener( 'input', onField );
	form.addEventListener( 'change', onField );
	form.addEventListener( 'click', ( event ) => {
		const remove = event.target.closest( '[data-remove-line]' );
		if ( remove ) {
			s.lines.remove( remove.closest( '.cp-doc-editor__line' ) );
		}
	} );
	s.items.add.addEventListener( 'click', () => {
		s.lines.add().querySelector( 'input[type="text"]' ).focus();
		s.changed();
	} );
	validClear.addEventListener( 'click', () => {
		valid.value = '';
		syncValid();
		s.changed();
		valid.focus();
	} );
	bindPicker( s.ctx, s.details.picker, s.changed );
}

/**
 * Draws the editor and binds it, in the order the PHP page's script binds it.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} answer The `editor` answer.
 * @param {Object} w      The words.
 */
function open( ctx, answer, w ) {
	const s = {
		ctx,
		d: answer.data,
		w,
		ids: new ActionIds(),
		version: answer.meta.record.version,
		status: answer.data.status,
		guard: null,
		saving: false,
		changed: () => {
			if ( s.guard ) {
				s.guard.markDirty();
			}
			s.preview.schedule();
		},
	};
	draw( s );
	s.preview = createPreview( ctx, s.parts.preview, {
		locked: s.d.locked,
		words: w,
		fitVars: {
			scaleVar: '--cp-doc-editor-scale',
			heightVar: '--cp-doc-editor-h',
		},
		ask: () =>
			ctx.ask( {
				id: 'preview',
				resource: 'quote-editor',
				op: 'preview',
				args: formArgs( s.form, s.lines ),
			} ),
	} );
	s.tabs = bindTabs( ctx, s.parts, s.preview.measure );
	if ( ! s.d.locked ) {
		// The label it was printed with (the PHP page's script keeps it the same way).
		s.send.dataset.label = s.send.textContent;
		bindSave( s );
	}
	s.guard = guardForm( s.form, s.d.locked );
	if ( ! s.d.locked ) {
		bindFields( s );
	}
	s.preview.fit();
	const doc = s.parts.preview.frame.contentDocument;
	if ( doc && 'complete' === doc.readyState ) {
		s.preview.measure();
	}
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop }.
 */
export function start( ctx ) {
	const first = ctx.first || {};
	const strings = first.strings && first.strings.ok ? first.strings : null;
	const answer = first.editor;
	if ( answer && answer.ok && strings ) {
		open( ctx, answer, strings.data );
		ctx.setState( 'ready' );
	} else if ( answer && strings && 'not_found' === answer.error.code ) {
		const w = strings.data;
		place(
			ctx,
			unavailable( w.unavailable, w.back_to_list, strings.meta.list_url )
		);
		ctx.setState( 'ready' );
	} else {
		ctx.setState( 'error' );
	}
	return { stop() {} };
}
