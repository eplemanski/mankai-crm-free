/**
 * Where a screen's command bar goes: inside the mount, before the `.cp-admin-wrap` (CONTRACT section 1),
 * where the shell prints the bar of a PHP page. A new bar replaces the one drawn before it.
 */
import { contentWrap } from './frame.js';

/**
 * Puts a command bar (its spacer and the bar, from hubBar() or closeBar()) in its place.
 *
 * @param {Element}   root  The mount.
 * @param {Element[]} parts [ spacer, bar ].
 * @return {Element[]} The parts.
 */
export function setCommandBar( root, parts ) {
	const wrap = contentWrap( root );
	[ ...root.children ]
		.filter(
			( el ) =>
				'cp-ap-context-command-bar' === el.id ||
				'cp-ap-context-command-bar-spacer' === el.id
		)
		.forEach( ( el ) => el.remove() );
	parts.forEach( ( part ) => root.insertBefore( part, wrap ) );
	return parts;
}
