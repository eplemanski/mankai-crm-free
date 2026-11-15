/**
 * The two banners at the top of the session view (frame slots `notice` and `banner`, kit/view-frame.js), each drawn
 * from the data PHP read for it:
 *
 * - the CRM's own notice a redirect asked for (mankai_portal_admin_native_notice_markup(), src/shell/notices.php):
 *   <div class="notice notice-{error|success} is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice
 *   cp-admin-notice--{error|success} cp-sv-notice" role="{alert|status}"><p>words</p>{dismiss button}</div>.
 *   On a PHP page wp-admin's common.js, when the page loads, adds the dismiss button and moves the notice after the
 *   rail's heading (a WordPress notice goes after the first heading of the page); the browser-drawn page does both
 *   here (kit/notice.js has the button), so the two pages end the same. A notice has no pane to belong to once it is
 *   there: it stays until it is dismissed or the page goes, as on the PHP page.
 * - the one-time banner after a client signs (mankai_portal_doc_post_sign_banner_markup(),
 *   src/features/doc-templates/post-sign-banner.php): <div class="cp-portal-doc-sign-banner"><p
 *   class="cp-portal-doc-sign-banner__text">words</p><a class="crm-btn crm-btn--primary crm-btn--sm" href>label</a></div>
 */
import { h } from '../../../shell/dom.js';
import { notice } from '../../../kit/notice.js';
import { partUrl } from '../../../kit/part-attrs.js';

/** The kit's notice owns its dismiss click through the context; this one owns it on the button. */
const ON = { on: ( el, type, fn ) => el.addEventListener( type, fn ) };

/**
 * The notice.
 *
 * @param {Object}      data { error, text, extra }.
 * @param {Function}    word The screen's words.
 * @param {HTMLElement} hole The placeholder (its document holds the rail).
 * @return {Node} The notice, or nothing in the pane when it went to the rail.
 */
export function noticeBanner( data, word, hole ) {
	const box = notice( ON, {
		tone: data.error ? 'error' : 'success',
		text: data.text,
		dismiss: word( 'kit_notice_dismiss' ),
		extra: data.extra,
	} );
	const title = hole.ownerDocument.querySelector( '.cp-ws-rail__title' );
	if ( ! title ) {
		return box;
	}
	// After the page's own notices the heading already holds: the pane comes later in the page, so common.js puts its
	// notice after them.
	let last = title;
	while (
		last.nextElementSibling &&
		last.nextElementSibling.matches( 'div.updated, div.error, div.notice' )
	) {
		last = last.nextElementSibling;
	}
	last.after( box );
	return hole.ownerDocument.createDocumentFragment();
}

/**
 * The banner after a client signs.
 *
 * @param {Object} data { text, url, label }.
 * @return {HTMLElement} The banner.
 */
export function signBanner( data ) {
	return h(
		'div',
		{ class: 'cp-portal-doc-sign-banner' },
		h( 'p', { class: 'cp-portal-doc-sign-banner__text' }, data.text ),
		h(
			'a',
			{
				href: partUrl( data.url ),
				class: 'crm-btn crm-btn--primary crm-btn--sm',
			},
			data.label
		)
	);
}
