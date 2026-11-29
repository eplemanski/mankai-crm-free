/**
 * The Session type editor (route `session-types` with `cp_edit_st`; the PHP page is renderer.php with
 * edit-screen-panels.php), read side: the bar, the saved notice, the form holding the four panels, the narrow footer's
 * Save, the sticky Save and, for an existing type, the hidden archive form. Drawn from the resource's `editor`
 * operation; every word and value is PHP's. Save is drawn disabled and the Edit pills open nothing yet: the drawers and
 * the save are the next step (docs/implementation/browser-app/screens/session-types-edit.md).
 *
 * startEditor( ctx ) answers { stop, update, refresh }, as a screen does (CONTRACT section 4).
 */
import { h } from '../../shell/dom.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { contentWrap } from '../../kit/frame.js';
import { adoptNotices, releaseNotices } from '../../shell/notices.js';
import { notice } from '../../kit/notice.js';
import { errorState } from '../../kit/error-state.js';
import { workMode } from '../../kit/work-mode.js';
import { unsavedGuard } from '../../shell/legacy.js';
import { editorBar } from './editor-bar.js';
import { editorPanels, bindBasics } from './editor-panels.js';
import { createEditorActions } from './editor-save.js';
import { createDrawerHost } from './drawer-host.js';
import { putChecks, putFields } from './drawer-fields.js';
import { createLive } from './editor-live.js';
import { bindAppearance } from './drawer-appearance.js';
import { bindPricing } from './drawer-pricing.js';
import { createFade } from './create-fade.js';
import { runScripts } from '../../kit/pane-host.js';

const WRAP =
	'wrap admin-page-layout cp-admin-wrap cp-ste-wrap cp-ste-portal-page cp-sv-form-shell cp-ste-edit-app cp-ste-edit-app--flat cp-ste-has-shell-cmd';

/**
 * Whether an answer leaves the screen as it is: signed out, or a refused nonce (the shell says so).
 *
 * @param {Object} answer The editor answer.
 * @return {boolean} True when it does.
 */
function keepsScreen( answer ) {
	const code = answer && ! answer.ok && answer.error ? answer.error.code : '';
	return 'signed_out' === code || 'bad_nonce' === code;
}

/**
 * A hidden input.
 *
 * @param {string} name  Its name.
 * @param {string} value Its value.
 * @param {string} id    Its id, when it has one.
 * @return {HTMLElement} The input.
 */
function hidden( name, value, id = '' ) {
	return h( 'input', { type: 'hidden', id: id || null, name, value } );
}

/**
 * The hidden fields the form carries today: the admin referer marker, the save's nonce and action, the key the type
 * had when the editor opened and where the page returns to.
 *
 * @param {Object} form The resource's form.
 * @return {HTMLElement[]} The inputs.
 */
function hiddenFields( form ) {
	return [
		hidden( '_cp_admin_portal_referer', '1' ),
		hidden(
			'cp_portal_session_type_nonce',
			form.nonce,
			'cp_portal_session_type_nonce'
		),
		hidden(
			'_wp_http_referer',
			window.location.pathname + window.location.search
		),
		hidden( 'action', 'mankai_portal_save_single_session_type' ),
		hidden( 'cp_st_original_key', form.original_key ),
		form.return_url
			? hidden( 'cp_mkportal_return_url', form.return_url )
			: null,
	];
}

/**
 * The form around the panels.
 *
 * @param {Object} data The editor answer.
 * @return {HTMLElement} The form.
 */
function editorForm( data ) {
	const { form, bar } = data;
	return h(
		'form',
		{ id: 'cp-ste-form', method: 'post', action: form.action_url },
		hiddenFields( form ),
		h( 'h1', { class: 'screen-reader-text' }, form.heading ),
		h(
			'div',
			{ class: 'cp-ste-create-layout' },
			h(
				'div',
				{ class: 'cp-ste-create-main' },
				h(
					'div',
					{ class: 'cp-ste-create-stack' },
					h(
						'div',
						{ class: 'cp-ste-create-panels' },
						editorPanels( data ),
						h(
							'div',
							{
								class: 'cp-pe-footer-actions cp-pe-footer-actions--narrow-only',
							},
							h(
								'button',
								{
									type: 'submit',
									class: 'crm-btn crm-btn--success crm-btn--sm cp-pe-footer-save',
								},
								bar.save.label
							)
						)
					),
					h( 'div', {
						class: 'cp-ste-create-fade',
						id: 'cp-ste-create-fade',
						'aria-hidden': 'true',
					} )
				)
			)
		)
	);
}

