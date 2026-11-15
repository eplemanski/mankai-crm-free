/**
 * The blog post editor drawn by the browser (route `website-blog`, `mk_post`): the page
 * mankai_website_render_blog_post_edit() prints (src/features/website/blog.php) from the model the `website-editors`
 * resource answers. The bar, the rail and the paper are drawn from data; the body is the rich-text editor the document
 * template editor hosts (../doc-templates-edit/host.js), started after the form is on the page and stopped with the
 * screen. What website-blog-editor.js does on the PHP page is done here: the heading and the paper follow the title,
 * the slug and the status, the publish date shows for a scheduled post, and Save keeps the page and shows a toast.
 */
import { h } from '../../shell/dom.js';
import { adoptNotices } from '../../shell/notices.js';
import { unsavedGuard } from '../../shell/legacy.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame } from '../../kit/frame.js';
import { workMode } from '../../kit/work-mode.js';
import { toast } from '../../kit/feedback.js';
import { editorDesk } from '../../kit/editor-frame.js';
import { hostEditor } from '../doc-templates-edit/host.js';
import { blogBar } from './blog-bar.js';
import { blogCanvas, wireMediaButtons } from './blog-canvas.js';
import { blogPanels } from './blog-panels.js';
import { editorForm, saveBusy } from './form.js';
import { editorWrites } from './save.js';

/** How long an error stays on screen, as on the PHP page. */
const ERROR_MS = 8000;

/**
 * The rail, the paper and the bar follow what is typed: the title (the bar's heading and the paper's title), the
 * status (the paper's chip, the publish date field) and the slug.
 *
 * @param {Object}      ctx       The screen's context.
 * @param {HTMLElement} form      The editor's form.
 * @param {HTMLElement} headingEl The bar's heading text.
 * @param {Object}      model     The model (the status words).
 * @return {{ title: Function, slug: Function, status: Function }} Each takes a saved value to show.
 */
function wireLive( ctx, form, headingEl, model ) {
	const t = ctx.t;
	const el = form.elements;
	const paperTitle = form.querySelector( '#mk-blog-paper-title' );
	const paperStatus = form.querySelector( '#mk-blog-paper-status' );
	const paperSlug = form.querySelector( '#mk-blog-paper-slug' );
	const field = form.querySelector( '#mk-blog-schedule-field' );
	const words = {};
	model.statuses.forEach( ( one ) => {
		words[ one.value ] = one.label;
	} );
	const title = ( forced ) => {
		const raw =
			null === forced || undefined === forced
				? el.post_title.value.trim()
				: String( forced );
		const display = raw || t( 'untitled' );
		headingEl.textContent = t( 'editing', [ display ] );
		paperTitle.textContent = display;
		paperTitle.classList.toggle( 'is-placeholder', ! raw );
	};
	const status = () => {
		const value = el.post_status.value || 'draft';
		paperStatus.textContent = words[ value ] || value;
		paperStatus.setAttribute( 'data-mk-status', value );
		field.toggleAttribute( 'hidden', 'future' !== value );
		if ( 'future' === value ) {
			el.post_schedule.setAttribute( 'required', 'required' );
		} else {
			el.post_schedule.removeAttribute( 'required' );
		}
	};
	const slug = () => {
		paperSlug.textContent = el.post_name.value.trim() || 'untitled';
	};
	ctx.on( el.post_title, 'input', () => title() );
	ctx.on( el.post_title, 'change', () => title() );
	ctx.on( el.post_status, 'change', status );
	ctx.on( el.post_name, 'input', slug );
	ctx.on( el.post_name, 'change', slug );
	status();
	slug();
	return { title, slug, status };
}

/**
 * Save: the form's submit (the bar's Save button submits it) goes through the resource; the page shows what the PHP page
 * shows after its save: the title, slug, status and date as stored, the guard told, and a toast. The body field was put
 * in step by the hosted editor's own submit listener, which was bound first.
 *
 * @param {Object}      ctx     The screen's context.
 * @param {HTMLElement} form    The editor's form.
 * @param {Object}      live    wireLive()'s answer.
 * @param {Object}      writes  editorWrites().
 * @param {Object}      profile The editor's profile.
 */
