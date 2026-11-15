/**
 * The website content editors that have a browser part, the Session group page editor (route
 * `website-session-offerings`, `mk_post`), the Portfolio editor (route `website-public-galleries`, `mk_post`) and the blog
 * post editor (route `website-blog`, `mk_post`; its own drawing, blog.js): the
 * PHP editor's command bar, rail and preview canvas drawn from the model the `website-editors` resource answers
 * (docs/implementation/browser-app/screens/website-editors.md). The PHP pages they replace are
 * src/features/website/offerings.php with offering-edit-sections.php and portfolio.php with
 * portfolio-edit-sections.php; what differs between the editors is one profile each, below. An editor has a shell of its own, so a visit to it is a page load. Save goes through the resource's `save` (the
 * form's fields, the version the tab opened the item at); the preview frame is refreshed from the unsaved values the
 * `preview_state` operation stores, as the PHP editor's script does through admin-ajax. The unsaved-changes guard is the
 * page's own (cp-portal-unsaved-guard.js), started on the form and stopped when the screen goes.
 *
 * A screen exports start( ctx ) and answers { stop } (CONTRACT section 4).
 */
import { h } from '../../shell/dom.js';
import { adoptNotices } from '../../shell/notices.js';
import { unsavedGuard } from '../../shell/legacy.js';
import { routeAddress } from '../../shell/address.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { pageFrame, releaseFrame } from '../../kit/frame.js';
import { toast } from '../../kit/feedback.js';
import { errorState } from '../../kit/error-state.js';
import {
	editorBar,
	barLink,
	barAction,
	editorDesk,
	previewFrame,
	refreshPreview,
	liveField,
} from '../../kit/editor-frame.js';
import { sessionPanels } from './session-panels.js';
import { portfolioPanels } from './portfolio-panels.js';
import { drawBlogEditor } from './blog.js';
import { editorForm, saveBusy } from './form.js';
import { editorWrites, formValues } from './save.js';

const RESOURCE = 'website-editors';

/** What differs between the editors, by the route they open on. */
const PROFILES = {
	'website-session-offerings': {
		route: 'website-session-offerings',
		kind: 'session',
		formId: 'cp-website-offering-form',
		formClass: 'cp-doc-editor-form mk-session-editor-form',
		nonce: 'cp_website_offering_nonce',
		action: 'mankai_website_save_offering',
		context: 'website-session-offerings-edit',
		prefix: 'mk-sg-rail',
		tabs: [ 'details', 'gallery', 'story', 'packages' ],
		panels: ( model, t, on, changed ) =>
			sessionPanels( model, t, on, changed ),
		pageClasses:
			'admin-page-layout cp-admin-wrap mk-theme-cpt-edit mk-theme-cpt-wrap mk-theme-cpt-wrap--website-session-offerings mk-theme-cpt-wrap--session-offering mk-session-editor-page cp-doc-editor-page cp-sv-form-shell',
		missingClasses:
			'cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-session-offerings',
		ajaxAttr: 'data-mk-session-ajax',
		titled: true,
		liveHeading: false,
		frameClass: '',
	},
	'website-public-galleries': {
		route: 'website-public-galleries',
		kind: 'portfolio',
		formId: 'cp-website-portfolio-form',
		formClass: 'cp-doc-editor-form mk-portfolio-editor-form',
		nonce: 'cp_website_portfolio_nonce',
		action: 'mankai_website_save_portfolio',
		context: 'website-public-galleries-edit',
		prefix: 'mk-pf-rail',
		tabs: [ 'details', 'gallery', 'copy' ],
		panels: ( model, t, on ) => portfolioPanels( model, t, on ),
		pageClasses:
			'admin-page-layout cp-admin-wrap mk-theme-cpt-edit mk-theme-cpt-wrap mk-theme-cpt-wrap--website-public-galleries mk-theme-cpt-wrap--portfolio mk-portfolio-editor-page cp-doc-editor-page cp-sv-form-shell',
		missingClasses:
			'cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-public-galleries',
		ajaxAttr: 'data-mk-portfolio-ajax',
		titled: false,
		liveHeading: true,
		frameClass: 'mk-portfolio-editor-preview',
	},
	'website-blog': {
		route: 'website-blog',
		kind: 'blog',
		formId: 'cp-website-blog-form',
		formClass: 'cp-doc-editor-form mk-blog-editor-form',
		nonce: 'cp_website_blog_nonce',
		action: 'mankai_website_save_blog_post',
		context: 'website-blog-edit',
		prefix: 'mk-blog-rail',
		tabs: [ 'details', 'taxonomy', 'meta' ],
		pageClasses:
			'admin-page-layout cp-admin-wrap mk-theme-cpt-edit mk-theme-cpt-wrap mk-theme-cpt-wrap--website-blog mk-theme-cpt-wrap--blog mk-blog-editor-page cp-doc-editor-page cp-sv-form-shell',
		missingClasses:
			'cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-blog',
		ajaxAttr: 'data-mk-blog-ajax',
		// The PHP form's guard attributes (mankai_portal_unsaved_guard_ajax_form_attrs()) include the comparing mode.
		guardCompare: true,
		// The blog's canvas is the paper with the rich-text editor, not a preview frame: its own drawing (blog.js).
		draw: drawBlogEditor,
	},
};