/**
 * The saved notice. The PHP page prints it before the form, and WordPress's own script then moves every notice to
 * after the page's heading (inside the form), the page load's first and this one after them: so it goes there.
 *
 * @param {Object}      ctx     The screen's context.
 * @param {Object}      saved   The editor answer's notice (tone, text).
 * @param {HTMLElement} heading The form's heading.
 */
function placeSaved( ctx, saved, heading ) {
	let last = heading;
	while (
		last.nextElementSibling &&
		last.nextElementSibling.matches( 'div.notice' )
	) {
		last = last.nextElementSibling;
	}
	last.after(
		notice( ctx, {
			tone: saved.tone,
			text: saved.text,
			dismiss: ctx.t( 'kit_notice_dismiss' ),
		} )
	);
}

/**
 * The page: the wrapper, the form (the saved notice after its heading), the sticky Save and the archive form.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} data The editor answer.
 * @return {HTMLElement} The wrapper.
 */
function editorPage( ctx, data ) {
	// The save is a request here, not a page: the guard waits for the answer before it counts the edits as saved.
	const page = h( 'div', {
		class: WRAP,
		'data-cp-unsaved-guard': '1',
		'data-cp-guard-save-event': '1',
	} );
	const form = editorForm( data );
	page.append(
		form,
		h(
			'div',
			{ class: 'cp-ste-sticky-save', id: 'cp-ste-sticky-save' },
			h(
				'button',
				{
					type: 'submit',
					form: 'cp-ste-form',
					class: 'crm-btn crm-btn--success',
				},
				data.bar.save.label
			)
		)
	);
	if ( ! data.is_new && data.key ) {
		page.append(
			h(
				'form',
				{
					id: 'cp-ste-delete-form',
					method: 'post',
					action: data.form.action_url,
					style: 'display:none;',
				},
				hidden( '_cp_admin_portal_referer', '1' ),
				hidden(
					'cp_portal_archive_st_nonce',
					data.form.archive_nonce,
					'cp_portal_archive_st_nonce'
				),
				hidden(
					'_wp_http_referer',
					window.location.pathname + window.location.search
				),
				hidden( 'action', 'mankai_portal_archive_session_type' ),
				hidden( 'cp_st_key', data.key ),
				hidden( 'cp_mkportal_return_url', data.bar.close.url )
			)
		);
	}
	bindBasics( ctx, form, data.is_new );
	const heading = form.querySelector( 'h1' );
	contentWrap( ctx.root ).append( page );
	adoptNotices( heading );
	if ( data.notice ) {
		placeSaved( ctx, data.notice, heading );
	}
	return page;
}

/**
 * Puts the drawers in the form (after the panels, where the page prints them), lays the fields the resource holds over
 * them, and binds their behaviour and the live rows. Before the unsaved guard starts, so what it counts as saved is the
 * form as it stands.
 *
 * @param {Object}          ctx  The screen's context.
 * @param {Element}         page The editor page.
 * @param {HTMLFormElement} form The editor's form.
 * @param {Object}          data The editor answer's data.
 * @return {{host: Object, live: Object}} The drawer host and the live rows.
 */
function mountDrawers( ctx, page, form, data ) {
	const host = createDrawerHost( ctx, page, data.drawers );
	form.append( host.root );
	putFields( host.root, data.fields );
	putChecks( host.root, data.drawers.checks );
	const live = createLive( ctx, page, form, data.rules );
	bindPricing( ctx, form, data.drawers, live );
	bindAppearance( ctx, form, data.drawers, live.rows );
	// What a module's drawer needs to run (the pane model: PHP names the files and their data, only those run). They bind
	// to the drawn markup, which is new at every visit, so every visit runs them.
	runScripts(
		data.drawers.scripts.map( ( entry ) => ( {
			...entry,
			every: true,
		} ) ),
		host.root,
		document
	).catch( () => {} );
	return { host, live };
}

/**
 * The error state where the page would be, put in the content column.
 *
 * @param {Object}   ctx    The screen's context.
 * @param {Object}   answer The refused answer.
 * @param {Function} retry  Asks again.
 * @return {Element} What was put in.
 */
function errorPage( ctx, answer, retry ) {
	const page = h(
		'div',
		{ class: WRAP },
		errorState( ctx, {
			title: ctx.t( 'load_failed' ),
			text: answer.error.message,
			retry: ctx.t( 'retry' ),
			onRetry: retry,
			extra: 'cp-st-records-empty',
		} )
	);
	contentWrap( ctx.root ).append( page );
	return page;
}

/**
 * The editor's read (and its words, the first time).
 *
 * @param {Object}  params    The address's query (cp_edit_st, cp_st_saved).
 * @param {boolean} haveWords Whether the words came already.
 * @return {Object[]} The operations.
 */