function wireSave( ctx, form, live, writes, profile ) {
	const t = ctx.t;
	let saving = false;
	ctx.on( form, 'submit', async ( event ) => {
		event.preventDefault();
		if ( saving ) {
			return;
		}
		saving = true;
		saveBusy( profile.formId, true, t );
		const answer = await writes.save( form );
		saving = false;
		saveBusy( profile.formId, false, t );
		if ( ! answer.ok ) {
			const code = answer.error ? answer.error.code : '';
			if ( 'signed_out' !== code && 'bad_nonce' !== code ) {
				toast( {
					variant: 'error',
					title: t( 'error_title' ),
					message:
						( answer.error && answer.error.message ) ||
						t( 'error_text' ),
					durationMs: ERROR_MS,
				} );
			}
			return;
		}
		const model = answer.data;
		const el = form.elements;
		el.post_title.value = model.heading;
		live.title( model.heading );
		el.post_name.value = model.fields.post_name;
		live.slug();
		el.post_status.value = model.fields.post_status;
		live.status();
		if ( 'future' === model.fields.post_status ) {
			el.post_schedule.value = model.fields.post_schedule;
		}
		unsavedGuard.saved( form );
		toast( {
			variant: 'success',
			title: t( 'saved_title' ),
			message: model.scheduled_at
				? t( 'saved_text' ) + ' · ' + model.scheduled_at
				: t( 'saved_text' ),
		} );
	} );
}

/**
 * Draws the blog post editor from the model.
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} drawn   What the screen has drawn (page, bar, form, host), for stop().
 * @param {Object} model   The `open` answer's data.
 * @param {Object} meta    Its meta (the post's version).
 * @param {Object} profile The editor's profile.
 */
export function drawBlogEditor( ctx, drawn, model, meta, profile ) {
	const t = ctx.t;
	const writes = editorWrites( ctx, {
		route: profile.route,
		id: model.id,
		version: meta.version,
	} );
	const tab = ( id ) => ( { id, label: t( 'tab_' + id ) } );
	const desk = editorDesk(
		{
			kind: profile.kind,
			prefix: profile.prefix,
			label: t( 'rail_label' ),
			tabsLabel: t( 'tabs_label' ),
			tabs: profile.tabs.map( tab ),
			panels: blogPanels( model, t, ctx.on ),
			main: blogCanvas( model, t ),
		},
		ctx.on
	);
	const h1 = h( 'h1', { class: 'screen-reader-text' }, t( 'page_title' ) );
	const form = editorForm( ctx, model, h1, desk, profile );
	drawn.form = form;
	drawn.page = pageFrame( ctx.root, {
		classes: profile.pageClasses,
		title: '',
	} );
	drawn.page.setAttribute( profile.ajaxAttr, '1' );
	drawn.page.append( form );
	adoptNotices( h1 );
	drawn.bar = setCommandBar(
		ctx.root,
		blogBar( {
			entityId: model.id,
			closeUrl: model.urls.back,
			closeLabel: t( 'close' ),
			closeShort: t( 'close_short' ),
			heading: t( 'editing', [ model.heading ] ),
			formId: profile.formId,
			saveLabel: t( 'save' ),
		} )
	);
	// The PHP page's bar docks as the page scrolls (the shell's script binds it once at load; the kit's does it for a bar drawn later).
	if ( meta.work_mode ) {
		workMode( ctx, drawn.bar[ 0 ], drawn.bar[ 1 ] );
	}
	const headingEl = drawn.bar[ 1 ].querySelector(
		'.cp-ap-context-command-bar__edit-heading-text'
	);
	const live = wireLive( ctx, form, headingEl, model );
	// The hosted editor binds its own submit listener to keep the body field in step: it starts before Save is wired.
	const root = form.querySelector( '[data-cp-tiptap-root]' );
	drawn.host = hostEditor( root );
	if ( drawn.host ) {
		wireMediaButtons( ctx, root );
	}
	wireSave( ctx, form, live, writes, profile );
	unsavedGuard.start( form );
	ctx.setState( 'ready' );
}
