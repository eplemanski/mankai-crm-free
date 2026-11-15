/**
 * The invoice editor (route `invoices-edit`): the Close bar with Save, the tabbed fields (Items, Details, Payment,
 * Notes, and Preview on a narrow window) and the live preview of the invoice sheet. Drawn from the resource
 * `invoice-editor` (src/app/resources/invoice-editor.php); the PHP page it replaces is
 * src/features/invoices/editor.php, editor-panes.php and assets/js/invoice-editor.js, whose behaviour it keeps.
 *
 * Money: the browser adds nothing up. The preview is the sheet PHP renders for the unsaved fields (`preview`, asked
 * 300 ms after the last change, as the PHP page asks), the sheet the PDF and the client's page are made from;
 * every line total, the subtotal, the tax, the plan fee, the deposit and the due date on it are PHP's.
 *
 * Saving: save.js. A visit to an editor is always a page load (its shell is an editor's), so the editor arrives
 * with the page (`first`).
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
	paymentPane,
} from './panes.js';
import { formArgs, planFields } from './form.js';
import { onSave } from './save.js';

/**
 * Draws the editor: the bar, then the frame with its panes.
 *
 * @param {Object} s The editor: { ctx, d (the `editor` data), w (the words), changed }.
 */
function draw( s ) {
	const { ctx, d, w } = s;
	s.save = d.locked ? null : saveButton( w.save );
	editorBar( ctx, {
		context: 'invoices-edit',
		closeUrl: d.close_url,
		close: w.close,
		heading: d.heading,
		right: s.save ? [ s.save ] : [],
	} );
	s.lines = createLines(
		Object.assign( lineSpec( d, w ), { rows: d.rows, onChange: s.changed } )
	);
	s.items = itemsPane( s.lines, w );
	s.details = detailsPane( d, w );
	s.parts = editorFrame( {
		locked: d.locked,
		heading: d.heading,
		formLabel: w.fields,
		idName: 'cp_general_invoice_id',
		idValue: String( d.id ),
		tabs: [ 'items', 'details', 'payment', 'notes', 'preview' ].map(
			( key ) => [ key, w[ 'tab_' + key ] ]
		),
		tabsLabel: w.sections,
		lockedNote: d.locked
			? h(
					'div',
					{ class: 'cp-doc-editor__locked', role: 'note' },
					h( 'strong', null, w.locked_title ),
					' ' + w.locked_text
				)
			: null,
		panels: [
			s.items.el,
			s.details.el,
			paymentPane( d, w ),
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
 * The fields' behaviour (assets/js/invoice-editor.js bindForm()): every input and change marks the form changed
 * and asks for the preview again; the plan, the tax warning and Use default follow; Add line and Remove; Use
 * default empties the due date.
 *
 * @param {Object} s The editor.
 */
function bindFields( s ) {
	const form = s.form;
	holdSubmit( form );
	const onField = ( event, full ) => {
		if ( event.target === s.details.picker.search ) {
			return;
		}
		s.plan.onPlanField( event );
		if ( full ) {
			s.plan.sync();
		} else if ( 'cp-doc-editor-due' === event.target.id ) {
			s.plan.syncDue();
		}
		s.changed();
	};
	form.addEventListener( 'input', ( event ) => onField( event, false ) );
	form.addEventListener( 'change', ( event ) => onField( event, true ) );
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
	const due = form.querySelector( '#cp-doc-editor-due' );
	form.querySelector( '#cp-doc-editor-due-clear' ).addEventListener(
		'click',
		() => {
			due.value = '';
			s.plan.syncDue();
			s.changed();
			due.focus();
		}
	);
	s.picker = bindPicker( s.ctx, s.details.picker, s.changed );
	s.save.addEventListener( 'click', () => onSave( s ) );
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
		guard: null,
		saving: false,
		picker: { option: () => null },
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
				resource: 'invoice-editor',
				op: 'preview',
				args: formArgs( s.form, s.lines ),
			} ),
	} );
	s.tabs = bindTabs( ctx, s.parts, s.preview.measure );
	s.guard = guardForm( s.form, s.d.locked );
	s.plan = planFields( s.form, s.d.presets );
	if ( ! s.d.locked ) {
		bindFields( s );
	}
	s.plan.sync();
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