function editorOps( params, haveWords ) {
	const ops = [
		{
			id: 'editor',
			resource: 'session-types',
			op: 'editor',
			args: {
				cp_edit_st: params.cp_edit_st,
				cp_st_saved: params.cp_st_saved || '',
			},
		},
	];
	if ( ! haveWords ) {
		ops.push( { id: 'strings', resource: 'session-types', op: 'strings' } );
	}
	return ops;
}

/**
 * Takes the drawers and the page away: the drawer host stopped with the globals its modules set, the page's guard
 * stopped (a guard left armed would still ask) and its notices kept for the next screen.
 *
 * @param {Object|null}  host The drawer host.
 * @param {Element|null} page The editor page.
 */
function takeAway( host, page ) {
	if ( host ) {
		host.stop();
		delete window.mankaiSteSyncPreview;
		delete window.mankaiStEditorExt; // A module's script sets it again at the next visit.
	}
	if ( page ) {
		unsavedGuard.stop( page );
		releaseNotices( page );
		page.remove();
	}
}

/**
 * Binds the drawn editor: its unsaved guard, Save, the bar's Archive and the bar's docking.
 *
 * @param {Object}          ctx          The screen's context.
 * @param {Object}          part         The drawn editor.
 * @param {Element}         part.page    The editor page.
 * @param {HTMLFormElement} part.form    Its form.
 * @param {Element[]}       part.bar     The bar's spacer and bar.
 * @param {Object}          part.data    The editor answer's data.
 * @param {Object}          part.actions Save and Archive.
 */
function bindEditor( ctx, { page, form, bar, data, actions } ) {
	unsavedGuard.start( page );
	ctx.on( form, 'submit', actions.save );
	const archive = bar[ 1 ].querySelector( '#cp-ste-delete-trigger' );
	if ( archive ) {
		ctx.on( archive, 'click', () => actions.archive( archive ) );
	}
	if ( data.bar.work_mode ) {
		workMode( ctx, bar[ 0 ], bar[ 1 ] );
	}
}

/**
 * Whether the page on show holds unsaved changes (its unsaved guard says so).
 *
 * @param {Element|null} page The editor page.
 * @return {boolean} True when it does.
 */
function isDirty( page ) {
	const api = page ? page.cpUnsavedGuardApi : null;
	return Boolean( api && api.isDirty() );
}

/**
 * Starts the editor.
 *
 * @param {Object} ctx The screen's context (its params have cp_edit_st).
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function startEditor( ctx ) {
	let params = ctx.params;
	let asked = 0;
	let haveWords = false;
	let page = null;
	let bar = [];
	let data = null;
	let host = null;
	let live = null;
	const fade = createFade( ctx );
	const actions = createEditorActions( ctx, () => ( {
		data,
		page,
		reload: () => load( null ),
		settle: () => live && live.settle(),
	} ) );
	ctx.guard( () => isDirty( page ) );

	/**
	 * Takes what is on show away.
	 */
	function clear() {
		fade.stop();
		bar.forEach( ( el ) => el.remove() );
		bar = [];
		takeAway( host, page );
		host = null;
		live = null;
		page = null;
	}

	/**
	 * Draws the answer: the page, or the error state where the page would be.
	 *
	 * @param {Object} answer The editor answer.
	 */
	function draw( answer ) {
		clear();
		if ( ! answer.ok ) {
			page = errorPage( ctx, answer, () => load( null ) );
			return;
		}
		data = answer.data;
		bar = setCommandBar( ctx.root, editorBar( data.bar, true ) );
		page = editorPage( ctx, data );
		const form = page.querySelector( '#cp-ste-form' );
		( { host, live } = mountDrawers( ctx, page, form, data ) );
		fade.watch( page );
		bindEditor( ctx, { page, form, bar, data, actions } );
	}

	/**
	 * Asks for the type (and the words, the first time) and draws it.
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
				results = await ctx.ask( editorOps( params, haveWords ) );
			} catch {
				return; // The screen was left: nothing to draw.
			}
		}
		if ( id !== asked ) {
			return;
		}
		if ( results.strings && results.strings.ok ) {
			ctx.addStrings( results.strings.data );
			haveWords = true;
		}
		if ( keepsScreen( results.editor ) && page ) {
			// Signed out or a refused nonce: the shell says so; what is on screen stays as it is.
			ctx.setState( 'ready' );
			return;
		}
		draw( results.editor );
		ctx.redrawn();
		ctx.setState( results.editor.ok ? 'ready' : 'error' );
	}

	load( ctx.first && ctx.first.editor && ctx.first.editor.data ? ctx.first : null ); // prettier-ignore

	return {
		stop() {
			asked++;
			clear();
		},
		update( next ) {
			params = next;
			return load( null );
		},
		refresh: () => load( null ),
	};
}