/**
 * The profile of the editor a screen is for. The screen's name is the route with `-edit`.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} The profile.
 */
function profileOf( ctx ) {
	return PROFILES[ String( ctx.route ).replace( /-edit$/, '' ) ];
}

/**
 * The operations the page needs.
 *
 * @param {Object} params  The address's query.
 * @param {Object} profile The editor's profile.
 * @return {Object[]} `open` and `strings`.
 */
function pageOps( params, profile ) {
	const route = profile.route;
	return [
		{
			id: 'open',
			resource: RESOURCE,
			op: 'open',
			args: { route, mk_post: Number( params.mk_post ) || 0 },
		},
		{ id: 'strings', resource: RESOURCE, op: 'strings', args: { route } },
	];
}

/**
 * Draws the editor from the model.
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} drawn   What the screen has drawn (page, bar, form), for stop().
 * @param {Object} model   The `open` answer's data.
 * @param {Object} meta    Its meta (the item's version).
 * @param {Object} profile The editor's profile.
 */
function drawEditor( ctx, drawn, model, meta, profile ) {
	if ( profile.draw ) {
		profile.draw( ctx, drawn, model, meta, profile );
		return;
	}
	const t = ctx.t;
	const state = {
		route: profile.route,
		id: model.id,
		version: meta.version,
	};
	const writes = editorWrites( ctx, state );
	const holder = previewFrame( {
		kind: profile.kind,
		extra: profile.frameClass,
		url: model.urls.preview,
		title: t( 'preview' ),
		none: t( 'no_preview' ),
	} );
	let form = null;
	const formChanged = () =>
		form && form.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	const tab = ( id ) => ( { id, label: t( 'tab_' + id ) } );
	const desk = editorDesk(
		{
			kind: profile.kind,
			prefix: profile.prefix,
			label: t( 'rail_label' ),
			tabsLabel: t( 'tabs_label' ),
			tabs: profile.tabs.map( tab ),
			panels: profile.panels( model, t, ctx.on, formChanged ),
			canvas: holder,
		},
		ctx.on
	);
	const h1 = h( 'h1', { class: 'screen-reader-text' }, t( 'page_title' ) );
	form = editorForm( ctx, model, h1, desk, profile );
	drawn.form = form;
	drawn.page = pageFrame( ctx.root, {
		classes: profile.pageClasses,
		title: '',
	} );
	if ( profile.ajaxAttr ) {
		drawn.page.setAttribute( profile.ajaxAttr, '1' );
	}
	drawn.page.append( form );
	adoptNotices( h1 );
	const heading = ( title ) => t( 'editing', [ title ] );
	drawn.bar = setCommandBar(
		ctx.root,
		editorBar( {
			context: profile.context,
			entityId: model.id,
			closeUrl: model.urls.back,
			closeLabel: t( 'close' ),
			heading: heading( model.heading ),
			formId: profile.formId,
			saveLabel: t( 'save' ),
			titled: profile.titled,
			links: barLinks( model ),
		} )
	);
	const headingEl = drawn.bar[ 1 ].querySelector(
		'.cp-ap-context-command-bar__edit-heading-text'
	);
	wireSave( ctx, form, writes, holder, headingEl, heading, profile );
	if ( profile.liveHeading ) {
		wireHeading( ctx, form, headingEl, heading );
	}
	wirePreview( ctx, form, writes, holder );
	unsavedGuard.start( form );
	ctx.setState( 'ready' );
}

