/**
 * The top bar's line icons (src/shell/bar-icons.php: mankai_admin_portal_bar_icon()). The drawings are
 * copied from mankai_admin_portal_bar_icon_paths(); an unknown name draws nothing, as in PHP.
 */
import { svg } from '../shell/dom.js';

const PATHS = {
	chevron: [ [ 'path', { d: 'm6 9 6 6 6-6' } ] ],
	'chevron-right': [ [ 'path', { d: 'm9 18 6-6-6-6' } ] ],
	plus: [
		[ 'path', { d: 'M5 12h14' } ],
		[ 'path', { d: 'M12 5v14' } ],
	],
	close: [
		[ 'path', { d: 'M18 6 6 18' } ],
		[ 'path', { d: 'm6 6 12 12' } ],
	],
	more: [
		[ 'circle', { cx: '12', cy: '12', r: '1' } ],
		[ 'circle', { cx: '19', cy: '12', r: '1' } ],
		[ 'circle', { cx: '5', cy: '12', r: '1' } ],
	],
	settings: [
		[
			'path',
			{
				d: 'M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z',
			},
		],
		[ 'circle', { cx: '12', cy: '12', r: '3' } ],
	],
	select: [
		[ 'circle', { cx: '12', cy: '12', r: '10' } ],
		[ 'path', { d: 'm9 12 2 2 4-4' } ],
	],
	archive: [
		[ 'rect', { width: '20', height: '5', x: '2', y: '3', rx: '1' } ],
		[ 'path', { d: 'M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8' } ],
		[ 'path', { d: 'M10 12h4' } ],
	],
	categories: [
		[
			'path',
			{
				d: 'M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z',
			},
		],
	],
	checklist: [
		[ 'path', { d: 'm3 17 2 2 4-4' } ],
		[ 'path', { d: 'm3 7 2 2 4-4' } ],
		[ 'path', { d: 'M13 6h8' } ],
		[ 'path', { d: 'M13 12h8' } ],
		[ 'path', { d: 'M13 18h8' } ],
	],
	award: [
		[
			'path',
			{
				d: 'm15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526',
			},
		],
		[ 'circle', { cx: '12', cy: '8', r: '6' } ],
	],
};

/**
 * A bar icon: `<svg class="cp-bar-icon cp-bar-icon--{name} {extra}" …>`.
 *
 * @param {string} name  chevron, chevron-right, plus or close.
 * @param {string} extra More classes (the part it plays in a component).
 * @return {SVGElement|null} The icon, or null for an unknown name.
 */
export function barIcon( name, extra = '' ) {
	if ( ! PATHS[ name ] ) {
		return null;
	}
	return svg(
		'svg',
		{
			class: [ 'cp-bar-icon', 'cp-bar-icon--' + name, extra ],
			viewBox: '0 0 24 24',
			width: '16',
			height: '16',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '1.75',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		PATHS[ name ].map( ( [ tag, attrs ] ) => svg( tag, attrs ) )
	);
}
