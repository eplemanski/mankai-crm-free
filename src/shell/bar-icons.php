<?php
/**
 * Line icons for the command bar's pills and menus (Select, More, Archives, Categories, To-do
 * templates, Settings, Incentives, the column filters' chevron): 16px, drawn in the text colour.
 * One set, so every pill in the system wears the same kind of icon. Icons: Lucide (ISC licence).
 * Styles: components/bar-icons.css.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The icons' drawings, by name.
 *
 * @return array<string,string> Name => SVG child markup.
 */
function mankai_admin_portal_bar_icon_paths() {
	return array(
		'archive'       => '<rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/>',
		'categories'    => '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/>',
		'checklist'     => '<path d="m3 17 2 2 4-4"/><path d="m3 7 2 2 4-4"/><path d="M13 6h8"/><path d="M13 12h8"/><path d="M13 18h8"/>',
		'chevron'       => '<path d="m6 9 6 6 6-6"/>',
		'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
		'plus'          => '<path d="M5 12h14"/><path d="M12 5v14"/>',
		'more'          => '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
		'select'        => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
		'close'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
		'settings'      => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
		'award'         => '<path d="m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526"/><circle cx="12" cy="8" r="6"/>',
	);
}

/**
 * One icon, or '' for an unknown name.
 *
 * @param string $name  An icon from mankai_admin_portal_bar_icon_paths().
 * @param string $class Extra classes (e.g. the part of a component it plays).
 * @return string Safe SVG markup.
 */
function mankai_admin_portal_bar_icon( $name, $class = '' ) {
	$paths = mankai_admin_portal_bar_icon_paths();
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	$classes = trim( 'cp-bar-icon cp-bar-icon--' . $name . ' ' . $class );
	return '<svg class="' . esc_attr( $classes ) . '" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}