/**
 * The links and buttons the bar carries before Save: the Design link, then what a paid module added (the portfolio
 * editor's model carries those as data).
 *
 * @param {Object} model The model.
 * @return {HTMLElement[]} The bar's links.
 */
function barLinks( model ) {
	const links = [];
	if ( model.urls.design ) {
		links.push(
			barLink( model.urls.design, model.design_label, 'admin-customizer' )
		);
	}
	( model.actions || [] ).forEach( ( one ) =>
		links.push( barAction( one.href, one.label, one.icon ) )
	);
	return links;
}

/**
 * What the page says when the item is missing or may not be edited: the PHP page's card and its way back.
 *
 * @param {Object} ctx     The screen's context.
 * @param {Object} drawn   What the screen has drawn, for stop().
 * @param {Object} profile The editor's profile.
 */
function missingPage( ctx, drawn, profile ) {
	drawn.page = pageFrame( ctx.root, {
		classes: profile.missingClasses,
		title: '',
	} );
	drawn.page.append(
		h(
			'div',
			{ class: 'crm-card' },
			h(
				'div',
				{ class: 'crm-card__body' },
				h( 'p', {}, ctx.t( 'not_found' ) ),
				h(
					'p',
					{},
					h(
						'a',
						{
							href: routeAddress( ctx.base, profile.route ),
							class: 'crm-link-action',
						},
						ctx.t( 'back_to_list' )
					)
				)
			)
		)
	);
	ctx.setState( 'ready' );
}

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {{stop: Function}} The running screen.
 */
export function start( ctx ) {
	const profile = profileOf( ctx );
	const drawn = { page: null, bar: [], form: null, host: null };
	let stopped = false;

	/**
	 * Asks for the page (unless it came with the page load) and draws it.
	 *
	 * @param {Object|null} first Results printed with the page.
	 * @return {Promise<void>} Resolves when drawn, or when the screen was left.
	 */
	async function load( first ) {
		ctx.setState( 'loading' );
		let results = first;
		if ( ! results ) {
			try {
				results = await ctx.ask( pageOps( ctx.params, profile ) );
			} catch {
				return;
			}
		}
		if ( stopped ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
		}
		const open = results.open;
		if ( open.ok && open.data ) {
			drawEditor( ctx, drawn, open.data, open.meta, profile );
		} else if ( ! open.ok && 'not_found' === open.error.code ) {
			missingPage( ctx, drawn, profile );
		} else {
			drawn.page = pageFrame( ctx.root, {
				classes: 'cp-admin-wrap',
				title: '',
			} );
			drawn.page.append(
				errorState( ctx, {
					title: ctx.t( 'load_failed' ),
					text: open.ok ? '' : open.error.message,
					retry: ctx.t( 'retry' ),
					onRetry: () => {
						releaseFrame( drawn.page );
						drawn.page.remove();
						load( null );
					},
				} )
			);
			ctx.setState( 'error' );
		}
	}

	load( ctx.first && ctx.first.open ? ctx.first : null );

	return {
		stop() {
			stopped = true;
			if ( drawn.host ) {
				drawn.host.stop();
			}
			if ( drawn.form ) {
				unsavedGuard.stop( drawn.form );
			}
			drawn.bar.forEach( ( el ) => el.remove() );
			if ( drawn.page ) {
				releaseFrame( drawn.page );
				drawn.page.remove();
			}
		},
	};
}

