<?php
/**
 * The frame of a record view: the wrappers around its cards (the session view's wrap, container, columns and the
 * attributes the page's scripts read from the wrap; the print order's pod and columns; the invoice and quote pane's
 * stage and paper). One description for every view (docs/implementation/browser-app/CONTRACT.md 5e):
 *
 * - a tree of elements, built with mankai_workspace_frame_el(); a kid is a text string, an element, or a slot
 *   (mankai_workspace_frame_slot()), the place where the view's own markup goes;
 * - the view buffers each slot's markup into a string and prints mankai_workspace_view_frame().
 *
 * The PHP page prints the tree with each slot's markup in place: the same bytes the view printed before the frame was
 * data. A screen that draws the frame itself (the same filters as every part, src/features/workspace/view-parts.php)
 * gets the tree as the part's data and, in the frame's place, a placeholder holding each slot's markup in a wrapper
 * (`<div data-cp-slot="name">`): the cards' own placeholders and whatever stays server-made are inside those wrappers,
 * and the browser moves them into the frame it draws (assets/js/src/app/kit/view-frame.js). Free code names no screen.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/view-parts.php'; // The filters a screen turns a part on with.
require_once dirname( __DIR__, 2 ) . '/shared/part-names.php'; // The tags and attribute names a frame may print.

/**
 * One element of a frame.
 *
 * @param string                                $tag   The tag (div, aside, section, a, p, span).
 * @param array<string,string>                  $attrs Attributes in print order (a link's `href` is an address).
 * @param array<int,string|array<string,mixed>> $kids  Text, elements and slots, in order.
 * @return array{tag:string,attrs:array<string,string>,kids:array<int,mixed>}
 */
function mankai_workspace_frame_el( $tag, array $attrs = array(), array $kids = array() ) {
	return array(
		'tag'   => (string) $tag,
		'attrs' => array_map( 'strval', $attrs ),
		'kids'  => array_values( $kids ),
	);
}

/**
 * A place in a frame where the view's own markup goes.
 *
 * @param string $name The slot's name, unique in the frame.
 * @return array{slot:string}
 */
function mankai_workspace_frame_slot( $name ) {
	return array( 'slot' => (string) $name );
}

/**
 * The names of a frame's slots, in print order.
 *
 * @param array<string,mixed> $node An element of the tree.
 * @return string[]
 */
function mankai_workspace_frame_slot_names( array $node ) {
	$names = array();
	foreach ( (array) ( $node['kids'] ?? array() ) as $kid ) {
		if ( is_array( $kid ) && isset( $kid['slot'] ) ) {
			$names[] = (string) $kid['slot'];
		} elseif ( is_array( $kid ) ) {
			$names = array_merge( $names, mankai_workspace_frame_slot_names( $kid ) );
		}
	}
	return $names;
}

/**
 * The tree as markup, each slot's markup in its place. Only the tags and attribute names a frame may hold are printed,
 * the same rule the app side keeps (src/shared/part-names.php): an unknown tag prints as a div, an attribute with another
 * name is left out.
 *
 * @param array<string,mixed>  $node  An element of the tree.
 * @param array<string,string> $slots Slot name => markup (escaped where the view made it).
 * @return string Escaped markup.
 */
function mankai_workspace_frame_markup( array $node, array $slots ) {
	$tag  = in_array( $node['tag'] ?? '', mankai_part_frame_tags(), true ) ? (string) $node['tag'] : 'div';
	$html = '<' . $tag;
	foreach ( (array) ( $node['attrs'] ?? array() ) as $name => $value ) {
		if ( mankai_part_attr_name_allowed( (string) $name ) ) {
			$html .= ' ' . $name . '="' . ( 'href' === $name ? esc_url( (string) $value ) : esc_attr( (string) $value ) ) . '"';
		}
	}
	$html .= '>';
	foreach ( (array) ( $node['kids'] ?? array() ) as $kid ) {
		if ( is_string( $kid ) ) {
			$html .= esc_html( $kid );
		} elseif ( is_array( $kid ) && isset( $kid['slot'] ) ) {
			$html .= (string) ( $slots[ $kid['slot'] ] ?? '' );
		} elseif ( is_array( $kid ) ) {
			$html .= mankai_workspace_frame_markup( $kid, $slots );
		}
	}
	return $html . '</' . $tag . '>';
}

/**
 * A view's frame: the markup around its slots, or, for a screen that draws the frame itself, a placeholder that holds
 * the slots' markup.
 *
 * @param string               $view  The view (session|porder|record).
 * @param string               $kind  The frame part, unique across views (session-frame, porder-frame, record-frame).
 * @param array<string,mixed>  $tree  The frame's root element (mankai_workspace_frame_el()).
 * @param array<string,string> $slots Slot name => the view's markup for it (every slot the tree names).
 * @return string Escaped markup.
 */
function mankai_workspace_view_frame( $view, $kind, array $tree, array $slots ) {
	$view = (string) $view;
	$kind = (string) $kind;
	/** This filter is documented in src/features/workspace/view-parts.php. */
	$drawn = (array) apply_filters( 'mankai_workspace_view_data_parts', array(), $view );
	if ( ! in_array( $kind, $drawn, true ) ) {
		return mankai_workspace_frame_markup( $tree, $slots );
	}
	/** This filter is documented in src/features/workspace/view-parts.php. */
	apply_filters( 'mankai_workspace_view_part_data', array( 'tree' => $tree ), $kind, $view );
	$html = '<div data-cp-part="' . esc_attr( $kind ) . '">';
	foreach ( mankai_workspace_frame_slot_names( $tree ) as $name ) {
		$html .= '<div data-cp-slot="' . esc_attr( $name ) . '">' . (string) ( $slots[ $name ] ?? '' ) . '</div>';
	}
	return $html . '</div>';
}
