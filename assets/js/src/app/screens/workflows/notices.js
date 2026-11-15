/**
 * The lead workflows notice above the Workflows list (lead-workflows-notice.php, mankai_portal_wf_lead_notice_echo()). It
 * sits before the page head, outside the part a filter redraws, so it is drawn once and stays until the screen goes, as
 * on the PHP page. Got it is the PHP handler's link: a page load.
 *
 * "Workflow deleted." has no notice here: the PHP page prints one after a delete, and the page's toast script hides it
 * and shows a toast instead (cp-portal-toast.js), which is what a delete here shows too (index.js).
 */
import { h } from '../../shell/dom.js';

/**
 * The lead workflows notice.
 *
 * @param {Object} lead meta.notice: { title, groups: [ { intro, items: [ { title, url, trigger } ] } ], note, dismiss: { url, label } }.
 * @return {HTMLElement} `div.notice.notice-warning`.
 */
export function leadNotice( lead ) {
	return h(
		'div',
		{
			class: 'notice notice-warning inline cp-portal-notice cp-hub-inline-notice cp-hub-inline-notice--stack cp-admin-notice cp-admin-notice--warning cp-wf-lead-notice',
			role: 'status',
		},
		h(
			'p',
			{ class: 'cp-wf-lead-notice__title' },
			h( 'strong', null, lead.title )
		),
		lead.groups.map( ( group ) => [
			h( 'p', null, group.intro ),
			h(
				'ul',
				{ class: 'cp-wf-lead-notice__list' },
				group.items.map( ( item ) =>
					h(
						'li',
						null,
						h( 'a', { href: item.url }, item.title ),
						' · ' + item.trigger
					)
				)
			),
		] ),
		h( 'p', null, lead.note ),
		h(
			'p',
			null,
			h(
				'a',
				{
					class: 'crm-btn crm-btn--secondary crm-btn--sm',
					href: lead.dismiss.url,
				},
				lead.dismiss.label
			)
		)
	);
}

/**
 * What the free list's handlers did (mankai_portal_wf_list_manage_notice(), list-manage.php), as the PHP list prints
 * it at the top of the page.
 *
 * @param {Object} done meta.done: { type: 'success' or 'warning', text }.
 * @return {HTMLElement} `div.notice`.
 */
export function doneNotice( done ) {
	return h(
		'div',
		{
			class:
				'notice notice-' +
				done.type +
				' is-dismissible cp-wf-notice cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--' +
				done.type +
				' cp-wf-notice--below-head',
			role: 'status',
		},
		h( 'p', null, done.text )
	);
}
