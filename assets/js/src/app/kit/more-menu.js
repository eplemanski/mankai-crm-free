/**
 * The More menu of a command bar (KIT-CATALOG section 13; src/shell/more-menu.php,
 * mankai_admin_portal_more_menu_html()). Markup only, behaviour elsewhere: it is a `<details>`, which
 * opens and closes by itself, and the reused more-menu.js (document-delegated, `mankaiMoreMenuReady`; a screen
 * names it `more-menu` in its scripts) keeps one open at a time and closes it on an outside click, Escape
 * or when focus leaves. One link is a plain bar item; none is nothing.
 */
import { h } from '../shell/dom.js';
import { barIcon } from './icons.js';

/**
 * The menu.
 *
 * @param {Object[]} links { url, label, icon } (PHP's addresses and words); one without url or label is left out.
 * @param {string}   label The toggle's word ("More", from PHP).
 * @return {HTMLElement|null} `details.cp-more-menu`, a single `a`, or null.
 */
export function moreMenu( links, label ) {
	const shown = ( links || [] ).filter(
		( link ) => link && link.url && link.label
	);
	if ( ! shown.length ) {
		return null;
	}
	if ( 1 === shown.length ) {
		return h(
			'a',
			{
				class: 'cp-ap-context-command-bar__item cp-more-menu__single',
				href: shown[ 0 ].url,
			},
			barIcon( shown[ 0 ].icon || '' ),
			h(
				'span',
				{ class: 'cp-ap-context-command-bar__label' },
				shown[ 0 ].label
			)
		);
	}
	return h(
		'details',
		{ class: 'cp-more-menu', 'data-cp-more-menu': '' },
		h(
			'summary',
			{ class: 'cp-ap-context-command-bar__item cp-more-menu__toggle' },
			barIcon( 'more' ),
			h( 'span', { class: 'cp-ap-context-command-bar__label' }, label ),
			barIcon( 'chevron', 'cp-more-menu__chevron' )
		),
		h(
			'div',
			{ class: 'cp-more-menu__panel' },
			shown.map( ( link ) =>
				h(
					'a',
					{ class: 'cp-more-menu__item', href: link.url },
					barIcon( link.icon || '' ),
					h( 'span', null, link.label )
				)
			)
		)
	);
}
