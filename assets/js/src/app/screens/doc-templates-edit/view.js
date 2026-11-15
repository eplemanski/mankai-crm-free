/**
 * The editor's page: the frame, the bar, the form (the rail and the canvas, the sticky Save) and the rich-text editor
 * hosted on the canvas (renderer.php, mankai_portal_admin_render_template_editor()).
 */
import { h } from '../../shell/dom.js';
import { unsavedGuard } from '../../shell/legacy.js';
import { pageFrame } from '../../kit/frame.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { workMode } from '../../kit/work-mode.js';
import { errorState } from '../../kit/error-state.js';
import { editorBar } from './bar.js';
import { rail } from './rail.js';
import { canvas } from './canvas.js';
import { hostEditor } from './host.js';
import { bindBehaviour } from './behaviour.js';
import { notices } from '../doc-templates/foot.js';

/** The page's classes after `wrap`. */
const PAGE =
	'cp-doc-page cp-doc-editor-page cp-pe-wrap cp-pe-edit cp-pe-edit-app cp-sv-form-shell';

/**
 * The form: the rail and the canvas, and the Save that sits under a narrow window.
 *
 * @param {Object}   data The editor's data.
 * @param {Function} t    Words.
 * @return {HTMLFormElement} `form#cp-doc-editor-form`.
 */
function editorForm( data, t ) {
	return h(
		'form',
		{
			method: 'post',
			class: 'cp-pe-edit-main-form cp-doc-editor-form',
			id: 'cp-doc-editor-form',
		},
		h(
			'div',
			{ class: 'cp-doc-editor-shell' },
			rail( data, t ),
			canvas( data, t )
		),
		h(
			'div',
			{ class: 'cp-doc-editor-sticky-save' },
			h(
				'button',
				{ type: 'submit', class: 'crm-btn crm-btn--success' },
				t( 'save' )
			)
		)
	);
}

/**
 * Draws the editor for an answer.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   data   The editor's data.
 * @param {Object}   meta   The editor's meta.
 * @param {Function} submit ( form, page, control ) => void: the person pressed Save.
 * @return {Object} { page, bar, host }: what stop() takes away.
 */
export function drawEditor( ctx, data, meta, submit ) {
	const t = ctx.t;
	const page = pageFrame( ctx.root, {
		classes: PAGE,
		title: data.id ? t( 'title_edit' ) : t( 'title_new' ),
	} );
	page.setAttribute( 'data-cp-unsaved-guard', '1' );
	if ( meta.saved ) {
		page.firstChild.before( ...notices( ctx, [ 'saved' ] ) );
	}
	const form = editorForm( data, t );
	page.append( form );
	const bar = setCommandBar( ctx.root, editorBar( data, meta, t ) );
	if ( meta.work_mode ) {
		workMode( ctx, bar[ 0 ], bar[ 1 ] );
	}
	const host = hostEditor( form.querySelector( '[data-cp-tiptap-root]' ) );
	if ( host ) {
		bindBehaviour( ctx, data, form );
		// The hosted editor keeps the body in the hidden field when the form is submitted, and it bound that
		// before this: the field is read after it has.
		ctx.on( form, 'submit', ( event ) => {
			event.preventDefault();
			submit( form, page, event.submitter );
		} );
	} else {
		form.replaceChildren(
			errorState( ctx, {
				title: t( 'editor_failed' ),
				text: '',
				retry: t( 'retry' ),
				onRetry: () => ctx.navigate( window.location.href ),
				extra: 'cp-dt-empty',
			} )
		);
	}
	unsavedGuard.start( page );
	ctx.guard( () => {
		const api = page.cpUnsavedGuardApi;
		return Boolean( api && api.isDirty() );
	} );
	return { page, bar, host };
}
