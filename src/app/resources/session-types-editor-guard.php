<?php
/**
 * Resource `session-types`, operation `editor`: what the drawers' element trees may hold.
 *
 * The drawers are printed by the page's functions, and a paid module prints into them through hooks. The trees are
 * drawn live by the browser (assets/js/src/app/screens/session-types/drawer-tree.js, which checks again with the same
 * lists), so a drawer that holds anything the drawers do not print is refused whole and never sent: the editor
 * answers with a failure and the PHP page stays the way to edit. Scripts and styles are left out of the trees before
 * this (a module's script is not part of a drawer); what is left is checked here by the pane model's own rule for
 * server-made markup (mankai_app_pane_html_refusal()) and by the tag and attribute lists below.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tags the drawers print (every type's drawers were collected on a real site), and a few plain ones a module may
 * use. The same list is in drawer-tree.js.
 *
 * @return string[]
 */
function mankai_app_session_types_editor_tree_tags() {
	return array(
		'a',
		'aside',
		'b',
		'br',
		'button',
		'code',
		'details',
		'div',
		'em',
		'fieldset',
		'footer',
		'h2',
		'h3',
		'h4',
		'header',
		'hr',
		'i',
		'img',
		'input',
		'label',
		'legend',
		'li',
		'ol',
		'option',
		'p',
		'select',
		'small',
		'span',
		'strong',
		'summary',
		'template',
		'textarea',
		'ul',
		'svg',
		'path',
		'polyline',
		'line',
		'circle',
		'rect',
	);
}

/**
 * Why a tree may not be sent: a tag the drawers do not use, an attribute that starts with `on`, `srcdoc`, or an
 * address (href, src, action, formaction, xlink:href) that runs script or carries a document.
 *
 * @param array<string,mixed>|string $node A node of the tree.
 * @return string Empty when the tree is fine.
 */
function mankai_app_session_types_editor_tree_problem( $node ) {
	if ( ! is_array( $node ) ) {
		return '';
	}
	if ( ! in_array( $node['tag'], mankai_app_session_types_editor_tree_tags(), true ) ) {
		return 'a ' . $node['tag'] . ' element';
	}
	foreach ( (array) $node['attrs'] as $name => $value ) {
		$name = strtolower( (string) $name );
		if ( 0 === strpos( $name, 'on' ) || 'srcdoc' === $name ) {
			return 'the attribute ' . $name . ' on ' . $node['tag'];
		}
		$address = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', (string) $value ) );
		if ( in_array( $name, array( 'href', 'src', 'action', 'formaction', 'xlink:href' ), true ) && ( 0 === strpos( $address, 'javascript:' ) || 0 === strpos( $address, 'data:' ) ) ) {
			return 'a ' . $name . ' address that is not a page address';
		}
	}
	foreach ( $node['kids'] as $kid ) {
		$problem = mankai_app_session_types_editor_tree_problem( $kid );
		if ( '' !== $problem ) {
			return $problem;
		}
	}
	return '';
}
