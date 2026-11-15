/**
 * The list hub's command bar (KIT-CATALOG section 2) in its unified form (CONTRACT section 1: what
 * mankai_admin_portal_ensure_unified_chrome_html() makes of a queued bar). Place it with setCommandBar().
 *
 * Behaviour: the search's expanding is the kit's (searchForm()); shell-command-bar.js is not on an app
 * route (it is printed after a PHP bar) and its work-mode docking applies to none of the routes moved
 * so far (KIT-CATALOG, "Behaviour owners").
 */
import { h } from '../shell/dom.js';

/**
 * The spacer the shell puts before every bar.
 *
 * @return {HTMLElement} The spacer.
 */
export function barSpacer() {
	return h( 'div', {
		class: 'cp-ap-context-command-bar__flow-spacer cp-ap-context-command-bar--unified',
		id: 'cp-ap-context-command-bar-spacer',
		'aria-hidden': 'true',
	} );
}

/**
 * A list hub's bar: the search on the left, the title in the middle, actions on the right.
 *
 * @param {Object}    bar
 * @param {string}    bar.hub         The class suffix: cp-ap-context-command-bar--{hub}-hub.
 * @param {string}    bar.context     data-cp-shell-context.
 * @param {string}    bar.prefix      The search lead's class prefix: cp-{prefix}-hub-search-lead ('' for none, as the Emails bar).
 * @param {string}    bar.title       The heading.
 * @param {Element}   bar.search      The search form (searchForm()); a bar with none (Files) has no lead.
 * @param {Element[]} bar.actions     The right-hand items.
 * @param {string}    bar.classes     More classes on the bar, for a page that prints some of its own.
 * @param {boolean}   bar.motion      The inner part sits in the motion root the bars with a mobile action sheet print.
 * @param {string}    bar.row         The heading row's class: cp-projects-shell-heading-row unless given (the Clients hub's is
 *                                    cp-session-types-shell-heading-row).
 * @param {string}    bar.headingWrap A class: the heading's text sits in one more span of that class, as the Forms bar prints it.
 * @return {HTMLElement[]} [ spacer, bar ].
 */
export function hubBar( bar ) {
	return [
		barSpacer(),
		h(
			'div',
			{
				class: [
					'cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list',
					'cp-ap-context-command-bar--' + bar.hub + '-hub',
					'cp-projects-hub--shell-profile',
					bar.classes || '',
				],
				'data-cp-unified-chrome': '1',
				id: 'cp-ap-context-command-bar',
				'data-cp-shell-context': bar.context,
			},
			motionRoot(
				bar.motion,
				h(
					'div',
					{
						class: 'cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked',
					},
					h(
						'div',
						{ class: 'cp-hub-shell-row cp-hub-shell-row--title' },
						h(
							'div',
							{ class: 'cp-projects-shell-title-rail' },
							bar.search
								? h(
										'div',
										{
											class:
												'cp-projects-shell-title-rail__lead' +
												( bar.prefix
													? ' cp-' +
														bar.prefix +
														'-hub-search-lead'
													: '' ),
										},
										bar.search
									)
								: null,
							h(
								'div',
								{
									class: 'cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading',
									role: 'status',
								},
								headingRow( bar )
							),
							h(
								'div',
								{
									class: 'cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions',
								},
								bar.actions
							)
						)
					)
				)
			)
		),
	];
}

/**
 * The heading's row: the text, in one more span when the page's bar prints one.
 *
 * @param {Object} bar The bar's spec (hubBar()).
 * @return {HTMLElement} `span.cp-projects-shell-heading-row`.
 */
function headingRow( bar ) {
	const text = h(
		'span',
		{ class: 'cp-ap-context-command-bar__edit-heading-text' },
		bar.title
	);
	return h(
		'span',
		{ class: bar.row || 'cp-projects-shell-heading-row' },
		bar.headingWrap ? h( 'span', { class: bar.headingWrap }, text ) : text
	);
}

/**
 * The motion root some bars print around their inner part (the ones with a mobile action sheet).
 *
 * @param {boolean}     on    Whether this bar has one.
 * @param {HTMLElement} inner The inner part.
 * @return {HTMLElement} The root around it, or the inner part.
 */
function motionRoot( on, inner ) {
	return on
		? h( 'div', { class: 'cp-ap-context-command-bar__motion-root' }, inner )
		: inner;
}
