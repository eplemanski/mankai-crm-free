/**
 * The two pages of a builder address the free plugin makes where no workflow builder is installed (system-view.php and
 * custom-view.php): a workflow's read-only summary under the builder's bar (Back, the title, and "view only" for a system
 * workflow or "Written with the workflow builder" for a custom one); a custom one
 * also has Turn on / Turn off and Delete (list-manage.php). Every word and value comes from PHP; the links are plain
 * links (page loads, as on the PHP page).
 */
import { h } from '../../shell/dom.js';
import { contentWrap, releaseFrame } from '../../kit/frame.js';
import { adoptNotices } from '../../shell/notices.js';
import { setCommandBar } from '../../kit/bar-slot.js';
import { barSpacer } from '../../kit/hub-bar.js';

/**
 * The builder's bar for a workflow shown view only (mankai_portal_workflows_queue_builder_shell_bar()).
 *
 * @param {Function} t     Words.
 * @param {string}   title The workflow's title.
 * @param {string}   back  The list's address.
 * @param {string}   hint  The hint on the right ("System workflow (view only)").
 * @param {boolean}  lock  Whether the hint wears a padlock (a system workflow's does).
 * @return {HTMLElement[]} [ spacer, bar ].
 */
function readonlyBar( t, title, back, hint, lock ) {
	const col = ( side, ...kids ) =>
		h(
			'div',
			{
				class:
					'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--' +
					side,
			},
			kids
		);
	return [
		barSpacer(),
		h(
			'div',
			{
				class: 'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-projects-hub--shell-profile',
				'data-cp-unified-chrome': '1',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': 'workflow-builder',
			},
			h(
				'div',
				{ class: 'cp-ap-context-command-bar__motion-root' },
				h(
					'div',
					{ class: 'cp-ap-context-command-bar__inner' },
					col(
						'left',
						h(
							'a',
							{
								href: back,
								class: 'cp-ap-context-command-bar__item cp-nav-back',
								'aria-label': t( 'back_aria' ),
							},
							h( 'span', {
								class: 'dashicons dashicons-no-alt',
								'aria-hidden': 'true',
							} ),
							h(
								'span',
								{ class: 'cp-ap-context-command-bar__label' },
								t( 'back_close' )
							)
						)
					),
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
							role: 'status',
						},
						h(
							'span',
							{
								class: 'cp-ap-context-command-bar__edit-heading-text',
								id: 'cp-wfb-shell-title',
								'data-cp-wfb-shell-fallback': title,
							},
							title
						)
					),
					h(
						'div',
						{
							class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right cp-wfb-shell-actions cp-wfb-shell-actions--readonly',
						},
						h(
							'span',
							{ class: 'cp-wfb-shell-readonly-hint' },
							lock
								? h( 'span', {
										class: 'dashicons dashicons-lock',
										'aria-hidden': 'true',
									} )
								: null,
							( lock ? ' ' : '' ) + hint
						)
					)
				)
			)
		),
	];
}

/**
 * The card the page's content sits in: an icon, the lines and Back to workflows.
 *
 * @param {Object}  spec
 * @param {string}  spec.icon  The icon's dashicon name.
 * @param {Element} spec.title The title (an `h1` or a `p`).
 * @param {Array}   spec.lines The elements between the title and the link.
 * @param {string}  spec.back  The list's address.
 * @param {string}  spec.label The link's words.
 * @return {HTMLElement} `div.crm-empty`.
 */
function card( spec ) {
	return h(
		'div',
		{
			class: 'crm-empty crm-empty--ap-list cp-wf-empty--in-card',
			role: 'status',
		},
		h( 'span', {
			class: 'dashicons dashicons-' + spec.icon + ' crm-empty__icon-dash',
			'aria-hidden': 'true',
		} ),
		spec.title,
		spec.lines,
		h(
			'a',
			{
				href: spec.back,
				class: 'crm-btn crm-btn--secondary crm-empty__cta',
			},
			spec.label
		)
	);
}