/**
 * Save: the form's submit (the bar's Save button submits it) goes through the resource; the page shows what the PHP page
 * shows after its save, a toast, the new title in the bar and the preview at the saved address.
 *
 * @param {Object}      ctx       The screen's context.
 * @param {HTMLElement} form      The editor's form.
 * @param {Object}      writes    editorWrites().
 * @param {HTMLElement} holder    The canvas holder.
 * @param {HTMLElement} headingEl The bar's heading text.
 * @param {Function}    heading   title => the heading's words.
 * @param {Object}      profile   The editor's profile.
 */
function wireSave( ctx, form, writes, holder, headingEl, heading, profile ) {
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
				} );
			}
			return;
		}
		const model = answer.data;
		form.elements.post_title.value = model.heading;
		headingEl.textContent = heading( model.heading );
		if ( model.urls.preview ) {
			ensureFrame( holder, model.urls.preview, t( 'preview' ) );
		}
		unsavedGuard.saved( form );
		toast( {
			variant: 'success',
			title: t( 'saved_title' ),
			message: t( 'saved_text' ),
		} );
	} );
}

/**
 * The preview frame at an address: made when the canvas showed the note, else pointed at the address.
 *
 * @param {HTMLElement} holder The canvas holder.
 * @param {string}      url    The preview address.
 * @param {string}      title  The frame's title.
 */
function ensureFrame( holder, url, title ) {
	let frame = holder.querySelector( 'iframe' );
	if ( ! frame ) {
		holder.replaceChildren();
		frame = h( 'iframe', { title } );
		holder.append( frame );
	}
	if ( ( frame.getAttribute( 'src' ) || '' ) !== url ) {
		frame.setAttribute( 'src', url );
	}
}

/**
 * The bar's heading follows the title as it is typed, as the PHP page's script does (an empty title reads as untitled). Only the editors whose PHP page does.
 *
 * @param {Object}      ctx       The screen's context.
 * @param {HTMLElement} form      The editor's form.
 * @param {HTMLElement} headingEl The bar's heading text.
 * @param {Function}    heading   title => the heading's words.
 */
function wireHeading( ctx, form, headingEl, heading ) {
	const follow = () => {
		const raw = form.elements.post_title.value.trim();
		headingEl.textContent = heading( raw || ctx.t( 'untitled' ) );
	};
	ctx.on( form.elements.post_title, 'input', follow );
	ctx.on( form.elements.post_title, 'change', follow );
}

/**
 * The live preview: the title goes to the preview page as it is typed; any other change is stored as preview state after
 * a short pause and the frame is refreshed. Nothing is saved to the item.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {HTMLElement} form   The editor's form.
 * @param {Object}      writes editorWrites().
 * @param {HTMLElement} holder The canvas holder.
 */
function wirePreview( ctx, form, writes, holder ) {
	const rest = () => {
		const values = formValues( form );
		delete values.post_title;
		return JSON.stringify( values );
	};
	let lastTitle = form.elements.post_title.value;
	let lastRest = rest();
	let needsRefresh = false;
	let pending = null;
	const push = async () => {
		pending = null;
		if ( ! holder.querySelector( 'iframe' ) ) {
			return;
		}
		const refresh = needsRefresh;
		needsRefresh = false;
		const answer = await writes.preview( form );
		if ( answer.ok && refresh ) {
			refreshPreview( holder, Date.now() );
		} else if ( ! answer.ok ) {
			needsRefresh = needsRefresh || refresh;
		}
	};
	const changed = () => {
		let moved = false;
		const title = form.elements.post_title.value;
		if ( title !== lastTitle ) {
			liveField( holder, 'title', title );
			lastTitle = title;
			moved = true;
		}
		const now = rest();
		if ( now !== lastRest ) {
			lastRest = now;
			needsRefresh = true;
			moved = true;
		}
		if ( moved ) {
			if ( null !== pending ) {
				window.clearTimeout( pending );
			}
			pending = ctx.timer( push, 400 );
		}
	};
	ctx.on( form, 'input', changed );
	ctx.on( form, 'change', changed );
}
