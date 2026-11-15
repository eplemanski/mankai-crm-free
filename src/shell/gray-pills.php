<?php
/**
 * The gray pills of an editable summary: the Edit pill at the right of a summary row (a titled section with a
 * short summary under it, which the button opens to edit), and the Add pill under a list of repeated items (a
 * session type's add-ons, a to-do list's steps). Soft gray, solid, small, with a chevron after the Edit label or a
 * plus before the Add label, and a hover state. One look for every one in the staff CRM (the session type editor's
 * sections, a settings row, the Notes card of a session or a print order, a session's add-ons, an appointment row,
 * the setup wizard's review). Styles: components/button.css (.crm-btn--edit, .crm-btn--add).
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One gray pill: a link when `href` is among the attributes, a button otherwise.
 *
 * @param string               $modifier The variant class (crm-btn--edit or crm-btn--add).
 * @param string               $inner    The pill's content, escaped: its label and its icon.
 * @param string               $classes  Classes to add to the pill's own (a hook for the script that uses it).
 * @param array<string,string> $attrs    Attributes (id, data-*, aria-*), printed as given; a button is type="button".
 * @return string Escaped markup.
 */
function mankai_admin_portal_gray_pill( $modifier, $inner, $classes, array $attrs ) {
	$tag     = isset( $attrs['href'] ) ? 'a' : 'button';
	$classes = trim( 'crm-btn ' . $modifier . ' ' . (string) $classes );
	if ( 'button' === $tag && ! isset( $attrs['type'] ) ) {
		$attrs['type'] = 'button';
	}
	$html = '<' . $tag . ' class="' . esc_attr( $classes ) . '"';
	foreach ( $attrs as $name => $value ) {
		$html .= ' ' . esc_attr( (string) $name ) . '="' . ( 'href' === $name ? esc_url( (string) $value ) : esc_attr( (string) $value ) ) . '"';
	}
	return $html . '>' . $inner . '</' . $tag . '>';
}

/**
 * The Edit pill: the label, then a chevron.
 *
 * @param string               $label   Visible label ("Edit").
 * @param string               $classes Classes to add to the pill's own.
 * @param array<string,string> $attrs   Attributes (id, data-*, aria-*); `href` makes it a link.
 * @return string Escaped markup.
 */
function mankai_admin_portal_edit_pill( $label, $classes = '', array $attrs = array() ) {
	return mankai_admin_portal_gray_pill( 'crm-btn--edit', esc_html( (string) $label ) . mankai_admin_portal_bar_icon( 'chevron-right' ), $classes, $attrs );
}

/**
 * The Add pill: a plus, then the label.
 *
 * @param string               $label   Visible label ("Add step").
 * @param string               $classes Classes to add to the pill's own.
 * @param array<string,string> $attrs   Attributes (id, data-*, aria-*); `href` makes it a link.
 * @return string Escaped markup.
 */
function mankai_admin_portal_add_pill( $label, $classes = '', array $attrs = array() ) {
	return mankai_admin_portal_gray_pill( 'crm-btn--add', mankai_admin_portal_bar_icon( 'plus' ) . esc_html( (string) $label ), $classes, $attrs );
}