/**
 * A custom workflow's read-only summary (mankai_portal_admin_workflows_render_custom_view(), custom-view.php): the
 * title, the description, on or off, what starts it and its steps, then Turn on / Turn off, Delete and Back.
 *
 * @param {Object} p     The answer's data.
 * @param {string} back  The list's address.
 * @param {string} label Back's words.
 * @return {HTMLElement} `div.crm-empty`.
 */
function customCard( p, back, label ) {
	const text = ( s ) => h( 'p', { class: 'crm-empty__text' }, s );
	return h(
		'div',
		{
			class: 'crm-empty crm-empty--ap-list cp-wf-empty--in-card',
			role: 'status',
		},
		h( 'span', {
			class: 'dashicons dashicons-randomize crm-empty__icon-dash',
			'aria-hidden': 'true',
		} ),
		h( 'h1', { class: 'crm-empty__title' }, p.title ),
		p.description ? text( p.description ) : null,
		text( p.state ),
		text( p.starts ),
		p.steps.length
			? [
					text( p.then ),
					h(
						'ol',
						{ class: 'cp-wf-custom-view__steps' },
						p.steps.map( ( step ) => h( 'li', null, step ) )
					),
				]
			: text( p.none ),
		h(
			'p',
			{ class: 'cp-ap-row-actions cp-wf-actions-btns' },
			h(
				'a',
				{
					href: p.toggle.url,
					class: 'crm-btn crm-btn--secondary crm-btn--sm cp-wf-action-btn cp-wf-toggle-btn',
				},
				p.toggle.label
			),
			h(
				'a',
				Object.assign(
					{
						href: p.delete.url,
						class: 'crm-btn crm-btn--danger crm-btn--sm cp-wf-action-btn',
					},
					p.delete.confirm
				),
				p.delete.label
			),
			h(
				'a',
				{ href: back, class: 'crm-btn crm-btn--secondary crm-btn--sm' },
				label
			)
		)
	);
}

/**
 * Draws the page for a builder address.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} list The list answer (ok): data and meta.view `system` or `custom` (meta.page is a pager's number, CONTRACT section 2).
 * @return {Object} { remove() }.
 */
export function drawDetail( ctx, list ) {
	const t = ctx.t;
	const meta = list.meta;
	const p = list.data;
	const text = ( s ) => h( 'p', { class: 'crm-empty__text' }, s );
	let bar = [];
	let body;
	let cls = 'wrap admin-page-layout cp-admin-wrap cp-wf-wrap ';
	if ( 'system' === meta.view ) {
		bar = setCommandBar(
			ctx.root,
			readonlyBar( t, p.title, meta.back, t( 'readonly' ), true )
		);
		cls += 'cp-wf-system-view';
		body = card( {
			icon: 'email-alt',
			title: h( 'h1', { class: 'crm-empty__title' }, p.title ),
			lines: [
				p.description ? text( p.description ) : null,
				text( p.starts ),
				text( p.then ),
			],
			back: meta.back,
			label: t( 'back_to' ),
		} );
	} else {
		bar = setCommandBar(
			ctx.root,
			readonlyBar( t, p.title, meta.back, t( 'readonly_custom' ), false )
		);
		cls += 'cp-wf-system-view cp-wf-custom-view';
		body = customCard( p, meta.back, t( 'back_to' ) );
	}
	const page = h( 'div', { class: cls }, body );
	contentWrap( ctx.root ).append( page );
	// WordPress's script moves the page's notices after the first h1 of a `.wrap` (both views have one).
	const heading = page.querySelector( 'h1' );
	if ( heading ) {
		adoptNotices( heading );
	}
	return {
		remove() {
			bar.forEach( ( el ) => el.remove() );
			releaseFrame( page );
			page.remove();
		},
	};
}
